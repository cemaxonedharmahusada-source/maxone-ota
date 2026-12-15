# MAXONE OTA — Rencana Pemulihan dan Persiapan Sebelum Implementasi

Tanggal: 7 Desember 2026  
Status: **perencanaan saja; tidak ada backup/restore, Git init, perubahan source/database/konfigurasi, Task Scheduler, hosting, atau transaksi DOKU yang dijalankan.**

Dokumen ini menggunakan `AI_HOLD_30MIN_FINAL_REVIEW.md` dan `AI_IMPLEMENTATION_READINESS.md` serta pemeriksaan read-only tambahan. Pemeriksaan tambahan menemukan `data\maxone.sqlite` dan `database\INITIAL_ADMIN_PASSWORD.txt`; keduanya perlu dimasukkan dalam perencanaan meskipun tidak disebut pada inventaris readiness sebelumnya. Isi password file dan nilai credential tidak dibaca.

## 0. Status dan Keputusan Terbaru

| Status | Kondisi |
|---|---|
| **Dinyatakan/disetujui pengguna** | Project sekitar 80% selesai, website belum di-hosting dan masih lokal di XAMPP; MariaDB `maxone_ota` boleh dipakai untuk eksperimen, pengujian, dan implementasi lokal; database staging terpisah tidak wajib untuk memulai. DOKU tetap Sandbox. |
| **Dinyatakan pengguna, belum diuji ulang** | DOKU Sandbox sebelumnya berhasil sampai pembuatan invoice. Ini tidak membuktikan callback publik HTTPS, verifikasi signature, pembayaran sukses, webhook berulang, atau expiry sudah lulus E2E. |
| **Terverifikasi pada pemeriksaan read-only terdahulu** | PHP CLI 8.0.30, MariaDB 10.4.32, schema `maxone_ota` dan tabel InnoDB ditemukan; `.gitignore` ada tetapi belum melindungi semua database lokal/upload; task MAXONE tidak ditemukan; tidak ada bukti backup terverifikasi atau Git repository. |
| **Belum diverifikasi** | Status runtime terkini di luar pemeriksaan sebelumnya, audit hardcoded-secret seluruh project/`.env`, penggunaan kedua SQLite, apakah password awal admin masih aktif, ketersediaan HTTPS callback publik dan hasil callback DOKU end-to-end. |
| **Belum disetujui/dilakukan pada tahap ini** | Mengubah source, schema/data DB, menjalankan migration, mengubah konfigurasi, membuat task, membuat transaksi DOKU, atau menghosting website. Izin memakai `maxone_ota` sebagai lingkungan lokal tidak mengizinkan penghapusan/reset data. |

Keputusan terbaru pengguna menggantikan batasan pada readiness report terdahulu yang melarang tes terhadap database aktif: database lokal `maxone_ota` adalah target eksperimen yang disetujui; tidak ada kewajiban membuat staging lebih dahulu. Temuan readiness lain (backup, permission, callback, legacy dan Task Scheduler) tetap berlaku kecuali diverifikasi ulang. Karena DB berisi data operasional, backup penuh wajib dibuat sebelum perubahan berisiko. Restore-check ke schema/instance terpisah tetap direkomendasikan untuk membuktikan backup dapat dipulihkan, tetapi bukan prasyarat untuk memulai eksperimen non-destruktif pada `maxone_ota`.

## 1. Tahapan Pekerjaan

### Tahap 0 — Persetujuan dan lokasi pemulihan

1. Izin menggunakan `maxone_ota` sebagai lingkungan eksperimen lokal sudah diberikan. Sebelum mengubahnya, buat snapshot file/database dan tentukan media backup terenkripsi di luar `C:\xampp\htdocs\maxone-ota`.
2. Tentukan operator yang boleh membaca `.env`, file kunci, dump database, password awal admin, dan data tamu.
3. Tentukan maintenance window agar upload/SQLite tidak berubah saat snapshot file dibuat; hindari DDL selama dump MariaDB.
4. Jangan lanjutkan jika target backup berada di web root/project, disk tidak terenkripsi, atau tidak ada ruang cukup.

**Risiko:** backup berisi data tamu, file upload, dan konfigurasi payment terenkripsi.  
**Verifikasi:** lokasi tujuan di luar web root; ACL/akses dan enkripsi penyimpanan dikonfirmasi; kapasitas tersedia. Database yang ada tidak dihapus atau di-reset.

### Tahap 1 — Inventaris dan cakupan backup file

#### Semua file/folder yang masuk snapshot pemulihan penuh

Salin rekursif seluruh isi project, termasuk file hidden, mempertahankan struktur dan timestamp:

