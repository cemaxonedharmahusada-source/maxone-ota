# Audit dan Rencana Implementasi Inventory Hold 30 Menit — MAXONE OTA

Tanggal audit: 7 Desember 2026  
Lokasi project: `C:\xampp\htdocs\maxone-ota`  
Status pengerjaan: audit dan perencanaan saja. Source code, konfigurasi, dan database tidak diubah. Tidak ada transaksi DOKU nyata atau commit Git.

## A. Kondisi Saat Ini

### Inventory dan tanggal menginap

- `api/availability.php:43–57, 74–91` memanggil `maxone_room_booking_quote()` tanpa lock. Hasilnya untuk pencarian/indikasi UI; bukan reservasi stok.
- `includes/room-booking.php:567–579` menghitung okupansi per malam dan mengambil jumlah ketersediaan minimum sepanjang masa menginap. Predicate `checkin <= tanggal AND checkout > tanggal`, ditambah loop dari check-in hingga sebelum checkout, menerapkan interval **[check-in, check-out)**.
- Okupansi mencakup booking `confirmed` serta booking `pending` dengan `payment_status='pending'` dan `payment_expires_at > UTC_TIMESTAMP()`. Stok tidak dikurangi dengan update counter fisik; ketersediaan dihitung dari inventory count dikurangi booking yang relevan.
- `api/room-checkout.php:112–127` memulai transaksi, meminta quote dengan `lockRoom=true`, lalu menolak jika jumlah tersedia kurang dari jumlah yang diminta. Quote mengunci baris tipe kamar di `promos` (`includes/room-booking.php:506–515`). Untuk MySQL/InnoDB, lock per tipe kamar membuat checkout yang bersamaan pada tipe yang sama terserialisasi sebelum insert hold.
- Karena pengecekan authoritative dilakukan lagi dalam checkout di bawah transaksi dan lock, pencarian availability yang tidak mengunci tidak dengan sendirinya membuat hold ganda. Pengujian dua koneksi MySQL secara bersamaan belum dijalankan.

### Hold dan pembuatan transaksi DOKU

- `room_bookings` menyimpan `payment_expires_at DATETIME NOT NULL`, `payment_provider`, status pembayaran dan booking, serta invoice unik (`database.sql:37–80`).
- Checkout kamar memasukkan booking pending dan waktu expiry sebelum memanggil DOKU; transaksi booking di-commit pada `api/room-checkout.php` sebelum request DOKU dibuat. Jika quote menyatakan tidak tersedia, request berhenti sebelum invoice dibuat, sebelum insert booking, dan sebelum request DOKU.
- Expiry dihitung menggunakan jam PHP UTC (`api/room-checkout.php:137–139`); inventory membandingkan dengan `UTC_TIMESTAMP()`. Ini konsisten secara zona waktu, tetapi bergantung pada sinkronisasi jam PHP host dan database.
- Nilai efektif konfigurasi DOKU lokal adalah **30 menit** (`config/payment.php:132`); checkout mengirim nilai yang sama sebagai `payment_due_date` (`api/room-checkout.php:238`). Admin juga mengunci nilai menjadi 30 (`admin/payment-settings.php:222–224, 428`). Transaksi Sandbox aktual belum dapat diuji dengan konfigurasi lokal yang tersedia.
- Jika request checkout DOKU gagal atau respons tidak valid, `api/room-checkout.php:283–316` mengubah booking pending menjadi failed/cancelled. Hasil timeout yang ambigu belum dibedakan dari penolakan pasti provider.

### Expiry, callback, status booking, dan admin

