# MAXONE OTA — Tahap 3.1: Critical Payment State Review

Tanggal: 7 Desember 2026  
Status: koreksi kode dan pengujian fixture selesai; database aktif tidak dimigrasikan.

## Ringkasan

Audit menemukan bahwa callback `SUCCESS` yang valid tetapi terlambat sebelumnya membuat pembayaran tetap `unknown`. Itu menyamarkan fakta provider bahwa pembayaran berhasil. Implementasi kini memisahkan fakta pembayaran dari pemenuhan: pembayaran valid dicatat `paid`, sementara late success atau anomali transaksi menandai fulfillment `manual_review`. Callback tidak menyelesaikan fulfillment secara otomatis dan tidak mengajukan refund.

Database aktif belum memiliki kolom fulfillment. Migration additive dibuat dan diuji di fixture, tetapi **tidak diterapkan ke `maxone_ota`**. Untuk mencegah menerima pembayaran yang tidak bisa mencatat fulfillment secara konsisten, endpoint checkout dan callback fail-closed dengan HTTP 503 sampai schema ditinjau dan diperbarui.

## Temuan dan perbaikan

### 1. Late SUCCESS mencampuradukkan payment dan fulfillment — diperbaiki

- **Temuan:** `maxone_restaurant_payment_transition()` sebelumnya mengubah callback SUCCESS setelah deadline/status terminal menjadi `payment_status=unknown`. Ini kehilangan fakta bahwa provider telah membayar.
- **Lokasi:** [includes/restaurant-payment-lifecycle.php](./includes/restaurant-payment-lifecycle.php), `maxone_restaurant_payment_transition()` dan `maxone_restaurant_apply_provider_event()`.
- **Perbaikan:** SUCCESS dengan signature, invoice, nominal, profile, dan transaction ID yang cocok sekarang mencatat `payment_status=paid`. Jika deadline lewat atau status sebelumnya terminal, fulfillment menjadi `manual_review`; jika tepat waktu, fulfillment tetap `pending`.
- **Histori waktu:** `paid_at` menggunakan waktu provider `transaction.date` atau `transaction.transaction_date` setelah dinormalisasi ke UTC bila ada, dan memakai `UTC_TIMESTAMP()` sebagai fallback. Pembaruan tidak menimpa `paid_at` yang sudah ada.
- **Tidak ada auto-fulfillment:** tidak ada transisi callback ke `completed`, pengiriman order, atau refund otomatis.

### 2. Callback gagal belum memvalidasi dua fakta sebelum menulis — diperbaiki

- **Lokasi:** [api/restaurant-payment.php](./api/restaurant-payment.php), handler POST; helper validasi berada di [includes/restaurant-payment-lifecycle.php](./includes/restaurant-payment-lifecycle.php).
- **Perbaikan:** invoice dan nominal harus cocok dengan order; profile efektif harus dapat dipercaya; HMAC callback harus valid. Callback dengan signature invalid atau nominal berbeda ditolak sebelum event ledger atau status order ditulis.
- **Anomali transaksi:** transaction ID berbeda tidak menimpa ID asli; event anomali dicatat dan fulfillment ditahan untuk manual review. Jika order sudah paid/refunded, fakta pembayaran saat ini tidak diturunkan menjadi status `unknown`.
- **Status provider:** FAILED, EXPIRED, VOIDED, dan REFUNDED tetap dicatat di event ledger. FAILED/EXPIRED/VOIDED setelah paid tidak menurunkan status pembayaran. REFUNDED mengubah status kini menjadi `refunded` tetapi tidak menghapus event SUCCESS atau `paid_at`.

### 3. Default Sandbox membuat profil legacy tampak tepercaya — dimitigasi

- **Default database aktif:** `provider_profile` masih `sandbox` (diverifikasi read-only).
- **Default instalasi baru:** [database.sql](./database.sql) memakai `legacy_unknown`.
- **Migration Tahap 3 yang sudah ada:** [migrations/20261208_harden_restaurant_payments.sql](./migrations/20261208_harden_restaurant_payments.sql) bertanggal satu hari setelah tanggal laporan Tahap 3 (8 Desember vs 7 Desember 2026). File itu tidak diubah karena pernah diterapkan.
- **Migration koreksi:** [migrations/20261207_1347_restaurant_payment_state_review.sql](./migrations/20261207_1347_restaurant_payment_state_review.sql) mengubah default menjadi `legacy_unknown` dan menambahkan kolom fulfillment nullable. Migration ini hanya mengubah schema/default; tidak meng-update nilai row yang sudah ada.
- **Pemaknaan runtime:** `maxone_restaurant_effective_provider_profile()` menganggap order tanpa hash receipt-session valid sebagai `legacy_unknown`, walaupun nilai mentah row adalah `sandbox`. Checkout utama menyimpan profile secara eksplisit; jalur callback memakai profile efektif ini. Order legacy tidak mendapat callback otomatis.
- **Jalur order lama:** `api/submit.php` masih memiliki branch `food` yang tidak digunakan frontend dan tidak dapat membuat order payable terhadap schema aktif: ia menulis kolom `order_details` yang tidak ada serta tidak menyediakan invoice dan amount wajib. Pembuatan order restoran yang berfungsi adalah melalui `api/restaurant-checkout.php`.

