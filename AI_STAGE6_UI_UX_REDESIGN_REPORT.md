# MAXONE OTA — Stage 6 UI/UX Redesign Report

## 1. Ringkasan

Audit dan redesign dilakukan pada project yang sudah ada. Perubahan difokuskan pada penyelarasan halaman restoran dengan identitas MAXONE dan melengkapi detail kamar menggunakan data yang sudah tersedia. Homepage, akun tamu, dan admin sudah memiliki pola visual yang cukup konsisten sehingga dipertahankan, bukan dibangun ulang.

Tidak ada form checkout/auth/admin yang dikirim, transaksi DOKU, perubahan order, atau operasi tulis database yang dilakukan. Tidak ada route, API, konfigurasi pembayaran, session/authentication flow, form action, method, ID, atau kontrak JavaScript yang diganti.

## 2. Halaman dan route yang ditemukan

### Website pengunjung

- `index.php`: homepage; pencarian kamar dan hasil ketersediaan tertanam, modal detail kamar, voucher/promo, fasilitas, galeri, layanan transportasi, tautan restoran, ulasan, lokasi/kontak, serta modal login/profil tamu.
- `restaurant.php`: menu, pencarian/filter kategori, tampilan grid/list, promo, keranjang, form pemesanan, dan checkout. Bukti pembayaran restoran dibuat oleh `api/restaurant-payment.php`, bukan halaman PHP mandiri.
- `guest-login.php`, `guest-register.php`, `guest-profile.php`: autentikasi dan profil tamu; form akun memakai header/footer bersama di `includes/guest-page-header.php` dan `includes/guest-page-footer.php`.
- `room-payment-status.php`, `room-booking-bill.php`, `room-test-payment.php`: status reservasi, invoice/bukti, dan halaman pembayaran uji lokal.
- Tidak ditemukan route mandiri untuk daftar/detail kamar atau halaman promo; fungsi tersebut berada di homepage. Tidak ditemukan halaman admin terpisah untuk daftar semua booking kamar atau daftar seluruh pembayaran; yang tersedia antara lain tinjauan manual booking kamar dan daftar pesanan restoran.

### Admin

- `admin/login.php`, `admin/index.php`: login dan dashboard.
- `admin/manage.php`: tipe kamar, fasilitas, galeri, menu restoran, kode voucher/promo, dan banner promo.
- `admin/restaurant-orders.php`: daftar pesanan restoran.
- `admin/room-manual-review.php`: tinjauan manual booking kamar.
- `admin/settings.php`, `admin/payment-settings.php`, `admin/channel-settings.php`, `admin/account.php`: pengaturan hotel, pembayaran, channel manager, dan akun admin.
- Navigasi bersama berada di `admin/layout-header.php` dan `admin/settings-menu.php`.

## 3. Kondisi sebelum redesign dan identitas brand

- Logo hotel yang disimpan pada pengaturan sudah digunakan oleh homepage, restoran, dan admin. Logo dan aset foto yang ada tidak diganti.
- Token visual yang ditemukan pada stylesheet project: biru MAXONE `#1494c6`, lime `#d5e326`, dan netral gelap/terang. Penulisan `MAXONE` dipertahankan.
- Homepage sudah memiliki hero, navigasi, panel pencarian, section kamar, promo, fasilitas, galeri, kontak, dan komponen akun yang terstruktur.
- Halaman akun tamu dan admin sudah memakai layout responsif dan stylesheet bersama.
- Halaman restoran memakai palet teal yang berbeda dari brand, ukuran teks dan kontrol kecil, serta whitespace hero yang berlebihan pada layar sempit. Navigasi mobile juga mengulang label “Keranjang”.
- Detail kamar sebelumnya menampilkan foto, nama, dan deskripsi, tetapi tidak menampilkan tarif atau amenitas yang sudah tersedia.
- Menu restoran lokal memiliki lima item tanpa foto menu. Placeholder dipertahankan; tidak ditambahkan gambar acak.

## 4. Perubahan yang diterapkan

- `assets/css/restaurant.css`
  - Menyelaraskan palet dengan biru MAXONE, lime sebagai aksen, dan netral yang lebih bersih.
  - Menaikkan keterbacaan teks dan ukuran target kontrol, memperbaiki tata letak mobile, serta menata placeholder tanpa mengganti foto.
  - Menghilangkan teks pseudo-element yang menggandakan label keranjang.
  - Memperbaiki bug filter: kartu menu berstatus `hidden` sebelumnya tetap tampil karena aturan `display:grid`; kini kategori dan pencarian benar-benar menyembunyikan kartu yang tidak cocok.
  - Menyembunyikan hint pembayaran yang duplikat saat notice pembayaran tidak tersedia; pesan utama tetap terlihat dan error checkout tidak disembunyikan.
  - Menambah focus ring dan mengurangi transisi untuk preferensi reduced motion.
- `restaurant.php`
  - Memperbarui warna UI browser (`theme-color`) agar sesuai dengan biru brand. Route dan form tidak berubah.
- `index.php`
  - Meneruskan tarif per malam dan daftar amenitas yang telah disimpan sebagai data presentasi pada kartu kamar; tidak ada query atau operasi bisnis baru.
  - Markup modal detail kamar kini menyediakan area tarif dan amenitas.
- `assets/app.js`
  - Mengisi tarif dan amenitas pada modal kamar menggunakan katalog amenitas dan format bahasa yang telah ada; menambahkan teks fallback harga untuk tiga bahasa.
  - Tidak mengubah alur reservasi atau pemanggilan pembayaran.