- Secara **inventory**, hold kedaluwarsa dilepas dari hitungan ketersediaan tepat setelah expiry karena kondisi `payment_expires_at > UTC_TIMESTAMP()` tidak lagi cocok. Tidak ada pengurangan stok fisik yang perlu dibalik.
- Secara **status data**, tidak ditemukan job/cron untuk menandai room booking pending yang sudah jatuh tempo menjadi expired/cancelled. Status dapat tetap pending sampai ada callback atau proses khusus. `room-test-payment.php:57–76` menandai expiry pada alur simulasi ketika endpoint tersebut digunakan, bukan sebagai cleanup umum.
- Callback kamar (`api/room-payment.php:93–123`) memvalidasi invoice dan nominal, memverifikasi signature menggunakan profil transaksi, mengunci booking dengan `FOR UPDATE`, lalu mengubah status. Namun `SUCCESS` pada booking pending langsung menjadi paid/confirmed tanpa cek expiry atau kapasitas. Sebaliknya, `SUCCESS` untuk status yang sudah failed/expired tidak masuk kondisi update.
- Endpoint status tamu (`api/room-booking-status.php:61–78, 147–176`) meminta status DOKU hanya ketika status lokal masih pending; `SUCCESS` juga dapat menjadi paid/confirmed tanpa validasi expiry. Jika status lokal sudah expired, endpoint saat ini mengembalikan status lokal tanpa rekonsiliasi provider.
- Callback kamar memeriksa signature, invoice, dan amount. Row lock dan guard status mengurangi efek callback sukses identik yang datang berulang. Tidak ada decrement inventory pada callback.
- Admin saat ini tidak memiliki halaman/daftar room bookings atau antrean `manual_review` yang ditemukan pada `admin/` (pencarian `room_bookings` tidak menemukan pemakaian di sana). Admin navigation saat ini tidak menampilkan reservasi kamar (`admin/layout-header.php:65–105`).
- `room-payment-status.php:30–42` hanya mengenali status paid/pending/failed/expired/refunded; halaman profil tamu dan invoice juga menganggap paid+confirmed sebagai pembayaran berhasil. Status paid tetapi perlu review belum mempunyai representasi UX/admin.
- Untuk restoran, `api/restaurant-checkout.php` membuat order dan DOKU checkout; `api/restaurant-payment.php` memverifikasi callback dengan konfigurasi DOKU aktif. `restaurant_orders` belum menyimpan profil/provider yang dipakai (`database.sql:126`), berbeda dari `room_bookings`.

## B. Temuan Audit

### HLD-01 — Callback/status sukses dapat melewati masa hold

- **Prioritas:** P1.
- **Klasifikasi:** cacat alur terbukti dari kode; timing callback provider belum diuji.
- **File/baris:** `includes/room-booking.php:567–579`; `api/room-payment.php:93–110`; `api/room-booking-status.php:147–158`.
- **Masalah dan bukti:** availability berhenti menghitung pending setelah expiry, tetapi callback dan endpoint status tetap dapat mengonfirmasi booking pending tanpa pemeriksaan expiry atau kapasitas. Jika booking sudah diubah menjadi failed/expired, callback sukses justru diabaikan karena handler menerima status awal `pending`/`paid` saja.
- **Dampak:** callback terlambat saat status masih pending dapat menyebabkan double booking; callback sukses setelah status lokal terminal dapat membuat pembayaran tidak tercatat sebagai paid.
- **Rekomendasi:** gunakan satu transisi status atomik bersama untuk webhook dan status-check. Sukses sebelum expiry dapat mengonfirmasi; sukses setelah expiry harus dicatat sebagai paid + `manual_review`, tidak pernah auto-confirm. Jangan melakukan refund otomatis. Callback duplikat harus menjadi no-op setelah hasil pertama tersimpan.

### HLD-02 — Hasil request DOKU yang ambigu dapat membuat pembayaran tidak tersinkron

- **Prioritas:** P1.
- **Klasifikasi:** potensi risiko; perilaku provider saat timeout belum diuji.
- **File/baris:** `api/room-checkout.php:274–285`; `api/room-payment.php:105–110`.
- **Masalah dan bukti:** setiap hasil non-2xx atau kegagalan cURL menandai booking failed/cancelled. Jika koneksi terputus setelah DOKU menerima request tetapi sebelum aplikasi menerima respons, transaksi provider mungkin sudah terbentuk. Callback sukses berikutnya untuk booking failed tidak diproses oleh guard status saat ini.
- **Dampak:** tamu dapat membayar sementara booking tetap cancelled dan inventori dilepas; admin perlu rekonsiliasi manual.
- **Rekomendasi:** bedakan penolakan pasti dari hasil tidak diketahui (`unknown`). Pertahankan invoice/idempotency yang sama, rekonsiliasi status DOKU berdasarkan invoice, dan jangan membuat checkout provider baru sampai hasil transaksi pertama diketahui. Validasi perilaku ini di Sandbox.

