# MAXONE OTA — Tahap 3: Restaurant Payment

Tanggal: 7 Desember 2026  
Status: implementasi lokal dan pengujian fixture selesai; DOKU Sandbox end-to-end masih blocked.

> **Pembaruan:** temuan status late SUCCESS, pemisahan status pemenuhan, dan pemaknaan profil legacy diperbaiki pada Tahap 3.1. Lihat [AI_STAGE3_1_CRITICAL_REVIEW.md](./AI_STAGE3_1_CRITICAL_REVIEW.md) untuk status implementasi terkini.

## Ringkasan

Perbaikan restaurant payment telah dibuat tanpa mengubah alur room payment. Checkout memakai idempotency key dan hash payload, transaksi yang statusnya belum jelas memblokir checkout baru, callback memakai row lock dan ledger event unik, serta akses receipt tidak lagi bergantung pada invoice saja. Status provider `VOIDED` dan `REFUNDED` dicatat; kegagalan tidak menimpa status paid; late SUCCESS dan transaction ID mismatch ditahan untuk tinjauan manual.

Tidak ada transaksi DOKU Sandbox/Production yang dibuat. Pengujian MariaDB dilakukan pada database fixture khusus yang sudah dihapus setelah selesai.

## 1. File yang dibuat atau diperbarui

**Dibuat**

- [includes/restaurant-payment-lifecycle.php](./includes/restaurant-payment-lifecycle.php) — canonical payload hash, mapping respons gateway ambigu, akses receipt, fingerprint event, dan transisi status provider.
- [migrations/20261208_harden_restaurant_payments.sql](./migrations/20261208_harden_restaurant_payments.sql) — perubahan schema additive.
- [tools/test-restaurant-payment-lifecycle.php](./tools/test-restaurant-payment-lifecycle.php) — unit tests untuk status, idempotency payload, profile, receipt access, dan respons ambigu.
- [tools/test-restaurant-payment-isolated.php](./tools/test-restaurant-payment-isolated.php) — fixture MariaDB khusus yang menolak nama database di luar prefix test.

**Diubah**

- [api/restaurant-checkout.php](./api/restaurant-checkout.php) — Sandbox-only checkout, idempotency, serialisasi konkurensi, blokir rekonsiliasi, penyimpanan profile/session receipt, dan `unknown` untuk semua respons provider ambigu.
- [api/restaurant-payment.php](./api/restaurant-payment.php) — otorisasi receipt, callback signature/profile validation, row locking, event ledger, serta status provider dan late-success handling.
- [admin/restaurant-orders.php](./admin/restaurant-orders.php) — status unresolved/anomali terlihat oleh admin; invoice tidak lagi menjadi tautan akses receipt.
- [assets/js/restaurant.js](./assets/js/restaurant.js) — menyimpan key retry per payload, mengirim header `Idempotency-Key`, dan mengarahkan hasil unknown/rekonsiliasi ke receipt yang terlindungi.
- [database.sql](./database.sql) — schema instalasi baru mencakup kolom/tabel restoran baru dengan default profile legacy yang fail-closed.
- [AI_IMPLEMENTATION_PROGRESS.md](./AI_IMPLEMENTATION_PROGRESS.md) — progres Stage 3 dan catatan schema.

Room payment files tidak diubah pada Tahap 3.

## 2. Implementasi

### Checkout dan idempotency

- Server mewajibkan UUID `Idempotency-Key`; key dikaitkan dengan scope akun tamu atau sesi anonim.
- Hash payload kanonik mencakup nama tamu, waktu pengantaran, catatan, daftar item terurut, dan kode promo. Key sama dengan payload sama memakai invoice/order semula; payload berbeda menghasilkan HTTP 409.
- Scope row dikunci di transaksi database. Checkout baru diblokir apabila order sebelumnya dalam scope masih `pending`, `unknown`, atau terminal tetapi belum direkonsiliasi.
- Respons timeout/transport error, HTTP non-2xx, JSON rusak, atau URL pembayaran tidak valid tidak dianggap gagal. Order menjadi `unknown`; endpoint tidak mengirim permintaan checkout ulang pada retry.
- Sebelum request ke provider dimulai, order ditandai `unknown`. Jika callback menyelesaikan order sebelum respons checkout disimpan, update payment URL tidak menimpa state callback.
- Checkout aplikasi hanya menerima profile `sandbox`; profile yang digunakan disimpan pada order. Tidak ada perubahan credential maupun konfigurasi.

### Callback dan status provider

