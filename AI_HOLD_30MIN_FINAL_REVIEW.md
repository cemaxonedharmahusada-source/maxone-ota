# Final Review — Inventory Hold 30 Menit MAXONE OTA

Tanggal: 7 Desember 2026  
Basis review: `AI_HOLD_30MIN_PLAN.md`, source terkait pada kondisi saat ini, serta keputusan bisnis tambahan dari pengguna.  
Status: **aturan bisnis disetujui sebagai rancangan; implementasi belum disetujui**. Dokumen saja yang diperbarui. Tidak ada source code, database, konfigurasi, atau migration yang diubah/dijalankan. Tidak ada transaksi DOKU nyata dan tidak ada commit Git.

## 1. Keputusan Bisnis dan Status Verifikasi

| # | Keputusan operasional | Status keputusan | Akses/verifikasi teknis yang masih dibutuhkan |
|---|---|---|---|
| 1 | Hold kamar dan pembayaran DOKU maksimal 30 menit. | **DITETAPKAN** | Verifikasi Sandbox bahwa masa berlaku payment link/provider selaras; aplikasi tetap menegakkan deadline sendiri. |
| 2 | Deadline authoritative memakai waktu UTC database. | **DITETAPKAN** | Verifikasi versi/engine MySQL dan fungsi UTC; semua pembuatan expiry, expiry worker, dan transisi status harus memakai sumber waktu DB yang sama. |
| 3 | SUCCESS setelah hold expired menjadi `payment_status=paid`, `booking_status=manual_review`. | **DITETAPKAN** | Uji callback/status terlambat dan expiry worker bersamaan. Jika callback diproses setelah expiry DB, jangan auto-confirm meskipun kamar masih tersedia. |
| 4 | Tidak ada auto-confirm atau auto-refund. | **DITETAPKAN** | Verifikasi semua endpoint, worker, simulator dan jalur status agar tidak mempunyai transisi otomatis tersebut. |
| 5 | Jika kamar tersedia, admin dengan hak akses khusus boleh approve setelah capacity check dalam transaksi DB dengan row lock. | **DITETAPKAN** | Mekanisme role/permission dan lock behavior belum diverifikasi pada source/DB target. |
| 6 | Jika kamar tidak tersedia, booking tetap `manual_review`; dana ditangani manual melalui DOKU. | **DITETAPKAN** | Prosedur operasional manual di DOKU perlu disiapkan; aplikasi tidak mengirim refund. |
| 7 | Status provider `REFUNDED` hanya dicatat sebagai fakta refund; aplikasi tidak meminta refund otomatis. | **DITETAPKAN** | Validasi payload, signature, nilai status dan timestamp refund dari DOKU Sandbox. |
| 8 | Transaction ID berbeda untuk invoice sama dicatat sebagai anomali dan masuk antrean manual review; ID tersimpan tidak ditimpa. | **DITETAPKAN** | Verifikasi apakah DOKU mengizinkan beberapa attempt per invoice; siapkan penyimpanan event/anomali yang append-only. Jika booking sudah confirmed, jangan lepaskan inventory hanya karena anomali—pertahankan reservasi sampai admin meninjau. |
| 9 | Hanya admin berwenang memproses antrean manual review; setiap keputusan memiliki audit trail. | **DITETAPKAN** | Identifikasi mekanisme otorisasi admin yang ada dan uji akses tanpa izin, CSRF, serta persistensi audit. |
| 10 | Expiry worker dijalankan setiap satu menit melalui Windows Task Scheduler. | **DITETAPKAN** | Akses host diperlukan untuk memasang/menguji task, akun service, logging, dan perilaku saat worker gagal. |
| 11 | Sistem legacy/SQLite tidak diubah sebelum ketergantungannya diperiksa. | **DITETAPKAN** | Telusuri pemanggil, deployment dan data yang menggunakan jalur legacy; lakukan hanya setelah persetujuan perubahan terpisah bila memang aktif. |
| 12 | DOKU Sandbox dan HTTPS callback wajib tersedia untuk E2E sebelum persiapan Production. | **DITETAPKAN** | **BLOCKER:** akses Sandbox aktif dan endpoint HTTPS callback publik belum terverifikasi/tersedia. |

Ketentuan inventory yang tetap berlaku: availability dihitung dari kamar fisik dikurangi booking confirmed dan hold aktif; checkout mengunci tipe kamar dan mengecek ulang kapasitas sebelum membuat hold/invoice/request DOKU; tidak ada decrement/increment counter stok manual. Hold pending berhenti mengurangi availability saat expiry DB tercapai.

## 2. Temuan yang Belum Terselesaikan

