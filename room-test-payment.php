<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';
guest_auth_no_store();
$guest = guest_auth_require_user($pdo);
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
$paymentConfig = require __DIR__ . '/config/payment.php';

$invoice = trim((string)($_GET['invoice'] ?? $_POST['invoice'] ?? ''));
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    http_response_code(400);
    exit('Nomor reservasi tidak valid.');
}

$bookingQuery = $pdo->prepare(
    "SELECT b.invoice_number, b.room_name_snapshot, b.checkin, b.checkout, b.room_count, b.guests,
            b.room_preference, b.bed_preference, b.extra_bed, b.extra_bed_rate, b.special_requests,
            b.include_breakfast, b.breakfast_rate, b.transport_addon, b.transport_rate,
            b.transport_capacity, b.transport_pickup_name, b.transport_pickup_address, b.transport_pickup_time, b.transport_maps_pin,
            b.promo_code_snapshot, b.promo_discount_amount, b.amount,
            b.payment_status, b.booking_status, b.payment_provider, b.payment_expires_at,
            p.title AS current_room_name
     FROM room_bookings b
     LEFT JOIN promos p ON p.id = b.room_type_id
     WHERE b.invoice_number = ? AND b.guest_account_id = ?"
);
$bookingQuery->execute([$invoice, (int)$guest['id']]);
$booking = $bookingQuery->fetch();
if (!is_array($booking)) {
    http_response_code(404);
    exit('Reservasi tidak ditemukan.');
}
if ($booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed') {
    header('Location: room-booking-bill.php?invoice=' . rawurlencode($invoice));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
    if ($paymentConfig['doku']['mode'] !== 'simulation' || $booking['payment_provider'] !== 'simulation') {
        http_response_code(409);
        $error = 'Pembayaran simulasi tidak aktif. Silakan gunakan metode pembayaran yang sedang dipilih hotel.';
    } elseif ($booking['payment_status'] !== 'pending') {
        http_response_code(409);
        $error = 'Reservasi ini tidak lagi menunggu pembayaran. Periksa riwayat reservasi Anda.';
    } else {
        try {
            $pdo->beginTransaction();
            $lock = $pdo->prepare(
                'SELECT payment_status, booking_status, payment_expires_at
                 FROM room_bookings WHERE invoice_number = ? AND guest_account_id = ? FOR UPDATE'
            );
            $lock->execute([$invoice, (int)$guest['id']]);
            $lockedBooking = $lock->fetch();
            if (!is_array($lockedBooking) || $lockedBooking['payment_status'] !== 'pending') {
                $pdo->rollBack();
                http_response_code(409);
                $error = 'Reservasi ini tidak lagi menunggu pembayaran.';
            } elseif (strtotime($lockedBooking['payment_expires_at'] . ' UTC') <= time()) {
                $pdo->prepare(
                    "UPDATE room_bookings SET payment_status = 'expired', booking_status = 'cancelled'
                     WHERE invoice_number = ? AND payment_status = 'pending'"
                )->execute([$invoice]);
                $pdo->commit();
                http_response_code(409);
                $error = 'Waktu pembayaran telah berakhir. Silakan mulai reservasi baru.';
            } else {
                $pdo->prepare(
                    "UPDATE room_bookings
                     SET payment_status = 'paid', booking_status = 'confirmed', paid_at = UTC_TIMESTAMP()
                     WHERE invoice_number = ? AND payment_status = 'pending'"
                )->execute([$invoice]);
                $pdo->commit();
                header('Location: room-booking-bill.php?invoice=' . rawurlencode($invoice));
                exit;
            }
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Local room payment simulation failed: ' . $e->getMessage());
            http_response_code(500);
            $error = 'Status pembayaran simulasi tidak dapat disimpan. Silakan coba lagi.';
        }
    }
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    http_response_code(405);
    exit('Metode permintaan tidak diizinkan.');
}

$canSimulate = $paymentConfig['doku']['mode'] === 'simulation'
    && $booking['payment_provider'] === 'simulation'
    && $booking['payment_status'] === 'pending'
    && strtotime($booking['payment_expires_at'] . ' UTC') > time();