- Callback memvalidasi ukuran/format body, invoice, nominal, profile order, Client ID, timestamp format, dan signature menggunakan secret profile order; signature dibandingkan dengan `hash_equals`.
- Order dikunci `FOR UPDATE`; perubahan status dan insert event fingerprint unik berada dalam satu transaksi.
- Callback identik tidak menambah event kedua. `provider_txn_id` yang sudah tersimpan tidak ditimpa.
- `FAILED`, `EXPIRED`, dan `VOIDED` tidak menurunkan status `paid`. `REFUNDED` dicatat sebagai fakta provider saja; aplikasi tidak mengajukan refund.
- Transaction ID berbeda disimpan pada event sebagai `transaction_id_mismatch`; ID transaksi asli dipertahankan dan order masuk status unresolved bila belum paid. Admin melihat anomali tersebut.
- Pada implementasi Tahap 3 awal, SUCCESS setelah expiry menjadi `unknown`; perilaku itu dikoreksi pada Tahap 3.1. Callback valid kini mencatat pembayaran sebagai `paid` dan fulfillment sebagai `manual_review`, tanpa mengirim pesanan secara otomatis.

### Receipt dan privasi

- Checkout menghasilkan secret akses acak 256-bit di sisi server, menyimpan secret mentah hanya di PHP session, dan menyimpan hash-nya pada order. Token tidak dimasukkan ke URL, log, atau output halaman.
- Receipt dapat dibaca oleh sesi yang memiliki secret tersebut atau oleh guest yang terautentikasi dan memiliki order.
- Invoice tanpa sesi/token yang sesuai atau autentikasi pemilik mendapat respons 404 generik. Halaman diberi `no-store`, `no-referrer`, dan `noindex`.
- Order legacy tanpa hash receipt tetap dapat diakses oleh pemilik akun bila akun terkait; order anonim legacy tidak dibuka hanya berdasarkan invoice.

## 3. Migration dan status database

Migration additive yang dibuat: [migrations/20261208_harden_restaurant_payments.sql](./migrations/20261208_harden_restaurant_payments.sql). Isinya menambahkan kolom/index pada `restaurant_orders` serta tabel:

- `restaurant_checkout_scopes`
- `restaurant_checkout_idempotency`
- `restaurant_payment_events`

### Peringatan penting tentang database aktif

Saat pemeriksaan Tahap 3 dimulai, migration restoran **sudah terlanjur diterapkan ke database aktif `maxone_ota` pada pekerjaan sebelumnya**, sebelum instruksi Tahap 3 yang meminta agar migration aktif tidak dijalankan sebelum laporan perubahan schema/risiko. Saya tidak menjalankan migration aktif lagi pada Tahap 3 ini.

Schema aktif saat ini menunjukkan ketiga tabel di atas dan kolom `provider_profile`, `receipt_session_hash`, serta `provider_reconciled_at`. Migration yang sebelumnya diterapkan memberi default `provider_profile='sandbox'`; file migration yang sekarang disimpan memakai default `legacy_unknown` agar instalasi baru fail-closed. Default schema aktif masih `sandbox` karena tidak diubah lagi. **Jangan menganggap file migration saat ini telah diterapkan ulang ke database aktif.**

Read-only verifikasi aktif setelah uji fixture:

- `restaurant_orders`: 2 order, keduanya masih `pending`, profile tercatat `sandbox`, dan hash receipt kosong.
- `restaurant_payment_events`: 0 event.
- `restaurant_checkout_idempotency`: 0 key.
- Data order lama tidak diperbarui atau dihapus. Karena receipt hash kosong, aplikasi memperlakukannya sebagai legacy: status pelanggan unresolved (kecuali fakta paid/refunded historis), callback ditolak untuk rekonsiliasi, dan order ditandai perlu verifikasi di admin.
- Lima expired room holds tetap ada; tidak ada room booking, inventory, expiry worker, atau grant permission yang disentuh.

Perubahan schema aktif yang sudah terjadi merupakan risiko operasional dan perlu ditinjau sebelum perubahan schema berikutnya. Belum ada backup aman/restore-check terverifikasi menurut [AI_BACKUP_RECOVERY_REPORT.md](./AI_BACKUP_RECOVERY_REPORT.md).

## 4. Hasil pengujian aktual

### Migration dan database fixture

- Migration diterapkan dua kali pada MariaDB fixture `maxone_ota_restaurant_test_stage3_final_20261207`, bukan database aktif, untuk memverifikasi repeatability.
- Nilai default profile pada fixture migration: `legacy_unknown`.
- Verifikasi schema mengonfirmasi tiga tabel pendukung tersedia. Metadata MariaDB mengembalikan default dengan tanda petik; pemeriksaan fixture menormalisasi nilai tersebut sebelum membandingkan.
- Suite fixture akhir lulus. Uji dua checkout bersamaan menghasilkan `created` dan `reused` dengan invoice sama; uji dua callback bersamaan menghasilkan `event_added` dan `duplicate`.
- Key yang sama dengan payload berbeda menghasilkan `mismatch`; key baru saat pembayaran masih unresolved menghasilkan `blocked`.
- Fixture membuktikan profile Sandbox baru dan profile legacy unknown tetap berbeda per order.
- Database fixture serta file sementara test telah dihapus setelah verifikasi. Tidak ada schema atau data fixture yang tertinggal.