| ID | Prioritas | File/baris | Temuan dan bukti | Dampak / pekerjaan tersisa |
|---|---|---|---|---|
| FR-01 | P1 | `api/room-payment.php:105–122`; `api/room-booking-status.php:61–78, 147–176`; `includes/room-booking.php:567–579` | Callback/status SUCCESS saat ini dapat mengubah booking pending menjadi paid/confirmed tanpa cek expiry. Jika status lokal sudah failed/expired, callback SUCCESS tidak diproses karena hanya menerima pending/paid. | Potensi overbooking atau pembayaran nyata tidak tercatat. Ubah keduanya ke satu state machine atomik; SUCCESS terlambat harus menjadi paid/manual_review, termasuk jika state lokal sebelumnya expired/failed. |
| FR-02 | P1 | `api/room-checkout.php:274–316`; `api/room-payment.php:105–110` | Non-2xx, timeout cURL, dan respons tidak valid saat ini dapat menandai booking failed/cancelled. Belum dibedakan antara penolakan pasti dan DOKU yang mungkin telah menerima request tetapi respons hilang. | Pembayaran dapat sukses sementara booking gagal dan callback kemudian diabaikan. Tambahkan state `unknown`, rekonsiliasi berdasarkan invoice yang sama, dan jangan membuat transaksi baru sebelum hasil lama diketahui. Perilaku DOKU perlu diuji di Sandbox. |
| FR-03 | P2 | `includes/room-booking.php:567–572`; `api/room-booking-status.php:61–78`; `room-test-payment.php:57–76` | Ketersediaan sudah melepas hold secara logis pada timestamp expiry, tetapi tidak ditemukan worker room-booking yang merapikan status pending. Status-check mengembalikan state lokal non-pending tanpa rekonsiliasi provider. | Inventory dapat kembali tersedia, sementara riwayat/admin tetap menunjukkan pending dan pembayaran terlambat sulit direkonsiliasi. Perlu expiry worker serta jalur rekonsiliasi setelah expired. |
| FR-04 | P1 | `api/room-checkout.php:112–158`; `assets/app.js:1849–1905` | Setiap POST checkout yang diterima menghasilkan invoice baru; endpoint tidak memakai idempotency key. | Retry atau pengiriman ganda bisa membuat beberapa hold/transaksi. Perlu idempotensi DB dan frontend; key sama dengan payload sama harus mengembalikan invoice yang sama. |
| FR-05 | P1 | `admin/` (tidak ditemukan pemakaian `room_bookings`); `admin/layout-header.php:65–105`; `database.sql:37–80` | Belum ada halaman admin untuk kasus manual review. Kolom `booking_status` sudah VARCHAR dan dapat menyimpan `manual_review`, tetapi belum ada queue atau audit aksi admin. | Pembayaran paid/manual_review tidak memiliki alur kerja hotel yang dapat ditindaklanjuti. Perlu queue admin, detail yang diminta, cek kapasitas terkunci, dan audit trail. |
| FR-06 | P2 | `api/restaurant-checkout.php:224–241`; `api/restaurant-payment.php:141–158`; `database.sql:126` | Order restoran tidak menyimpan profil/provider; checkout dan callback memakai konfigurasi aktif masing-masing. | Perubahan profil dapat membuat callback order lama gagal diverifikasi. Perubahan restoran harus diisolasi dari perubahan booking kamar dan memakai identitas profil transaksi. |
| FR-07 | P1 | `api/room-checkout.php:137–139`; `includes/room-booking.php:571` | Waktu expiry dibuat oleh jam PHP UTC, sedangkan availability memakai `UTC_TIMESTAMP()` dari MySQL. | Clock skew host/database dapat sedikit mengubah batas hold. Rencanakan pembuatan expiry menggunakan jam database sebagai sumber waktu authoritative. |
| FR-08 | P3 | `includes/seed.php:123`; `config/payment.php:132` | Seed legacy menyimpan expiry 60 menit, sementara konfigurasi DOKU checkout aktif bernilai 30. Jalur room checkout utama yang diperiksa menggunakan konfigurasi 30. | Dampak seed legacy pada jalur utama belum terbukti. Pastikan subsystem SQLite/legacy tidak memakai nilai 60 sebelum menyesuaikan seed. |
| FR-09 | P2 | `api/room-payment.php:107–110`; `api/room-booking-status.php:154–158`; `database.sql:71–73` | `paid_at` saat ini diisi `UTC_TIMESTAMP()` ketika aplikasi memproses SUCCESS; tidak terbukti sebagai waktu transaksi sukses di DOKU. | Admin dapat keliru menganggap waktu callback sebagai waktu pembayaran, padahal pengguna meminta waktu pembayaran dan expiry untuk menilai review. Simpan waktu provider terpisah dari waktu callback/pemrosesan lokal. |

### Kesimpulan state saat ini

Aturan “payment sukses tidak boleh diubah menjadi failed hanya karena hold expired” belum dipenuhi pada semua urutan event. Callback SUCCESS ketika row masih pending akan dikonfirmasi walau sudah lewat deadline; callback SUCCESS setelah worker/handler lebih dulu menandai row expired/failed bisa diabaikan. FR-01/FR-02 harus diselesaikan bersama, bukan sebagai patch terpisah.

## 3. Rencana Status Payment dan Booking yang Konsisten

`payment_status` merekam fakta pembayaran/provider. `booking_status` merekam hak reservasi kamar. Keduanya tidak boleh disamakan: pembayaran dapat paid saat booking belum boleh confirmed.

