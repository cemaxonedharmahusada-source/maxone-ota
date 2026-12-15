# Laporan Audit Tahap 2 — MAXONE OTA

Tanggal pemeriksaan: 7 Desember 2026  
Lingkup: lima hold pending/unknown yang telah melewati deadline, room payment lifecycle, skenario konkurensi terisolasi, backup lokal, dan restaurant payment. Tidak ada transaksi DOKU atau perubahan booking asli yang dilakukan.

## Ringkasan

- **Lima hold** masih `booking=pending` dan `payment=pending`. Karena status DOKU tidak dapat dikonfirmasi, kelimanya **memerlukan rekonsiliasi DOKU**; jangan jalankan expiry worker pada record tersebut sampai status provider jelas.
- Dua bug race pada checkout kamar ditemukan melalui harness MariaDB terisolasi dan diperbaiki: snapshot inventory usang dan urutan pemeriksaan idempotency terhadap transaksi yang belum direkonsiliasi.
- Pengujian pasca-perbaikan atas skenario konkurensi utama lulus pada database fixture terisolasi. Ini bukan uji HTTP end-to-end terhadap endpoint.
- Restaurant payment masih memiliki risiko respons provider ambigu, checkout tanpa idempotency, serta callback yang tidak menangani semua status/event secara idempotent.
- Tidak ditemukan lokasi backup lokal dengan perlindungan ACL dan enkripsi yang telah terverifikasi. DOKU Sandbox live dan callback HTTPS publik masih blocked.
- Data aktif diverifikasi tetap berisi lima hold yang diperiksa, nol booking manual review, nol event pembayaran, dan nol grant permission admin. Database fixture dan log uji sementara telah dibersihkan.

## 1. Lima expired holds — pemeriksaan read-only

ID dan invoice disamarkan. Semua waktu expiry adalah UTC; waktu pembuatan adalah waktu DB lokal Asia/Bangkok. Status provider DOKU aktual tidak tersedia.

| Booking | Invoice | Booking | Payment | Dibuat (lokal DB) | Expiry (UTC) | Status DOKU | Provider transaction ID | Payment event lokal | Klasifikasi |
|---|---|---|---|---|---|---|---|---|---|
| BKG-***15 | ROOM***5F15 | pending | pending | 2026-12-04 10:08:54 | 2026-12-04 03:38:54 | Tidak tersedia | Tidak ada | Tidak ada | Perlu rekonsiliasi DOKU |
| BKG-***16 | ROOM***44A7 | pending | pending | 2026-12-04 10:15:20 | 2026-12-04 03:45:20 | Tidak tersedia | Tidak ada | Tidak ada | Perlu rekonsiliasi DOKU |
| BKG-***17 | ROOM***30DC | pending | pending | 2026-12-04 10:17:34 | 2026-12-04 03:47:34 | Tidak tersedia | Tidak ada | Tidak ada | Perlu rekonsiliasi DOKU |
| BKG-***18 | ROOM***56A3 | pending | pending | 2026-12-04 10:38:46 | 2026-12-04 04:08:46 | Tidak tersedia | Tidak ada | Tidak ada | Perlu rekonsiliasi DOKU |
| BKG-***19 | ROOM***7E94 | pending | pending | 2026-12-04 10:44:08 | 2026-12-04 04:14:08 | Tidak tersedia | Tidak ada | Tidak ada | Perlu rekonsiliasi DOKU |

Kelima record memiliki payment URL, tetapi tidak memiliki provider transaction ID maupun payment event lokal. Ketiadaan event lokal bukan bukti bahwa provider tidak menerima pembayaran. Tidak ada record yang diklasifikasikan aman untuk expiry hanya dari data lokal; bukti yang ada juga belum cukup untuk menyatakan booking tertentu perlu manual review. Tidak ada status booking, payment, atau inventory yang diubah.

## 2. Temuan room lifecycle dan keamanan

### Ditemukan dan diperbaiki

1. **Race inventory / potensi overselling — P1, diperbaiki.** Pada MariaDB dengan isolation `REPEATABLE-READ`, agregasi occupancy sebelumnya dapat memakai snapshot yang dibuat sebelum checkout kedua memperoleh lock kamar. Harness terisolasi mereproduksi dua checkout kamar terakhir sama-sama membaca okupansi nol. Checkout kini memakai isolation `READ COMMITTED`, dan query occupancy di dalam transaksi memakai locking read (`FOR UPDATE`) ([api/room-checkout.php](./api/room-checkout.php), [includes/room-booking.php](./includes/room-booking.php)). Uji ulang menghasilkan satu hold; checkout kedua melihat kapasitas habis.
2. **Retry idempotency bersamaan salah masuk cabang rekonsiliasi — P1, diperbaiki.** Pemeriksaan transaksi belum direkonsiliasi yang mendahului pencarian idempotency terkunci dapat membuat retry key yang sama menerima `payment_reconciliation_required`, bukan invoice yang telah dibuat. Pencarian ulang key setelah guest-row lock kini dilakukan lebih dahulu. Uji ulang menghasilkan satu booking dan kedua request mengarah ke invoice sama.
3. **Urutan lock menyebabkan deadlock pada harness lama — diperbaiki.** Perubahan urutan query serta isolasi transaksi checkout menghilangkan deadlock yang direproduksi saat dua retry dengan key sama bersamaan. Tidak ada deadlock pada skenario pasca-perbaikan yang dijalankan.

