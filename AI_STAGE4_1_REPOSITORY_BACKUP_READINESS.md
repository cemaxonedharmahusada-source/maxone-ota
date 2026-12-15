# MAXONE OTA — Tahap 4.1: Repository Hygiene & Backup Readiness

Tanggal pemeriksaan: 7 Desember 2026  
Status: file runtime sensitif dikeluarkan dari index tanpa menghapus salinan lokal; backup tetap **blocked** karena enkripsi dan ACL tujuan belum dapat dibuktikan.

## Ringkasan

- Aturan `.gitignore` diperluas untuk konfigurasi pembayaran lokal, SQLite, uploads, log, cache, backup, dan direktori runtime. File aturan akses `uploads/.htaccess`, `assets/uploads/.htaccess`, dan `assets/uploads/.gitkeep` tetap dapat dilacak.
- `config/payment.php`, `data/maxone.sqlite`, dan 18 payload upload dikeluarkan dari Git index dengan `git rm --cached`. File lokal tetap ada; SHA-256 masing-masing dari 20 path sama sebelum dan sesudah perubahan index.
- `config/payment.example.php` ditambahkan sebagai template tanpa credential. PHP lint lulus.
- Pemeriksaan pola pada reachable Git history menemukan credential-like literal DOKU Client ID di `config/payment.php`. Nilai tidak ditampilkan dan validitasnya sebagai credential aktif belum dapat dipastikan. Riwayat tidak diubah; mengeluarkan file dari index tidak menghapus salinan pada commit lama.
- Tidak ada lokasi backup yang memenuhi bukti enkripsi dan ACL. Tidak ada backup, manifest, atau restore test yang dibuat.
- Tidak ada migration, query tulis database, worker, ataupun request DOKU yang dijalankan. Tidak ada commit atau push.

## A. Perubahan repository

### `.gitignore`

Aturan baru melindungi:

- `/config/payment.php`
- SQLite dan sidecar SQLite (`/data`, `/database`)
- isi `/uploads` dan `/assets/uploads`, dengan pengecualian `.htaccess` dan `.gitkeep`
- direktori root `/backups`, `/logs`, `/cache`, `/tmp`, serta file `*.log`

Aturan yang sudah ada untuk `.env`, `.env.*`, `.env.example`, dan `config/.integration-key` dipertahankan. Aturan `database/.gitignore` juga tetap berlaku untuk `database/hotel_ota.sqlite` dan `database/INITIAL_ADMIN_PASSWORD.txt`.

### File yang dikeluarkan dari index

Penghapusan berikut hanya terjadi pada Git index; `git rm --cached` tidak menghapus file lokal:

- `config/payment.php` — konfigurasi lokal dengan field identifier DOKU.
- `data/maxone.sqlite` — database SQLite lokal.
- 18 payload dalam `uploads/`:
  - `055ba5c93ffcb4b2cc60395f3d2d91e2.png`
  - `27d28e4d61c3c2b468380efe599dfcbc.png`
  - `29fd1a62196d8051660993066be9fb0c.jpg`
  - `4e0070e2e69ce6efd6d29d5b67548fd7.pdf`
  - `5c00501a52eea44687ecaaa52c7af96b.jpeg`
  - `69b700e52356188fa30b873bf01c6d4a.jpg`
  - `6fc55250b366f71d01d57c39addafb74.jpg`
  - `75722d0d6f98d34a2de3f72bb35f0373.jpg`
  - `b1387e115b734c028b96867c0d9117c2.png`
  - `b1c6eea7c558bfab15c34320fe31ef55.jpeg`
  - `b838fe70ef1fac889d53837150ee25f7.jpg`
  - `b98ed44f1b12117fb5db34c6c533d64d.jpeg`
  - `bab52faf67d2c74d85c965fcffefe853.jpg`
  - `e8d0100af28779812a20c474e3564bcb.jpeg`
  - `eb4744448962762ac935d4ca08dae9d0.jpeg`
  - `edbbfb8e6be99404f9f2b09d5da79401.jpg`
  - `fbab626373c88814263c18d0e80988dd.jpg`
  - `fcb482cd6a71613fb961931f6ca07478.jpg`

`uploads/.htaccess` dan `data/.htaccess` tetap tracked sebagai konfigurasi perlindungan. Dari 19 path tracked yang sebelumnya berada di `uploads/`, 18 merupakan payload; `.htaccess` bukan payload dan tetap tracked.

**Verifikasi file lokal:** semua 20 target masih ada dan SHA-256-nya identik sebelum/sesudah perubahan index. `git check-ignore --no-index` mengonfirmasi aturan baru, termasuk untuk file SQLite/WAL, konfigurasi pembayaran, dan upload baru. File `.env.example` tetap tidak di-ignore.

Perubahan index saat ini staged sebagai penghapusan, sesuai mekanisme `git rm --cached`. Tidak ada commit/push. Working tree juga sudah memuat perubahan dan file untracked dari pekerjaan sebelumnya; perubahan tersebut tidak diubah dalam tahap ini.