- Folder kode/admin/API dan aset: `admin\`, `api\`, `assets\` (termasuk `css\`, `images\`, `images\flags\`, `js\`, `uploads\`), `includes\`, `migrations\`, `tools\`.
- Folder aplikasi/konfigurasi/data: `config\`, `data\`, `database\`, `uploads\`.
- File root saat pemeriksaan: `.env`, `.env.example`, `.gitignore`, `.htaccess`, `AI_AUDIT.md`, `AI_HOLD_30MIN_FINAL_REVIEW.md`, `AI_HOLD_30MIN_PLAN.md`, `AI_IMPLEMENTATION_READINESS.md`, `config.php`, `database.sql`, `guest-login.php`, `guest-logout.php`, `guest-profile.php`, `guest-register.php`, `index.php`, `README.md`, `README.original.md`, `restaurant.php`, `room-booking-bill.php`, `room-payment-status.php`, `room-test-payment.php`, serta dokumen rencana ini setelah dibuat.
- File penting dalam `config\`: `.htaccess`, `.integration-key`, `channel_manager.php`, `index.html`, `payment.php`.
- File penting dalam `database\`: `.gitignore`, `.htaccess`, `hotel_ota.sqlite`, `INITIAL_ADMIN_PASSWORD.txt`, `index.html`, `schema.sql`.
- File dalam `data\`: `.htaccess` dan `maxone.sqlite`.
- `uploads\` berisi file upload runtime (20 file saat pemeriksaan, termasuk PDF); `assets\uploads\` berisi `.htaccess` dan `.gitkeep` saat pemeriksaan.
- Sertakan file tersembunyi, `.htaccess`, `.gitignore`, dokumentasi, dan file baru yang ditambahkan. Inventaris di atas bukan izin untuk menghapus atau memindahkan file.

Snapshot pemulihan lengkap boleh memuat file sensitif **hanya** di media terenkripsi dengan akses terbatas. Selain itu siapkan escrow rahasia terpisah sebagaimana Tahap 2. Simpan backup di luar project agar tidak dapat diakses melalui web server.

#### Data yang harus diperlakukan terpisah dari Git

- Dump MariaDB `maxone_ota` dibuat dan disimpan sebagai artefak database terpisah.
- `database\hotel_ota.sqlite` dan `data\maxone.sqlite` adalah dua file database berbeda. Backup keduanya sebelum status legacy diketahui; jangan menyatukan, menimpa, atau menghapus salah satunya.
- `uploads\` dan `assets\uploads\` termasuk dalam backup pemulihan; file dapat memuat data pribadi atau dokumen tamu. Jangan masukkan ke Git.
- Folder cache/temp/log tidak ditemukan saat pemeriksaan. Jika kelak muncul, nilai dulu apakah log diperlukan untuk audit/restore; jangan otomatis memasukkan log yang mungkin berisi data sensitif.

**Perintah salin file — template masa depan, belum dijalankan:**

```powershell
$source = 'C:\xampp\htdocs\maxone-ota'
$destination = 'E:\MAXONE-Recovery\project\snapshot-YYYYMMDD-HHMMSS'
robocopy $source $destination /E /COPY:DAT /DCOPY:DAT /R:2 /W:2 /XJ
if ($LASTEXITCODE -ge 8) { throw 'Copy gagal; tandai snapshot tidak valid dan investigasi log.' }
```

Ganti tujuan dengan lokasi backup yang disetujui dan terenkripsi. Perintah ini menyalin `.env`, file kunci, database SQLite, password file, serta upload; perlakukan hasilnya sebagai backup rahasia. Jalankan hanya setelah memastikan snapshot database SQLite konsisten (lihat Tahap 3). Salinan penuh tidak menggantikan escrow rahasia terpisah.

**Risiko:** penyalinan saat SQLite sedang ditulis dapat menghasilkan pasangan database/WAL yang tidak konsisten; `robocopy` exit code 0–7 tidak otomatis membuktikan isi dapat dipulihkan.  
**Verifikasi:** simpan log di luar project, pastikan exit code di bawah 8, jumlah/ukuran file masuk akal, lalu hitung SHA-256 manifest dan lakukan uji restore pada salinan terisolasi.

### Tahap 2 — Rahasia dan data sensitif

#### Item yang perlu diamankan di escrow rahasia

| Item | Lokasi/bukti | Penanganan |
|---|---|---|
| Environment secrets dan konfigurasi runtime | `.env` | Simpan terenkripsi dan akses terbatas; jangan salin isinya ke laporan, command, Git, atau log. `.env.example` adalah template terpisah dan hanya boleh masuk Git setelah diperiksa. |
| Kunci konfigurasi integrasi | `config\.integration-key` (ada) atau `MAXONE_CONFIG_KEY` jika mode environment dipakai | Amankan terpisah dari Git dan dengan kontrol akses lebih ketat. Kunci yang cocok wajib tersedia untuk membaca konfigurasi integrasi terenkripsi. Nilai kunci tidak boleh ditulis ke laporan. |
| Konfigurasi integrasi terenkripsi | `integration_settings.payment_config_encrypted` dan `channel_config_encrypted` dalam dump MariaDB | Dump database tetap rahasia. Simpan kunci dekripsi di escrow terpisah; dokumentasikan pasangan pemulihan tanpa mempublikasikan nilai. |
| Password awal admin | `database\INITIAL_ADMIN_PASSWORD.txt` (file ada; isi tidak dibaca) | Perlakukan sebagai credential aktif sampai owner memverifikasi rotasi/ketidakaktifannya. Amankan terpisah; jangan commit atau tampilkan isinya. |
| Konfigurasi aplikasi yang mungkin berisi credential | `config.php`, `config\payment.php`, `config\channel_manager.php` | Sebelum Git, lakukan pemeriksaan lokal tanpa menyalin nilai. Bila berisi credential literal, pindahkan ke environment/penyimpanan terenkripsi melalui perubahan yang disetujui; commit hanya kode/template yang telah disanitasi. |
| Data tamu dan dokumen upload | `database\hotel_ota.sqlite`, `data\maxone.sqlite`, `uploads\` | Bukan credential, tetapi dapat berisi data pribadi; backup terenkripsi, batasi akses dan masa retensi. |

Instruksi pada `admin\payment-settings.php` dan `admin\channel-settings.php` menyatakan konfigurasi disimpan terenkripsi dan bergantung pada `config\.integration-key` atau `MAXONE_CONFIG_KEY`. Backup SQL yang memuat konfigurasi terenkripsi tidak dapat dianggap cukup tanpa key yang tepat. File key tidak ditemukan pada lokasi backup yang diperiksa.

**Risiko:** kehilangan key membuat konfigurasi tersimpan tidak dapat didekripsi; menaruh dump atau password awal di Git berisiko mengekspos data/kredensial.  
**Verifikasi:** uji dekripsi hanya di lingkungan terisolasi dengan key yang benar; pastikan escrow dapat dipulihkan oleh operator berwenang tanpa mencetak nilai ke terminal/log.

### Tahap 3 — Backup MariaDB dan SQLite

#### MariaDB `maxone_ota`

Kondisi yang telah diverifikasi: binary `C:\xampp\mysql\bin\mysqldump.exe` tersedia, versi MariaDB 10.4.32; seluruh 17 tabel dasar pada schema `maxone_ota` yang diperiksa menggunakan InnoDB. `mysql_config_editor.exe` tidak ditemukan.

Untuk dump manual, gunakan `--password` tanpa nilai; client meminta password secara interaktif. Jangan gunakan `-pPASSWORD`, jangan menaruh password setelah `-p`, jangan memakai `$env:MYSQL_PWD`, dan jangan menaruh secret di argumen task/command. Untuk pekerjaan unattended, siapkan option file sementara di lokasi terenkripsi di luar repo, dengan ACL hanya untuk operator backup:

```ini
[client]
host=127.0.0.1
user=<akun-backup-terbatas>
password=<diisi melalui mekanisme rahasia; jangan tulis di command atau laporan>
```

File option tersebut berisi password dalam bentuk yang dapat dibaca client; lindungi dengan ACL/penyimpanan terenkripsi, jangan simpan dalam repo, dan hapus sesuai prosedur secure handling setelah pekerjaan selesai. Karena `mysql_config_editor` tidak tersedia, jangan mengasumsikan dukungan `--login-path`.

**Perintah dump — template masa depan, belum dijalankan:**

```powershell
$stamp = Get-Date -Format 'yyyyMMdd_HHmmss'
$dump = "E:\MAXONE-Recovery\database\maxone_ota_$stamp.sql"
& 'C:\xampp\mysql\bin\mysqldump.exe' `
  --host=127.0.0.1 --user='backup_operator' --password `
  --single-transaction --routines --events --triggers --hex-blob `
  --default-character-set=utf8mb4 `
  --result-file=$dump maxone_ota