### Validasi implementasi

- Callback SUCCESS setelah hold berakhir menghasilkan `paid + manual_review`; tidak ada auto-confirm atau auto-refund.
- Pembayaran sukses sebelum hold berakhir dapat mengonfirmasi booking sesuai aturan status.
- Event callback memakai fingerprint untuk mencegah duplikasi; callback berulang tidak membuat event tambahan.
- Status FAILED/EXPIRED tidak menimpa payment yang sudah `paid`.
- Provider transaction ID lama dipertahankan; ID berbeda ditandai `transaction_id_mismatch` dan booking masuk manual review.
- Manual review memeriksa permission khusus, CSRF, mengunci booking, memeriksa kapasitas dalam transaksi, dan mencatat keputusan audit. Tidak ada grant permission yang otomatis diberikan; saat pemeriksaan, jumlah grant adalah nol, sehingga akses ditutup secara default.
- Availability dihitung dari booking yang menempati kapasitas dan hold aktif; tidak ditemukan counter stok yang dikurangi manual dua kali.
- Endpoint callback memeriksa signature, invoice, dan nominal serta mengunci booking sebelum transisi. Endpoint status untuk tamu juga membatasi invoice berdasarkan guest account dan CSRF.
- Worker mendukung `--dry-run`; uji dry-run melaporkan lima kandidat tanpa mengubah status. Worker **tidak** dijalankan tanpa dry-run pada booking asli.

### Batas validasi dan risiko yang tersisa

- Skenario konkurensi menggunakan MariaDB terisolasi dan meniru urutan query/lock relevan, bukan request HTTP simultan ke endpoint PHP lengkap. Ini membuktikan perilaku SQL yang diuji, bukan keseluruhan stack webserver/session/provider.
- Uji live DOKU tidak tersedia: konfigurasi Sandbox yang dapat digunakan dan callback HTTPS publik belum diverifikasi. Signature dari DOKU, rekonsiliasi provider, dan perilaku timeout nyata masih perlu diuji end-to-end.
- Lima hold memerlukan rekonsiliasi manual ke DOKU sebelum worker memprosesnya.
- Kesiapan backup tetap menjadi blocker untuk perubahan database berisiko; lihat bagian 4.

## 3. Hasil pengujian

### Lulus

- PHP syntax lint: **61 file lulus**.
- `tools/test-doku-room-payment-helpers.php`: lulus.
- `tools/test-room-booking-amenities.php`: lulus.
- `tools/test-payment-config-load-order.php`: lulus.
- `tools/test-dedge-sync-gate.php`: lulus.
- `tools/test-room-promo-rules.php`: lulus.
- `tools/test-room-payment-lifecycle.php`: lulus.
- `node --check assets/app.js`: lulus.
- `tools/expire-room-holds.php --dry-run`: melaporkan lima kandidat; tidak mengubah data.
- Harness MariaDB terisolasi: dua checkout untuk kamar terakhir menghasilkan hanya satu hold; retry key sama hanya membuat satu booking; callback SUCCESS versus expiry menghasilkan `paid + manual_review` pada kedua urutan lock; dua admin mengonfirmasi booking yang sama menghasilkan satu keberhasilan saja ketika kapasitas habis setelahnya; callback SUCCESS berulang menghasilkan satu event.

### Belum dapat dijalankan / tidak dilakukan

- Uji HTTP concurrency terhadap endpoint lengkap dan browser/session.
- DOKU Sandbox live: checkout provider, callback HTTPS, verifikasi signature nyata, status reconciliation, timeout provider, refund/void.
- Uji restore backup: tidak ada backup aman yang tersedia.
- Tidak ada pengujian/aksi terhadap DOKU Production.

## 4. Audit backup lokal

Belum ditemukan lokasi backup aman yang perlindungan akses dan enkripsinya dapat diverifikasi. Tidak ada file rahasia yang dibaca atau disalin.