### 4. Akses receipt legacy

- **Lokasi:** [api/restaurant-payment.php](./api/restaurant-payment.php), handler GET; [includes/restaurant-payment-lifecycle.php](./includes/restaurant-payment-lifecycle.php), `maxone_restaurant_receipt_can_access()`.
- Invoice saja tetap tidak memberi akses. Pemilik yang terautentikasi dapat membuka order jika `guest_account_id` cocok.
- Pemeriksaan aman tanpa data pribadi menunjukkan dua order aktif lama tanpa `receipt_session_hash`: satu terhubung ke guest account dan satu anonim. Yang pertama mempunyai jalur akses melalui autentikasi pemilik. Yang anonim tidak mempunyai bukti otomatis yang cukup untuk membuka receipt, sehingga halaman memberi instruksi menghubungi hotel melalui kanal resmi dengan invoice untuk pemulihan manual. Tidak ada data order yang diubah.
- Callback untuk order legacy tanpa bukti profile/hash ditolak untuk rekonsiliasi otomatis.

## Migration dan batas penerapan

Migration baru: [migrations/20261207_1347_restaurant_payment_state_review.sql](./migrations/20261207_1347_restaurant_payment_state_review.sql).

- `order_fulfillment_status` ditambahkan sebagai `VARCHAR(24) NULL DEFAULT NULL`, agar row lama tidak memperoleh status fulfillment buatan.
- Default `provider_profile` diubah menjadi `legacy_unknown`; nilai row lama tidak diperbarui.
- Schema instalasi baru di [database.sql](./database.sql) mendefinisikan fulfillment `NOT NULL DEFAULT 'pending'`.
- Migration fixture dijalankan dua kali dan lulus. Row legacy yang sudah ada sebelum migration mempertahankan `provider_profile='sandbox'` dan nilai fulfillment `NULL`.
- Tidak ditemukan migration runner PHP; file harus ditinjau dan diurutkan manual. Karena nama migration yang telah diterapkan memakai tanggal 8 Desember sedangkan koreksi ini bertanggal 7 Desember, **jangan mengandalkan pengurutan filename otomatis**. Migration baru dimaksudkan dijalankan setelah migration Tahap 3 yang sudah ada.
- Migration belum diterapkan ke database aktif. Kolom fulfillment aktif belum tersedia, maka checkout dan callback merespons HTTP 503 sampai schema diperbarui. Receipt legacy tetap bisa dibaca dengan fallback schema.

## Hasil pengujian aktual

1. `php -l` lulus untuk enam file PHP yang disentuh: lifecycle helper, checkout API, payment API, admin orders, dan dua test tools.
2. `tools/test-restaurant-payment-lifecycle.php` lulus.
3. Fixture MariaDB terisolasi: migration Tahap 3 lalu migration koreksi dijalankan dua kali; default `legacy_unknown` dan kolom fulfillment terverifikasi; row pre-existing tetap utuh.
4. Fixture membuktikan:
   - SUCCESS terlambat yang ditandatangani valid, invoice/nominal cocok: `paid + manual_review`, transaction ID tersimpan, `paid_at` provider tersimpan UTC.
   - Signature tidak valid dan nominal salah tidak membuat event atau mengubah status.
   - FAILED, EXPIRED, dan VOIDED setelah paid dicatat tanpa menurunkan payment/fulfillment.
   - REFUNDED setelah paid dicatat; `paid_at` dan event SUCCESS sebelumnya tetap ada.
   - Legacy profile tanpa bukti ditolak dari callback otomatis dan receipt tidak dapat diakses melalui invoice saja.
   - Receipt pemilik guest yang terautentikasi diizinkan.
   - Transaction ID mismatch tidak menimpa ID asli.
5. Fixture database dan file SQL sementara dihapus setelah pengujian.
6. Tidak ada HTTP callback DOKU, checkout DOKU, atau browser redirect yang dijalankan. Tidak ada permintaan Sandbox/Production.

## Status database aktif dan risiko tersisa

Pemeriksaan read-only setelah fixture:

- `restaurant_orders`: 2 order, keduanya `pending`; nilai profile tersimpan `sandbox`, tetapi hash receipt-session kosong sehingga runtime memperlakukannya sebagai `legacy_unknown`.
- Default aktif `provider_profile`: `sandbox`.
- `order_fulfillment_status`: belum ada pada schema aktif.
- `restaurant_payment_events`: 0.
- Expired pending/unknown room holds: 5; tidak berubah.
- Tidak ada fixture schema tertinggal.

Risiko dan tindakan berikutnya:

1. Checkout dan callback tetap diblokir sampai migration additive ditinjau dan disetujui untuk database aktif.
2. Satu order anonim lama memerlukan verifikasi/manual recovery melalui hotel; invoice tidak dijadikan autentikasi.
3. Validasi masih perlu diuji dengan callback HTTPS DOKU Sandbox dan format timestamp provider aktual sebelum integrasi end-to-end.
4. Migration bernama `20261207_1347...` harus dijalankan manual setelah migration `20261208...` yang sebelumnya sudah diterapkan; urutan tidak boleh diasumsikan dari nama file.
5. Tidak ada perubahan pada dua order restoran aktif, lima expired room holds, konfigurasi DOKU, atau data transaksi.
