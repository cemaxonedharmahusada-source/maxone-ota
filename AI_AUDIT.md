# Laporan Audit AI — Hotel OTA

Tanggal pemeriksaan: 7 Desember 2026  
Lokasi: `C:\xampp\htdocs\maxone-ota`  
Ruang lingkup: checkout kamar dan restoran, integrasi DOKU, callback/status pembayaran, inventori kamar, invoice, autentikasi dan jalur admin yang diperiksa. Audit bersifat statis; tidak ada file kode aplikasi yang diubah.

## Ringkasan prioritas

- **P0:** tidak ditemukan.
- **P1:** 1 cacat alur booking yang terbukti dari kode; timing callback DOKU yang memicunya belum diuji end-to-end.
- **P2:** temuan kontrol checkout, konfigurasi, dan login di bawah. Risiko eksploitasi/operasionalnya bergantung pada kondisi yang belum diuji.

## Cacat yang terbukti dari kode atau pengujian

### P1 — Sukses DOKU dapat mengonfirmasi hold yang sudah kedaluwarsa

- **File/baris:** `includes/room-booking.php:569–572`; `api/room-payment.php:93–110`; `api/room-booking-status.php:147–158`.
- **Bukti:** ketersediaan hanya menghitung booking `pending` selama `payment_expires_at > UTC_TIMESTAMP()`. Namun kedua jalur sukses mengubah booking pending menjadi `paid`/`confirmed` tanpa memeriksa masa hold atau menghitung ulang kapasitas kamar.
- **Dampak:** jika kamar sudah diberikan ke booking lain setelah hold berakhir, callback/status sukses yang datang kemudian dapat membuat kedua booking terkonfirmasi untuk tanggal yang tumpang-tindih. Kode yang memungkinkan transisi ini terbukti; apakah DOKU mengirim sukses terlambat belum diverifikasi.
- **Rekomendasi:** pada konfirmasi sukses, kunci baris tipe kamar dan validasi ulang kapasitas serta status hold dalam transaksi yang sama. Bila pembayaran masuk setelah kamar tidak tersedia, jangan konfirmasi; gunakan alur refund atau tinjauan manual.

### P2 — Endpoint checkout tidak memiliki idempotensi server-side

- **File/baris:** `api/room-checkout.php:133–158`; `api/restaurant-checkout.php:140–155`.
- **Bukti:** setiap POST yang valid menghasilkan invoice acak dan memasukkan baris transaksi baru. Tidak ditemukan idempotency key atau deduplikasi payload. Tombol UI kamar dinonaktifkan sementara, tetapi itu tidak mencegah retry jaringan, pengiriman ulang POST, atau request dari tab/perangkat berbeda.
- **Dampak:** bila request checkout terkirim ulang, backend dapat membuat beberapa invoice dan transaksi pembayaran; pada kamar, transaksi tambahan juga dapat menahan inventori. Percobaan retry nyata tidak dilakukan.
- **Rekomendasi:** terima idempotency key, simpan dengan constraint unik, ikat dengan akun dan payload, lalu kembalikan transaksi yang sama untuk retry.

### P2 — Tes aturan promo gagal karena fixture tidak mencerminkan skema yang digunakan

- **File/baris:** `tools/test-room-promo-rules.php:57–75`; `includes/room-booking.php:336–338`.
- **Bukti:** fixture SQLite membuat tabel `promo_codes` tanpa kolom `applies_to`; fungsi yang diuji memilih dan memfilter kolom tersebut. Eksekusi tes berhenti dengan `no such column: applies_to` sebelum assertion.
- **Dampak:** tes aturan promo yang tersedia tidak memberikan validasi atas perilaku promo sampai fixture diselaraskan dengan skema.
- **Rekomendasi:** sesuaikan skema fixture dengan kolom yang dipakai kode/skema produksi, lalu jalankan ulang tes. Tidak ada perubahan pada fixture dalam audit ini.

## Potensi risiko yang belum diuji end-to-end

### P2 — Perubahan profil DOKU dapat membuat callback restoran tidak terverifikasi

- **File/baris:** `api/restaurant-checkout.php:140–150, 224–241`; `api/restaurant-payment.php:141–158`; `database.sql:126`.
- **Bukti kode:** checkout memakai kredensial DOKU aktif ketika membuat transaksi; callback juga memverifikasi menggunakan konfigurasi aktif. Baris `restaurant_orders` tidak menyimpan identitas profil/provider. Ini berbeda dari booking kamar yang menyimpan `payment_provider`.
- **Dampak potensial:** jika mode/profil/kredensial berubah selagi order pending, callback sah dapat gagal verifikasi dan status order tertinggal pending/kedaluwarsa.
- **Belum diuji:** rotasi kredensial saat order pending dan callback DOKU yang valid setelah rotasi.
- **Rekomendasi:** simpan identitas profil/provider per transaksi dan verifikasi callback memakai profil yang sama. Jangan simpan secret pada tabel transaksi.

### P2 — Konfigurasi database berupa literal di bootstrap

