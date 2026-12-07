# MAXONE Hotel Dharmahusada — OTA Landing Page

Landing page PHP responsif dengan tema tropical glassmorphism. Fitur yang tersedia:
- Hero section dan direct room booking request
- Promo / special offers
- Company profile
- Showcase fasilitas
- Gallery foto
- Google Maps location dan tautan Google Reviews
- Order transportasi via WhatsApp
- Order makanan/minuman restoran via WhatsApp
- Responsive desktop, tablet, dan mobile

## Menjalankan di XAMPP
1. Extract folder `maxone-ota` ke `C:\xampp\htdocs\`.
2. Buka XAMPP Control Panel lalu Start **Apache**.
3. Akses `http://localhost/maxone-ota/`.

## Konfigurasi sebelum digunakan
Edit bagian `$hotel` di `index.php`:
- `phone`: nomor WhatsApp reservasi format internasional, contoh `+6281234567890`.
- `address`: alamat lengkap hotel.
- `maps_query`: nama/alamat yang akan dipakai Google Maps.
- Ganti `reservation@example.com` dengan email reservasi yang benar.

Ganti foto URL Unsplash di `index.php` dengan foto resmi hotel agar identitas dan fasilitas sesuai kondisi aktual. Teks promo, fasilitas, foto, alamat, nomor WhatsApp, dan tautan dapat diedit langsung di `index.php`.

## Catatan fitur
Ini adalah front-end OTA untuk satu properti. Form booking, transport, dan restaurant mengirim detail permintaan ke WhatsApp hotel; belum terhubung ke PMS/channel manager, inventori kamar real-time, payment gateway, atau POS restoran. Google Maps ditampilkan menggunakan embed pencarian lokasi dan tautan ulasan Google.