### Template konfigurasi pembayaran

`config/payment.example.php` berisi struktur konfigurasi dengan nilai credential kosong dan mode contoh Sandbox. Salinan lokal `config/payment.php` tidak diubah dan tetap tersedia untuk aplikasi lokal. Pada clone baru, operator harus membuat `config/payment.php` dari template dan memasukkan konfigurasi melalui proses rahasia yang disetujui sebelum memakai checkout; template kosong bukan konfigurasi operasional.

## B. Audit riwayat Git

- Repository memiliki 8 commit reachable saat diperiksa. Pemindaian pola dilakukan pada 243 objek Git unik yang reachable; pemindaian ini berbasis pola dan bukan jaminan pendeteksian seluruh format secret.
- Tidak ditemukan pola private-key PEM, AWS access key, atau GitHub token.
- `config/payment.php` memiliki literal pada field `DOKU_CLIENT_ID` dan `DOKU_LIVE_CLIENT_ID` dalam riwayat. Nilainya tidak dicetak; belum diverifikasi apakah identifier tersebut aktif, sandbox, atau contoh.
- `tools/test-doku-room-payment-helpers.php` juga cocok dengan pola assignment credential, tetapi berada di test helper dan merupakan nilai fixture/sintetis menurut pemeriksaan sebelumnya.
- Tidak ditemukan assignment credential literal lain oleh pemindaian pola yang dijalankan.
- `data/maxone.sqlite` dan payload `uploads/` pernah masuk commit. Konten binary tidak dibuka atau diklasifikasikan, sehingga kemungkinan data pribadi/rahasia di dalamnya **belum dapat dikesampingkan**.
- `.env` lokal dan `config/.integration-key` tidak tracked saat pemeriksaan; isi credential tidak dibaca.

Pengeluaran file dari index hanya mencegah file lokal tersebut ikut sebagai file tracked pada perubahan berikutnya. Salinan dalam commit lama tetap ada bagi pengguna clone/akses riwayat. Tidak dilakukan rewrite history, reset, rebase, atau force-push. Jika identifier DOKU yang tersimpan di riwayat terbukti aktif, operator perlu menilai rotasi/revokasi melalui pemilik credential dan prosedur pembersihan riwayat yang terkoordinasi.

## C. Lokasi backup dan perlindungan

`manage-bde -status` tidak dapat membaca status BitLocker untuk C:, D:, maupun Z: karena akses ditolak.

