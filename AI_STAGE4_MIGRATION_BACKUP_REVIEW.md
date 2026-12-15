# MAXONE OTA — Tahap 4: Migration Review dan Backup Recovery

Tanggal pemeriksaan: 7 Desember 2026  
Status: migration diuji pada fixture saja; backup dan restore-check **blocked** karena tidak ada lokasi dengan enkripsi terverifikasi.

## Ringkasan keputusan

- Migration [20261207_1347_restaurant_payment_state_review.sql](./migrations/20261207_1347_restaurant_payment_state_review.sql) bersifat additive, tidak menghapus tabel/kolom, dan berhasil dijalankan dua kali pada fixture MariaDB 10.4.32. Row lama pada fixture tetap mempertahankan profile dan tidak diberi status fulfillment buatan.
- Migration **belum diterapkan ke database aktif**. Rekomendasi: jangan diterapkan sebelum backup dan restore terisolasi dapat diverifikasi, serta urutan migration manual disetujui.
- Backup project, dump MariaDB, backup SQLite, SHA-256 manifest, dan restore-check **tidak dibuat/dijalankan**. BitLocker tidak dapat diverifikasi; EFS tidak berhasil diaktifkan; volume lain memiliki ACL terlalu luas.
- Audit Git menemukan `data/maxone.sqlite` dan 19 file dalam `uploads/` telah tracked sejak commit awal. Root `.gitignore` tidak mengecualikan `data/*.sqlite` atau `uploads/`. Tidak ada file yang di-stage atau commit pada tahap ini.

## A. Audit migration

### MariaDB 10.4.32 dan idempotensi

Versi database aktif dibaca secara read-only: **10.4.32-MariaDB**. Migration memakai `ALTER TABLE` dengan `ADD COLUMN IF NOT EXISTS` dan `MODIFY COLUMN`, sintaks yang berhasil pada versi tersebut dalam fixture.

Uji fixture:

- Menjalankan migration Tahap 3 pada schema fixture.
- Mensimulasikan state legacy dengan default profile `sandbox` dan satu row lama dengan fulfillment `NULL`.
- Menjalankan migration koreksi dua kali.
- Memverifikasi default baru `legacy_unknown`, kolom fulfillment tersedia dan nullable, nilai row lama `provider_profile='sandbox'` tetap, dan status fulfillment row itu tetap `NULL`.
- Seluruh fixture dihapus setelah pengujian.

### Dampak schema dan data

- Migration menambah `order_fulfillment_status VARCHAR(24) NULL DEFAULT NULL`. Kolom nullable menjaga agar row lama tidak memperoleh status fulfillment yang dikarang.
- Migration mengubah **default untuk insert baru** `provider_profile` menjadi `legacy_unknown`. Perubahan default tidak memperbarui nilai row yang sudah ada.
- Tidak ada `DROP`, `DELETE`, `TRUNCATE`, reset, atau update data order pada migration.
- Kolom/index yang ada sudah cukup untuk jalur saat ini: order dibaca/dikunci melalui primary key atau invoice unik; status fulfillment tidak dipakai sebagai filter pencarian. Belum perlu index fulfillment tambahan.
- Order lama tanpa bukti receipt-session/profile tetap ditafsirkan sebagai `legacy_unknown` oleh kode; nilai mentah `sandbox` tidak dijadikan bukti Sandbox.

### Rollback dan urutan

- Tidak ada rollback script. Mengembalikan default ke `sandbox` dapat membuat insert baru salah dipercaya. Menghapus kolom fulfillment setelah callback menulis status akan menghilangkan informasi fulfillment; jangan lakukan rollback destruktif.
- Kolom migration tidak mengubah field pembayaran (`payment_status`, `provider_txn_id`, `paid_at`); menghapus hanya kolom fulfillment tidak menghapus field pembayaran, tetapi akan menghilangkan status pemenuhan yang sudah tercatat. Jika pembatalan diperlukan, hentikan aplikasi penulis, pertahankan/export nilai fulfillment, dan tinjau perubahan default terpisah. Jangan rollback otomatis.
- Jika perlu membatalkan rilis, pilih forward-fix yang mempertahankan kolom/status, bukan `DROP COLUMN`.
- File migration Tahap 3 yang sudah diterapkan bernama `20261208_harden_restaurant_payments.sql`, satu hari setelah tanggal laporan sebelumnya. Migration koreksi diberi tanggal saat ini (`20261207_1347...`), sehingga namanya akan tersortir sebelum file 20261208. Tidak ditemukan migration runner PHP; **jangan mengandalkan pengurutan filename**. Urutkan dan jalankan manual setelah migration Tahap 3 yang sudah diaplikasikan.