### HLD-03 — Tidak ada expiry worker untuk menutup status hold kamar

- **Prioritas:** P2.
- **Klasifikasi:** ketiadaan mekanisme teramati dari pencarian kode.
- **File/baris:** inventory predicate `includes/room-booking.php:567–572`; pemeriksaan status `api/room-booking-status.php:61–78`; simulasi `room-test-payment.php:57–76`. Tidak ditemukan expiry worker/cron room-booking di `tools/` atau `admin/`.
- **Masalah dan bukti:** ketersediaan melepas hold secara logis setelah expiry, tetapi baris booking bisa tetap pending. Status-check tidak menandai expiry sebelum return; simulasi hanya membersihkan saat simulasi digunakan.
- **Dampak:** inventory dapat tersedia kembali, tetapi UI/riwayat dan laporan admin dapat terus menunjukkan pending; order yang sudah lewat waktu menyulitkan rekonsiliasi dan kuota.
- **Rekomendasi:** tambahkan cleanup CLI idempotent yang menutup pending expired secara batch dan jadwalkan tiap menit via Windows Task Scheduler. Pertahankan expiry predicate pada availability sebagai perlindungan real-time; worker hanya merapikan state, bukan mengubah counter stok.

### HLD-04 — Request checkout berulang membuat hold/invoice baru

- **Prioritas:** P2.
- **Klasifikasi:** perilaku endpoint terbukti; skenario retry belum dites.
- **File/baris:** `api/room-checkout.php:112–158`; `assets/app.js:1849–1905`.
- **Masalah dan bukti:** setiap request checkout yang lolos membuat invoice acak dan insert booking baru. Tombol UI dinonaktifkan selama satu request di satu halaman, tetapi server tidak menerima idempotency key atau mendeduplikasi pengiriman ulang.
- **Dampak:** retry/tab/perangkat lain dapat menghasilkan beberapa transaksi pembayaran dan menahan beberapa unit kamar untuk satu maksud pemesanan.
- **Rekomendasi:** gunakan idempotency key per aksi booking, simpan secara unik per akun dan cocokkan payload hash. Request ulang mengembalikan invoice/URL yang sama. Pada timeout DOKU, rekonsiliasi invoice yang sama sebelum retry create.

### HLD-05 — Belum ada admin queue untuk pembayaran terlambat/manual review

- **Prioritas:** P2.
- **Klasifikasi:** gap fitur terhadap keputusan bisnis yang diberikan.
- **File/baris:** `database.sql:37–80` menyediakan status booking string, tetapi tidak ada halaman admin pemakai `room_bookings`; navigasi admin `admin/layout-header.php:65–105`; UI tamu `room-payment-status.php:30–42`.
- **Masalah dan bukti:** status `booking_status` bertipe VARCHAR sehingga nilai `manual_review` dapat direpresentasikan, tetapi belum ada antrean admin untuk melihat, menilai kapasitas, atau menyelesaikan kasus tersebut.
- **Dampak:** pembayaran terlambat yang dicatat paid tidak memiliki alur operasional untuk keputusan hotel; tamu dapat melihat status yang membingungkan dan invoice confirmed tidak boleh diterbitkan sebelum keputusan.
- **Rekomendasi:** tambahkan daftar admin terlindungi `admin_only()` yang menampilkan invoice, pembayaran, tanggal, jumlah kamar, alasan review dan aksi audit. Aksi confirm harus mengecek kapasitas lagi di bawah lock; jika tidak tersedia, tetap review dan arahkan ke penanganan manual. Tidak ada refund otomatis.