| Event | Kondisi/status sebelum event | Payment setelah event | Booking setelah event | Efek inventory |
|---|---|---|---|---|
| Hold dibuat | Kamar tersedia; checkout lolos lock | `pending` | `pending` | Dihitung sebagai hold sampai deadline |
| DOKU SUCCESS diproses sebelum deadline DB | Hold masih valid berdasarkan UTC DB | `paid` | `confirmed` | Tetap dihitung sebagai booking; tidak ada decrement counter |
| DOKU SUCCESS setelah deadline, kamar tersedia | Pending/expired/failed/unknown lokal, provider memastikan SUCCESS | `paid` | `manual_review` | Tidak dihitung sebagai confirmed; menunggu admin |
| DOKU SUCCESS setelah deadline, kamar tidak tersedia | Pending/expired/failed/unknown lokal, provider memastikan SUCCESS | `paid` | `manual_review` | Tidak dihitung; tidak mengambil stok dari booking lain |
| Admin menyetujui manual review | `paid` + `manual_review`; kapasitas cukup setelah cek terkunci | Tetap `paid` | `confirmed` | Masuk hitungan occupancy mulai dari transisi confirm |
| Admin mencoba menyetujui tetapi kapasitas tidak cukup | `paid` + `manual_review` | Tetap `paid` | Tetap `manual_review` | Tidak berubah; catat penolakan di audit trail |
| DOKU FAILED/VOIDED | Belum paid; pending | `failed` | `cancelled` | Hold dilepas melalui perhitungan, bukan counter |
| DOKU EXPIRED atau deadline lokal tanpa sukses terkonfirmasi | Belum paid | `expired` | `cancelled` | Tidak dihitung sebagai occupancy |
| Callback FAILED/EXPIRED/VOIDED duplikat | Sudah terminal non-paid | Tidak berubah | Tidak berubah | Tidak berubah |
| Callback FAILED/EXPIRED/VOIDED setelah SUCCESS | Sudah `paid` | Tetap `paid`* | Tetap confirmed atau manual_review* | Tidak berubah |
| Callback SUCCESS duplikat dengan transaction ID sama | Sudah paid/confirmed atau paid/manual_review | Tidak berubah | Tidak berubah | Tidak berubah |
| SUCCESS dengan transaction ID berbeda untuk invoice sama | Provider mengonfirmasi transaksi berbeda | Catat fakta pembayaran terverifikasi; jangan timpa transaction ID lama | Masuk antrean manual review; jika sudah confirmed, pertahankan status confirmed sampai admin meninjau | Tidak berubah; jangan lepaskan occupancy yang sudah confirmed |
| DOKU menyatakan REFUNDED | Status dan transaksi provider tervalidasi | Catat fakta refund (`refunded`/payment event) | Tidak berubah otomatis | Tidak ada aksi inventory atau permintaan refund dari aplikasi |
| DOKU PENDING/TIMEOUT/REDIRECT | Provider belum memberi hasil final | Tidak ditandai failed hanya karena timeout | Pending sampai deadline; setelah itu hold dilepas | Hold dihitung hanya sebelum deadline |

\* Callback terminal yang bertentangan setelah pembayaran sukses tidak boleh menurunkan fakta pembayaran sukses. Bila provider memberi transaction ID berbeda untuk invoice yang sama, jangan menimpa transaction ID lama; catat ID baru dan payload/status relevan sebagai anomali append-only, lalu arahkan ke `manual_review`. Semantik event/status DOKU perlu divalidasi di Sandbox.

**Basis waktu:** waktu UTC database adalah otoritas deadline. Jika callback/status SUCCESS diproses ketika DB telah mencapai atau melewati `payment_expires_at`, hasilnya selalu `paid/manual_review`; tidak auto-confirm berdasarkan timestamp callback atau timestamp provider. Jika DOKU menyediakan waktu sukses tepercaya, simpan terpisah dari `paid_at` (waktu aplikasi mencatat SUCCESS) dan tampilkan keduanya untuk tinjauan admin.

Callback SUCCESS berulang dengan transaction ID yang sama setelah booking sudah paid/confirmed adalah no-op, bukan alasan untuk menurunkan confirmed menjadi manual_review. SUCCESS pertama yang diproses setelah expiry menjadi manual_review. Transaction ID berbeda membuka kasus manual review; bila reservasi sudah confirmed, pertahankan occupancy sampai admin meninjau agar anomali pembayaran tidak membebaskan kamar yang telah dijanjikan.

### Invarian yang wajib dijaga

- `payment_status='paid'` tidak boleh diubah menjadi failed/expired oleh callback terlambat atau expiry worker.
- SUCCESS yang terverifikasi setelah deadline dapat meng-upgrade status lokal non-paid menjadi `paid/manual_review`; tidak pernah auto-confirm.
- Hold aktif hanya mengurangi ketersediaan selama `payment_status='pending'`, `booking_status='pending'`, dan waktu DB masih sebelum deadline.
- `manual_review` tidak mengurangi ketersediaan. Hanya transisi admin yang berhasil dari manual_review ke confirmed akan menambah occupancy secara derivatif.
- Semua status transition dan audit log terjadi dalam transaksi. Worker, webhook, status-check, dan admin action menggunakan row lock dan kondisi state yang sama.
- Tidak ada proses yang mengubah `promos.inventory_count` sebagai efek hold, bayar, expiry, callback, atau admin confirm.

