# MAXONE OTA — Stage 4.3 Local Security Fix Report

## Ringkasan

Kredensial DOKU tidak lagi memiliki fallback literal pada konfigurasi lokal. Checkout dan panel admin sekarang mengambil kredensial DOKU dari `getenv`; panel admin tidak menerima atau menyimpan Client ID maupun Secret Key. File `.env` ditolak jika berisi nilai DOKU Secret Key nonkosong.

Tidak ada credential yang dirotasi, database yang ditulis, migration yang dijalankan, transaksi DOKU yang dibuat, expiry worker yang dijalankan, atau perubahan Git history/commit/push.

## Perubahan lokal

| File | Perubahan |
|---|---|
| `config/payment.php` | Menghapus fallback credential literal dan fallback credential dari konfigurasi terenkripsi. Profile Sandbox dan Live hanya memakai environment; key lama dari payload database dikeluarkan dari config yang dipakai aplikasi. |
| `admin/payment-settings.php` | Mengabaikan credential DOKU legacy di database, menghapus input credential, menolak POST credential lama, dan tidak memasukkan credential DOKU ke konfigurasi yang disimpan saat admin menyimpan pengaturan. UI hanya menunjukkan status tersedia/tidak tersedia. |
| `includes/env.php` | Menolak nilai `DOKU_*_SECRET_KEY` nonkosong dari file `.env`; pesan error tidak memuat nilai. |
| `config/payment.example.php` | Contoh konfigurasi membaca credential melalui environment, bukan nilai literal. |
| `.env.example` | Menjelaskan agar nilai DOKU credential tetap kosong pada file contoh. |
| `tools/test-payment-config-load-order.php` | Menambahkan pengujian credential environment dan penolakan Secret Key dari file `.env` memakai fixture sintetis. |

`config/payment.php` sudah berada dalam keadaan staged deletion dari tahap repository hygiene sebelumnya dan diabaikan oleh Git. Salinan lokalnya diperbarui tanpa mengubah staging/index. File lokal tidak dihapus. Perubahan kerja lain dari tahap sebelumnya tetap dipertahankan.

## Temuan dan risiko yang tersisa

| # | Severity | File | Lines | Vulnerability | Confidence |
|---|----------|------|-------|---------------|------------|
| 1 | 🔴 CRITICAL | config/payment.php (Git history) | 61-88 (versi historis) | Secret Key DOKU pernah berada di riwayat Git pada commit `35b25e38171d51072fbbcc3198e32f53266570a0` dan `a376c23dda5e9b0f5dc55be71235b314fc5fc75d`. Perubahan lokal tidak menghapus riwayat atau membatalkan credential tersebut. | 10/10 |
| 2 | 🟡 MEDIUM | includes/integration-settings.php | 129-145 | Database aktif memiliki satu payload konfigurasi pembayaran terenkripsi nonkosong. Isinya tidak didekripsi atau diubah; mungkin masih menyimpan credential DOKU legacy. Kode runtime dan panel admin kini mengabaikan key credential DOKU dari payload tersebut. | 7/10 |

Rotasi credential yang terekspos harus dilakukan manual melalui dashboard resmi DOKU. Jangan menganggap perubahan kode ini telah merotasi atau mencabut credential. Rewrite Git history dan penghapusan data konfigurasi lama tidak dilakukan.

## Status database aktif

Seluruh query database selama tugas ini bersifat `SELECT`; tidak ada write. Baseline room tetap 16 booking: 6 cancelled/failed, 5 confirmed/paid, dan 5 pending/pending. Lima hold pending tidak diubah. Jumlah payment events tetap 0 dan admin permissions tetap 0.

Status restaurant berubah selama jendela pemeriksaan: query awal menunjukkan 2 order pending; query read-only terakhir menunjukkan 1 pending dan 1 `unknown`. Penyebab perubahan tidak dapat dipastikan dari audit ini. Skrip tes yang dijalankan tidak tersambung ke MariaDB aktif. Tidak ada order yang diperiksa per-ID atau dikoreksi otomatis. Order `unknown` harus direkonsiliasi manual terhadap DOKU sebelum tindakan operasional.

Payload `integration_settings.payment_config_encrypted` terdeteksi nonkosong, tetapi isi plaintext, credential, dan identitas order tidak dibaca.

## Pengujian yang dijalankan

- PHP syntax lint: **65 file, 0 error**.
- Test PHP terisolasi: **7 lulus**:
  - `test-payment-config-load-order.php`
  - `test-room-payment-lifecycle.php`
  - `test-room-promo-rules.php` (SQLite in-memory)
  - `test-room-booking-amenities.php`
  - `test-restaurant-payment-lifecycle.php`
  - `test-doku-room-payment-helpers.php`
  - `test-dedge-sync-gate.php`
- Pemeriksaan fail-closed tanpa kredensial environment: **lulus** untuk profile Sandbox dan Live.
- Pemeriksaan statis panel admin: tidak ada input form atau entri save-array untuk credential DOKU.
- JavaScript syntax check: **2 file lulus**.
- `git diff --check`: **lulus**; Git tetap menampilkan peringatan line-ending `database.sql` yang sudah berubah dari pekerjaan sebelumnya.

`tools/test-restaurant-payment-isolated.php` tidak dijalankan karena membutuhkan database fixture MariaDB khusus yang terpisah. Tidak ada migration atau tes yang mengubah database aktif.

## Keputusan dan langkah berikutnya

**BLOCKED** untuk menyatakan credential dan konfigurasi lama sepenuhnya bersih: riwayat Git tetap memuat Secret Key historis dan payload konfigurasi terenkripsi aktif belum diperiksa/dibersihkan. Backup terenkripsi dengan ACL terverifikasi juga belum tersedia menurut audit sebelumnya.

1. Rotasi credential DOKU yang pernah masuk riwayat Git melalui dashboard resmi, lalu pasang credential baru pada environment proses PHP yang terlindungi.
2. Rekonsiliasi manual order restaurant berstatus `unknown` terhadap DOKU; jangan melakukan perubahan otomatis.
3. Setelah backup aman dan persetujuan tersedia, tinjau serta bersihkan credential DOKU legacy dari payload terenkripsi melalui prosedur terkontrol.
4. Pertahankan database aktif, room holds, dan Git history apa adanya sampai langkah-langkah tersebut disetujui.