if ($LASTEXITCODE -ne 0) { throw 'mysqldump gagal; jangan tandai backup sebagai valid.' }
```

Jika menggunakan option file untuk pekerjaan unattended, `--defaults-extra-file` harus menjadi opsi pertama setelah nama executable. `--result-file` menghindari redirection PowerShell yang dapat mengubah encoding file. `--single-transaction` memberi snapshot konsisten untuk InnoDB; larang perubahan DDL selama dump. Dump mencakup data operasional dan konfigurasi terenkripsi, sehingga tujuan harus terenkripsi dan di luar web root/repository.

#### SQLite

`includes\db.php` menggunakan `database\hotel_ota.sqlite`; file kedua `data\maxone.sqlite` juga ada tetapi tidak ditemukan referensi source langsung. Jangan menjalankan `tools\selftest.php` atau memanggil `hb_db()` sebagai metode pemeriksaan—bootstrap legacy dapat memasang schema/menjalankan seed. Sebelum menyalin SQLite, pastikan tidak ada writer aktif; gunakan SQLite Online Backup API/alat backup yang kompatibel dalam mode aman. Jika hanya melakukan file copy, hentikan writer dalam maintenance window dan tangani file `-wal`/`-shm` bersama sesuai prosedur SQLite. Uji pemulihan hanya pada salinan/target terisolasi yang disetujui.

**Verifikasi backup:**

1. Periksa exit code dump, keberadaan file, ukuran bukan nol, dan header/struktur tanpa menampilkan payload atau credential.
2. Buat SHA-256 manifest dengan `Get-FileHash -Algorithm SHA256 <file>`; simpan manifest terpisah dari backup dan catat waktu, operator, serta versi server.
3. Keberhasilan dump/ukuran/hash saja **bukan** bukti restore. Bukti pemulihan terkuat baru tersedia setelah restore ke target terisolasi yang disetujui dan smoke checks lolos; target tersebut opsional dan bukan prasyarat mulai eksperimen lokal.
4. Cocokkan daftar tabel, engine, schema, dan agregat jumlah row per tabel pada snapshot terhadap salinan restore-verification. Gunakan agregat; jangan menaruh data tamu pada laporan.
5. Verifikasi pemulihan `integration_settings` dengan key yang cocok pada target terisolasi tanpa menampilkan nilai, serta pastikan konfigurasi hanya DOKU Sandbox.

**Risiko:** option file berisi credential; dump dapat berisi PII; `--single-transaction` tidak menjamin snapshot konsisten untuk tabel non-InnoDB atau DDL yang berjalan bersamaan.  
**Rollback:** jika dump gagal/parsial, tandai file sebagai tidak valid dan karantina/hapus hanya artefak bernama tersebut setelah memastikan tidak ada proses yang memakainya. Jangan mengganti backup terakhir yang valid.

### Tahap 4 — Verifikasi restore (staging bukan prasyarat eksperimen)

Pengguna telah menyetujui `maxone_ota` sebagai database eksperimen lokal; staging database terpisah **tidak wajib** untuk memulai implementasi. Jangan pernah menghapus/reset database aktif. Untuk membuktikan kemampuan recovery, pilihan yang lebih aman adalah restore dump ke instance lokal terisolasi atau schema verifikasi baru, misalnya `maxone_ota_restore_verify`. Ini opsional dan bukan syarat sebelum eksperimen non-destruktif, tetapi pembuatan schema/instance tersebut tetap harus menunggu izin operasi yang relevan.

Urutan yang direncanakan:

1. Jika restore-check disetujui, gunakan target kosong yang namanya jelas berbeda dari `maxone_ota`. Sebelum import, periksa dump dan pastikan tidak ada perintah yang akan memilih/menimpa schema aktif.
2. Contoh target verifikasi baru (hanya rencana, **tidak dijalankan**):

   ```sql
   CREATE DATABASE maxone_ota_restore_verify CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