### HLD-06 — Profil DOKU restoran tidak terikat pada transaksi

- **Prioritas:** P2.
- **Klasifikasi:** bug konfigurasi potensial; rotasi profil belum diuji.
- **File/baris:** `api/restaurant-checkout.php:224–241`; `api/restaurant-payment.php:141–158`; `database.sql:126`.
- **Masalah dan bukti:** checkout dan callback menggunakan kredensial yang aktif saat masing-masing dijalankan. `restaurant_orders` tidak menyimpan provider/profile; callback lama dapat diverifikasi dengan secret profil baru.
- **Dampak:** callback sah dari order pending dapat ditolak setelah rotasi mode/kredensial.
- **Rekomendasi:** simpan identitas profil/provider pada order dan verifikasi callback dengan profil yang sama. Perlu migration additive untuk order lama dengan nilai default/legacy yang tidak mengarang profil transaksi historis.

### HLD-07 — Waktu expiry memakai dua clock

- **Prioritas:** P2.
- **Klasifikasi:** risiko konsistensi; clock skew aktual belum diuji.
- **File/baris:** `api/room-checkout.php:137–139`; `includes/room-booking.php:571`; `api/room-payment.php:105–110`.
- **Masalah dan bukti:** expiry dibuat memakai jam PHP dalam UTC, sedangkan availability menggunakan jam MySQL `UTC_TIMESTAMP()`.
- **Dampak:** perbedaan jam host dan database dapat memperpanjang atau memotong hold beberapa detik/menit, sehingga masa bayar lokal dan provider tidak persis sejajar.
- **Rekomendasi:** buat `payment_expires_at` berdasarkan jam UTC database pada insert hold; gunakan nilai tersimpan itu sebagai deadline authoritative. DOKU tetap menerima due date 30 menit; deadline lokal tetap menangani keterlambatan provider.

### HLD-08 — Nilai legacy seed berbeda dari konfigurasi DOKU aktif

- **Prioritas:** P3.
- **Klasifikasi:** ketidaksamaan nilai terbukti; dampak pada jalur OTA utama belum terbukti.
- **File/baris:** `includes/seed.php:123`; `config/payment.php:132`; `admin/payment-settings.php:222–224`.
- **Masalah dan bukti:** seed subsystem lama menyimpan nilai expiry 60, sedangkan konfigurasi DOKU checkout saat ini bernilai tetap 30 dan admin memvalidasi 30.
- **Dampak:** dapat membingungkan jika subsystem SQLite/legacy membaca nilai seed tersebut; jalur room checkout MySQL yang diperiksa membaca konfigurasi DOKU 30.
- **Rekomendasi:** sebelum mengubah seed, pastikan apakah subsystem legacy masih digunakan. Jika masih aktif, samakan default-nya dengan keputusan 30 dan tambahkan tes config load-order.

## C. Rencana Perbaikan

Implementasi belum dilakukan. Urutan yang disarankan:

1. **Transisi state dan deadline authoritative**
   - `includes/room-booking.php`: tambahkan helper bersama untuk menentukan status expired, menghitung kapasitas per malam, dan menerapkan transisi booking. Tetap memakai inventory derivatif; jangan menambah/mengurangi `inventory_count` saat hold/confirm/cancel.
   - `api/room-checkout.php`: lock tipe kamar, hitung ulang ketersediaan tepat sebelum insert, set expiry dengan waktu database UTC + 30 menit, simpan hold, commit, lalu baru panggil DOKU. Pastikan unavailable berhenti sebelum invoice/booking/provider request.
   - `api/room-payment.php` dan `api/room-booking-status.php`: validasi signature, invoice, nominal, profil provider, dan state dalam transaksi. Lock dengan urutan konsisten (tipe kamar lalu booking bila kapasitas perlu diperiksa). SUCCESS dalam deadline menjadi paid/confirmed. SUCCESS setelah deadline menjadi paid/manual_review dan menyimpan alasan; tidak auto-confirm/refund.
   - `api/room-booking-status.php`: jangan berhenti melakukan rekonsiliasi provider hanya karena booking lokal expired; status check setelah expiry hanya membaca/rekonsiliasi, bukan membuat pembayaran baru. SUCCESS terlambat harus masuk review.
   - `room-test-payment.php`: gunakan helper transisi yang sama agar simulasi tidak berbeda dari DOKU.

