# Panduan Staging MAXONE OTA di Hostinger

Panduan ini untuk menyiapkan salinan uji (staging) melalui hPanel Hostinger. Nama menu bisa sedikit berbeda menurut paket atau versi hPanel. Staging harus memakai database dan kredensial pembayaran yang terpisah dari situs produksi.

**Paket tidak dapat langsung terhubung ke MySQL tanpa konfigurasi.** Hostinger membuat nama database, pengguna, host, dan kata sandi yang berbeda untuk setiap akun. ZIP tidak menyimpan kata sandi tersebut. Minimal, buat database dan pengguna di hPanel, impor file `database.hostinger.sql`, lalu isi `.env` dengan kredensial dari hPanel.

## Sebelum mulai

- Siapkan domain yang sudah diarahkan ke Hostinger. Disarankan memakai subdomain seperti `staging.domainanda.com`.
- Siapkan ZIP hosting MAXONE OTA dan akses ke hPanel.
- Jangan menyalin database produksi, data tamu, kata sandi, atau kredensial DOKU Live ke staging.
- Paket mengandalkan PHP dan `.htaccess`. Gunakan paket Web Hosting yang mendukung subdomain, MySQL, PHP, dan aturan `.htaccess`.

## 1. Buat alamat staging dan aktifkan HTTPS

1. Masuk ke hPanel Hostinger, buka **Websites**, lalu pilih **Manage/Kelola** pada domain yang akan dipakai.
2. Cari menu **Domains/Domain** atau **Subdomains/Subdomain**, lalu buat subdomain `staging`. Jika hPanel meminta website baru, tambahkan subdomain sebagai website.
3. Catat **document root** atau folder tujuan yang ditampilkan hPanel. Semua file aplikasi harus berada di folder ini.
4. Jika domain dikelola di luar Hostinger, ikuti nilai DNS yang ditampilkan Hostinger. Jangan menebak alamat IP; propagasi DNS bisa memerlukan waktu.
5. Di bagian **Security/Keamanan → SSL**, aktifkan SSL untuk subdomain. Tunggu sampai sertifikat aktif, kemudian pastikan alamat staging dapat dibuka dengan `https://`.

Jika paket tidak menyediakan subdomain, alternatifnya adalah folder seperti `domainanda.com/staging`. Letakkan aplikasi di folder tersebut dan gunakan URL lengkap beserta `/staging` pada semua pengaturan URL di bawah. Subdomain lebih mudah dipisahkan dan lebih disarankan.

## 2. Periksa versi PHP dan ekstensi

Di pengelolaan website hPanel, cari **PHP Configuration/Konfigurasi PHP**. Pilih PHP 8.0 atau lebih baru. Aplikasi diuji lokal dengan PHP 8.0.30; versi PHP di hosting belum diuji sebelum pemasangan.

Pastikan ekstensi berikut aktif jika tersedia:

- `pdo_mysql`
- `curl`
- `openssl`
- `gd`
- `mbstring`
- `fileinfo`

Jika nama menu berbeda, gunakan pencarian menu hPanel atau hubungi dukungan Hostinger. Jangan lanjut ke pengujian pembayaran sebelum situs dapat menjalankan PHP dan terhubung ke MySQL.

## 3. Buat database MySQL khusus staging

1. Di hPanel website, buka bagian **Databases/Database → MySQL Databases**.
2. Buat database baru, misalnya `maxone_staging`, serta pengguna database khusus staging dengan kata sandi kuat.
3. Berikan pengguna tersebut hak akses ke database staging yang baru dibuat.
4. Catat nama database, nama pengguna, kata sandi, dan **database host** yang ditampilkan hPanel. Host bisa berbeda antar paket; jangan mengasumsikan nilainya `localhost`.
5. Buka **phpMyAdmin** dari menu database dan pastikan database staging terlihat.

Jangan gunakan database produksi untuk staging, meskipun staging hanya akan dipakai sebentar.

## 4. Unggah dan ekstrak paket

1. Buka **Files/File → File Manager** dari hPanel.
2. Masuk ke document root yang dicatat pada langkah 1.
3. Unggah ZIP hosting, lalu gunakan menu file **Extract/Ekstrak** di hPanel.
4. Pastikan `index.php`, `.htaccess`, folder `admin`, `api`, `assets`, `config`, dan `vendor` berada langsung di document root—bukan di dalam folder ZIP bersarang.
5. Aktifkan tampilan file tersembunyi jika perlu agar file yang diawali titik seperti `.htaccess` dan `.env.example` terlihat.
6. Setelah ekstraksi berhasil, hapus ZIP dari document root. Jangan biarkan arsip distribusi bisa diunduh publik.

Pertahankan `.htaccess`; file ini membantu melindungi file konfigurasi dan data agar tidak dapat diakses melalui web.