3. Restore dengan akun terbatas untuk target verifikasi saja. Karena redirection SQL memakai stdin, gunakan option file terproteksi di luar repo dengan ACL terbatas (atau buka client interaktif dengan prompt password lalu jalankan `source <dump>`). Jangan menyertakan password pada command. Contoh menggunakan redirection `cmd.exe` agar shell tidak mengubah encoding:

   ```powershell
   & $env:ComSpec /d /c '""C:\xampp\mysql\bin\mysql.exe" --defaults-extra-file="E:\MAXONE-Secrets\restore-verify-client.cnf" maxone_ota_restore_verify < "E:\MAXONE-Recovery\database\maxone_ota_YYYYMMDD_HHMMSS.sql"'
   ```

4. Jika dump mengandung perintah pemilihan schema/database yang berpotensi mengarah ke `maxone_ota`, **jangan jalankan restore** sampai target dipastikan aman. Jangan jalankan eksperimen destruktif seperti `DROP`, truncate massal, atau reset pada database aktif.
5. Untuk eksperimen langsung di `maxone_ota`, siapkan data uji yang dapat dikenali dan skenario cleanup yang eksplisit; jangan memakai data tamu nyata sebagai fixture dan jangan menghapus data yang tidak dibuat oleh tes.
6. Jika aplikasi dijalankan terhadap restore-check, batasi jaringan, email/notification dan upload publik; pastikan konfigurasi hanya Sandbox dan tidak dapat mengakses Production.
7. Cocokkan schema/engine dan agregat jumlah row snapshot dengan restore-check. Pengujian race, expiry dan approval hanya boleh diarahkan ke DB eksperimen setelah backup valid dan fixture aman disiapkan.

**Verifikasi berhasil:** koneksi menunjukkan target verifikasi yang benar; tabel/engine dan agregat data sesuai dump; tidak ada perintah restore atau test yang menyentuh schema selain target yang ditetapkan. Untuk test langsung pada `maxone_ota`, periksa target koneksi sebelum tiap suite dan buktikan fixture tidak menyentuh data non-test.

**Risiko:** salah pilih schema dapat menimpa database aktif; dump mengandung rahasia terenkripsi dan PII; aplikasi lokal dapat memicu email atau integrasi yang tidak diinginkan.  
**Rollback:** hentikan eksperimen dan koneksi aplikasi terlebih dahulu. Jangan restore dump ke `maxone_ota` atau menjalankan `DROP` untuk rollback; pemulihan database aktif memerlukan persetujuan eksplisit, verifikasi target, dan prosedur maintenance.

### Tahap 5 — Git baseline lokal

#### Kondisi `.gitignore` sekarang

