# MAXONE OTA — Implementation Readiness Check

Tanggal pemeriksaan: 7 Desember 2026  
Scope: pemeriksaan read-only sebelum implementasi inventory hold 30 menit.  
Status umum: **BLOCKED untuk implementasi penuh dan pengujian end-to-end**. Tidak ada source code, database, migration, konfigurasi, atau Task Scheduler yang diubah. Tidak ada transaksi DOKU yang dijalankan.

Nilai kredensial, secret, token, dan encryption key tidak dibaca ke laporan. Pemeriksaan konfigurasi DOKU hanya mencatat mode dan status configured/missing.

## 1. Ringkasan Status

| Pemeriksaan | Status | Ringkasan aktual |
|---|---|---|
| Git, branch, perubahan belum di-commit | **BLOCKED** | Folder project bukan Git repository; branch dan dirty state tidak dapat diperiksa. |
| Backup project dan database | **BLOCKED** | Tidak ditemukan backup project/database terverifikasi atau bukti restore test. |
| PHP, MySQL/MariaDB, timezone, transaksi/row lock | **NEEDS VERIFICATION** | PHP CLI 8.0.30 dan MariaDB 10.4.32 tersedia; tabel utama InnoDB. Waktu expiry saat ini dibuat oleh PHP UTC, sedangkan availability memakai UTC DB; uji concurrency belum dilakukan pada staging. |
| Auth, role/permission, CSRF admin | **BLOCKED** | Login/session dan CSRF ada, tetapi tidak ditemukan role/permission khusus untuk antrean manual review. |
| Legacy SQLite dan `includes/seed.php` | **NEEDS VERIFICATION** | File SQLite ada; call site aplikasi aktif belum terbukti. Bootstrap legacy dapat membuat schema dan menjalankan seed. |
| Staging database | **BLOCKED** | Hanya schema `maxone_ota` dengan tabel booking/order yang ditemukan; staging terpisah tidak ditemukan. |
| PHP CLI dan Windows Task Scheduler | **NEEDS VERIFICATION** | PHP CLI dan `schtasks.exe` tersedia; tidak ditemukan task MAXONE/OTA, dan hak instalasi/akun service belum diverifikasi. |
| DOKU Sandbox dan HTTPS callback | **BLOCKED untuk E2E** | Mode Sandbox, konfigurasi Sandbox dan expiry 30 menit terdeteksi; URL callback/public base kosong. |
| Kerahasiaan laporan | **READY** | Tidak ada nilai credential atau secret yang dicantumkan. |

## 2. Kondisi Aktual dan Bukti

### 2.1 Git dan perubahan source

**Status: BLOCKED**

- `git -C C:\xampp\htdocs\maxone-ota rev-parse --show-toplevel`, `branch --show-current`, dan `status --short --branch` gagal dengan `fatal: not a git repository`.
- Folder `.git` tidak ditemukan di root project maupun parent yang diperiksa.
- Akibatnya branch aktif, perubahan staged/unstaged, dan apakah source memiliki perubahan belum di-commit **tidak dapat dipastikan**. Jangan menganggap source bersih berdasarkan kegagalan Git.

### 2.2 Backup project/database

**Status: BLOCKED — backup belum diverifikasi**

