# MAXONE OTA — Stage 4.4 Reconciliation Report

## Ringkasan

- Status `unknown` pada satu order restoran paling kuat disebabkan oleh updater kedaluwarsa yang berjalan ketika halaman admin daftar order dibuka.
- Tidak ada payment event atau provider transaction ID untuk kedua order. Status DOKU berhasil tidak terbukti, tetapi juga tidak dapat dikesampingkan tanpa memeriksa DOKU Sandbox.
- Payload `integration_settings.payment_config_encrypted` berhasil didekripsi hanya di memori. Isinya menunjukkan konfigurasi Sandbox dan credential Sandbox lama nonkosong; field credential Live tidak ada/kosong. Tidak ada nilainya yang dicetak atau disimpan.
- Riwayat Git memuat field credential literal untuk Sandbox dan Live/Production-like. Validitasnya tidak diuji.
- Tidak ada kode aplikasi, database, migration, Git history, atau konfigurasi Live yang diubah pada tahap ini.

## A. Investigasi order restoran

### Data minimum yang diperiksa

Invoice dimasking; nama tamu, catatan, URL pembayaran, provider transaction ID, IP klien, dan nilai credential tidak diambil atau ditampilkan.

| Invoice tersamar | Status DB | Nominal | Profile | Hold/expiry | Payment URL | Provider transaction ID | Payment event |
|---|---:|---:|---|---|---|---|---:|
| `FOOD2612...0C7C` | `pending` | IDR 129.000 | `sandbox` | `payment_expires_at` tidak diatur | Ada | Tidak ada | 0 |
| `FOOD2612...6C7F` | `unknown` | IDR 35.000 | `sandbox` | Expired; waktu DB `2026-12-04 16:44:24` (dibandingkan dengan UTC) | Ada | Tidak ada | 0 |

Kedua order tidak memiliki `paid_at` atau `provider_reconciled_at`. Tidak ditemukan row idempotency yang terhubung ke kedua order. `restaurant_payment_events` kosong untuk keduanya dan seluruh tabel; tidak ada fakta callback provider yang tersimpan.

### Penyebab perubahan `pending` menjadi `unknown`

**Penyebab berkeyakinan tinggi: updater kedaluwarsa pada halaman daftar admin.**

1. [admin/restaurant-orders.php](/C:/xampp/htdocs/maxone-ota/admin/restaurant-orders.php:6) menjalankan `UPDATE` saat halaman dibuka. Kondisinya mengubah order `pending` menjadi `unknown` bila `payment_expires_at <= UTC_TIMESTAMP()`. Query tidak membuat payment event/audit record.
2. Baris order `FOOD2612...6C7F` memiliki expiry yang telah lewat dan `updated_at` `2026-12-07 14:48:34`.
3. Apache `access.log` mencatat `GET /maxone-ota/admin/restaurant-orders.php`, HTTP 200 pada `07/Dec/2026:14:48:34 +0700`—waktu yang sama persis dengan `updated_at`.
4. Tidak ada trigger database restoran; tidak ada tabel audit khusus restoran. Tabel audit yang ditemukan hanya `room_booking_admin_audit`. `restaurant_payment_events` tidak berisi event untuk order ini.

Karena endpoint admin melakukan perubahan pada GET, pembukaan daftar order dapat mengubah data tanpa aksi tombol dan tanpa audit event. Identitas peminta sengaja tidak diambil/dilaporkan. Jalur GET receipt/status di [api/restaurant-payment.php](/C:/xampp/htdocs/maxone-ota/api/restaurant-payment.php:61) juga dapat mengubah pending yang expired menjadi unknown, tetapi access log tidak menunjukkan request receipt dengan invoice order ini pada detik tersebut.

### Jalur kode lain yang dapat menghasilkan `unknown`