### Skenario lulus

- Idempotency key sama + payload sama mengembalikan invoice yang sama.
- Idempotency key sama + payload berbeda ditolak.
- Dua checkout bersamaan menghasilkan satu order: satu request membuat order, request lainnya memakai invoice yang sama.
- Key baru diblokir ketika order sebelumnya masih unresolved.
- Respons timeout/transport, HTTP 5xx, JSON rusak, dan URL provider tidak valid dipetakan menjadi `unknown` oleh helper yang dipakai checkout.
- Callback SUCCESS berulang secara concurrent menghasilkan satu event ledger; request berikutnya terdeteksi duplicate.
- FAILED setelah SUCCESS mempertahankan status `paid`.
- SUCCESS setelah EXPIRED/deadline menghasilkan `unknown + late_success_manual_review`, bukan paid.
- VOIDED dan REFUNDED dicatat sebagai status provider; REFUNDED tidak memicu permintaan refund.
- Transaction ID mismatch mempertahankan ID asli dan menghasilkan event `transaction_id_mismatch`.
- Receipt tanpa hash/token valid ditolak helper; token valid dan autentikasi guest pemilik diizinkan.
- PHP syntax lint: **64 file lulus**.
- Test PHP lulus: `test-doku-room-payment-helpers.php`, `test-room-booking-amenities.php`, `test-payment-config-load-order.php`, `test-dedge-sync-gate.php`, `test-room-promo-rules.php`, `test-room-payment-lifecycle.php`, `test-restaurant-payment-lifecycle.php`.
- `node --check assets/app.js` dan `node --check assets/js/restaurant.js`: lulus.

### Belum dijalankan

- Tidak ada HTTP callback dari DOKU, checkout DOKU, atau redirect provider nyata.
- Tidak ada permintaan DOKU Production maupun Sandbox.
- Tidak ada uji browser end-to-end untuk cookie sesi saat redirect lintas domain; receipt authorization diuji pada helper dan pola sesi di fixture, bukan melalui browser.
- Tidak ada uji restore database atau backup.

## 5. Risiko kompatibilitas dan pekerjaan tersisa

1. Dua order aktif yang sudah ada tidak memiliki receipt-session hash dan metadata profile provider yang dapat dipercaya. Aplikasi sengaja tidak mengubah order tersebut; rekonsiliasi manual dibutuhkan. Order anonim lama tidak dapat membuka receipt melalui invoice saja.
2. Karena schema aktif masih memakai default `sandbox`, endpoint legacy yang membuat order tanpa profile eksplisit berpotensi memperoleh label profile yang tidak dapat dipercaya. Hash receipt kosong menghalangi callback otomatis, tetapi jalur legacy tetap perlu ditinjau/dinonaktifkan atau diperbaiki setelah persetujuan perubahan.
3. Migration file saat ini memakai default `legacy_unknown`, sementara default aktif masih `sandbox`. Perlu keputusan operator dan migration korektif terpisah sebelum mengubah default aktif.
4. Receipt page dan callback belum diuji melalui DOKU Sandbox/callback HTTPS publik. Kredensial Sandbox yang valid serta callback publik HTTPS masih perlu disiapkan untuk pengujian end-to-end.
5. Tidak ada lokasi backup terenkripsi dengan ACL yang telah diverifikasi. Backup/restore-check aman perlu diselesaikan sebelum operasi database berisiko lanjutan.
6. Event anomaly sudah ditampilkan pada daftar admin, tetapi keputusan manual untuk late-success/mismatch tetap membutuhkan prosedur rekonsiliasi operasional; tidak ada auto-refund.

## 6. Perubahan data dan layanan

- Data order restoran aktif oleh pengujian fixture: tidak berubah.
- Lima expired room holds: tidak berubah.
- Migration fixture: diterapkan dan diulang untuk verifikasi; fixture dihapus.
- Migration aktif: telah diterapkan pada pekerjaan sebelumnya; tidak dijalankan ulang pada Tahap 3.
- Credential/config DOKU: tidak dibaca atau diubah.
- Transaksi DOKU/refund: tidak ada.
- Expiry worker/Task Scheduler: tidak dijalankan atau diubah.
- Sistem tidak dinyatakan siap launching.