## 5. Impor struktur database

Untuk database staging yang baru dan masih kosong:

1. Ekstrak ZIP juga di komputer Anda.
2. Di phpMyAdmin, pilih database staging yang baru dibuat, lalu buka tab **Import**.
3. Pilih file **`database.hostinger.sql`** dari hasil ekstraksi lokal, lalu jalankan impor. File ini tidak menjalankan `CREATE DATABASE` atau `USE maxone_ota`; impor akan memakai database yang sedang dipilih di phpMyAdmin.
4. Pastikan phpMyAdmin menyatakan impor selesai tanpa error.

Jangan impor ke database produksi atau database staging berisi data yang ingin dipertahankan. Jangan gunakan `database.sql` langsung untuk impor Hostinger: file itu ditujukan untuk setup lokal dan memilih database `maxone_ota`. Jika database staging sudah pernah diimpor sebagian, periksa tabelnya dahulu dan jangan mengimpor ulang secara acak.

## 6. Buat file `.env`

File `.env` menyimpan pengaturan khusus server dan tidak disertakan dalam ZIP. Buat salinan `.env.example` bernama `.env` di document root yang sama dengan `index.php`.

Cara yang mudah:

1. Buka `.env.example` dari ZIP yang diekstrak di komputer, lalu salin menjadi `.env`.
2. Edit dengan VS Code. Pastikan encoding file **UTF-8 tanpa BOM** agar nama variabel pertama terbaca dengan benar.
3. Isi nilai database dan URL staging. Contoh berikut hanya menunjukkan format; ganti setiap nilai contoh dengan nilai dari hPanel:

```dotenv
APP_ENV=production
DB_HOST=nilai-database-host-dari-hpanel
DB_NAME=nama-database-staging
DB_USER=pengguna-database-staging
DB_PASS=kata-sandi-database-staging
MAXONE_PUBLIC_URL=https://staging.domainanda.com
DOKU_MODE=sandbox
DOKU_PUBLIC_BASE_URL=https://staging.domainanda.com
CALLBACK_URL=
MAXONE_BOOKING_LINK_KEY=ganti-dengan-kunci-acak
MAXONE_CONFIG_KEY=ganti-dengan-kunci-base64-acak
```

Untuk staging berbentuk folder, tambahkan `/staging` pada nilai URL, misalnya `https://domainanda.com/staging`. Callback DOKU akan berada di `https://staging.domainanda.com/api/doku-payment-notification.php` (atau sertakan `/staging` jika menggunakan folder). Biarkan `CALLBACK_URL` kosong bila ingin aplikasi membentuk alamat callback dari URL publik.

Buat dua kunci acak berbeda di PowerShell lokal jika XAMPP ada di lokasi standar:

```powershell
C:\xampp\php\php.exe -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
C:\xampp\php\php.exe -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

Gunakan hasil perintah pertama untuk `MAXONE_BOOKING_LINK_KEY` dan hasil kedua untuk `MAXONE_CONFIG_KEY`. Simpan nilainya dengan aman dan jangan kirimkan ke orang lain. Jika PHP lokal tidak tersedia, buat kunci acak dengan password manager tepercaya.

Unggah `.env` ke document root. Jangan unggah ke folder publik lain atau menyalin nilai contoh begitu saja. `APP_ENV=production` diperlukan untuk konfigurasi server, walaupun alamat ini hanya staging. Pertahankan `DOKU_MODE=sandbox` selama pengujian; nilai environment ini memaksa integrasi tetap di Sandbox.

**Jangan masukkan DOKU Secret Key ke `.env`.** Setelah masuk ke admin, masukkan kredensial DOKU Sandbox melalui halaman pengaturan Payment Gateway agar aplikasi menyimpannya secara terenkripsi. Jangan menaruh kunci rahasia pada pesan, tangkapan layar, atau file yang dapat diunduh.

## 7. Buat akun admin

Akun admin awal dibuat melalui skrip CLI, bukan melalui URL browser.

1. Di hPanel, cari **SSH Access/Akses SSH**. Aktifkan akses jika tersedia, lalu sambungkan menggunakan detail koneksi yang diberikan Hostinger. Terminal di hPanel dapat digunakan jika paket Anda menyediakannya.
2. Jalankan `php -v` untuk memastikan PHP CLI tersedia.
3. Pindah ke folder `admin` di document root staging. Gunakan path yang terlihat di File Manager. Contoh di bawah ini hanya format:

```bash
cd /path/document-root-staging/admin
read -s -p "Password admin: " ADMIN_PASS; echo
php create_admin.php nama_admin "$ADMIN_PASS"
unset ADMIN_PASS
```

Ganti `nama_admin` dengan nama pengguna yang Anda pilih. Masukkan kata sandi unik saat diminta; jangan menaruh kata sandi sebenarnya di dalam perintah yang tersimpan di riwayat terminal.
4. Setelah skrip menyatakan akun berhasil dibuat, hapus `admin/create_admin.php` dari File Manager sebagai langkah pengamanan tambahan.
5. Buka `https://staging.domainanda.com/admin/login.php` dan masuk dengan akun yang baru dibuat.