- Root `.gitignore` saat ini mengabaikan `config/.integration-key`, `.env`, dan `.env.*`, serta mengecualikan kembali `.env.example`.
- Git CLI versi 2.56 tersedia, tetapi folder project dan parent yang diperiksa tidak memiliki metadata `.git`; branch/riwayat lama tidak tersedia di lokasi ini.
- `database\.gitignore` mengabaikan `*.sqlite`, `*.sqlite-wal`, `*.sqlite-shm`, dan `INITIAL_ADMIN_PASSWORD.txt` di folder `database\`.
- Risiko yang ditemukan:
  - `data\maxone.sqlite` tidak tercakup aturan SQLite di `database\.gitignore`; berpotensi ikut masuk Git.
  - `uploads\` (20 file, termasuk PDF) dan `assets\uploads\` tidak diabaikan pada root `.gitignore`.
  - Belum ada aturan untuk folder backup/dump, cache, tmp, log, atau file archive. Backup harus tetap berada di luar repo.
  - `config.php` tidak diabaikan dan perlu pemeriksaan secret sebelum Git. `config\payment.php`/`channel_manager.php` harus ditinjau sebelum di-commit karena memuat konfigurasi sensitif.
  - Jangan menambah aturan global `*.sql`: `database.sql`, `database\schema.sql`, dan migrations adalah file schema/source yang perlu dipertahankan. Dump disimpan di luar repo atau di direktori backup yang dikecualikan.
- Cache/tmp/log tidak ditemukan saat pemeriksaan; tambahkan aturan pencegahan agar artefak berikutnya tidak masuk baseline.
- Pemeriksaan read-only berbasis pola pada `config.php` dan file PHP dalam `config\` dilakukan tanpa mencetak string literal. Hit pada `config.php:22` adalah pemeriksaan CSRF; hit pada `config\channel_manager.php:96` menggunakan konstanta; hit pada `config\payment.php:130,149,154,164` mengambil konfigurasi/profile runtime, bukan menunjukkan secret literal pada baris tersebut. Ini bukan audit seluruh source/`.env` dan bukan bukti semua credential aman. Sebelum Git, lakukan review menyeluruh lokal tanpa mencetak value; catat hanya file/line dan status temuan yang telah disamarkan.

**Aman untuk Git setelah review:** source PHP yang tidak memiliki secret literal, dokumentasi yang sudah disunting, `database.sql`, `database\schema.sql`, migration files, `.htaccess`, `.gitignore`, dan `.env.example` yang hanya berisi placeholder.  
**Wajib dikecualikan:** `.env`, `config\.integration-key`, password awal admin, semua database lokal termasuk `data\maxone.sqlite` dan `database\hotel_ota.sqlite`, dump/backup, upload pengguna/dokumen tamu, cache/log/tmp, serta konfigurasi yang mengandung credential literal. `config.php` dan file konfigurasi PHP lain harus di-review satu per satu—jangan diasumsikan aman hanya karena bukan file `.env`.

#### Pola ignore yang perlu ditinjau sebelum `git init`

Ini usulan isi `.gitignore` masa depan, bukan perubahan yang dilakukan sekarang:

```gitignore
# Secrets
.env
.env.*
!.env.example
config/.integration-key
database/INITIAL_ADMIN_PASSWORD.txt

