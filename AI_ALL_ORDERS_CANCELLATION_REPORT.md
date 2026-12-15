# MAXONE OTA — Laporan Pembatalan Seluruh Order

## Ringkasan hasil

**SELESAI.** Dengan otorisasi pengguna untuk migration additive dan dukungan audit batch, seluruh 16 booking kamar dan 2 pesanan restoran ditandai dibatalkan dalam satu transaksi MariaDB. Payment status tidak diubah oleh batch. Tidak ada refund, transaksi DOKU, expiry worker, atau perubahan data produk, stok fisik, kamar, akun, maupun pelanggan.

Batch ID: `f6b65ddb-1f31-4f04-8a73-a4e4db277a2c`  
Waktu mulai UTC: `2026-12-07 08:33:19.472290`  
Waktu commit UTC: `2026-12-07 08:33:20.104325`  
Database: MariaDB `maxone_ota`, versi `10.4.32-MariaDB`.

## Pembatalan dan status pembayaran

| Jenis | Order ditandai dibatalkan | Paid | Unknown | Pending | Failed | Sudah berstatus cancelled sebelum batch |
|---|---:|---:|---:|---:|---:|---:|
| Booking kamar | 16 | 5 | 0 | 5 | 6 | 6 |
| Pesanan restoran | 2 | 0 | 1 | 1 | 0 | 0 |
| **Total** | **18** | **5** | **1** | **6** | **6** | **6** |

- Semua booking kamar memiliki `cancellation_status='cancelled'` dan `booking_status='cancelled'`. Enam booking `failed` memang sudah `booking_status='cancelled'`; sepuluh lainnya kini ditandai dalam status pembatalan batch.
- Semua order restoran memiliki `order_fulfillment_status='cancelled'`.
- Lima pembayaran kamar yang `paid` tetap `paid`. Tidak ada refund otomatis; kelimanya dicatat untuk pemeriksaan/refund manual.
- Payment `unknown` restoran tetap `unknown`; audit menandainya perlu rekonsiliasi manual.
- Payment status enam booking kamar `pending`/`failed` dan dua restoran `pending`/`unknown` tetap sama seperti sebelum batch.

## Order yang perlu tindak lanjut manual

### Pemeriksaan refund manual untuk pembayaran `paid`

Provider transaction ID dan payment event tidak tersedia pada lima booking paid berikut. Cocokkan status/metode pembayaran dan bukti provider sebelum mengeluarkan refund manual. Jangan mengubah payment status menjadi gagal.

| Invoice tersamar | Nominal | Waktu paid |
|---|---:|---|
| `ROOM2612...6400` | IDR 140.000 | 2026-12-03 14:43:09 |
| `ROOM2612...73C1` | IDR 10.000 | 2026-12-04 03:50:46 |
| `ROOM2612...ADC0` | IDR 9.000 | 2026-12-04 08:49:12 |
| `ROOM2612...4BE3` | IDR 220.000 | 2026-12-04 11:19:22 |
| `ROOM2612...1BA3` | IDR 2.140.000 | 2026-12-04 11:26:01 |

### Rekonsiliasi `unknown`

- `FOOD2612...6C7F`, IDR 35.000: pembayaran tetap `unknown`, fulfillment `cancelled`; tidak ada provider transaction ID, `paid_at`, atau payment event. Periksa invoice dan nominal di DOKU Sandbox. Jika sukses terkonfirmasi, rekam fakta paid; fulfillment tetap dibatalkan dan refund ditangani manual.

### Order `pending`

- `FOOD2612...0C7C`, IDR 129.000: payment tetap `pending`, fulfillment `cancelled`, expiry tidak diatur, tanpa provider transaction ID/event. Periksa DOKU Sandbox sebelum menyimpulkan tidak ada pembayaran atau melakukan tindakan pembayaran baru.
- Lima booking kamar berikut berstatus payment `pending`, hold telah expired sebelum batch, dan tidak memiliki provider transaction ID/payment event. Payment status sengaja dipertahankan; pembatalan tidak mengklaim bahwa provider menyatakan expired:
  - `ROOM2612...5F15`
  - `ROOM2612...44A7`
  - `ROOM2612...30DC`
  - `ROOM2612...56A3`
  - `ROOM2612...7E94`

## Hold dan inventory

- Booking kamar dengan payment `unknown`: **0** sebelum dan sesudah batch.
- Hold kamar unresolved yang masih aktif menurut kondisi kapasitas aplikasi: **0** sebelum dan sesudah batch.
- Lima booking kamar pending memiliki expiry yang telah lewat; tidak ada hold aktif yang dilepas batch.
- Inventory kamar/stok produk tidak diubah.
- Jika callback kamar valid datang setelah pembatalan, payment fact tetap dapat dicatat; order tidak dikonfirmasi kembali. Booking unknown yang dibatalkan tetap mempertahankan hold sampai provider memberi status final.

## Snapshot, ekspor, dan audit