2. **Expiry dan cleanup**
   - Tambahkan `tools/expire-room-booking-holds.php` CLI-only, memproses batch booking pending dengan expiry <= waktu database UTC. Update bersyarat `WHERE payment_status='pending'` agar aman dijalankan berulang.
   - Status gagal/expired/cancelled tidak lagi dihitung sebagai occupancy; active hold dikeluarkan tepat pada timestamp expiry oleh query inventory, tanpa menunggu worker.
   - Jadwalkan CLI melalui Windows Task Scheduler setiap menit pada host XAMPP. Worker tidak melakukan refund dan tidak menyentuh counter inventory.

3. **Idempotensi dan rekonsiliasi provider**
   - `assets/app.js`: buat idempotency key per aksi booking, pertahankan key saat retry jaringan, buat key baru hanya untuk aksi booking baru.
   - `api/room-checkout.php`: key yang sama + payload sama mengembalikan invoice/URL yang sama; key sama dengan payload berbeda ditolak. Jika hasil DOKU unknown, jangan insert hold/invoice baru atau mengirim create baru sebelum status invoice lama direkonsiliasi.
   - `database.sql` dan migration baru, misalnya `migrations/20261207_add_room_hold_idempotency_review.sql`: tambah kolom nullable idempotency key dan payload hash dengan unique index `(guest_account_id, checkout_idempotency_key)`. Pertimbangkan state request provider `ready/unknown` agar timeout ambigu dapat dibedakan dari penolakan pasti.

4. **Tinjauan manual dan status tamu**
   - `database.sql` dan migration: tambahkan alasan review dan metadata keputusan admin seperlunya. `booking_status` saat ini VARCHAR 24 sehingga label `manual_review` muat; jangan mengubah status paid menjadi failed hanya untuk melepas stok.
   - Tambahkan `admin/room-bookings.php`, integrasikan link di `admin/layout-header.php`, gunakan `admin_only()`, POST+CSRF untuk tindakan, dan audit metadata reviewer. Confirm manual harus memeriksa ulang kapasitas dalam transaksi/lock. Tidak ada refund otomatis.
   - `room-payment-status.php`, `guest-profile.php`, dan `room-booking-bill.php`: tampilkan “pembayaran diterima—menunggu review” secara terpisah; jangan menyajikan bill sebagai confirmed sampai booking benar-benar confirmed.

5. **Profil provider restoran**
   - `api/restaurant-checkout.php`, `api/restaurant-payment.php`, `database.sql`, dan migration: simpan identitas profil DOKU saat order dibuat, lalu pilih profil itu saat validasi callback lama. Hindari secret dalam database/log.

6. **Validasi operasional**
   - `api/availability.php` tetap bersifat quote/pencarian tanpa lock; endpoint checkout adalah pemeriksaan authoritative.
   - Tidak perlu mengubah nilai efektif `config/payment.php` yang sudah 30 menit kecuali keputusan teknis lain muncul. Jangan mengubah konfigurasi Production.
   - Tambahkan unit/integration test terarah; race test perlu MySQL/InnoDB dengan koneksi terpisah, bukan SQLite in-memory.

### File yang direncanakan disentuh setelah persetujuan

- `includes/room-booking.php`
- `api/room-checkout.php`
- `api/room-payment.php`
- `api/room-booking-status.php`
- `room-test-payment.php`
- `room-payment-status.php`
- `room-booking-bill.php`
- `guest-profile.php`
- `assets/app.js`
- `api/restaurant-checkout.php`
- `api/restaurant-payment.php`
- `admin/layout-header.php`
- **Baru:** `admin/room-bookings.php`
- `database.sql`
- **Baru:** migration additive `migrations/20261207_add_room_hold_idempotency_review.sql`
- **Baru:** CLI `tools/expire-room-booking-holds.php`
- **Baru:** tes hold, transisi status, concurrency, dan idempotensi di `tools/`
- Fixture `tools/test-room-promo-rules.php` hanya bila skema terkait disentuh atau tes tersebut diperbaiki secara terpisah.