## 4. Rencana Implementasi Berdasarkan Urutan Risiko

### Tahap 1 — Kontrak state dan transisi atomik (P1)

1. Implementasikan helper transisi bersama di `includes/room-booking.php` atau service room-payment khusus, dipakai oleh webhook, status-check, simulator, dan expiry worker.
2. Webhook dan status-check tetap memvalidasi signature, invoice, nominal dan profil provider sebelum transisi.
3. Dalam transaksi, baca status terkunci dan deadline dari DB UTC. Status checker yang menemukan row expired tetap boleh melakukan rekonsiliasi status provider, tetapi tidak menerbitkan atau membuka kembali payment link.
4. Jika SUCCESS diproses sebelum deadline DB ketika hold masih valid, ubah pending ke paid/confirmed. Jika deadline sudah lewat atau state lokal sudah failed/expired, simpan paid, booking manual_review, waktu bayar/provider transaction ID, serta alasan review.
5. FAILED/EXPIRED/VOIDED hanya dapat menutup state yang belum paid. Event tersebut tidak menurunkan paid/confirmed atau paid/manual_review. Event duplikat menjadi no-op.
6. REFUNDED dicatat sebagai fakta provider saja; jangan memicu refund, pembatalan booking atau perubahan inventory otomatis.
7. Jika invoice menerima transaction ID berbeda, pertahankan ID tersimpan, catat ID/event yang menyimpang secara append-only dan set booking ke manual_review.
8. Verifikasi payload/signature, arti dan urutan status `REFUNDED`, PENDING, TIMEOUT, REDIRECT, transaction ID dan timestamp provider melalui Sandbox sebelum final mapping teknis.

### Tahap 2 — Lock inventory untuk aksi admin dan callback (P1)

1. Checkout kamar saat ini sudah mengunci row tipe kamar sebelum quote authoritative. Pertahankan jalur ini.
2. Admin approve harus memulai transaksi, mengunci row tipe kamar dan booking dalam urutan konsisten, lalu menghitung occupancy untuk setiap malam dengan interval [check-in, check-out), mengecualikan booking yang sedang ditinjau.
3. Jika inventory kurang dari `room_count` pada malam mana pun, simpan event penolakan, commit audit event, kembalikan konflik dan biarkan booking manual_review. Jika cukup, ubah hanya `booking_status` menjadi confirmed; payment tetap paid.
4. Atur lock order yang sama untuk semua operasi yang memerlukan kedua row. Expiry worker dapat mengunci booking saja karena tidak mengubah inventory counter; uji race worker/callback/admin.

### Tahap 3 — Idempotensi checkout dan keadaan request DOKU (P1)

1. Frontend mengirim key unik per tindakan booking dan mempertahankan key selama retry. Key baru hanya untuk booking baru.
2. DB memberlakukan unique `(guest_account_id, checkout_idempotency_key)` serta menyimpan hash payload. Key yang sama dengan payload berbeda ditolak.
3. Request duplikat dengan payload sama mengembalikan booking/invoice yang sama, bukan membuat hold atau invoice kedua.
4. Catat state request DOKU seperti `creating`, `ready`, `unknown`, `rejected` dan gunakan invoice yang sama untuk rekonsiliasi.
5. Hasil cURL timeout, 5xx atau respons sukses yang tidak dapat diparse diperlakukan unknown sampai status DOKU diperiksa. Jangan menganggapnya rejection pasti dan jangan membuat transaksi baru.
6. Validasi di Sandbox apakah DOKU dapat mencari status berdasarkan invoice dan bagaimana ia menangani invoice/create yang dikirim ulang. Jangan mengasumsikan dukungan idempotensi provider tanpa bukti.

### Tahap 4 — Expiry worker dan tampilan status (P2)

1. Tambahkan CLI-only `tools/expire-room-booking-holds.php`, dijalankan batch dan memakai `UTC_TIMESTAMP()`. Update hanya row pending yang sudah jatuh tempo; worker harus aman untuk dijalankan ulang dan bersamaan dengan callback.
2. Jadwalkan worker melalui Windows Task Scheduler setiap satu menit. Query availability tetap melepaskan hold tepat pada deadline tanpa menunggu worker.
3. Status page dan guest profile menampilkan expired, paid/manual_review, dan confirmed secara berbeda. Jangan menampilkan tautan lanjut bayar untuk state terminal; tetap sediakan rekonsiliasi DOKU yang read-only bila payment hasilnya unknown.
4. Bill/voucher confirmed hanya tersedia untuk paid+confirmed, bukan paid+manual_review.

### Tahap 5 — Antrean review admin dan audit trail (P1/P2)