- [api/restaurant-checkout.php](/C:/xampp/htdocs/maxone-ota/api/restaurant-checkout.php:419) mengubah status ke `unknown` saat request DOKU sedang berlangsung. Respons transport/HTTP/JSON yang ambigu membiarkannya unresolved; exception juga mengubah pending ke unknown. Respons checkout valid yang menyediakan payment URL mengembalikannya ke `pending`.
- [includes/restaurant-payment-lifecycle.php](/C:/xampp/htdocs/maxone-ota/includes/restaurant-payment-lifecycle.php:195) dapat menetapkan `unknown` untuk mismatch transaction ID atau status provider yang belum final (`PENDING`, `TIMEOUT`, `REDIRECT`). Callback valid dicatat ke ledger event.
- [api/restaurant-payment.php](/C:/xampp/htdocs/maxone-ota/api/restaurant-payment.php:210) memeriksa signature, invoice, nominal, dan profile sebelum memproses callback. Callback valid menghasilkan payment event; callback yang ditolak tidak menghasilkan event.
- Profile legacy dapat ditampilkan sebagai `unknown` secara in-memory pada receipt GET, tanpa mengubah status row. Kedua row yang diperiksa menyimpan profile `sandbox`.
- Tidak ditemukan worker expiry/restoran atau worker rekonsiliasi DOKU restoran. Endpoint DOKU `/orders/v1/status/` yang ditemukan adalah untuk room, bukan restaurant. [api/submit.php](/C:/xampp/htdocs/maxone-ota/api/submit.php) adalah jalur insert legacy dan tidak mengubah status ke unknown.

Access log dan query aplikasi tidak membuktikan transaksi provider sukses/gagal. Payment URL ada, tetapi transaction ID, `paid_at`, dan callback event tidak ada. Dengan demikian, **pembayaran DOKU yang berhasil tidak tercatat di database tetapi tetap mungkin terjadi**, misalnya bila callback tidak terkirim/diterima. `error.log` tidak memiliki entri yang cocok dengan invoice; tidak ada file `php_error_log` aktif yang ditemukan.

### Rekomendasi rekonsiliasi per order

1. **`FOOD2612...6C7F` — `unknown`, IDR 35.000, Sandbox, expiry lewat.** Cari invoice lengkap di DOKU Sandbox Back Office dan cocokkan nominal, waktu checkout, status provider, serta transaction ID. Jika provider membuktikan `SUCCESS`, catat fakta pembayaran dan waktu/ID provider melalui prosedur manual yang disetujui; fulfillment tetap `manual_review`, jangan kirim pesanan otomatis dan jangan refund otomatis. Jika provider membuktikan tidak ada pembayaran atau status terminal, rekonsiliasi hanya setelah bukti provider tersimpan. Jika hasil provider tidak konklusif, pertahankan `unknown`.
2. **`FOOD2612...0C7C` — `pending`, IDR 129.000, Sandbox, expiry tidak diatur.** Jangan menganggap order ini belum dibayar hanya karena DB masih `pending`. Cocokkan invoice dan nominal yang sama di DOKU Sandbox. Bila sukses, rekam pembayaran dan tahan fulfillment untuk pemeriksaan; bila belum ada transaksi, jangan retry checkout sampai DOKU memastikan tidak ada transaksi yang sedang berjalan. Tetapkan expiry/status hanya setelah fakta provider dikonfirmasi.

Semua pemeriksaan ini read-only. Tidak ada status order yang diubah, tidak ada request ke DOKU, dan tidak ada refund.

## B. Payload pembayaran terenkripsi

- Lokasi: row `id=1` pada `integration_settings`, kolom `payment_config_encrypted`.
- Mekanisme: [includes/integration-settings.php](/C:/xampp/htdocs/maxone-ota/includes/integration-settings.php:17) menggunakan AES-256-GCM. Key dibaca dari `MAXONE_CONFIG_KEY` atau file lokal `config/.integration-key`; fungsi load/decrypt tidak menulis payload.
- Pemeriksaan lokal berhasil didekripsi di memori. Hanya nama field dan flag keberadaan yang dilaporkan:
  - `DOKU_MODE`: `sandbox`.
  - `DOKU_SANDBOX_CLIENT_ID`: nonkosong.
  - `DOKU_SANDBOX_SECRET_KEY`: nonkosong.
  - `DOKU_CLIENT_ID` legacy: nonkosong dan sama dengan Sandbox Client ID.
  - `DOKU_SECRET_KEY` legacy: kosong/tidak ada.
  - `DOKU_LIVE_CLIENT_ID` dan `DOKU_LIVE_SECRET_KEY`: kosong/tidak ada.
