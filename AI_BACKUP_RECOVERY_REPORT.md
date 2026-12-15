# MAXONE OTA — Backup & Recovery Report

Tanggal pemeriksaan: 7 Desember 2026  
Project: `C:\xampp\htdocs\maxone-ota`  
Status: **BLOCKED sebelum backup. Tidak ditemukan lokasi yang memenuhi syarat enkripsi dan perlindungan akses; sesuai instruksi, proses penyalinan dan dump dihentikan.**

## 1. Ringkasan

Pemeriksaan read-only menemukan project lokal XAMPP, PHP CLI, MariaDB/mysqldump dan kedua file SQLite. Project berukuran sekitar 28 MB (336 file). Database aktif `maxone_ota` tidak diubah.

Backup project dan database **tidak dibuat**. Drive yang memiliki ruang cukup tidak dapat diverifikasi terenkripsi; drive D: memiliki izin `Modify` untuk `Authenticated Users`, sementara Z: memberikan `Everyone` hak `FullControl`. Pemeriksaan BitLocker ditolak karena proses tidak memiliki hak administratif. Tidak ada dump, salinan SQLite, hash manifest, atau restore-check.

## 2. Kondisi Awal yang Diperiksa

| Pemeriksaan | Hasil |
|---|---|
| Project | `C:\xampp\htdocs\maxone-ota` ada. |
| Ruang project | 336 file; sekitar 0.028 GB, termasuk file hidden yang dapat dibaca oleh enumerasi file. |
| PHP | `C:\xampp\php\php.exe`, PHP CLI 8.0.30. Modul PDO MySQL dan PDO SQLite tersedia. |
| MariaDB tooling | `mysqld.exe` dan `mysqldump.exe` tersedia; binary melaporkan MariaDB 10.4.32. Proses `mysqld` terdeteksi berjalan; koneksi database tidak dibuat. |
| SQLite CLI | `sqlite3.exe` tidak ditemukan pada lokasi XAMPP/Windows yang diperiksa. PHP PDO SQLite tersedia. |
| Direktori schema lokal | `C:\xampp\mysql\data\maxone_ota` berisi 35 file, sekitar 1,920,443 byte. Ini ukuran direktori schema yang terlihat, bukan ukuran logis tervalidasi dari database; tidak dihitung shared tablespace atau komponen MariaDB di luar folder tersebut. |

### File sensitif/database yang ditemukan

| File | Hasil pemeriksaan | Konten dibaca? | Disalin? |
|---|---|---:|---:|
| `.env` | Ada, 187 byte | Tidak | Tidak |
| `config\.integration-key` | Ada, 44 byte | Tidak | Tidak |
| `database\INITIAL_ADMIN_PASSWORD.txt` | Ada, 152 byte | Tidak | Tidak |
| `database\hotel_ota.sqlite` | Ada, 270,336 byte | Tidak | Tidak |
| `data\maxone.sqlite` | Ada, 28,672 byte | Tidak | Tidak |

Tidak ditemukan file `-wal` atau `-shm` berdampingan dengan kedua file SQLite pada saat pemeriksaan. Penggunaan aktif/writer SQLite belum diverifikasi. Tidak ada bootstrap aplikasi atau `tools\selftest.php` yang dijalankan.

## 3. Lokasi Backup dan Alasan Berhenti

| Volume | Ruang kosong | Filesystem | Perlindungan/akses | Keputusan |
|---|---:|---|---|---|
| C: | 64.64 GB | NTFS | Status BitLocker tidak dapat diperiksa karena akses administratif ditolak. | Tidak dipilih; enkripsi tidak terkonfirmasi dan merupakan volume project. |
| D: | 318.27 GB | NTFS | ACL root memberikan `Authenticated Users` hak `Modify`; status BitLocker tidak dapat diperiksa karena akses administratif ditolak. | Tidak aman untuk backup rahasia berdasarkan bukti saat ini. |
| Z: | 21.87 GB | NTFS | ACL root memberikan `Everyone` hak `FullControl`; status BitLocker tidak dapat diperiksa karena akses administratif ditolak. | Tidak aman untuk backup rahasia berdasarkan bukti saat ini. |