1. Tambahkan halaman admin terlindungi `admin/room-bookings.php` dan link navigasi.
2. Daftar review menampilkan invoice, nominal, tanggal menginap, jumlah kamar, waktu pembayaran, expiry, alasan review dan transaction ID DOKU yang aman ditampilkan.
3. Semua aksi memakai autentikasi admin, POST, CSRF, transaksi dan audit trail append-only: admin, waktu, aksi, kapasitas yang diperiksa, alasan approve/reject.
4. Penolakan karena stok kurang tidak mengubah status manual_review. Tidak ada pemanggilan refund otomatis.

### Tahap 6 — Isolasi restoran dan kompatibilitas OTA

1. Simpan identitas profile/provider pada setiap restaurant order dan gunakan profil tersebut saat callback; data order lama yang profil historisnya tidak diketahui diberi status legacy/unknown dan tidak ditebak.
2. Perubahan restoran tidak boleh memakai tabel/kolom status room booking atau mengubah helper inventory.
3. Pertahankan availability search, promo, guest auth, invoice existing, booking non-DOKU/legacy, D-EDGE gate, dan tampilan yang tidak berkaitan.
4. Gunakan helper profile bersama hanya jika tetap kompatibel untuk room bookings yang sudah menyimpan `payment_provider`. Tambah tes isolasi room-versus-restaurant.

### Checklist implementasi berdasarkan prioritas

#### P1 — Integritas pembayaran, inventory, dan otorisasi

- [ ] Terapkan state transition atomik untuk webhook, status-check, expiry dan simulator: SUCCESS setelah expiry menjadi paid/manual_review; status paid tidak dapat turun menjadi failed/expired.
- [ ] Jadikan UTC database sumber waktu tunggal untuk expiry hold dan keputusan callback.
- [ ] Pertahankan row lock/cek kapasitas saat checkout dan wajibkan ulang pada admin approval; tidak ada perubahan counter inventory manual.
- [ ] Terapkan idempotensi checkout per guest/key/payload serta rekonsiliasi request DOKU berstatus unknown agar retry tidak membuat invoice/payment attempt baru tanpa bukti status.
- [ ] Buat antrean admin terlindungi dengan permission khusus, CSRF, capacity check transaksional dan audit trail append-only untuk approve/penolakan.
- [ ] Catat refund provider sebagai fakta saja; catat transaction ID berbeda sebagai anomali tanpa menimpa ID lama dan masukkan ke antrean manual review. Jika booking sudah confirmed, jangan lepaskan occupancy sebelum admin meninjau.
- [ ] Verifikasi callback signature, invoice, nominal, provider profile, status/refund mapping dan perilaku Request-Id melalui Sandbox sebelum menerima integrasi sebagai siap.

#### P2 — Operasi, rekonsiliasi, dan kompatibilitas

- [ ] Buat expiry worker CLI idempotent dan jadwalkan setiap satu menit via Windows Task Scheduler; tambahkan logging kegagalan tanpa secret serta uji callback-worker race.
- [ ] Tampilkan invoice, nominal, tanggal menginap, jumlah kamar, waktu expiry, waktu pembayaran provider bila tersedia, waktu aplikasi mencatat SUCCESS dan alasan review.
- [ ] Hilangkan tautan pembayaran untuk state terminal; sediakan rekonsiliasi read-only untuk hasil provider yang unknown.
- [ ] Simpan identitas provider/profile restoran secara terpisah; uji regresi room booking dan restaurant payment agar tidak saling mengubah status.
- [ ] Jalankan concurrency, duplicate callback, duplicate checkout, expiry, authorization dan migration tests pada staging MySQL/InnoDB.

#### P3 — Legacy dan kesiapan operasional lanjutan

- [ ] Periksa ketergantungan subsystem SQLite/legacy dan nilai expiry 60 menit; jangan ubah sebelum pemilikannya dan dampaknya diketahui serta disetujui.
- [ ] Dokumentasikan runbook Windows Task Scheduler, backup/rollback, rekonsiliasi transaksi unknown, dan penanganan dana paid/manual_review.
- [ ] Setelah gate Sandbox P1 lulus, dokumentasikan bukti kesiapan teknis dan dukungan operasional sebelum evaluasi persiapan Production.

## 5. Daftar File yang Direncanakan Diubah

Perubahan berikut hanya rencana dan menunggu persetujuan:

- `includes/room-booking.php` — occupancy, deadline dan transisi status bersama.
- `api/room-checkout.php` — deadline DB, idempotensi dan rekonsiliasi request DOKU.
- `api/room-payment.php` — webhook state machine atomik dan late-success review.
- `api/room-booking-status.php` — status-check/rekonsiliasi setelah expiry.
- `api/availability.php` — hanya bila perlu menggunakan helper occupancy bersama; bukan untuk membuat hold.
- `assets/app.js` — idempotency key per aksi checkout.
- `room-test-payment.php` — selaraskan simulator dengan transisi yang sama.
- `room-payment-status.php`, `guest-profile.php`, `room-booking-bill.php` — label manual review dan akses bill yang tepat.
- `admin/layout-header.php` — navigasi antrean review.
- **Baru:** `admin/room-bookings.php` — queue/detail dan aksi approve yang terkunci.
- Helper autentikasi/permission admin yang sudah ada — batasi aksi pada permission khusus room booking review; lokasi tepat diverifikasi saat implementasi, tanpa membuat jalur autentikasi paralel.
- **Baru:** `tools/expire-room-booking-holds.php` — CLI expiry worker.
- `api/restaurant-checkout.php`, `api/restaurant-payment.php` — simpan/pakai provider profile order restoran.
- `includes/doku-checkout.php` — hanya bila selector profile perlu digeneralisasi; pertahankan wrapper/helper room yang sekarang.
- `database.sql` — definisi schema fresh-install sesuai migration.
- **Baru:** `migrations/20261207_add_room_booking_hold_review.sql`.
- **Baru:** `migrations/20261207_add_restaurant_payment_provider.sql`.
- **Baru:** tes unit/integration di `tools/` untuk state transition, idempotency, expiry dan admin review.
- `tools/test-room-promo-rules.php` hanya jika tes fixture diperbaiki secara terpisah; perubahan ini tidak boleh dicampur tanpa kebutuhan.

Tidak direncanakan mengubah `config/payment.php` atau konfigurasi DOKU Production; nilai aktif yang diperiksa sudah 30 menit. `includes/seed.php` legacy tidak diubah sebelum pemilik memastikan subsystem tersebut masih dipakai.

## 6. Daftar Migration Database

### `migrations/20261207_add_room_booking_hold_review.sql` (rencana)

- Tambah kolom nullable idempotency key dan payload hash pada room booking; unique index untuk akun+key. Data booking lama tetap NULL dan tidak di-backfill dengan key rekaan.
- Tambah state request DOKU untuk membedakan create sedang berjalan, ready, unknown dan rejection pasti; tetapkan nilai lama dengan backfill yang aman setelah memeriksa `payment_url`/provider. Jangan menganggap pending lama sebagai transaksi provider yang belum dibuat.
- Tambah alasan manual review dan metadata keputusan yang sesuai.
- Simpan `provider_paid_at` (waktu sukses dari DOKU bila tersedia/tervalidasi) terpisah dari waktu callback diterima/diproses; pertahankan makna `paid_at` yang sudah dipakai sampai ada rencana backfill yang jelas.
- Buat tabel event pembayaran/anomali append-only agar status REFUNDED dan transaction ID tambahan dapat dicatat tanpa menimpa ID lama.
- Buat tabel audit event review yang append-only dengan relasi ke booking dan admin; log approve, penolakan karena kapasitas, serta alasan/waktu/admin. Indeks untuk lookup booking dan event.
- Pertahankan kolom `provider_txn_id`, `payment_provider`, invoice unique, dan indeks expiry yang sudah ada. Tidak ada kolom/counter stok baru.

### `migrations/20261207_add_restaurant_payment_provider.sql` (rencana)

- Tambah kolom provider/profile pada `restaurant_orders` dengan nilai default legacy/unknown untuk order lama; jangan menetapkan profil aktif saat ini sebagai profil transaksi historis.
- Tidak mengubah `room_bookings` atau state inventory.

### Konsistensi schema dan keselamatan migration

- Tambahkan definisi ekuivalen ke `database.sql` untuk instalasi baru; jangan menjalankan ulang file schema penuh pada database berjalan.
- Migration additive, diuji pada salinan database MySQL/InnoDB yang kompatibel. Periksa versi MySQL dan dampak DDL/index sebelum produksi; DDL MySQL dapat auto-commit, jadi jangan mengandalkan rollback transaction.
- Backfill hanya state yang dapat dibuktikan dari data. Order lama dengan provider historis tidak diketahui tetap ditandai unknown/legacy untuk rekonsiliasi.

## 7. Skenario Pengujian

Semua pengujian di bawah **belum dijalankan** untuk final review ini.