- Tidak ditemukan folder backup project (`backup`, `backups`, `db-backup`, `database-backup`) atau arsip `.zip/.7z/.rar/.bak/.dump/.gz` di root project.
- `C:\xampp\backup` tidak ditemukan. `C:\xampp\mysql\backup` berisi file/folder bawaan MariaDB/XAMPP bertanggal lama, tanpa schema MAXONE; ini bukan bukti backup database project.
- `database.sql`, `database\schema.sql`, dan isi `migrations\` adalah schema/migration, bukan snapshot data database yang dapat dipulihkan sebagai backup penuh.
- File `database\hotel_ota.sqlite` berukuran 270,336 byte ditemukan; keberadaan database ini tidak berarti ada backup.
- File kunci enkripsi konfigurasi `config\.integration-key` ditemukan. Salinan backup kunci tidak ditemukan di lokasi backup yang diperiksa. Nilai kunci tidak dibaca atau disalin. Kehilangan kunci dapat membuat konfigurasi integrasi terenkripsi tidak dapat dibuka.
- Tidak ada bukti backup MySQL lengkap, checksum/retensi, atau uji pemulihan. Tidak dapat menyatakan backup tersedia.

**Risiko jika langsung implementasi:** kegagalan migration atau deployment dapat kehilangan data operasional dan konfigurasi payment yang terenkripsi; tanpa Git, baseline serta rollback source juga tidak dapat dipercaya.

### 2.3 Runtime, database, timezone, transaksi, dan row lock

**Status: NEEDS VERIFICATION untuk target implementasi; kemampuan lokal terdeteksi**

- PHP CLI tersedia di `C:\xampp\php\php.exe`, versi **8.0.30**. CLI melaporkan timezone default `Europe/Berlin`; ekstensi cURL, OpenSSL, PDO MySQL dan PDO SQLite aktif.
- Binary dan server database melaporkan **MariaDB 10.4.32**. Query read-only ke server lokal menemukan schema `maxone_ota`.
- Tabel `room_bookings`, `restaurant_orders`, dan `admins` pada schema tersebut menggunakan **InnoDB**. `information_schema.ENGINES` melaporkan InnoDB mendukung transaksi dan savepoint. Engine ini mendukung row-level locking.
- Query read-only melaporkan timezone global/session `SYSTEM`, dengan system timezone **Asia/Bangkok**. `UTC_TIMESTAMP()` pada availability menggunakan waktu UTC DB.
- Bukti kode: `api\room-checkout.php:137` membentuk expiry dengan `DateTimeImmutable` timezone UTC dari PHP; `includes\room-booking.php:417,571` membandingkan expiry memakai `UTC_TIMESTAMP()`; kode booking juga menggunakan `FOR UPDATE` (mis. `includes\room-booking.php:514`) dan payment callback mengunci booking (`api\room-payment.php:91–95`).
- Artinya kemampuan lokal untuk transaksi/row lock tersedia, tetapi implementasi saat ini belum menjadikan DB sebagai sumber waktu saat **menulis** expiry sebagaimana keputusan bisnis. PHP default timezone dan DB system timezone berbeda; checkout saat ini menghindari sebagian perbedaan dengan timezone UTC eksplisit, tetapi tetap perlu perubahan agar deadline sepenuhnya DB-authoritative.
- Belum dilakukan race/concurrency test, dan database lokal bukan staging terisolasi. Versi/engine/timezone production belum diverifikasi.

### 2.4 Autentikasi, role/permission, dan CSRF admin

**Status: BLOCKED untuk antrean manual review**

- `admin\login.php:10–17` menjalankan pemeriksaan CSRF, memverifikasi password dengan `password_verify()`, meregenerasi session ID saat login, lalu menyimpan `admin_id` di session.
- `config.php:21–23` menyediakan `csrf()`, `check_csrf()`, dan `admin_only()`. `admin_only()` hanya memeriksa keberadaan `$_SESSION['admin_id']`; `admin\config.php:6` memiliki guard `require_admin()` berbasis session yang sama.
- Form admin yang diperiksa menggunakan `check_csrf()` untuk POST.
- Kolom tabel `admins` pada database aktif hanya `id`, `username`, `password_hash`, `created_at`; tidak ditemukan kolom atau mekanisme role/permission khusus.
- Belum ada hak akses khusus untuk menyetujui booking manual review. Perlu verifikasi pola autentikasi/otorisasi admin sebelum menentukan implementasinya; jangan menganggap semua admin saat ini memiliki role terpisah.

**Risiko jika langsung implementasi:** antrean atau endpoint approval yang hanya memakai login admin umum tidak memenuhi aturan “admin berwenang saja”.

### 2.5 Legacy/SQLite dan `includes/seed.php`

**Status: NEEDS VERIFICATION**

- `database\hotel_ota.sqlite` ada. Isi database tidak diperiksa; PHP PDO SQLite yang tersedia tidak mengekspos flag pembukaan read-only pada probe yang dilakukan, sehingga file tidak dibuka untuk menghindari koneksi yang berpotensi writable.
- `includes\db.php:21` menetapkan file SQLite tersebut; `includes\db.php:33` mengatur timezone legacy `Asia/Jakarta`. `hb_db()` membuat koneksi dan memanggil bootstrap yang dapat memasang schema serta menjalankan seed pada pemakaian pertama.
- `includes\db.php:35` memuat `includes\seed.php`; `includes\seed.php:123` memiliki nilai seed `payment_expiry_minutes=60`.
- Search call-site menemukan pemanggilan `includes\db.php`/`hb_db()` dari `tools\selftest.php:14,27`; tidak ditemukan pemanggil dari endpoint room checkout utama yang diperiksa. Header `includes\db.php` juga menjelaskan bootstrap SQLite legacy. File SQLite yang sudah ada membuktikan data/file pernah dibuat, bukan bahwa subsystem tersebut masih dipakai.
- `tools\selftest.php` tidak dijalankan karena dapat memanggil bootstrap dan seed. Penggunaan runtime/deployment legacy masih perlu dikonfirmasi sebelum file atau nilai seed disentuh.

### 2.6 Staging database

**Status: BLOCKED**

- Query read-only menemukan schema `maxone_ota` dengan tabel `room_bookings` dan `restaurant_orders`.
- Tidak ditemukan nama schema yang memuat `stage`, dan tidak ada schema kedua dengan tabel booking/order tersebut pada server lokal yang diperiksa.
- Tidak ada bukti database staging terpisah. Jangan menggunakan database aktif `maxone_ota` untuk migration, race test, atau tes yang mengubah data.

### 2.7 PHP CLI dan Windows Task Scheduler

**Status: NEEDS VERIFICATION**

- PHP CLI ditemukan di `C:\xampp\php\php.exe`; ekstensi cURL dan OpenSSL tersedia, sehingga PHP CLI secara teknis dapat menjalankan worker dan komponen HTTP yang diperlukan.
- `C:\Windows\System32\schtasks.exe` tersedia.
- Query Task Scheduler tidak menemukan task yang namanya/path-nya menunjukkan MAXONE, OTA, atau room booking.
- Belum diverifikasi akun service, izin membuat task, PHP CLI path/working directory untuk task, lokasi log/alert, atau siapa pemilik operasionalnya. Tidak ada task yang dibuat atau diubah.

### 2.8 DOKU Sandbox dan HTTPS callback

**Status: BLOCKED untuk E2E; Sandbox konfigurasi siap secara lokal**

- Probe runtime yang hanya menampilkan status konfigurasi (tanpa nilai) mendeteksi mode **Sandbox**, masa berlaku **30 menit**, Sandbox client/secret terkonfigurasi, dan Production client/secret belum dikonfigurasi. Profil pembayaran tersimpan terenkripsi di `integration_settings`; kunci enkripsi lokal tersedia.
- Endpoint API terklasifikasi sebagai host resmi Sandbox. Nilai URL maupun credential tidak dimasukkan ke laporan.
- `CALLBACK_URL` dan `DOKU_PUBLIC_BASE_URL` pada konfigurasi efektif kosong. Tidak ada bukti endpoint publik HTTPS/tunnel yang bisa dihubungi DOKU.
- Tidak ada transaksi DOKU yang dibuat atau dikirim. Kredensial terkonfigurasi tidak membuktikan callback publik, signature end-to-end, lookup status, atau expiry provider telah berhasil diuji.
- Persiapan E2E memerlukan URL HTTPS publik yang ditetapkan, callback yang dapat dijangkau dari DOKU Sandbox, dan pengujian status/signature di Sandbox. Jangan menggunakan Production.

### 2.9 Credential dan secret dalam laporan

**Status: READY**

- Tidak ada isi `.env`, password database, DOKU client ID/secret, encryption key, token, atau payload sensitif yang dicatat.
- Pemeriksaan konfigurasi hanya mencatat mode, durasi, status configured/missing, dan status URL; nilai rahasia tidak dicetak ke laporan.

## 3. Risiko Jika Implementasi Dimulai Sekarang

1. Tidak ada Git baseline dan status source tidak dapat dipastikan; rollback source dan atribusi perubahan sulit.
2. Tidak ada backup/restore terverifikasi untuk MySQL, source, atau kunci konfigurasi terenkripsi.
3. Tidak ada staging database; migration dan race test berisiko mengenai data aktif.
4. Belum tersedia permission khusus admin; approval manual berisiko hanya terlindungi oleh login admin umum.
5. Tidak ada callback HTTPS publik terkonfigurasi; Sandbox end-to-end belum dapat membuktikan perilaku provider.
6. Sumber waktu expiry saat ini berbeda antara PHP UTC saat pembuatan dan UTC DB saat pemeriksaan; batas 30 menit harus dipusatkan di DB.
7. SQLite legacy file dan seed 60 menit ada, tetapi penggunaan runtime belum dipastikan; perubahan dapat mengenai jalur lama yang belum dipetakan.
8. Task Scheduler belum dipasang/diuji; hold dapat kembali tersedia secara logis tetapi status pending tidak dirapikan oleh worker.

## 4. Persiapan yang Masih Diperlukan

- [ ] Sediakan Git repository/baseline resmi dan dokumentasikan branch serta staged/unstaged status sebelum perubahan.
- [ ] Buat backup penuh project dan MySQL `maxone_ota`; simpan `.env` dan `config\.integration-key` dengan prosedur rahasia yang sesuai, verifikasi checksum dan lakukan restore test.
- [ ] Sediakan database staging terpisah yang kompatibel dengan MariaDB/MySQL target; pulihkan backup ke staging sebelum migration atau concurrency test.
- [ ] Tetapkan mekanisme/role permission admin khusus untuk antrean review dan uji CSRF serta penolakan akses.
- [ ] Konfirmasi apakah SQLite legacy masih digunakan oleh deployment/operator; jangan menjalankan selftest atau mengubah seed sebelum konfirmasi dan izin.
- [ ] Tentukan host, akun service, izin, executable PHP, working directory, log dan alert untuk Task Scheduler setiap satu menit.
- [ ] Sediakan HTTPS callback publik yang dapat dijangkau DOKU Sandbox; verifikasi konfigurasi callback tanpa transaksi Production.
- [ ] Rencanakan pembuatan expiry menggunakan waktu UTC database; uji keserentakan expiry/callback/checkout pada staging dengan row lock.

## 5. Kesimpulan

**Readiness keseluruhan: BLOCKED.** Komponen lokal PHP, MariaDB/InnoDB, dan konfigurasi DOKU Sandbox tersedia; namun Git/status source, backup yang dapat dipulihkan, staging, permission admin khusus, pemakaian SQLite legacy, serta operasi Task Scheduler belum siap/terverifikasi. E2E juga terblokir karena callback HTTPS publik belum dikonfigurasi.

Pemeriksaan ini hanya read-only. Tidak ada source code, database, migration, konfigurasi, Task Scheduler, atau transaksi DOKU yang diubah/dijalankan. Menunggu tinjauan laporan dan persetujuan eksplisit sebelum implementasi.