Jika SSH atau Terminal tidak tersedia di paket Anda, jangan mencoba membuka `create_admin.php` melalui browser. Periksa apakah SSH dapat diaktifkan di hPanel atau tanyakan kepada dukungan Hostinger mengenai akses CLI untuk paket tersebut.

## 8. Konfigurasi aplikasi staging

Setelah berhasil masuk ke admin:

- Isi atau periksa kamar, tarif, ketersediaan, dan data layanan untuk pengujian. Gunakan data buatan, bukan data tamu produksi.
- Di **Payment Gateway**, masukkan kredensial merchant **DOKU Sandbox**, pastikan mode tetap Sandbox, dan gunakan URL callback staging yang ber-HTTPS.
- Atur email/SMTP untuk staging hanya ke alamat uji yang Anda kendalikan. Gunakan nilai server dan port yang disediakan penyedia email.
- Pastikan `MAXONE_CONFIG_KEY` tetap sama selama data pengaturan terenkripsi masih dipakai. Jika kunci hilang atau berubah, pengaturan terenkripsi yang tersimpan dapat tidak terbaca.

Jika Anda melindungi seluruh staging dengan Basic Auth atau fitur password directory, permintaan callback DOKU juga dapat terhalang. Untuk pengujian callback, endpoint `/api/doku-payment-notification.php` harus dapat dijangkau dari internet tanpa login. Cara paling sederhana adalah menjaga staging tidak dipromosikan atau ditautkan ke publik, memakai data uji, dan tidak memasang Basic Auth pada seluruh situs selama tes callback.

## 9. Tes sebelum menyatakan staging siap

Lakukan pemeriksaan berikut menggunakan URL staging:

1. Halaman utama dan beberapa halaman layanan terbuka melalui HTTPS.
2. Login admin berhasil; data dapat disimpan dan dibaca kembali.
3. URL `/.env`, `/.env.example`, `/config/payment.php`, dan `/config/.integration-key` tidak menampilkan isi file. Jika file konfigurasi dapat dibaca dari browser, hentikan pengujian dan minta bantuan sebelum memakai situs.
4. Alur pemesanan dapat dibuat dengan data uji.
5. Buat transaksi DOKU Sandbox dan ikuti alur pembayaran uji yang disediakan DOKU. Periksa status di aplikasi dan riwayat admin.
6. Pastikan callback benar-benar terkirim ke endpoint staging dan status transaksi berubah sesuai hasil Sandbox. Membuka URL callback secara manual bukan pengganti pengujian notifikasi dari DOKU.
7. Pastikan email uji diterima, jika SMTP digunakan.

Jangan gunakan DOKU Live atau kartu pembayaran pelanggan untuk pengujian staging. Hasil pengujian lokal tidak membuktikan bahwa callback dari internet, konfigurasi DNS, SSL, database, atau kredensial di Hostinger sudah benar—hal itu baru terverifikasi setelah tes langsung di staging.

## Jika terjadi masalah

- **Situs menampilkan error database:** versi terbaru `config.php` mencatat penyebab PDO di **PHP Error Logs** hPanel dengan awalan `MAXONE database connection failed`. Unggah `config.php` terbaru ke document root, muat ulang situs sekali, lalu periksa log di hPanel. Contohnya, `Access denied` mengarah ke pengguna/kata sandi/hak akses, `Unknown database` ke nama database, dan `could not find driver` ke ekstensi `pdo_mysql`. Pesan rinci hanya dicatat di log server, bukan ditampilkan kepada pengunjung. Jangan bagikan log lengkap atau kredensial secara publik.
- **Error 500:** periksa error log PHP di hPanel, versi PHP, ekstensi, serta posisi file hasil ekstraksi. Jangan menyalin log yang berisi kredensial ke ruang publik.
- **Situs dapat dibuka tetapi callback gagal:** pastikan URL callback memakai HTTPS, dapat dijangkau tanpa Basic Auth, dan sama dengan yang didaftarkan pada konfigurasi DOKU Sandbox.
- **Subdomain belum terbuka:** periksa DNS sesuai instruksi hPanel dan tunggu propagasi serta penerbitan SSL selesai.
- **Menu atau kemampuan tidak tersedia:** fitur Hostinger berbeda menurut paket. Periksa dokumentasi dalam hPanel atau hubungi dukungan Hostinger sebelum mengubah konfigurasi produksi.