1. **Kamar tersedia:** satu hold, expiry DB UTC tepat +30 menit, checkout DOKU baru setelah hold committed.
2. **Kamar tidak tersedia:** tidak ada invoice, booking hold atau request DOKU.
3. **Dua tamu memesan kamar terakhir bersamaan:** dua koneksi MySQL; hanya satu sukses.
4. **SUCCESS sebelum 30 menit:** paid/confirmed, status dan audit konsisten, stok tidak didecrement.
5. **Tidak dibayar sampai 30 menit:** hold tak lagi mengurangi availability; worker mengubah status pending secara idempotent.
6. **Ketersediaan setelah expiry:** kamar kembali tersedia tanpa update inventory counter.
7. **Callback SUCCESS duplikat:** hasil sama dan tidak ada perubahan stok/status kedua.
8. **Callback FAILED duplikat:** hasil sama; tidak menimpa paid/confirmed/manual_review.
9. **Callback EXPIRED dan VOIDED duplikat:** hanya transisi terminal non-paid pertama yang berlaku; hold dilepas tanpa counter.
10. **Callback sukses terlambat, kamar masih tersedia:** paid/manual_review; admin belum approve berarti tetap tidak confirmed.
11. **Callback sukses terlambat, kamar sudah terjual:** paid/manual_review; tidak ada auto-confirm/refund dan booking lain tidak terganggu.
12. **Tamu membuka payment/status setelah expiry:** tidak ada checkout/pembayaran baru; status provider hanya untuk rekonsiliasi; late success tetap manual_review.
13. **Checkout dikirim dua kali dengan key/payload sama:** satu invoice/hold/provider create; respons kedua memakai transaksi yang sama.
14. **Key sama dengan payload berbeda:** request ditolak tanpa invoice/hold tambahan.
15. **Expiry worker berulang dan bersamaan dengan SUCCESS callback:** uji kedua urutan lock; paid tidak menjadi expired/failed dan expired SUCCESS menjadi manual_review.
16. **DOKU timeout setelah provider menerima request:** status unknown, invoice stabil, status query/reconciliation menemukan transaksi; retry tidak create invoice/provider transaction kedua.
17. **Admin approve ketika kapasitas cukup:** transaksi/lock berhasil, booking paid/manual_review menjadi paid/confirmed, audit mencatat admin dan waktu.
18. **Admin approve ketika kapasitas tidak cukup atau checkout bersamaan:** aksi ditolak, status tetap manual_review, event penolakan tercatat, tidak ada overselling.
19. **Callback status ordering:** FAILED→SUCCESS, EXPIRED→SUCCESS, SUCCESS→FAILED, SUCCESS→VOIDED, dan SUCCESS→SUCCESS; tidak ada pembayaran sukses yang menjadi failed/expired.
20. **Callback invoice/amount/signature salah:** ditolak tanpa update database; log tidak berisi secret.
21. **Provider profile rotation:** room booking lama tetap memakai profil tersimpan; restaurant order baru/lama memakai profil yang benar.
22. **Timestamp pembayaran:** bila DOKU menyediakan waktu sukses yang tervalidasi, simpan dan tampilkan terpisah dari waktu aplikasi mencatat SUCCESS; bila tidak, labeli waktu lokal dengan jelas dan jangan menyajikannya sebagai waktu transaksi provider.
23. **REFUNDED:** callback valid dicatat sebagai fakta; tidak memicu refund kedua, pembatalan booking atau perubahan inventory otomatis.
24. **Transaction ID berbeda untuk invoice sama:** ID lama tetap utuh, ID baru tercatat sebagai anomali append-only dan masuk antrean manual review; booking confirmed tetap memegang inventory sampai ditinjau.
25. **Permission dan audit admin:** admin tanpa permission khusus ditolak; aksi berizin mewajibkan CSRF dan menghasilkan audit event yang mencatat admin, waktu, keputusan, kapasitas dan alasan.
26. **Task Scheduler:** worker berjalan setiap satu menit pada host yang ditetapkan, menangani error dengan logging aman, dan tetap idempotent saat overlap.
27. **Regression OTA:** promo, guest ownership, invoice/bill, room count, date overlap [check-in, check-out), D-EDGE guard, restaurant payment dan simulasi lokal tetap bekerja.
28. **SUCCESS duplikat setelah expiry:** transaction ID yang sama tidak mengubah booking confirmed menjadi manual_review; transaction ID berbeda tetap tercatat sebagai anomali dan masuk antrean manual review tanpa melepaskan inventory booking confirmed.

### Validasi yang sudah pernah dijalankan

Pada audit sebelumnya (source tidak berubah), PHP lint 56 file lulus; empat tes (`test-doku-room-payment-helpers`, `test-payment-config-load-order`, `test-room-booking-amenities`, `test-dedge-sync-gate`) lulus; `test-room-promo-rules` gagal karena fixture tidak memiliki kolom `applies_to`. `tools/selftest.php` tidak dijalankan karena dapat membuat/men-seed SQLite persisten. Tidak ada test DOKU nyata. Final review ini tidak menjalankan ulang tes.

## 8. Risiko DOKU Sandbox

- Konfigurasi lokal menunjukkan Sandbox dan expiry 30, tetapi kredensial aktif belum tersedia serta callback publik HTTPS/tunnel belum disiapkan. Checkout, callback, signature provider sebenarnya dan timeout ambiguity belum dapat diverifikasi.
- Pastikan DOKU menerapkan `payment_due_date=30` terhadap link yang tetap terbuka. Aplikasi tidak dapat menarik kembali halaman provider yang sudah dibuka; callback setelah deadline tetap harus diarahkan ke manual_review.
- Pastikan DOKU menyediakan lookup status berbasis invoice dan format/status apa yang dikirim untuk timeout, expired, voided, failed, success, dan refund.
- Pastikan apakah request create dengan invoice yang sama ditolak, dikembalikan idempotently, atau dapat membuat attempt baru. Jangan retry create berdasarkan asumsi.
- Uji signature, Request-Id retry semantics, status endpoint, amount/invoice matching, urutan callback, dan rotasi profile hanya pada Sandbox. Jangan menjalankan transaksi Production.
- Order restoran lama belum mengikat provider profile; migration baru harus menangani legacy/unknown tanpa merusak callback room booking.