- **File/baris:** `config.php:17–18`.
- **Bukti kode:** parameter koneksi database ditetapkan di source bootstrap dan digunakan langsung untuk membuka PDO; nilainya tidak ditampilkan dalam laporan.
- **Dampak potensial:** bila pengaturan pengembangan dibawa ke deployment publik, hak akses atau perlindungan database bisa tidak sesuai. Kondisi deployment publik tidak tersedia untuk diperiksa.
- **Rekomendasi:** pindahkan konfigurasi ke environment/secret store di luar webroot dan gunakan akun database khusus aplikasi dengan hak minimum.

### P2 — Login admin tidak memiliki rate limit di kode aplikasi yang diperiksa

- **File/baris:** `admin/login.php:8–21`.
- **Bukti kode:** handler menerima percobaan POST, memverifikasi password, meregenerasi session ID saat berhasil, dan mengecek CSRF; tidak terlihat penghitung percobaan, backoff, atau lockout pada handler tersebut.
- **Dampak potensial:** tebakan password berulang dapat dilakukan jika tidak dibatasi oleh infrastruktur eksternal.
- **Belum diuji:** apakah web server, WAF, atau reverse proxy produksi menyediakan rate limit.
- **Rekomendasi:** terapkan pembatasan percobaan berbasis akun/IP dengan backoff, logging, dan pemantauan.

## Pemeriksaan alur DOKU, booking, invoice, dan keamanan

- **Mode lokal:** konfigurasi menunjukkan mode `sandbox`, tetapi kredensial aktif belum terkonfigurasi, URL publik HTTPS tidak tersedia, dan callback URL khusus belum diatur. Nilai rahasia tidak dicetak.
- **Pembuatan checkout:** kode membentuk invoice unik dan mengirim request checkout yang ditandatangani. Karena kredensial belum terkonfigurasi, request DOKU nyata tidak dapat dilakukan.
- **Signature:** callback kamar memilih profil berdasar `payment_provider` booking dan memverifikasi signature dengan `hash_equals`. Callback restoran juga memakai `hash_equals`, tetapi memakai kredensial aktif (risiko di atas).
- **Perubahan status otomatis:** callback kamar maupun status-check tamu memiliki transisi `SUCCESS` ke `paid` dan `confirmed`. Transisi berjalan otomatis, tetapi belum mengamankan skenario hold kedaluwarsa pada temuan P1.
- **Callback berulang:** callback kamar mengunci booking dengan `FOR UPDATE` dan membatasi transisi status. Callback restoran membatasi update sukses agar tidak mengubah ulang order yang sudah paid. Dari inspeksi kode, callback identik berulang tidak membuat invoice/booking baru dan transisi status utama bersifat idempotent.
- **Ketersediaan:** checkout kamar menjalankan transaksi dan meminta quote dengan `lockRoom=true`; fungsi quote mengunci baris tipe kamar menggunakan `FOR UPDATE` dan menghitung pending yang belum kedaluwarsa serta booking confirmed. Ini mengurangi risiko dua checkout baru mengambil stok kamar yang sama secara bersamaan. Tidak ada validasi kapasitas ulang pada konfirmasi sukses tertunda.
- **Invoice:** invoice kamar memiliki constraint unik. Bill kamar mengambil booking berdasarkan invoice dan akun tamu yang login, serta menggunakan snapshot booking untuk rincian. Tidak ditemukan ketidaksinkronan invoice lain pada jalur yang diperiksa.
- **SQL injection/XSS/hak admin:** pada jalur pembayaran/admin yang diperiksa, nilai SQL dinamis memakai prepared statement, tipe tabel admin dibatasi oleh allowlist, output HTML utama di-escape, dan halaman admin yang diperiksa menerapkan autentikasi/CSRF. Tidak ditemukan bukti SQL injection, XSS, atau bypass hak admin pada jalur itu. Ini bukan jaminan bahwa seluruh file project bebas masalah.
- Folder `database` memiliki `.htaccess` yang menolak akses browser langsung. File kredensial tidak dibaca atau disalin ke laporan.

## Hasil pengujian yang dijalankan

- PHP CLI: **8.0.30**.
- Syntax lint semua file PHP: **56 lulus, 0 gagal**.
- `tools/test-doku-room-payment-helpers.php`: **lulus**.
- `tools/test-payment-config-load-order.php`: **lulus**.
- `tools/test-room-booking-amenities.php`: **lulus**.
- `tools/test-dedge-sync-gate.php`: **lulus**.
- `tools/test-room-promo-rules.php`: **gagal** sebelum assertion karena fixture tidak memiliki kolom `applies_to`; penyebab dan dampak validasi dijelaskan di atas.
- `tools/selftest.php`: **tidak dijalankan** karena bootstrap dapat membuat atau men-seed database SQLite persisten; audit menghindari perubahan data di luar cakupan.
- Pengujian transaksi DOKU/Sandbox nyata, redirect provider, webhook eksternal, dan verifikasi signature dengan secret sebenarnya: **tidak dilakukan**, karena konfigurasi lokal belum memadai.

## Batas perubahan

`AI_AUDIT.md` adalah satu-satunya file yang dibuat/diperbarui. Tidak ada perubahan source code, database, konfigurasi, atau kredensial. Tidak ada commit Git.