$hasTransportPickupDetails = maxone_room_transport_has_pickup_details($booking);
$nights = (int)(new DateTimeImmutable($booking['checkout']))->diff(new DateTimeImmutable($booking['checkin']))->days;
$roomName = (string)($booking['room_name_snapshot'] ?: $booking['current_room_name'] ?: 'Kamar');
$breakfastAmount = (int)$booking['include_breakfast'] * (int)$booking['breakfast_rate'] * $nights * (int)$booking['guests'];
$extraBedAmount = (int)$booking['extra_bed'] * (int)$booking['extra_bed_rate'] * $nights * (int)$booking['room_count'];
$transportAmount = (int)$booking['transport_addon'] * (int)$booking['transport_rate'];
$guestPageTitle = 'Pembayaran simulasi';
$guestBodyClass = 'room-document-page';
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card guest-account-shell-wide room-document" aria-labelledby="roomPaymentTitle">
  <p class="guest-account-kicker">UJI ALUR RESERVASI</p>
  <h1 id="roomPaymentTitle">Pembayaran simulasi lokal</h1>
  <p class="guest-account-intro">Ini hanya menyelesaikan alur uji di website. Tidak ada pembayaran yang dikirim ke DOKU, bank, atau kartu, dan tidak ada uang yang ditagihkan.</p>
  <?php if ($error !== ''): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
  <dl class="room-document-details">
    <div><dt>Invoice</dt><dd><?=h($booking['invoice_number'])?></dd></div>
    <div><dt>Tipe kamar</dt><dd><?=h($roomName)?></dd></div>
    <div><dt>Menginap</dt><dd><?=h($booking['checkin'])?> – <?=h($booking['checkout'])?> · <?=h($nights)?> malam</dd></div>
    <div><dt>Jumlah kamar</dt><dd><?=h($booking['room_count'])?></dd></div>
    <div><dt>Jumlah tamu</dt><dd><?=h($booking['guests'])?></dd></div>
    <div><dt>Pilihan bed</dt><dd><?=h(maxone_room_bed_preference_label($booking['bed_preference'] !== null ? (string)$booking['bed_preference'] : null))?></dd></div>
    <div><dt>Extra bed</dt><dd><?=$booking['extra_bed'] ? 'Ya · Rp '.number_format($extraBedAmount, 0, ',', '.') : 'Tidak'?></dd></div>
    <div><dt>Preferensi kamar</dt><dd><?=$booking['room_preference'] === 'smoking' ? 'Smoking' : 'Non-Smoking'?></dd></div>
    <?php if ($booking['special_requests']): ?><div><dt>Permintaan khusus</dt><dd><?=nl2br(h($booking['special_requests']))?></dd></div><?php endif; ?>
    <div><dt>Paket kamar</dt><dd><?= (int)$booking['include_breakfast'] === 1 ? 'Include Breakfast · Rp '.number_format($breakfastAmount, 0, ',', '.') : 'Room Only' ?></dd></div>
    <?php if ((int)$booking['transport_addon'] === 1): ?>
      <div><dt><?=$hasTransportPickupDetails ? 'Penjemputan satu arah ke hotel' : 'Antar-jemput pulang-pergi'?></dt><dd>Rp <?=number_format($transportAmount, 0, ',', '.')?></dd></div>
      <?php if ($hasTransportPickupDetails): ?>
      <div><dt>Nama</dt><dd><?=h($booking['transport_pickup_name'])?></dd></div>
      <?php if ((int)($booking['transport_capacity'] ?? 0) > 0): ?><div><dt>Kapasitas mobil</dt><dd>Maks. <?=(int)$booking['transport_capacity']?> orang</dd></div><?php endif; ?>
      <div><dt>Tanggal dan jam penjemputan</dt><dd><?=h((new DateTimeImmutable($booking['checkin']))->format('d/m/Y'))?> · <?=h(substr((string)$booking['transport_pickup_time'], 0, 5))?></dd></div>
      <div><dt>Alamat penjemputan</dt><dd><?=nl2br(h($booking['transport_pickup_address']))?></dd></div>
      <div><dt>Pin lokasi</dt><dd><a href="<?=h($booking['transport_maps_pin'])?>" target="_blank" rel="noopener">Buka lokasi penjemputan di Google Maps</a></dd></div>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ((int)$booking['promo_discount_amount'] > 0): ?><div><dt>Diskon promo <?=h($booking['promo_code_snapshot'])?></dt><dd>−Rp <?=number_format((int)$booking['promo_discount_amount'], 0, ',', '.')?></dd></div><?php endif; ?>
    <div class="room-document-total"><dt>Total tagihan</dt><dd>Rp <?=number_format((int)$booking['amount'], 0, ',', '.')?></dd></div>
  </dl>
  <?php if ($canSimulate): ?>
    <form method="post" action="room-test-payment.php?invoice=<?=rawurlencode($invoice)?>">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="invoice" value="<?=h($invoice)?>">
      <button class="button" type="submit">Konfirmasi pembayaran uji &amp; lanjut ke bill</button>
    </form>
  <?php elseif ($booking['payment_status'] === 'pending'): ?>
    <p class="guest-account-message" role="status">Mode simulasi tidak aktif atau batas pembayaran telah berakhir. Tidak ada pembayaran yang diproses.</p>
  <?php endif; ?>
  <p class="room-document-actions"><a href="guest-profile.php">Lihat riwayat reservasi</a> · <a href="index.php#booking">Kembali ke reservasi</a></p>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