## 9. Backup dan Rollback

### Sebelum migration/deployment

1. Hentikan sementara checkout baru atau gunakan maintenance window yang disetujui.
2. Buat backup penuh database MySQL dengan `mysqldump` termasuk struktur dan data; verifikasi file backup dapat dibaca dan catat waktu/retensinya. Jangan menaruh password pada command history/log.
3. Ambil backup source/config secara terpisah sesuai prosedur operasional; jangan menyertakan kredensial pada laporan/log.
4. Pulihkan backup ke staging, jalankan migration dan seluruh test DB/DOKU Sandbox di staging, ukur lock duration serta query expiry.
5. Catat jumlah pending/paid/expired/failed dan order restoran legacy sebelum migration untuk rekonsiliasi sesudahnya.

### Rollback

1. Jika kode gagal setelah migration, nonaktifkan Task Scheduler worker dan hentikan checkout, kemudian rollback source ke versi sebelumnya sambil **mempertahankan kolom/tabel additive**. Versi lama dapat mengabaikan kolom baru; jangan drop data review/idempotency.
2. Jangan rollback ke versi lama saat masih ada `manual_review`, checkout `unknown`, atau pembayaran provider yang belum direkonsiliasi. Selesaikan/ekspor antrean tersebut terlebih dahulu.
3. Jangan melakukan `DROP COLUMN`, menghapus payment event, atau restore snapshot yang menghilangkan booking/pembayaran baru sebagai rollback rutin. Restore penuh hanya melalui keputusan incident owner setelah membandingkan semua transaksi sejak backup.
4. Jika migration gagal sebagian, hentikan deployment, identifikasi DDL yang sudah committed, pulihkan staging/backup sesuai runbook, lalu buat migration forward-fix. Jangan menjalankan migration ulang tanpa memeriksa schema.
5. Setelah rollback, cocokkan invoice dan status DOKU untuk mencegah booking paid hilang. Worker hanya diaktifkan kembali setelah versi kode/schema kompatibel.

## 10. Akses dan Verifikasi Teknis yang Masih Diperlukan

Tidak ada keputusan bisnis tambahan yang diminta pada tahap ini. Item berikut adalah blocker/gerbang teknis, bukan perubahan terhadap aturan yang telah disetujui:

1. **DOKU Sandbox + HTTPS callback (BLOCKER E2E):** sediakan akses Sandbox aktif dan URL callback HTTPS publik; verifikasi signature, SUCCESS/FAILED/EXPIRED/VOIDED/REFUNDED, lookup status, Request-Id/retry dan transaksi ganda.
2. **Kontrak payload DOKU:** pastikan field timestamp, invoice, amount, provider transaction ID dan status; tentukan perilaku provider bila satu invoice menerima beberapa attempt. Jangan menimpa transaction ID lama.
3. **Database target:** verifikasi MySQL version, InnoDB, UTC/session timezone, dukungan row lock, indeks yang dibutuhkan dan dampak DDL additive pada salinan staging.
4. **Hak admin khusus:** identifikasi mekanisme role/permission yang ada dan akun/role yang berhak atas antrean room booking; uji penolakan akses serta audit identitas admin.
5. **Windows Task Scheduler:** tentukan host dan service account yang tersedia, hak eksekusi PHP CLI, lokasi log/alert, serta pemilik operasional task per satu menit.
6. **Legacy/SQLite:** periksa call sites, deployment dan data yang bergantung pada subsystem tersebut; jangan mengubah seed/jalur legacy sebelum ketergantungan dan cakupannya terbukti.
7. **Staging dan recovery:** siapkan backup terverifikasi serta salinan database untuk migration, race/concurrency tests dan rollback rehearsal. Jangan jalankan migration pada database aktif dalam tahap review ini.

## 11. Kesimpulan

**Status: Aturan bisnis disetujui sebagai rancangan; belum ada izin implementasi.** Keputusan operasional 1–12 sudah dicatat. Pengujian end-to-end memerlukan akses Sandbox/HTTPS dan database staging. Sebelum fitur admin/worker diterapkan, mekanisme otorisasi serta akses Task Scheduler harus diverifikasi; jalur legacy hanya boleh disentuh setelah ketergantungannya diperiksa. Pembayaran setelah expiry selalu paid/manual_review; tidak ada auto-confirm/refund; admin khusus hanya dapat confirm setelah row lock dan capacity check, sementara kamar yang kurang stok tetap manual_review dan dana diproses manual di DOKU.

Urutan implementasi checklist adalah P1 integritas state, inventory, idempotensi dan otorisasi; P2 expiry worker, UI/rekonsiliasi dan isolasi restoran; P3 pemeriksaan legacy serta runbook. Inventory tetap derivatif dari `inventory_count` serta booking/hold yang valid; tidak ada perubahan counter stok manual. Implementasi dan migration tetap menunggu persetujuan eksplisit pengguna.