# Local database/state
/data/*.sqlite*
/database/*.sqlite*

# User uploads: keep server access-control files, never commit uploaded content
/uploads/**
!/uploads/.htaccess
/assets/uploads/**
!/assets/uploads/.htaccess
!/assets/uploads/.gitkeep

# Backup artifacts (prefer storing all backups outside the repository)
/backup/
/backups/
/db-backup/
/database-backup/
/database-backups/
*.sql.gz
*.dump
*.bak
*.log
*.tmp
/cache/
/tmp/
/logs/
```

Periksa aturan terhadap semua file aktual sebelum mengadopsi; `config.php` dan config PHP lain tidak boleh diabaikan permanen sebelum ditentukan cara menyimpan template tanpa secret. Simpan `.env.example`, `.htaccess`, source, schema, migrations dan dokumentasi yang sudah ditinjau.

#### Urutan baseline lokal setelah disetujui

1. Buat snapshot recovery terlebih dahulu; folder belum memiliki `.git`, jadi riwayat commit/branch lama tidak dapat dipulihkan dari lokasi ini.
2. Audit credential literal dan update `.gitignore` dengan persetujuan. Jangan `git add` seluruh project sebelum pemeriksaan ignore.
3. Perintah berikut hanya rencana, belum dijalankan:

   ```powershell
   Set-Location 'C:\xampp\htdocs\maxone-ota'
   git init -b main
   git status --short --ignored
   git check-ignore -v .env config/.integration-key database/INITIAL_ADMIN_PASSWORD.txt data/maxone.sqlite database/hotel_ota.sqlite uploads
   git add -n .
   ```

4. Tinjau seluruh output `git add -n .`; pastikan tidak ada DB, upload, password file, secret atau dump. Stage hanya source/docs yang telah disetujui; cek `git status --short` dan `git diff --cached --stat` sebelum commit baseline.
5. Commit baseline lokal hanya setelah review manusia. Jangan masukkan `.env`, `.integration-key`, `INITIAL_ADMIN_PASSWORD.txt`, SQLite files, upload, database dump, backup, atau credential literal.

**Verifikasi:** `git check-ignore -v` membuktikan aturan yang berlaku; `git add -n` hanya menampilkan source/docs yang diizinkan; staged diff tidak memiliki nilai secret, binary DB, atau upload.  
**Risiko:** `git init` tidak mengembalikan sejarah lama yang hilang; `.gitignore` yang kurang dapat menyimpan secret/data dalam sejarah sehingga penghapusan kemudian tidak cukup.  
**Rollback:** sebelum commit, hentikan staging dan perbaiki ignore. Setelah commit, gunakan commit koreksi/revert yang ditinjau; jangan memakai `git reset --hard`. Jangan menghapus `.git` tanpa backup dan persetujuan eksplisit.

### Tahap 6 — Inventory hold 30 menit dan permission admin

Belum ditemukan role/permission granular; `admin_only()` hanya memeriksa session login. Perubahan berikut adalah rancangan, belum diimplementasikan.

#### Alur hold dan payment yang konsisten

- Hitung kapasitas per tipe kamar untuk setiap malam dengan interval menginap `[check-in, check-out)`. Ketersediaan menghitung booking confirmed dan hold yang belum expired (`expires_at > UTC_TIMESTAMP()`); jangan menggunakan counter stok manual.
- Saat checkout, dalam transaksi DB dan lock yang sesuai untuk baris kapasitas/tipe kamar, hitung ulang kapasitas sebelum membuat hold. Jika tidak tersedia, jangan buat booking invoice atau transaksi DOKU. Simpan expiry authoritative menggunakan waktu UTC database dan masa hold 30 menit.
- Terapkan idempotency key untuk checkout agar retry dengan key yang sama mengembalikan booking/invoice yang sama, bukan membuat hold atau invoice baru.
- Buat transaksi DOKU hanya setelah hold berhasil. Deadline pembayaran DOKU juga 30 menit. Jika request DOKU timeout atau hasilnya ambigu, simpan sebagai `unknown`, rekonsiliasi status transaksi yang sudah ada, dan jangan membuat transaksi baru sebelum hasilnya jelas.
- Keberhasilan pembayaran sebelum expiry dapat mengubah booking menjadi confirmed/paid; inventory tidak dikurangi lagi karena hold sudah dihitung. Pembayaran yang benar-benar sukses setelah hold expired tetap dicatat `payment_status=paid`, `booking_status=manual_review`; tidak auto-confirm dan tidak auto-refund.
- Hold expired, payment FAILED/EXPIRED/VOIDED yang valid, atau cancellation melepaskan kapasitas secara logis tepat satu kali melalui perubahan state transaksional. Pembayaran yang sudah `paid` tidak boleh ditimpa menjadi failed. REFUNDED dicatat hanya sebagai fakta provider; aplikasi tidak meminta refund otomatis.
- Callback dan expiry worker menggunakan transaksi/row lock dan transisi status idempotent. Validasi signature, invoice, relasi transaksi, amount, status serta identitas transaksi/provider; callback duplikat/berbarengan tidak boleh mengonfirmasi atau melepas inventory dua kali. Transaction ID berbeda untuk invoice sama adalah anomali: jangan menimpa ID lama, arahkan ke manual review.
- Gunakan migration additive yang aman, backup sebelum perubahan, dan jangan ubah alur restoran/legacy SQLite tanpa penelusuran ketergantungannya. Pengujian room dan restaurant payment harus membuktikan isolasi.

#### Admin manual review

Sebelum membangun antrean:

- Tentukan admin/role spesifik yang boleh melihat, menyetujui, atau menolak manual review; jangan memberi hak baru kepada semua admin secara default.
- Terapkan deny-by-default pada halaman dan endpoint, validasi permission server-side per aksi, POST + CSRF, dan autentikasi yang sama dengan CMS.
- Approval hanya untuk payment `paid`/booking `manual_review`; lakukan transaksi DB, lock kapasitas/tipe kamar dan booking, hitung kapasitas ulang pada seluruh malam, lalu confirm hanya jika cukup.
- Tolak approval ketika stok tidak cukup tanpa mengubah status manual review; catat alasan dan hasil capacity check.
- Simpan audit trail append-only: admin ID, timestamp UTC DB, invoice/booking, aksi, status sebelum/sesudah, kapasitas hasil cek, alasan, dan anomali transaksi. Jangan menyimpan secret DOKU di audit/log.
- Pastikan booking confirmed yang masuk antrean anomali transaction ID tetap memegang inventory selama peninjauan; jangan membebaskan kamar secara implisit.
- Verifikasi dan rotasi password awal admin melalui prosedur reset resmi jika masih aktif. Jangan membaca/menyalin nilainya ke laporan, log, atau Git.

**Verifikasi:** uji admin tanpa permission mendapat 403/penolakan; uji permission valid; CSRF invalid ditolak; audit trail mencatat setiap keputusan; dua approval/checkout bersamaan tidak oversell.

### Tahap 7 — DOKU Sandbox dan HTTPS callback

Kondisi yang tercatat sebelumnya: mode/config Sandbox dan expiry 30 menit tersedia; `CALLBACK_URL` dan `DOKU_PUBLIC_BASE_URL` kosong. Pengguna melaporkan Sandbox berhasil sampai pembuatan invoice; hasil tersebut belum diuji ulang dan bukan bukti callback sukses. Tidak ada transaksi yang dibuat dalam tahap dokumentasi ini. Production tidak boleh diakses atau diubah.

Kebutuhan sebelum E2E:

1. Tentukan hostname publik yang dikelola project, DNS publik, sertifikat TLS valid, reverse proxy/firewall dan routing HTTPS ke `api\room-payment.php`.
2. Konfigurasikan URL notifikasi Sandbox melalui mekanisme konfigurasi yang disetujui; jangan mengisi atau mencatat secret dalam source, command, atau laporan. Pertahankan profile/credential Sandbox dan jangan mengubah konfigurasi Production.
3. Pastikan Sandbox dapat menjangkau endpoint dari internet; localhost atau tunnel sementara yang tidak stabil bukan bukti kesiapan Production.
4. Callback harus memverifikasi signature, invoice dan relasi booking, jumlah/nominal, status serta transaction ID sebelum transisi. Signature valid tidak menggantikan pemeriksaan invoice/amount.
5. Uji signature, invoice, amount, status, Request-Id/retry, callback duplikat/terlambat/REFUNDED, timeout/hasil `unknown`, dan response HTTP hanya dengan Sandbox. Jangan membuat transaksi baru ketika transaksi sebelumnya belum direkonsiliasi.
6. Pastikan log tidak menyimpan signature, credential, payload pribadi, atau secret. Catat hanya versi konfigurasi tanpa nilainya, timestamp, status response dan bukti yang telah disamarkan.

**Verifikasi:** TLS chain valid dari jaringan luar; route publik mencapai endpoint; callback Sandbox yang ditandatangani valid diterima; signature salah ditolak; replay/late callback idempotent; Sandbox configuration tetap terpisah dari Production.

**Risiko:** callback tidak dapat dikirim jika URL kosong/tidak publik; salah konfigurasi key/profile dapat menolak pembayaran sah atau mengesahkan profil yang keliru.

### Tahap 8 — Rancangan Windows Task Scheduler

Worker `tools\expire-room-booking-holds.php` masih berupa rencana dan belum ada. Setelah worker diimplementasikan/disetujui:

- Program: `C:\xampp\php\php.exe`
- Arguments: `C:\xampp\htdocs\maxone-ota\tools\expire-room-booking-holds.php`
- Start in: `C:\xampp\htdocs\maxone-ota`
- Trigger: harian berulang setiap **1 menit**, tanpa tanggal akhir.
- Settings: idempotent worker; cegah instance paralel Scheduler (mis. `IgnoreNew`) dan tetap aman jika callback berlangsung bersamaan; start missed task saat host kembali online bila kebijakan operator menyetujui.
- Security: akun service khusus dengan hak minimum untuk menjalankan PHP dan mengakses database; jangan memakai password di arguments atau file log. Simpan output/log terproteksi di luar web root/repo, dengan rotasi dan redaksi.
- Worker hanya merapikan/transisikan hold pending yang sudah expired dengan waktu UTC DB, transaksi dan locking; penghitungan availability tetap harus mengecualikan hold expired walaupun worker belum berjalan. Tidak ada stok counter yang ditambah/dikurangi.
- Jangan membuat/mengaktifkan task sebelum worker diimplementasikan dan diuji di lingkungan lokal yang telah di-backup, termasuk pengulangan, overlap callback dan kegagalan DB.

Periksa task yang akan dibuat dan riwayatnya dengan perintah read-only berikut setelah memperoleh persetujuan dan task benar-benar dikonfigurasi:

```powershell
Get-ScheduledTask -TaskName 'MAXONE-OTA-Expire-Room-Holds'
Get-ScheduledTaskInfo -TaskName 'MAXONE-OTA-Expire-Room-Holds'
schtasks.exe /Query /TN '\MAXONE-OTA-Expire-Room-Holds' /V /FO LIST
```

**Verifikasi:** task berjalan tiap menit, working directory/path benar, exit code/log terpantau, tidak ada overlap yang merusak, worker dapat diulang, dan tidak mengubah status booking paid.  
**Rollback:** disable task dahulu dan cek proses/log sebelum mengganti worker/config; jangan hapus task atau log audit tanpa persetujuan.

## 2. Urutan Implementasi yang Aman

1. Konfirmasi lokasi backup terenkripsi, akses operator, maintenance window; buat dan verifikasi backup penuh project serta dump MariaDB `maxone_ota` sebelum perubahan berisiko. Jangan reset/hapus database.
2. Audit credential hardcoded tanpa mengeluarkan nilainya; tinjau `.gitignore` dan daftar file; minta izin terpisah sebelum Git init/commit/push. Git baseline disarankan, tetapi bukan penghalang untuk eksperimen lokal jika belum disetujui.
3. Pertahankan `maxone_ota` sebagai DB eksperimen lokal yang disetujui. Gunakan perubahan additive dan fixture test yang terisolasi; restore-check opsional ke schema/instance verifikasi, bukan syarat membuat staging.
4. Implementasikan hold/idempotency/state transitions dengan waktu DB UTC, transaction/row locks dan availability berbasis confirmed bookings + holds aktif. Jangan gunakan stok counter manual.
5. Implementasikan DOKU Sandbox flow dan callback dengan invoice/amount/signature checks, handling `unknown` serta idempotency; jangan meminta transaksi baru sebelum transaksi ambigu direkonsiliasi. Pertahankan alur restoran dan SQLite legacy sampai dependensinya dipahami.
6. Tambahkan permission khusus, CSRF, audit trail, dan manual-review capacity check dalam transaksi. Uji admin unauthorized serta concurrency terhadap data uji yang aman.
7. Implementasikan expiry worker dan uji pengulangan/overlap di CLI secara manual. Baru setelah hasil dan review disetujui, rencanakan pembuatan Task Scheduler tiap menit.
8. Sediakan callback HTTPS publik dan lakukan E2E Sandbox termasuk callback valid/tidak valid, duplikat, terlambat, gagal dan timeout. Jangan mengakses Production atau menghosting website sebagai bagian otomatis dari eksperimen lokal.
9. Jalankan PHP lint dan tes relevan yang tersedia; catat hasil aktual, kegagalan dan bagian yang belum dapat diuji. Lakukan review akhir sebelum deployment (bila kelak diminta terpisah).

**Gate tiap tahap:** hentikan pekerjaan jika backup gagal, DB target tidak pasti, ada secret yang terpapar, callback/status ambigu belum direkonsiliasi, atau test berpotensi menghapus/mengubah data non-test.

## 3. Risiko Lintas Tahap

| Risiko | Dampak | Mitigasi |
|---|---|---|
| Backup tidak lengkap atau tidak dapat dipulihkan | Kehilangan data booking, payment config, upload atau key | Backup penuh + dump SQL + escrow secret; hash/validasi wajib sebelum perubahan berisiko; restore test direkomendasikan sebelum migration berisiko tinggi. |
| Restore/test salah sasaran | Database aktif tertimpa atau data operasional rusak | Jangan menjalankan reset/drop; cek host/schema sebelum command; restore-check hanya ke target terisolasi; backup sebelum perubahan berisiko. |
| Secret masuk Git | Kebocoran berlanjut di seluruh history | Audit `.gitignore`, `git check-ignore`, dry-run `git add -n`, review staged diff. |
| `config/.integration-key` tidak cocok dengan dump | Konfigurasi encrypted tidak bisa dipulihkan | Catat pasangan snapshot/key melalui secret custodian; verifikasi dekripsi pada restore-check terisolasi. |
| SQLite legacy terpakai tanpa diketahui | Perubahan/backup mengganggu jalur lama atau kehilangan state | Petakan pemanggil/deployment dan backup kedua file SQLite; jangan panggil bootstrap/selftest selama readiness. |
| Data pribadi terbuka di backup/Git | Pelanggaran privasi | Enkripsi/ACL, anonymisasi fixture, upload tidak publik, retensi terbatas; jangan commit upload/dump. |
| Callback HTTPS tidak siap | DOKU tidak dapat mengirim webhook E2E | Hostname/TLS/routing publik dan Sandbox delivery test sebelum Production preparation. |
| Scheduler berjalan dengan hak terlalu luas/berulang | Kebocoran atau status tak konsisten | Least privilege, setiap menit, single-instance policy, idempotency, protected logs dan CLI test sebelum task dibuat. |

## 4. Prosedur Rollback/Pemulihan

1. **Backup gagal:** jangan tandai valid atau menimpa backup terakhir yang valid; karantina artefak parsial bernama jelas dan ulangi setelah penyebab diperbaiki.
2. **Restore-check gagal:** isolasi koneksi/target verifikasi; jangan menyentuh `maxone_ota` aktif. Simpan log redacted untuk investigasi; jangan drop target apa pun sebelum owner memastikan identitas dan memberi persetujuan.
3. **Git baseline salah:** hentikan staging sebelum commit. Jika sudah ada commit, gunakan commit koreksi/revert setelah memeriksa secret di seluruh history; jangan `reset --hard`.
4. **Task worker bermasalah:** disable task, periksa proses dan logs, lalu pulihkan worker/config kompatibel. Jangan jalankan worker pada DB aktif saat status code/schema belum cocok.
5. **Konfigurasi callback salah:** nonaktifkan endpoint Sandbox/notification melalui prosedur operator dan pulihkan konfigurasi Sandbox sebelumnya dari backup yang aman. Jangan mengubah profil Production.
6. **Kunci enkripsi hilang/tidak cocok:** jangan membuat key baru lalu menimpa key lama; cari pasangan key-backup yang benar. Restore dump dan key yang cocok di lingkungan terisolasi.
7. Setelah perubahan implementasi di masa depan, rollback migration harus mengikuti rencana additive/forward-fix pada review final; jangan drop data manual review, idempotency, atau payment event sebagai rollback rutin.

## 5. Kebutuhan dan Persetujuan yang Masih Diperlukan

- Lokasi/media backup, operator, retensi, enkripsi, maintenance window, dan otorisasi membuat dump/copy.
- Penetapan akun database backup dan cara menyediakan secret option file di luar command history/repository.
- Keputusan apakah restore-check akan memakai instance/schema terisolasi (direkomendasikan untuk bukti restore); staging terpisah bukan prasyarat eksperimen lokal.
- Izin menginisialisasi Git lokal, nama branch baseline, aturan `.gitignore`, dan review file konfigurasi yang aman untuk commit.
- Keputusan pemilik apakah `data\maxone.sqlite` dan `database\hotel_ota.sqlite` masih digunakan; kebijakan penyimpanan `INITIAL_ADMIN_PASSWORD.txt`.
- Admin/role spesifik yang mendapat permission room-booking review dan apakah role tersebut memisahkan view/approve.
- Hostname/DNS/sertifikat HTTPS publik, konfigurasi Sandbox callback, firewall/reverse proxy, serta waktu untuk E2E Sandbox. Invoice creation yang dilaporkan tidak menggantikan kebutuhan verifikasi callback.
- Akun service, host, log/alert, dan pemilik Task Scheduler.
- Izin operasional untuk membuat backup/restore-check dan menjalankan tes yang mengubah data lokal; database eksperimen `maxone_ota` sudah disetujui sebagai target, tetapi bukan izin untuk reset atau menghapus data.
- Persetujuan terpisah sebelum source/database benar-benar diubah pada sesi implementasi; sebelum Git init/commit/push; sebelum mengubah konfigurasi; sebelum membuat Task Scheduler; dan sebelum melakukan transaksi Sandbox. Tidak ada Production transaction/configuration yang diizinkan.

## 6. Batas Pelaksanaan Saat Ini

**Tidak ada perintah contoh dalam dokumen ini yang dijalankan.** Tidak ada backup/restore, Git init, perubahan database, perubahan `.gitignore`, konfigurasi, migration, Task Scheduler, hosting, atau transaksi DOKU. Tidak ada source code yang diubah. Izin memakai `maxone_ota` sebagai lingkungan eksperimen lokal telah dicatat untuk tahap berikutnya, tetapi tidak ada perubahan database pada tahap dokumentasi ini.