- `assets/css/rooms.css`
  - Menata tarif dan daftar amenitas pada modal agar terbaca dan dapat digulir pada layar kecil.

## 5. Halaman yang selesai dan cakupan visual

- Homepage dipertahankan dengan logo, foto, warna, navigasi, dan form yang sudah ada. Detail kamar kini menunjukkan tarif tersimpan dan amenitas yang terdaftar.
- Halaman restoran diselaraskan dengan brand dan diperbaiki untuk desktop/mobile, termasuk filter kategori, pencarian, dan grid/list.
- Halaman login/register tamu dan halaman admin ditinjau sebagai baseline. Keduanya sudah menggunakan layout MAXONE yang cukup konsisten; tidak diubah agar tidak memperluas lingkup tanpa kebutuhan.
- Halaman pembayaran, invoice, status booking, dan CRUD admin tidak dikirimkan. Route yang membutuhkan sesi tamu/invoice valid hanya ditinjau dari source.

## 6. Hasil pengujian

### Syntax dan diff

- `C:\xampp\php\php.exe -l index.php` — lulus.
- `C:\xampp\php\php.exe -l restaurant.php` — lulus.
- `node --check assets/app.js` — lulus.
- `node --check assets/js/restaurant.js` — lulus.
- `git diff --check` untuk file yang disentuh — lulus.

### Browser, hanya baca / interaksi presentasi

- Homepage dan modal kamar diuji pada lebar 390 px: modal terbuka, tarif dan 12 amenitas tersedia, dua foto yang sudah ada tetap tampil, tautan reservasi tetap `#booking`, dan tidak ada horizontal overflow. Modal dapat digulir vertikal.
- Restoran diuji pada desktop 1280 px dan mobile 320 px: tidak ada horizontal overflow. Filter kategori menghasilkan 3 item makanan dan 2 minuman; pencarian “ayam” menghasilkan 1 item; tampilan daftar berfungsi; kartu yang tidak cocok benar-benar tersembunyi.
- Pada restoran, jumlah keranjang tetap 0 dan tombol checkout tetap nonaktif. Tidak ada item yang ditambahkan atau checkout yang dikirim.
- Halaman register tamu dan admin (dashboard serta pengelolaan tipe kamar) diuji pada 390 px; tidak ada horizontal overflow. Tabel admin berada dalam pembungkus responsif.
- Browser menerima `401` dari `GET /api/booking-vouchers.php?scope=restaurant` pada sesi tanpa login. Ini sesuai guard API untuk voucher akun tamu; client mengosongkan/menyembunyikan daftar voucher saat tidak terautentikasi. Tidak ada perubahan autentikasi atau database.
- Tidak dilakukan pengujian transaksi DOKU, submit booking, pembayaran, refund, upload, maupun penyimpanan form admin.

## 7. Masalah dan fitur yang belum dapat diverifikasi

- Skema tipe kamar tidak menyediakan field kapasitas maksimum tamu. Kapasitas tidak ditampilkan atau ditebak; menambahkannya memerlukan perubahan database yang berada di luar lingkup.
- Tarif pada modal berasal dari nilai `price_per_night` yang sudah tersimpan. Nilai tersebut tidak diubah; pihak hotel perlu memastikan tarif bisnis benar sebelum website dipublikasikan.
- Lima menu restoran belum mempunyai foto. Placeholder sudah diselaraskan, tetapi foto makanan asli masih perlu disediakan melalui panel admin.
- Pembayaran restoran lokal sedang dinonaktifkan; tombol checkout tetap nonaktif dan tidak diuji lebih lanjut.
- `admin/restaurant-orders.php` tidak dibuka melalui browser karena source menjalankan `UPDATE` expiry saat request halaman. Daftar status pesanan tidak diperiksa agar audit UI tidak mengubah data.
- Halaman invoice/status pembayaran memerlukan sesi tamu dan invoice valid; alur tersebut tidak disimulasikan. Login admin mengarahkan browser yang sudah memiliki sesi ke dashboard, sehingga form login tidak diuji ulang.
- Embed Google Maps menampilkan konten eksternal yang tidak dapat divalidasi penuh di browser lokal. Informasi alamat dan tautan Maps pada halaman tetap dipertahankan.
- Statistik pengunjung homepage menunjukkan nilai nol pada lingkungan yang diuji. Data sumber tidak diubah; validitas nilainya perlu dikonfirmasi pemilik.

## 8. Bukti tidak ada perubahan backend/database

- Perubahan Stage 6 terbatas pada template tampilan `index.php`/`restaurant.php`, `assets/app.js`, dan CSS.
- Tidak ada file `api/`, `includes/`, `config/`, database, atau migration yang diedit sebagai bagian dari tahap ini.
- Tidak ada migration, SQL tulis, perubahan order/booking/pembayaran/inventory, atau transaksi DOKU yang dijalankan. GET yang dibuka hanya memuat halaman aman; halaman daftar order restoran yang mempunyai update saat request sengaja dihindari.
- Worktree sudah memiliki perubahan Stage 5 sebelumnya, termasuk perubahan pada `database.sql` dan migration. Perubahan tersebut tidak disentuh pada Stage 6.

## 9. Kesimpulan dan langkah berikutnya

Redesign UI dalam lingkup frontend telah diterapkan dan regression check visual utama lulus. Sebelum hosting, konfirmasikan tarif kamar, sediakan foto menu asli, dan tentukan sumber kapasitas tamu. Pengujian end-to-end pembayaran, invoice, dan halaman order tetap memerlukan lingkungan fixture/approval yang sesuai dan tidak dilakukan pada tahap ini.