Tidak direncanakan menyentuh tampilan lain, database legacy SQLite, atau konfigurasi DOKU Production kecuali review implementasi menemukan ketergantungan langsung.

## D. Alur Sistem Setelah Perbaikan

```text
Pencarian kamar
  -> tampilkan quote availability per malam dengan interval [check-in, check-out)
  -> tamu mengirim checkout dengan idempotency key
  -> transaksi DB: lock tipe kamar, cek ulang kapasitas, tolak tanpa invoice jika tidak tersedia
  -> buat booking hold pending, deadline DB UTC + 30 menit, commit
  -> baru minta checkout DOKU dengan due date 30 menit dan invoice yang sama
  -> pembayaran SUCCESS sebelum deadline: lock dan ubah menjadi paid + confirmed
  -> pembayaran gagal/cancel atau expiry: ubah menjadi failed/expired + cancelled
  -> expired success / hasil provider ambigu: catat paid bila provider mengonfirmasi,
     booking manual_review, jangan auto-confirm dan jangan refund otomatis
  -> expiry worker merapikan status pending yang deadline-nya lewat; availability
     sudah melepas hold secara logis pada expiry tanpa mengubah inventory_count
  -> admin meninjau; confirm manual hanya setelah cek kapasitas terkunci,
     atau tetap review untuk tindakan operasional manual
```

Callback duplikat memakai transisi bersyarat dan row lock; event kedua tidak mengurangi/menambah stok, tidak membuat invoice baru, dan tidak mengulang keputusan admin.

## E. Rencana Pengujian

Semua kasus berikut adalah **rencana**, belum dijalankan pada tahap audit ini.

| # | Skenario | Hasil yang diharapkan |
|---|---|---|
| 1 | Kamar tersedia untuk seluruh tanggal menginap | Hold dibuat sekali, expiry tepat 30 menit dari waktu DB; DOKU baru diminta setelah hold committed. |
| 2 | Kamar tidak tersedia untuk satu atau lebih malam | Checkout ditolak sebelum invoice, row booking/hold, atau transaksi DOKU dibuat. |
| 3 | Dua tamu meminta kamar terakhir bersamaan melalui dua koneksi MySQL | Tepat satu checkout berhasil; yang lain melihat tidak tersedia; tidak ada overselling. |
| 4 | Pembayaran sukses sebelum 30 menit | Satu transisi paid/confirmed; inventory tidak dikurangi lagi. |
| 5 | Pembayaran belum selesai setelah 30 menit | Hold tidak lagi dihitung; booking menjadi expired/cancelled oleh worker atau proses status, dan payment link tidak diterbitkan ulang. |
| 6 | Hold expired lalu pencarian kamar dilakukan | Kamar muncul tersedia sesuai kapasitas tanpa menjalankan perubahan counter stok. |
| 7 | Callback DOKU identik dikirim berulang | Respons aman/idempotent; `paid_at`, provider txn, status booking dan stok tidak berlipat/berubah ulang. |
| 8 | Callback SUCCESS datang setelah expiry; kamar telah diambil booking lain | Pembayaran dicatat paid, booking masuk manual_review, tidak confirmed, tidak mengubah inventory, tidak ada refund otomatis; muncul di admin queue. |
| 9 | Callback FAILED/VOIDED/EXPIRED | Booking dibatalkan/expired secara bersyarat; stok hanya kembali melalui perhitungan occupancy, bukan decrement counter. |
| 10 | Tamu membuka status/tautan setelah expiry | Aplikasi menolak kelanjutan pembayaran baru; status provider hanya direkonsiliasi. SUCCESS terlambat masuk manual_review, bukan confirmed. |
| 11 | Checkout POST dikirim dua kali dengan idempotency key sama | Satu invoice dan satu hold; request kedua mengembalikan hasil yang sama. Key sama dengan payload berbeda ditolak. |
| 12 | Expiry worker dijalankan berulang dan berbarengan callback | Worker aman/idempotent; tidak menimpa paid/review, tidak membuat double release, dan hasil ditentukan oleh row lock + deadline DB. |