**Penilaian migration:** aman secara additive untuk schema MariaDB 10.4.32 dan mendukung row lama, tetapi belum aman diterapkan secara operasional sampai backup/recovery dan urutan manual diselesaikan.

## B. Kompatibilitas dan database aktif

Read-only checks pada `maxone_ota`:

| Pemeriksaan | Hasil |
|---|---|
| Default aktif `provider_profile` | `sandbox` |
| `order_fulfillment_status` | Belum ada |
| Restaurant orders | 2, keduanya `pending`; receipt hash kosong |
| Pembagian order lama | 1 guest-account-linked, 1 anonim |
| Restaurant payment events | 0 |
| Expired pending/unknown room holds | 5 |
| Admin permissions | 0 |
| Fixture Stage 4 tersisa | 0 |

Tidak ada migration atau operasi tulis terhadap database aktif. Dua order lama dan lima room holds tidak berubah.

- Room payment/checkout files tidak diubah pada Tahap 3.1/4. Unit/regression tests `test-room-payment-lifecycle.php`, `test-room-promo-rules.php`, dan `test-doku-room-payment-helpers.php` lulus.
- Kode restaurant checkout dan POST callback memeriksa keberadaan kolom fulfillment dan fail-closed dengan HTTP 503 selama schema belum siap. Pemeriksaan dilakukan melalui kode/schema; tidak ada HTTP callback/checkout yang dijalankan.
- Tidak ada permission admin yang diberikan otomatis; hitungan tabel aktif `admin_permissions` tetap 0.
- Tidak ada expiry worker, transaksi DOKU, refund, atau akses Production.

## C. Backup dan recovery

### Kondisi yang diperiksa

- Project: 529 file, 30,828,518 byte.
- Direktori schema MariaDB `maxone_ota`: 47 file, 2,578,859 byte (ukuran direktori terlihat, bukan logical dump).
- SQLite: `database\hotel_ota.sqlite` 270,336 byte; `data\maxone.sqlite` 28,672 byte.
- PDO SQLite tersedia; SQLite3 CLI dan PHP `SQLite3` class tidak tersedia. Tidak ada file `-wal`/`-shm` saat pemeriksaan, tetapi proses Apache aktif sehingga writer SQLite tidak dapat dipastikan berhenti.
- `mysqldump.exe` tersedia. MariaDB juga aktif.

### Tujuan backup dan perlindungan