| Lokasi | ACL yang terlihat | Enkripsi yang dapat dibuktikan | Keputusan |
|---|---|---|---|
| `C:\Users\itmax\AppData\Local` | Akun `itmax`, Administrators, SYSTEM | `cipher /c` menyatakan file baru di folder ini tidak terenkripsi; BitLocker tidak dapat diperiksa | Tidak dipakai |
| `D:\` | `Authenticated Users` memiliki Modify; Users memiliki Read/Execute | BitLocker tidak dapat diperiksa | Tidak aman untuk backup rahasia |
| `Z:\` | `Everyone` memiliki Full Control | BitLocker tidak dapat diperiksa | Tidak aman untuk backup rahasia |

Ruang kosong bukan blocker, tetapi tidak membuktikan perlindungan. SQLite yang diperiksa adalah `database/hotel_ota.sqlite` dan `data/maxone.sqlite`; saat pemeriksaan tidak ditemukan file `-wal`/`-shm`. Proses Apache dan MariaDB aktif, sehingga writer SQLite tidak dapat dipastikan berhenti.

**Keputusan:** belum ada lokasi aman yang memenuhi kedua syarat enkripsi terverifikasi dan ACL terbatas. Tidak ada source copy, MariaDB dump, SQLite snapshot, SHA-256 manifest, atau restore test yang dibuat/dijalankan.

## D. Prosedur backup dan restore yang disiapkan

Jalankan hanya setelah operator menyediakan volume terenkripsi dengan status enkripsi terbukti dan ACL tujuan dibatasi ke akun operator, Administrators, dan SYSTEM. Pastikan tujuan berada di luar project/webroot, belum berisi backup lain, dan nama direktori backup unik. Jangan menggunakan C:, D:, atau Z: berdasarkan bukti saat ini.

1. **Source project dan uploads**
   - Quiesce penulis file yang relevan dan salin seluruh project secara rekursif, termasuk hidden files, `.git`, konfigurasi lokal, uploads, dan file runtime yang diperlukan.
   - Gunakan salinan filesystem yang mempertahankan data/atribut/waktu tetapi mewarisi ACL aman tujuan; jangan menyalin ACL sumber yang lebih longgar.
   - Contoh pola copy setelah tujuan aman diverifikasi: `robocopy C:\xampp\htdocs\maxone-ota <tujuan-terenkripsi>\project /E /COPY:DAT /DCOPY:DAT /XJ`. Gunakan direktori tujuan baru dan periksa exit code Robocopy.

2. **MariaDB `maxone_ota`**
   - Pastikan target dump ada di volume aman dan gunakan autentikasi prompt interaktif `-p`; jangan menaruh password pada command, script, environment dump, atau log.
   - Jalankan `mysqldump` dengan `--single-transaction --routines --events --triggers --hex-blob --default-character-set=utf8mb4` untuk `maxone_ota`; simpan output sebagai file baru pada lokasi backup yang aman.
   - Periksa exit code, ukuran dump, dan hasil hash. Jangan mengarahkan restore ke database aktif.

3. **SQLite**
   - Hentikan atau quiesce seluruh writer dan pastikan tidak ada proses yang masih membuka database.
   - Buat snapshot konsisten dengan SQLite Online Backup API atau `VACUUM INTO` melalui PDO SQLite ke file baru pada volume aman. Jangan menyalin database aktif secara membabi buta tanpa memastikan konsistensi WAL/SHM.
   - Jalankan `PRAGMA integrity_check` pada snapshot, simpan hasilnya, dan hash kedua snapshot. SQLite CLI/PHP `SQLite3` class tidak tersedia pada pemeriksaan sebelumnya; PDO SQLite tersedia.

4. **SHA-256 dan verifikasi**
   - Buat manifest relatif-path/SHA-256 untuk setiap file dalam backup setelah seluruh copy/dump/snapshot selesai.
   - Jalankan perhitungan hash kedua kali dari artefak backup dan bandingkan seluruh pasangan path/hash. Simpan manifest di dalam area backup terenkripsi dan catat hash manifest secara terpisah.
   - Verifikasi juga file count, total ukuran, struktur direktori, exit code setiap proses, serta bahwa file penting/hidden ada.

5. **Restore-check terisolasi**
   - Restore dump hanya ke database baru yang kosong dan terisolasi, misalnya `maxone_ota_restore_<timestamp>`, dengan akses terbatas; jangan menimpa atau menghapus database apa pun.
   - Uji konsistensi schema, jumlah tabel/row penting, dan query baca pada target tersebut. Restore SQLite ke salinan terpisah dan jalankan `PRAGMA integrity_check`.
   - Pulihkan source ke direktori terpisah di luar webroot dan lakukan pemeriksaan file/hash. Jangan mengklaim restore berhasil sebelum langkah-langkah ini benar-benar selesai.

Prosedur di atas adalah rencana operasional, bukan bukti backup atau restore telah dijalankan.

## E. Database aktif sebelum/sesudah

Baseline read-only dari laporan Tahap 4: database aktif `maxone_ota` memiliki 2 restaurant order berstatus pending, 5 expired room holds, 0 admin permissions; kolom fulfillment belum ada dan default provider profile masih `sandbox`.

Pada Tahap 4.1 tidak ada koneksi/query database, migration, update order/booking, expiry worker, atau request DOKU. Database aktif tidak disentuh. Angka baseline tidak di-query ulang pada tahap ini, sehingga status pasca-audit secara independen **belum diverifikasi ulang**; tidak ada operasi dalam tahap ini yang dapat mengubahnya.

## F. Hasil pengujian dan risiko tersisa

Yang benar-benar dijalankan:

- `php -l config/payment.example.php` — lulus.
- `git check-ignore --no-index` untuk konfigurasi, database/sidecar, database lokal, dan upload — aturan sesuai.
- Pemeriksaan keberadaan dan SHA-256 20 file lokal sebelum/sesudah `git rm --cached` — semua sama.
- `git diff --check` untuk perubahan repository hygiene — lulus.
- Pemindaian pola riwayat Git — hasil dan batasannya dicantumkan di bagian D.

Tidak dijalankan: PHP/unit/integration suite, backup, dump, snapshot SQLite, pembuatan manifest, restore test, atau query ulang database aktif.

Risiko yang tersisa:

1. Tidak ada lokasi backup dengan enkripsi dan ACL yang keduanya terbukti; migration database aktif harus tetap ditunda.
2. Credential-like DOKU identifiers dan binary database/uploads tetap berada dalam sejarah commit lama. Tidak dapat disimpulkan dari scan pola apakah data/identifier tersebut aktif atau sensitif tanpa klasifikasi pemilik.
3. `config/payment.php` lokal tetap diperlukan untuk konfigurasi pembayaran, tetapi kini tidak ikut tracked. Clone baru memerlukan provisioning aman dari `config/payment.example.php`.
4. Status database sesudah audit tidak di-query ulang, walaupun tidak ada operasi database pada tahap ini.

## Rekomendasi

1. Sediakan media/volume terenkripsi yang dapat diverifikasi dan ACL terbatas, serta target MariaDB restore terisolasi yang aman.
2. Klasifikasikan payload uploads dan isi database lama melalui pemilik data tanpa membagikan konten; bila ada data pribadi/secret, lakukan rencana penanganan riwayat Git dan rotasi credential secara terkoordinasi.
3. Provision `config/payment.php` dari secret manager untuk clone baru; jangan memasukkan credential ke repo.
4. Setelah backup, manifest, dan restore-check berhasil, baru tinjau ulang kesiapan penerapan migration. Jangan menjalankan migration sebelum persetujuan operasional.