Snapshot pre-cancellation dibuat setelah migration dan sebelum batch:

- File terenkripsi: `C:\Users\itmax\AppData\Local\MAXONE-OTA\cancellation-snapshots\maxone-ota-orders-pre-cancellation-20261207T153116.dpapi.txt`
- SHA-256: `0D34845BBB7084C557F1D79B0D9C36B0C2667B3809377CD78899C8C4EB30F9DB`
- Ukuran: 82.031 byte.
- Snapshot berhasil dibaca kembali dan didekripsi menggunakan Windows DPAPI akun saat ini; ACL file tidak memberikan akses kepada `Everyone`, `Authenticated Users`, atau `BUILTIN\Users`.
- Snapshot mencakup 16 booking kamar, 2 order restoran, item, payment events, audit lama, promo claim terkait, serta metadata migration/audit.
- Status BitLocker drive C: tidak dapat diverifikasi. Perlindungan snapshot yang diverifikasi adalah enkripsi file DPAPI dan ACL, bukan klaim enkripsi drive.

Audit database:

- `order_cancellation_batches`: 1 batch `completed`.
- `order_cancellation_events`: 18 event — 16 kamar dan 2 restoran.
- Manual action: 5 `manual_refund_required`, 1 `manual_reconciliation_required`, dan 12 `cancelled`.
- `room_payment_events` dan `restaurant_payment_events` tetap 0; tidak ada event provider buatan.
- `room_booking_admin_audit` lama tetap 0; audit pembatalan tersimpan terpisah pada ledger batch baru tanpa mengarang identitas admin.

## Migration dan implementasi

Migration additive [20261207_1520_add_order_cancellation_support.sql](./migrations/20261207_1520_add_order_cancellation_support.sql) diterapkan ke database aktif setelah preflight:

- Menambahkan `room_bookings.cancellation_status`.
- Menambahkan `restaurant_orders.order_fulfillment_status`.
- Membuat tabel batch dan event audit pembatalan.
- Tidak mengubah row order saat migration.

Migration diuji pada MariaDB fixture terisolasi; kolom dan tabel audit terverifikasi, lalu fixture test dihapus. Batch CLI `tools/cancel-all-orders.php` mengunci row, mencocokkan daftar ID dari snapshot, membatalkan di dalam satu transaksi, dan rollback bila ada mismatch/error. Dry-run berhasil dan rollback. Eksekusi kedua setelah berhasil mengembalikan `already_cancelled` dengan rollback tanpa menambah batch atau event.

Daftar ID yang terkunci cocok tepat dengan snapshot sebelum batch dimulai. Proses tidak menyertakan order ID yang tidak ada pada snapshot; transaksi mengunci seluruh row target sampai commit.

Perubahan kode terkait:

- `api/room-checkout.php`, `api/room-payment.php`, `api/room-booking-status.php`, `room-payment-status.php`, `room-test-payment.php`
- `api/restaurant-checkout.php`, `api/restaurant-payment.php`, `admin/restaurant-orders.php`
- `admin/room-manual-review.php`, `includes/room-booking.php`, `includes/room-payment-lifecycle.php`, `includes/restaurant-payment-lifecycle.php`
- `tools/expire-room-holds.php`, `tools/cancel-all-orders.php`, `database.sql`
- Tes lifecycle kamar/restoran diperbarui untuk memastikan callback valid setelah pembatalan mempertahankan status pembatalan dan pembayaran paid memerlukan tindak lanjut manual.

## Verifikasi akhir database

Pemeriksaan final menggunakan transaksi read-only:

| Verifikasi | Hasil |
|---|---:|
| Booking kamar sebelum / sesudah | 16 / 16 |
| Order restoran sebelum / sesudah | 2 / 2 |
| Booking kamar belum ditandai cancelled | 0 |
| Order restoran belum ditandai cancelled | 0 |
| Room payment events | 0 |
| Restaurant payment events | 0 |
| Hold kamar unresolved aktif | 0 |
| Batch audit selesai | 1 |
| Cancellation events | 18 |

### Pengujian yang dijalankan

- PHP lint pada 14 file PHP yang berubah: semua tanpa syntax error.
- `tools/test-room-payment-lifecycle.php`: lulus.
- `tools/test-room-promo-rules.php`: lulus.
- `tools/test-restaurant-payment-lifecycle.php`: lulus.
- Migration fixture MariaDB 10.4.32: lulus.
- Batch `--dry-run`: daftar ID cocok dengan snapshot; transaksi di-rollback.
- Batch eksekusi: commit sukses.
- Eksekusi kedua untuk idempotency: `already_cancelled`, rollback, tanpa perubahan tambahan.
- Verifikasi final SELECT: seluruh 18 order dibatalkan; payment status dan jumlah total tetap sesuai baseline.

Tidak ada order yang gagal dibatalkan. Tidak ada DOKU request, refund, expiry worker, atau perubahan database lain di luar migration additive dan batch pembatalan yang diotorisasi.