| Lokasi | Bukti | Keputusan |
|---|---|---|
| `C:\Users\itmax\AppData\Local` | ACL hanya untuk akun `itmax`, Administrators, dan SYSTEM. BitLocker tidak dapat diperiksa karena akses ditolak. `cipher /c` menyatakan file baru tidak terenkripsi; uji `cipher /e` pada direktori kosong gagal (exit code 1). Direktori probe kosong kemudian dihapus. | **Tidak dipakai** — ACL terbatas saja tidak membuktikan enkripsi. |
| `D:\` | ACL memberi `Authenticated Users` hak Modify; BitLocker tidak dapat diperiksa. | **Tidak aman** untuk backup rahasia. |
| `Z:\` | ACL memberi `Everyone` FullControl; BitLocker tidak dapat diperiksa. | **Tidak aman** untuk backup rahasia. |

Ruang kosong yang terlihat: C: 62.76 GB, D: 318.27 GB, Z: 21.87 GB. Kapasitas bukan blocker; perlindungan akses/enkripsi yang tidak terverifikasi adalah blocker.

### Status backup

| Artefak | Status |
|---|---|
| Salinan project lengkap termasuk hidden files, konfigurasi, uploads dan file sensitif | Tidak dibuat |
| Dump `maxone_ota` | Tidak dibuat; `mysqldump` tidak dijalankan |
| Snapshot kedua SQLite | Tidak dibuat |
| SHA-256 manifest/integrity check | Tidak dibuat karena tidak ada backup |
| Restore ke database terisolasi | Tidak dijalankan; tidak ada target database terisolasi yang perlindungannya terverifikasi |
| Status database aktif | Tidak berubah |

Sesuai instruksi, tidak ada file rahasia yang disalin ke tujuan tanpa enkripsi/ACL yang terverifikasi. Tidak ada klaim backup atau restore berhasil. Persiapkan volume terenkripsi yang dapat diverifikasi, ACL khusus operator, dan target restore terisolasi yang juga terlindungi sebelum mengulang tahap ini.

## D. Audit Git

Git repository sudah ada dengan commit awal `35b25e3`; tidak ada `git init`, commit, atau push pada tahap ini.

### 11 file Stage 3.1

| File | Status saat diperiksa |
|---|---|
| `AI_STAGE3_1_CRITICAL_REVIEW.md` | Untracked |
| `AI_STAGE3_RESTAURANT_PAYMENT.md` | Untracked |
| `AI_IMPLEMENTATION_PROGRESS.md` | Untracked |
| `admin/restaurant-orders.php` | Modified, tracked |
| `api/restaurant-checkout.php` | Modified, tracked |
| `api/restaurant-payment.php` | Modified, tracked |
| `database.sql` | Modified, tracked |
| `includes/restaurant-payment-lifecycle.php` | Untracked |
| `migrations/20261207_1347_restaurant_payment_state_review.sql` | Untracked |
| `tools/test-restaurant-payment-isolated.php` | Untracked |
| `tools/test-restaurant-payment-lifecycle.php` | Untracked |

Tidak ada staged changes (0). Empat file tracked di atas masih berupa perubahan lokal; tujuh file lainnya belum tracked. Working tree juga memuat perubahan dari tahap room-payment sebelumnya, yang tidak diubah pada Tahap 4. Tidak dilakukan staging atau commit.

Laporan Tahap 4 ini adalah artefak dokumentasi baru yang belum tracked; tidak termasuk dalam 11 file Tahap 3.1.
Kesebelas file Tahap 3.1 berkaitan langsung dengan lifecycle pembayaran restoran, schema, pengujian, atau laporan tahap tersebut; tidak ditemukan file tidak terkait di dalam daftar itu.

### Secret dan file sensitif

- Pemeriksaan pola high-confidence pada 11 file Stage 3.1 tidak menemukan private key, token GitHub/AWS, atau assignment credential nyata. Test memakai nilai fixture sintetis, bukan credential provider.
- `.env` dan `config/.integration-key` diabaikan root `.gitignore`; `database/INITIAL_ADMIN_PASSWORD.txt` dan `database/hotel_ota.sqlite` diabaikan `database/.gitignore`.
- **Temuan Git penting:** `data/maxone.sqlite` tracked dan terdapat pada commit awal `35b25e3`; path ini tidak diabaikan. Isi tidak dibaca/dicetak.
- **Temuan Git penting:** 19 path di `uploads/` tracked, termasuk media dan PDF. Isinya tidak diperiksa; perlakukan sebagai berpotensi sensitif sampai klasifikasi pemilik data selesai.
- `.gitignore` tidak memiliki aturan untuk `data/*.sqlite`, backup, atau `uploads/`. Jangan menganggap file tracked menjadi aman hanya dengan menambah aturan ignore; penghapusan dari index/riwayat dan sanitasi memerlukan persetujuan terpisah.

## Rekomendasi akhir

1. **Jangan terapkan migration aktif sekarang.** Walau fixture migration aman dan idempotent, backup serta restore belum terverifikasi.
2. Sediakan media/lokasi terenkripsi yang dapat diverifikasi, ACL terbatas, dan target restore MariaDB terisolasi yang sama-sama terlindungi. Kemudian buat backup project, dump, SQLite snapshot, manifest, dan restore-check.
3. Tinjau dan klasifikasikan `data/maxone.sqlite` serta 19 tracked upload paths; setelah persetujuan, keluarkan file sensitif dari Git dan evaluasi riwayat/rotasi credential bila diperlukan.
4. Setelah recovery siap, jalankan migration koreksi secara manual setelah migration `20261208...`, verifikasi kolom/default, lalu uji endpoint restaurant pada fixture sebelum mengaktifkan pembayaran.
