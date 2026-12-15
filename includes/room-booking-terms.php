<?php
declare(strict_types=1);

function maxone_room_booking_terms(): array
{
    return [
        'intro' => 'Dengan melanjutkan proses pembayaran dan menekan tombol "Pay Now", Anda selaku pemesan (Tamu) menyatakan berusia di atas 18 tahun, setuju, dan terikat pada ketentuan berikut:',
        'sections' => [
            [
                'title' => '1. Persyaratan Usia & Identitas Pemesan',
                'items' => [
                    ['lead' => '', 'text' => 'Pemesan dan/atau tamu yang melakukan check-in wajib berusia di atas 18 tahun dan cakap secara hukum.'],
                    ['lead' => '', 'text' => 'Tamu wajib menunjukkan kartu identitas resmi yang masih berlaku (KTP/Paspor/KITAS) beserta bukti konfirmasi pemesanan pada saat proses check-in. Pihak hotel berhak menolak proses check-in apabila tamu tidak memenuhi persyaratan usia atau gagal menunjukkan identitas yang sah.'],
                ],
            ],
            [
                'title' => '2. Konfirmasi & Pembayaran',
                'items' => [
                    ['lead' => '', 'text' => 'Pemesanan dianggap sah dan terkonfirmasi hanya setelah pembayaran penuh diterima oleh sistem pembayaran resmi hotel.'],
                    ['lead' => '', 'text' => 'Harga yang tertera sudah termasuk pajak pemerintah dan biaya layanan yang berlaku, kecuali dinyatakan lain pada rincian paket kamar.'],
                    ['lead' => '', 'text' => 'Apabila pembayaran tidak diselesaikan dalam batas waktu yang ditentukan pada halaman pembayaran, sistem berhak membatalkan pemesanan secara otomatis tanpa pemberitahuan terlebih dahulu.'],
                ],
            ],
            [
                'title' => '3. Ketentuan Check-In, Check-Out & Permintaan Khusus',
                'items' => [
                    ['lead' => 'Waktu Check-In:', 'text' => 'Mulai pukul 14.00 WIB.'],
                    ['lead' => 'Waktu Check-Out:', 'text' => 'Maksimal pukul 12.00 WIB.'],
                    ['lead' => 'Tipe Kamar (Smoking / Non-Smoking):', 'text' => 'Hotel menyediakan pilihan kamar smoking maupun non-smoking yang penetapannya bergantung pada ketersediaan kamar pada saat kedatangan (subject to availability).'],
                    ['lead' => 'Permintaan Khusus (Special Requests):', 'text' => 'Segala bentuk permintaan khusus tamu (seperti tipe tempat tidur, lantai tertentu, kamar bersebelahan, early check-in, atau late check-out) tidak dapat dijamin sepenuhnya dan bergantung pada ketersediaan kamar serta operasional hotel pada hari kedatangan (dapat dikenakan biaya tambahan jika berlaku).'],
                ],
            ],
            [
                'title' => '4. Kebijakan Pembatalan & Perubahan Jadwal (Refund & Reschedule)',
                'items' => [
                    ['lead' => 'Tarif Non-Refundable:', 'text' => 'Pemesanan bersifat tidak dapat dibatalkan, tidak dapat diuangkan kembali (non-refundable), tetapi dapat diubah tanggal menginapnya (reschedulable). Perubahan jadwal dapat dilakukan maksimal 24 jam (1x24 jam) sebelum jadwal check-in tanpa dikenakan biaya.'],
                    ['lead' => 'No-Show:', 'text' => 'Apabila tamu tidak hadir pada tanggal check-in tanpa pemberitahuan sebelumnya, pemesanan dianggap hangus dan seluruh pembayaran yang telah masuk tidak dapat dikembalikan.'],
                ],
            ],
            [
                'title' => '5. Peraturan Menginap & Keamanan',
                'items' => [
                    ['lead' => '', 'text' => 'Tamu yang memesan dan menempati kamar Non-Smoking dilarang keras merokok di dalam area kamar. Pelanggaran terhadap ketentuan ini akan dikenakan denda pembersihan (deep cleaning fee) sesuai tarif yang berlaku di hotel.'],
                    ['lead' => '', 'text' => 'Dilarang membawa hewan peliharaan, senjata tajam, bahan mudah terbakar, maupun barang-barang terlarang sesuai hukum Republik Indonesia ke dalam area hotel.'],
                    ['lead' => '', 'text' => 'Tamu bertanggung jawab penuh atas kerusakan atau kehilangan fasilitas kamar maupun properti hotel yang disebabkan oleh kelalaian tamu selama masa menginap.'],
                ],
            ],
            [
                'title' => '6. Keadaan Kahar (Force Majeure)',
                'items' => [
                    ['lead' => '', 'text' => 'Pihak hotel tidak bertanggung jawab atas kegagalan pemenuhan layanan akibat keadaan di luar kendali wajar seperti bencana alam, gangguan jaringan listrik/telekomunikasi nasional, wabah penyakit, atau kebijakan pemerintah yang berlaku mendadak.'],
                ],
            ],
            [
                'title' => '7. Perlindungan Data Pribadi',
                'items' => [
                    ['lead' => '', 'text' => 'Data pribadi yang Anda masukkan pada formulir pemesanan hanya digunakan untuk keperluan administrasi reservasi, verifikasi pembayaran, dan pelayanan tamu sesuai dengan peraturan perundang-undangan perlindungan data pribadi yang berlaku.'],
                ],
            ],
        ],
    ];
}

function maxone_room_booking_terms_plain_text(): array
{
    $terms = maxone_room_booking_terms();
    $lines = ['SYARAT & KETENTUAN PEMESANAN KAMAR', $terms['intro'], ''];
    foreach ($terms['sections'] as $section) {
        $lines[] = strtoupper($section['title']);
        foreach ($section['items'] as $item) {
            $prefix = $item['lead'] === '' ? '' : $item['lead'] . ' ';
            $lines[] = '- ' . $prefix . $item['text'];
        }
        $lines[] = '';
    }

    while ($lines !== [] && end($lines) === '') {
        array_pop($lines);
    }

    return $lines;
}
