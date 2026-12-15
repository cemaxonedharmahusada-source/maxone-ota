# MAXONE OTA — Tahap 4.2: Security, Backup & Restore Verification

Tanggal pemeriksaan: 7 Desember 2026  
Keputusan: **BLOCKED** — jangan terapkan migration aktif sampai credential exposure ditangani dan backup/restore aman terbukti.

## 1. Ringkasan

- Ditemukan field DOKU Client ID dan Secret Key nonempty literal di `config/payment.php`, termasuk field Sandbox dan Live/Production-like. Credential values tidak disalin, dicetak, atau dimasukkan ke laporan.
- File yang memuat konfigurasi itu ada di dua commit reachable Git dan masih tersedia sebagai file lokal. Status aktif credential tidak dapat dikonfirmasi tanpa akses dashboard DOKU; secret keys harus diperlakukan sebagai berpotensi terekspos.
- Tidak ada lokasi backup yang memenuhi bukti enkripsi dan ACL terbatas. Tidak ada backup, dump, snapshot SQLite, SHA-256 manifest, atau restore test yang dibuat.
- Pemeriksaan database MariaDB sebelum dan sesudah bersifat read-only; semua hitungan sama. Tidak ada migration, booking/order write, worker, atau request DOKU.
- Migration koreksi tetap pending. Urutan bergantung pada migration Tahap 3 yang telah dilaporkan pernah diterapkan; nama file justru tersortir terbalik. Jangan jalankan otomatis.