- Direktori kandidat `D:\` yang diperiksa memiliki ACL `Authenticated Users: Modify`; kandidat `Z:\` memiliki `Everyone: FullControl`.
- Enkripsi volume dan perlindungan ACL yang sesuai belum terverifikasi. Karena itu kedua lokasi tersebut tidak direkomendasikan untuk menaruh salinan rahasia.
- Belum ada backup atau restore-check yang dijalankan pada tahap ini.
- Sebelum implementasi database lanjutan, siapkan lokasi backup di luar webroot dengan ACL hanya untuk akun operator dan enkripsi terverifikasi, lalu uji hash serta restore ke target terisolasi.
- Laporan terdahulu: [AI_BACKUP_RECOVERY_REPORT.md](./AI_BACKUP_RECOVERY_REPORT.md).

## 5. Audit restaurant payment — tanpa perubahan kode

### Risiko yang ditemukan

1. **Respons provider ambigu ditandai `failed` — P1.** Timeout/transport error, non-2xx, JSON rusak, atau URL pembayaran tidak valid mengubah order menjadi failed. Provider mungkin telah membuat transaksi; pelanggan dapat mencoba lagi dan berpotensi membuat tagihan/transaksi ganda. Lokasi: [api/restaurant-checkout.php](./api/restaurant-checkout.php), blok penanganan respons provider sekitar baris 245–275.
2. **Tidak ada idempotency checkout dan tidak ada rekonsiliasi sebelum order baru — P1.** Retry request dapat membuat invoice/order baru. Pembuatan order dan invoice ada di sekitar baris 131–150 pada file yang sama.
3. **Callback belum idempotent/transaksional dan tidak menyimpan provider transaction ID/event — P1.** Callback membaca order tanpa row lock, lalu melakukan update status tanpa ledger fingerprint/event. Lokasi: [api/restaurant-payment.php](./api/restaurant-payment.php), sekitar baris 175–198.
4. **Status provider tidak lengkap — P2.** Callback hanya menerima `SUCCESS`, `FAILED`, dan `EXPIRED`; status `VOIDED`/`REFUNDED` tidak diterima atau dicatat sebagai fakta. Lokasi: [api/restaurant-payment.php](./api/restaurant-payment.php):168–169.
5. **Konfigurasi/profile provider tidak disimpan per order — P2.** Order tidak menyimpan profile/mode provider saat dibuat; callback membaca konfigurasi pembayaran global. Perubahan konfigurasi kemudian dapat membuat rekonsiliasi order lama ambigu. Skema order juga tidak memiliki ledger event terpisah ([database.sql](./database.sql):177).
6. **Invoice berperan sebagai bearer token untuk tampilan receipt/status — P2, perlu verifikasi threat model.** GET invoice mengembalikan nama, catatan, waktu, dan item order; invoice yang bocor dapat membuka data tersebut. Lokasi: [api/restaurant-payment.php](./api/restaurant-payment.php):16–103. Output di-escape, tetapi otorisasi berbasis invoice semata.

### Rencana perbaikan terpisah

- Simpan order dengan idempotency key dan provider profile immutable; serialisasi retry sebelum membuat order atau memanggil provider.
- Perlakukan timeout/non-2xx/respons tidak valid sebagai `unknown`; jangan membuat transaksi baru sebelum status lama direkonsiliasi.
- Implementasikan callback dalam transaksi dengan row lock, validasi signature/invoice/nominal, pemetaan status eksplisit termasuk `VOIDED`/`REFUNDED`, provider transaction ID yang tidak boleh ditimpa, dan ledger event fingerprint unik.
- Lindungi halaman receipt/status dengan token akses acak terpisah atau autentikasi/otorisasi yang sesuai; jangan bergantung pada nomor invoice sebagai satu-satunya kontrol akses.
- Tambahkan tes idempotency, callback berulang, respons ambigu, dan transisi status pada data terisolasi sebelum perubahan diterapkan.

## 6. Perubahan, kebersihan, dan status operasional

- Perubahan kode Tahap 2: `api/room-checkout.php` dan `includes/room-booking.php` untuk mengatasi race inventory serta retry idempotency.
- Kode restaurant payment tidak diubah.
- Database aktif `maxone_ota` tidak dimodifikasi oleh audit atau tes Tahap 2 ini. Verifikasi sesudah tes: lima hold pending/expired yang sama; nol booking `manual_review`; nol payment event baru; nol grant permission admin baru.
- Database uji `maxone_ota_stage2_concurrency_20261207` yang dibuat khusus untuk tes telah dihapus setelah hasilnya diverifikasi. 56 file log output sementara yang dibuat oleh tes tersebut juga telah dihapus.
- Tidak dijalankan migration, transaksi pembayaran/refund, maupun expiry worker pada data asli.

## 7. Prioritas langkah berikutnya

1. **P1:** Rekonsiliasi kelima invoice kamar melalui DOKU Sandbox saat akses provider tersedia; catat hasil dan baru setelah itu tentukan expiry atau manual review.
2. **P1:** Siapkan dan verifikasi backup terenkripsi dengan ACL yang dibatasi, lalu lakukan restore-check pada database terisolasi.
3. **P1:** Perbaiki restaurant checkout agar ambiguous menjadi `unknown`, tambah idempotency, dan cegah pembuatan transaksi/order kedua sebelum rekonsiliasi.
4. **P1:** Perkuat restaurant callback dengan row lock, event ledger idempotent, penyimpanan transaction ID/profile, serta pemetaan semua status provider yang didukung.
5. **P2:** Sediakan kredensial DOKU Sandbox yang valid serta endpoint HTTPS callback publik untuk uji end-to-end; jangan gunakan konfigurasi Production.
6. **P2:** Putuskan kontrol akses receipt restaurant yang tidak hanya bergantung pada invoice.
7. **P2:** Setelah backup aman dan uji end-to-end lulus, lanjutkan pengujian concurrency HTTP lengkap dan baru pertimbangkan penjadwalan worker.

Belum ada klaim bahwa sistem siap launching.