Folder kandidat `D:\MAXONE-Recovery`, `D:\MAXONE-Backups`, dan `D:\maxone-backup` belum ada. Tidak ada folder backup baru yang dibuat. Tidak dapat dipastikan bahwa volume mana pun terenkripsi atau mempunyai akses terbatas yang sesuai. Karena itu tidak ada tujuan yang dapat disetujui untuk file konfigurasi, encryption key, data tamu, upload, atau dump database.

## 4. Status Backup dan Verifikasi

| Item | Status |
|---|---|
| Salinan lengkap project rekursif | **Tidak dilakukan** — mencakup source, dokumentasi, konfigurasi, hidden files, uploads, `.env`, key, password file dan kedua SQLite. |
| Dump MariaDB `maxone_ota` | **Tidak dilakukan** — `mysqldump` tersedia, tetapi tidak dijalankan; password tidak diminta atau dibaca. |
| Backup konsisten kedua SQLite | **Tidak dilakukan** — writer aktif tidak diverifikasi dan tujuan aman tidak tersedia. |
| Exit code backup | Tidak berlaku; proses backup tidak dijalankan. |
| Ukuran/kelengkapan artefak backup | Tidak berlaku; artefak backup tidak dibuat. |
| SHA-256 manifest | **Tidak dibuat** — tidak ada file backup yang dapat di-hash. |
| Restore-check | **Tidak dilakukan** — tidak ada backup dan tidak ada target restore terisolasi yang disiapkan. |
| Enkripsi dan ACL tujuan | **Belum dapat dikonfirmasi**; inilah blocker untuk melanjutkan. |

Keberadaan tool `mysqldump` dan ukuran direktori database bukan bukti backup berhasil. Tidak ada klaim bahwa backup atau pemulihan berhasil.

## 5. Dampak dan Persiapan yang Diperlukan

Backup harus ditunda sampai operator menyediakan volume/lokasi di luar webroot dan project yang:

1. Enkripsinya dapat diverifikasi (misalnya BitLocker aktif atau media backup terenkripsi yang disetujui).
2. ACL-nya membatasi akses hanya kepada operator/akun yang berwenang; bukan `Everyone` atau `Authenticated Users` dengan hak tulis.
3. Memiliki kapasitas cukup dan tidak menimpa backup valid yang sudah ada.
4. Memungkinkan penyimpanan salinan project rahasia dan dump database secara terpisah dari manifest SHA-256.

Setelah lokasi tersebut tersedia dan tindakan backup diizinkan, verifikasi exit code, kelengkapan file, ukuran, dan SHA-256. Restore-check hanya boleh dilakukan pada target terisolasi yang berbeda dari database aktif `maxone_ota`; jangan menjalankan restore, reset, `DROP`, `TRUNCATE`, `DELETE`, atau migration pada database aktif sebagai bagian dari backup.

## 6. Perubahan dan Tindakan yang Dilakukan

- **Dibuat:** `AI_BACKUP_RECOVERY_REPORT.md`.
- **Tidak dibuat:** backup project, dump MariaDB, salinan SQLite, hash manifest, atau database restore-check.
- **Tidak diubah:** source code, database aktif, konfigurasi, `.gitignore`, Task Scheduler, atau konfigurasi DOKU.
- Tidak ada Git init/commit/push, hosting, ataupun transaksi DOKU.
- Tidak ada credential, password, token, atau encryption key yang dibaca atau dicantumkan.

**Hasil akhir: berhenti sebelum backup karena lokasi aman/enkripsi tidak dapat diverifikasi. Database aktif tetap tidak berubah.**