### Ringkasan risiko

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | 🟠 HIGH | `config/payment.php` | 61-88 | Literal DOKU Secret Key fields untuk Sandbox dan Live/Production-like tersimpan dalam Git history; nilai/validitas tidak ditampilkan. Client ID sendiri adalah identifier, bukan secret. | 9/10 |
| 2 | 🟡 MEDIUM | `data/maxone.sqlite`, `uploads/*` | N/A (binary) | Salinan database dan upload masih ada di commit lama; konten tidak diperiksa, sehingga data pribadi/rahasia tidak dapat dikesampingkan. | 7/10 |
| 3 | 🟡 MEDIUM | `Z:\` (SMB share) | N/A | ACL memberi `Everyone` Full Control dan enkripsi share tidak terverifikasi; lokasi tidak aman untuk backup. | 10/10 |

## 2. Temuan credential DOKU dalam riwayat Git

### Credential yang teridentifikasi

| File dan baris | Commit | Jenis yang terdeteksi | Lingkungan | Penilaian |
|---|---|---|---|---|
| `config/payment.php:61-88` | `35b25e38171d51072fbbcc3198e32f53266570a0` (HEAD/main) | DOKU Client ID dan Secret Key, termasuk field sandbox dan live | Sandbox dan Live/Production-like | Secret Key nonempty literal; anggap terekspos sampai DOKU mengonfirmasi statusnya |
| `config/payment.php:61-88` | `a376c23dda5e9b0f5dc55be71235b314fc5fc75d` (ref checkpoint lokal) | Blob konfigurasi identik dengan commit HEAD; memuat field yang sama | Sandbox dan Live/Production-like | Salinan tambahan pada ref lokal; tidak mengubah status exposure |

Client ID adalah identifier merchant dan bukan secret dengan sendirinya. Secret Key adalah credential rahasia. Nama `DOKU_SANDBOX_*` dan `DOKU_LIVE_*` menunjukkan pemisahan Sandbox dan Live, tetapi validitas/otorisasi aktual tidak diverifikasi dengan DOKU dan tidak ada request provider.

**Tindakan yang direkomendasikan:** melalui dashboard resmi DOKU, pemilik akun perlu memeriksa dan merotasi/revoke Sandbox serta Live Secret Key jika masih valid. Jangan mengubah credential secara otomatis. Setelah rotasi, simpan nilai baru hanya di secret store/konfigurasi lokal yang dilindungi. Pengeluaran `config/payment.php` dari index tidak menghapusnya dari commit lama; tidak ada rewrite history, force-push, atau penghapusan commit.

### Pemeriksaan lokasi aktif dan contoh

- `config/payment.php` masih ada secara lokal dan cocok dengan blob HEAD sebelum pengeluaran dari index. Pemeriksaan pola mendapati nilai literal nonempty pada field DOKU; file kini tidak tracked, tetapi tetap menjadi konfigurasi lokal yang dipakai aplikasi.
- `.env` lokal dan `.env.example` memiliki field DOKU kosong. `config/payment.example.php` hanya memiliki nilai credential kosong; tidak ditemukan nilai credential nyata di template tersebut.
- `admin/payment-settings.php` berisi nama field dan mekanisme pengelolaan konfigurasi, bukan nilai credential literal.
- `tools/test-doku-room-payment-helpers.php` berisi nilai fixture sintetis untuk pengujian signature; file tersebut juga ada di dua commit di atas dan tidak diperlakukan sebagai credential provider.
- Tidak ditemukan file log aplikasi. Yang ditemukan hanya log internal Git.
- Pemindaian pola umum pada source tidak menemukan private-key PEM, AWS access key, atau GitHub token. Pemeriksaan ini berbasis pola dan bukan bukti bahwa seluruh jenis secret telah terdeteksi.

## 3. Status keamanan Git

### Staged, unstaged, dan untracked

Status saat pemeriksaan:

- **Staged:** 20 penghapusan index yang disengaja dari Tahap 4.1: `config/payment.php`, `data/maxone.sqlite`, dan 18 payload `uploads/`. Tidak ada penambahan/perubahan source staged.
- **Unstaged:** 16 file modified: `.gitignore`, `AI_PRE_IMPLEMENTATION_PLAN.md`, `admin/layout-header.php`, `admin/restaurant-orders.php`, `api/restaurant-checkout.php`, `api/restaurant-payment.php`, `api/room-booking-status.php`, `api/room-checkout.php`, `api/room-payment.php`, `assets/app.js`, `assets/js/restaurant.js`, `database.sql`, `includes/room-booking.php`, `room-payment-status.php`, `room-test-payment.php`, dan `tools/test-room-promo-rules.php`.
- **Untracked:** 19 file dari tahapan sebelumnya: laporan AI, file admin/room review dan permission, template pembayaran, lifecycle helpers, migrations, expiry worker, dan test tools. Tidak ada file yang di-commit pada Tahap 4.2.

Perubahan unstaged/untracked tersebut sudah ada sebelum Tahap 4.2; audit ini tidak mengeditnya. `git diff --check` dan `git diff --cached --check` lulus; ada peringatan line ending LF/CRLF pada `database.sql`.

### Tracking, file lokal, dan ignore rules

| Path | Tracked di index | File lokal | Hasil |
|---|---:|---:|---|
| `data/maxone.sqlite` | Tidak | Ada | Di-ignore; tidak dihapus |
| `config/payment.php` | Tidak | Ada | Di-ignore; tidak dihapus |
| Payload `uploads/` | 0 payload tracked | 18 ada | Di-ignore; tidak dihapus |
| `uploads/.htaccess` | Ya | Ada | Tetap tracked sebagai aturan perlindungan |

`git check-ignore` mengonfirmasi aturan untuk `.env`, konfigurasi pembayaran, SQLite dan sidecar, uploads baru, `database/hotel_ota.sqlite`, `database/INITIAL_ADMIN_PASSWORD.txt`, log, cache, dan backup. `.env.example` tetap dapat dilacak. Tidak ada file lokal yang dihapus oleh audit index.

Status branch tetap pada HEAD `35b25e3`; tidak ada commit, push, reset, rebase, atau perubahan riwayat.

## 4. Enkripsi, ACL, kapasitas, dan lokasi backup

| Lokasi | Jenis/lokasi | ACL yang terlihat | Enkripsi terverifikasi | Keputusan |
|---|---|---|---|---|
| `C:\Users\itmax\AppData\Local` | Disk internal C:; sekitar 61.8 GiB kosong | Akun `itmax`, Administrators, SYSTEM | BitLocker gagal diperiksa; EFS menyatakan file baru tidak terenkripsi | Tidak aman |
| `D:\` | Disk internal SATA; sekitar 318.2 GiB kosong | `Authenticated Users` memiliki Modify; Users Read/Execute | BitLocker gagal diperiksa | Tidak aman |
| `Z:\` (`\\192.168.0.149\apgc`) | Share SMB jaringan; sekitar 21.9 GiB terlihat | `Everyone` memiliki Full Control | Enkripsi share/SMB tidak dapat dibuktikan | Tidak aman |
| Perangkat removable | Tidak terdeteksi | — | — | Tidak tersedia |

`manage-bde -status` gagal dengan akses ditolak untuk volume lokal yang diperiksa. Identitas proses adalah akun Windows `itmax`; token berjalan pada medium integrity dan grup Administrators berstatus deny-only. Tidak ada perubahan ACL/enkripsi yang dilakukan. Kapasitas bukan blocker utama, tetapi tidak menggantikan persyaratan perlindungan.

**Kesimpulan:** tidak ada target yang memenuhi seluruh syarat; pembuatan backup harus dihentikan. Tidak ada source copy, dump MariaDB, SQLite snapshot, salinan uploads/config, hash manifest, atau restore test yang dibuat.

## 5. Backup dan SHA-256

| Artefak | Status | SHA-256 |
|---|---|---|
| Source project lengkap, termasuk hidden files dan `.git` | Tidak dibuat | Tidak ada |
| Dump MariaDB `maxone_ota` | Tidak dibuat; `mysqldump` tidak dijalankan | Tidak ada |
| SQLite `database/hotel_ota.sqlite` dan `data/maxone.sqlite` | Tidak dibuat | Tidak ada |
| Folder uploads | Tidak dibuat | Tidak ada |
| File konfigurasi pemulihan | Tidak dibuat | Tidak ada |
| Manifest SHA-256 / verifikasi ulang | Tidak dibuat | Tidak ada |

Backup tidak boleh dibuat ke C:, D:, atau Z: berdasarkan bukti saat ini. Tidak ada klaim backup lengkap/valid.

## 6. Restore test

Restore tidak dijalankan karena tidak ada backup dan target uji yang perlindungannya terverifikasi. Tidak ada database uji baru, restore MariaDB/SQLite, atau pemeriksaan integrity yang dibuat. Tidak ada restore success yang diklaim.

## 7. Baseline database aktif sebelum dan sesudah

Versi yang dibaca read-only: **10.4.32-MariaDB**. Pengukuran awal dan akhir memakai hitungan agregat saja; ID booking, data pribadi, dan nilai credential tidak diambil.

| Ukuran | Sebelum | Sesudah | Catatan |
|---|---:|---:|---|
| Room bookings | 16 | 16 | 6 cancelled/failed, 5 confirmed/paid, 5 pending/pending |
| Room booking dengan payment status | 16 | 16 | Tidak ada tabel pembayaran room terpisah; status berada di `room_bookings` |
| Expired pending room holds | 5 | 5 | Kelimanya masih `booking_status=pending`, `payment_status=pending`, expiry lampau |
| Restaurant orders | 2 | 2 | Kedua order masih `pending` |
| Room payment events | 0 | 0 | — |
| Restaurant payment events | 0 | 0 | — |
| Admin permissions | 0 | 0 | — |

Tambahan read-only: default aktif `restaurant_orders.provider_profile` tetap `sandbox`; kolom `order_fulfillment_status` belum ada. Hasil sesuai baseline Tahap 4/3.1 untuk dua restaurant orders, lima room holds, event, dan permission. Tidak ditemukan perbedaan. Semua query hanya `SELECT`/metadata; tidak ada update, migration, expiry worker, atau transaksi DOKU.

## 8. Audit migration dan dependensi

MariaDB aktif adalah 10.4.32. Fixture repeatability dari tahapan sebelumnya telah menguji migration terkait; tidak ada migration dijalankan ulang pada Tahap 4.2.

1. `20261208_harden_restaurant_payments.sql` menyiapkan kolom/profile, idempotency tables, dan payment event ledger. Migration ini dilaporkan sudah pernah diterapkan ke database aktif.
2. `20261207_1347_restaurant_payment_state_review.sql` bergantung pada schema Tahap 3; file menyatakan harus diterapkan setelah migration `20261208`. Ia menambahkan `order_fulfillment_status` nullable dan mengubah default profile baru menjadi `legacy_unknown`, tanpa meng-update nilai row lama.
3. Walau urutan dependensi adalah **20261208 dahulu, lalu 20261207_1347**, nama tanggal mengurutkan sebaliknya. Tidak ditemukan migration runner; eksekusi harus dijadwalkan dan diverifikasi manual, bukan diurutkan otomatis.
4. Kedua file memakai `USE maxone_ota`; target harus diverifikasi sebelum eksekusi. Migration pertama pada disk saat ini mengharapkan default `legacy_unknown`, sementara database aktif masih menunjukkan default `sandbox`. Ini menandakan file migration dan schema yang telah diterapkan tidak boleh diasumsikan identik.
5. Tidak ada rollback aman yang menghapus kolom fulfillment setelah data ditulis; gunakan forward-fix dan pertahankan fakta pembayaran/status.

Migration koreksi belum diterapkan. Karena backup dan restore belum tersedia serta credential Live terpapar di riwayat, keputusan saat ini **BLOCKED**, bukan READY FOR MIGRATION REVIEW.

## 9. Verifikasi aktual dan batasan

Dilakukan:

- Pembacaan empat laporan yang diminta.
- Pemeriksaan `git status`, staged/unstaged diff summaries, ignore rules, file lokal, refs, dan history commit tanpa mencetak credential.
- Pemindaian pola DOKU dan credential umum; hasil tidak menampilkan nilai.
- Pembacaan versi/schema dan hitungan database MariaDB sebelum/sesudah secara read-only.
- Pemeriksaan BitLocker, EFS, ACL, kapasitas, disk fisik, SMB mapping, serta user/group.
- Pembacaan dua file migration; tidak dijalankan.

Tidak dilakukan:

- Rotasi/revokasi DOKU, perubahan credential, rewrite history, atau penghapusan commit.
- Backup, SHA-256 manifest, restore test, atau perubahan ACL/enkripsi.
- Migration aktif, perubahan booking/order/payment, expiry worker, atau transaksi DOKU.
- Test aplikasi baru pada Tahap 4.2.

## 10. Risiko tersisa dan langkah paling aman

1. Perlakukan Sandbox dan terutama Live/Production-like Secret Key yang ditemukan di `config/payment.php` sebagai berpotensi terekspos. Pemilik akun perlu memverifikasi dan merotasi/revoke lewat dashboard resmi DOKU.
2. Binary `data/maxone.sqlite` dan uploads masih berada dalam commit lama meski sudah tidak tracked pada index saat ini. Isi binary tidak diperiksa; kemungkinan data pribadi tidak dapat dikesampingkan. Pembersihan riwayat memerlukan rencana terpisah dan persetujuan, serta bukan bagian tahap ini.
3. Sediakan media/volume terenkripsi yang statusnya dapat dibuktikan dan ACL yang hanya mengizinkan akun berwenang, Administrators, dan SYSTEM; siapkan target restore MariaDB terisolasi yang juga terlindungi.
4. Setelah target aman tersedia, ulangi backup lengkap, manifest/hash verification, dan restore-check sebelum membahas migration aktif.
5. Setelah backup/recovery dan rotasi credential ditinjau, lakukan preflight schema aktif. Pertahankan urutan manual `20261208_harden_restaurant_payments.sql` lalu `20261207_1347_restaurant_payment_state_review.sql`; jangan jalankan sampai ada persetujuan operasional.