- Kesimpulan: payload aktif **memang menyimpan credential Sandbox legacy**, termasuk Secret Key. Tidak ditemukan credential Live pada field yang diperiksa. Nilai credential tidak dicetak, dimasukkan ke file, atau diubah; payload database tetap utuh.

## C. Riwayat Git DOKU

Pemeriksaan blob `config/payment.php` pada commit `35b25e38171d51072fbbcc3198e32f53266570a0` dan `a376c23dda5e9b0f5dc55be71235b314fc5fc75d` mendapati field nonkosong untuk:

- Client ID dan Secret Key berlabel `DOKU_SANDBOX_*` — Sandbox.
- Client ID dan Secret Key berlabel `DOKU_LIVE_*` — Live/Production-like.
- Field legacy `DOKU_CLIENT_ID` dan `DOKU_SECRET_KEY`.

Klasifikasi ini berdasarkan nama field dan struktur konfigurasi. Validitas atau status credential tidak diuji ke DOKU. Nilai rahasia tidak ditampilkan. Riwayat Git tidak diubah; tidak ada commit/push atau rotasi credential.

## D. Pengujian

- PHP lint: **65 file, 0 error**.
- Tes PHP terisolasi: **7 lulus**: payment config load order, room payment lifecycle, room promo rules (SQLite in-memory), room booking amenities, restaurant payment lifecycle, DOKU room payment helpers, dan D-EDGE sync gate.
- Konfigurasi Sandbox memakai fixture sintetis: **lulus**; profile Sandbox dikenali sebagai configured, Live tetap tidak configured. Tidak ada provider request.
- Switch admin `sandbox`/`production`: **tersedia** pada form.
- Kredensial melalui panel admin: **tidak dapat diposting/disimpan** melalui field form; source menolak POST credential legacy dan save array tidak memuat key credential.
- `tools/test-restaurant-payment-isolated.php` tidak dijalankan karena menulis ke database MariaDB fixture. Database aktif tidak digunakan oleh tes.
- Tidak ada migration, expiry worker, transaksi DOKU, refund, atau aktivasi Live.

Pemeriksaan switch/penyimpanan admin bersifat source-level; tidak dilakukan POST/HTTP login karena handler penyimpanan akan menulis konfigurasi aktif.

## File dan sumber yang diperiksa

- Kode: `admin/restaurant-orders.php`, `api/restaurant-checkout.php`, `api/restaurant-payment.php`, `api/submit.php`, `includes/restaurant-payment-lifecycle.php`, `includes/integration-settings.php`, `config/payment.php`, `admin/payment-settings.php`, `includes/env.php`.
- Skema/data metadata: `restaurant_orders`, `restaurant_payment_events`, `restaurant_checkout_idempotency`, `integration_settings`, `information_schema.triggers`, serta daftar tabel audit/log.
- Log lokal: `C:\xampp\apache\logs\access.log` dan `error.log`, diperiksa tanpa menampilkan IP, query string invoice, atau nilai secret.
- Git: blob file konfigurasi pada dua commit yang disebut di atas.
- Tes: tujuh skrip aman yang disebut pada bagian D; fixture MariaDB tidak dijalankan.

## Tindakan manual yang masih diperlukan

1. Pemilik akun memeriksa kedua invoice tersamar di DOKU Sandbox Back Office dan menyimpan bukti status, nominal, transaction ID, dan waktu provider. Jangan mengubah data sebelum hasil provider diketahui.
2. Rekonsiliasi `unknown` dan `pending` satu per satu dengan prosedur manual berotorisasi; pembayaran sukses harus dipisahkan dari fulfillment dan tidak memicu refund otomatis.
3. Setelah backup terenkripsi dengan ACL terverifikasi tersedia, tinjau penghapusan credential Sandbox legacy dari payload konfigurasi melalui proses yang disetujui. Nilai DOKU Live historis tetap perlu ditangani pemilik akun melalui prosedur DOKU yang berwenang.
4. Perbaiki desain berikutnya agar GET admin daftar order tidak menulis status tanpa audit event. Jika expiry otomatis tetap diperlukan, pindahkan ke worker eksplisit/idempotent dengan jejak audit dan prosedur rekonsiliasi provider.