Tambahan yang disarankan: wrong signature, invoice mismatch, nominal mismatch, provider profile rotation, hasil DOKU timeout setelah provider menerima request, perubahan inventory admin saat hold aktif, dan callback sukses setelah status lokal sudah expired.

### Hasil tes yang benar-benar pernah dijalankan pada audit sebelumnya

Source code tidak berubah sejak validasi berikut; tahap rencana ini tidak menjalankan ulang tes:

- PHP lint seluruh **56 file PHP**: lulus, 0 kegagalan.
- `tools/test-doku-room-payment-helpers.php`: lulus.
- `tools/test-payment-config-load-order.php`: lulus.
- `tools/test-room-booking-amenities.php`: lulus.
- `tools/test-dedge-sync-gate.php`: lulus.
- `tools/test-room-promo-rules.php`: gagal sebelum assertion karena fixture tidak memiliki kolom `applies_to` yang digunakan query.
- `tools/selftest.php`: tidak dijalankan karena dapat membuat/men-seed database SQLite persisten.

## F. Risiko dan Ketergantungan

- **DOKU Sandbox:** konfigurasi lokal berada pada mode Sandbox dan expiry 30, tetapi kredensial aktif belum tersedia. Checkout/callback nyata belum diuji.
- **HTTPS/callback:** Sandbox memerlukan endpoint callback yang dapat dijangkau dari DOKU. URL publik HTTPS atau tunnel yang dapat diakses belum tersedia pada konfigurasi lokal yang diperiksa. Jangan mengubah Production.
- **Batas provider:** perlu memastikan melalui dokumentasi/Sandbox bahwa `payment_due_date=30` benar-benar memblokir pembayaran setelah 30 menit dan memahami perilaku callback ketika request create timeout. Deadline database tetap authoritative bagi status booking.
- **Database:** skema utama memakai MySQL/InnoDB; race test memerlukan MySQL dengan dua koneksi. Migration harus additive, diuji pada salinan database, dan disertai backup sebelum deployment.
- **Scheduler Windows:** perlu Task Scheduler dengan akun layanan yang dapat menjalankan `C:\xampp\php\php.exe` dan mengakses project. Worker harus CLI-only, dapat berjalan ulang, dan menghasilkan log operasional tanpa secret.
- **Jam:** gunakan UTC database sebagai sumber deadline; pastikan host, database, dan DOKU tersinkronisasi waktu.
- **Keputusan admin:** business rule menolak auto-confirm dan auto-refund untuk pembayaran lewat waktu. Sebelum implementasi perlu disepakati aksi manual admin ketika stok masih tersedia versus sudah terjual, dan siapa yang menjalankan komunikasi/penanganan dana.
- **Profil restoran:** migration harus mempertahankan keterlacakan order lama tanpa menebak profil historis.

## G. Kesimpulan

**Status: Perlu keputusan tambahan sebelum implementasi.**

Inventory availability dan pembuatan hold saat checkout sudah memiliki fondasi yang baik: perhitungan per malam, transaksi, lock tipe kamar, dan pemeriksaan ulang stok. Namun aturan 30 menit belum aman end-to-end karena callback/status sukses dapat melewati expiry, hasil request DOKU yang ambigu dapat meninggalkan pembayaran tak tersinkron, tidak ada cleanup status room booking yang andal, dan belum ada antrean admin untuk pembayaran manual review.

Perlu konfirmasi alur keputusan admin untuk paid/manual_review dan akses DOKU Sandbox yang dapat dijangkau melalui HTTPS sebelum pengujian integrasi penuh. **Tidak ada source code atau database yang diubah; implementasi menunggu persetujuan.**
