<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';
guest_auth_no_store();
$guest = guest_auth_current_user($pdo);
if ($guest === null) {
    header('Location: guest-login.php');
    exit;
}

$invoice = trim((string)($_GET['invoice'] ?? ''));
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    http_response_code(400);
    exit('Nomor reservasi tidak valid.');
}
$statement = $pdo->prepare(
    'SELECT invoice_number, amount, checkin, room_preference, bed_preference, extra_bed, extra_bed_rate, special_requests,
            include_breakfast, transport_addon, transport_capacity, transport_pickup_name, transport_pickup_address,
            transport_pickup_time, transport_maps_pin, promo_code_snapshot,
            payment_status, booking_status, payment_provider
     FROM room_bookings WHERE invoice_number = ? AND guest_account_id = ?'
);
$statement->execute([$invoice, (int)$guest['id']]);
$booking = $statement->fetch();
if (!is_array($booking)) {
    http_response_code(404);
    exit('Reservasi tidak ditemukan.');
}

$statusLabels = [
    'paid' => 'LUNAS — booking terkonfirmasi',
    'pending' => 'Menunggu konfirmasi pembayaran',
    'failed' => 'Pembayaran gagal — booking dibatalkan',
    'expired' => 'Pembayaran kedaluwarsa — booking dibatalkan',
    'refunded' => 'Pembayaran dikembalikan — booking dibatalkan',
];
$isPaid = $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed';
$isPending = $booking['payment_status'] === 'pending';
$isSimulation = $booking['payment_provider'] === 'simulation';
$hasTransportPickupDetails = maxone_room_transport_has_pickup_details($booking);
$transportWhatsAppUrl = null;
if ($isPaid && (int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails) {
    $hotelIdentity = $pdo->query('SELECT hotel_name, address, phone FROM settings WHERE id=1')->fetch();
    if (!is_array($hotelIdentity)) {
        throw new RuntimeException('Identitas hotel belum tersedia untuk permintaan penjemputan.');
    }
    $transportWhatsAppUrl = maxone_room_transport_whatsapp_url(array_merge($booking, $guest), $hotelIdentity);
}
$guestPageTitle = 'Status pembayaran';
$guestBodyClass = 'room-document-page';
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card guest-account-shell-wide room-document" aria-labelledby="roomPaymentStatusTitle">
  <p class="guest-account-kicker">STATUS RESERVASI</p>
  <div class="room-document-heading">
    <div>
      <h1 id="roomPaymentStatusTitle">Status pembayaran</h1>
      <p class="guest-profile-email">Invoice <?=h($booking['invoice_number'])?></p>
    </div>
    <span class="<?=$isPaid ? 'room-document-paid' : ($isPending ? 'room-document-pending' : 'room-document-cancelled')?>" id="roomPaymentStatusBadge" role="status"><?=h($statusLabels[$booking['payment_status']] ?? 'Status tidak tersedia')?></span>
  </div>
  <?php if ($isPaid && (int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails): ?>
    <section class="room-transport-whatsapp-notice" aria-labelledby="roomTransportNoticeTitle" role="status">
      <span class="room-transport-notice-kicker">PEMBAYARAN BERHASIL</span>
      <h2 id="roomTransportNoticeTitle">Lanjutkan konfirmasi penjemputan melalui WhatsApp</h2>
      <p>Permintaan penjemputan belum dikirim. Tekan tombol di bawah untuk meneruskan detail penjemputan ke reservasi hotel.</p>
      <?php if ($transportWhatsAppUrl !== null): ?>
        <a class="button" href="<?=h($transportWhatsAppUrl)?>" target="_blank" rel="noopener">Lanjutkan ke WhatsApp Reservasi <span aria-hidden="true">↗</span></a>
      <?php else: ?>
        <p>Nomor WhatsApp reservasi hotel belum tersedia. Silakan hubungi hotel melalui kontak pada invoice.</p>
      <?php endif; ?>
    </section>
  <?php endif; ?>
  <dl class="room-document-details">
    <div><dt>Invoice</dt><dd><?=h($booking['invoice_number'])?></dd></div>
    <div><dt>Total</dt><dd>Rp <?=number_format((int)$booking['amount'], 0, ',', '.')?></dd></div>
    <div><dt>Pilihan bed</dt><dd><?=h(maxone_room_bed_preference_label($booking['bed_preference'] !== null ? (string)$booking['bed_preference'] : null))?></dd></div>
    <div><dt>Extra bed</dt><dd><?=$booking['extra_bed'] ? 'Ya · Rp '.number_format((int)$booking['extra_bed_rate'], 0, ',', '.').' / kamar / malam' : 'Tidak'?></dd></div>
    <div><dt>Preferensi kamar</dt><dd><?=$booking['room_preference'] === 'smoking' ? 'Smoking' : 'Non-Smoking'?></dd></div>
    <?php if ($booking['special_requests']): ?><div><dt>Permintaan khusus</dt><dd><?=nl2br(h($booking['special_requests']))?></dd></div><?php endif; ?>
    <div><dt>Paket kamar</dt><dd><?= (int)$booking['include_breakfast'] === 1 ? 'Include Breakfast' : 'Room Only' ?></dd></div>
    <?php if ((int)$booking['transport_addon'] === 1): ?>
      <?php if ($hasTransportPickupDetails): ?>
        <div><dt>Layanan tambahan</dt><dd>Penjemputan satu arah ke hotel</dd></div>
        <div><dt>Nama</dt><dd><?=h($booking['transport_pickup_name'])?></dd></div>
        <?php if ((int)($booking['transport_capacity'] ?? 0) > 0): ?><div><dt>Kapasitas mobil</dt><dd>Maks. <?=(int)$booking['transport_capacity']?> orang</dd></div><?php endif; ?>
        <div><dt>Tanggal dan jam penjemputan</dt><dd><?=h((new DateTimeImmutable($booking['checkin']))->format('d/m/Y'))?> · <?=h(substr((string)$booking['transport_pickup_time'], 0, 5))?></dd></div>
        <div><dt>Alamat penjemputan</dt><dd><?=nl2br(h($booking['transport_pickup_address']))?></dd></div>
        <div><dt>Pin lokasi</dt><dd><a href="<?=h($booking['transport_maps_pin'])?>" target="_blank" rel="noopener">Buka lokasi penjemputan di Google Maps</a></dd></div>
      <?php else: ?>
        <div><dt>Layanan tambahan</dt><dd>Antar-jemput pulang-pergi</dd></div>
      <?php endif; ?>
    <?php endif; ?>
    <?php if ($booking['promo_code_snapshot']): ?><div><dt>Kode promo</dt><dd><?=h($booking['promo_code_snapshot'])?></dd></div><?php endif; ?>
    <div class="room-document-total"><dt>Status booking</dt><dd id="roomBookingStatus"><?=h(strtoupper((string)$booking['booking_status']))?></dd></div>
  </dl>
  <p id="roomPaymentStatusMessage" class="guest-account-intro" aria-live="polite">
    <?php if ($isSimulation): ?>
      Pembayaran simulasi lokal; tidak ada transaksi DOKU atau uang yang ditagihkan.
    <?php elseif ($isPending): ?>
      Status akan diperiksa otomatis ke DOKU. Anda juga dapat menekan tombol cek status.
    <?php elseif ($isPaid): ?>
      Pembayaran telah dikonfirmasi.
    <?php elseif ($booking['payment_status'] === 'refunded'): ?>
      Pembayaran telah dikembalikan dan booking dibatalkan.
    <?php else: ?>
      Pembayaran tidak berhasil. Stok kamar sudah dilepas.
    <?php endif; ?>
  </p>
  <?php if ($isPending && !$isSimulation): ?>
    <form id="roomPaymentStatusForm" data-invoice="<?=h($booking['invoice_number'])?>" data-csrf="<?=h(csrf())?>">
      <button class="button" type="submit" id="roomPaymentStatusButton">Cek Status Pembayaran</button>
    </form>
  <?php elseif ($isPending && $isSimulation): ?>
    <a class="button" href="room-test-payment.php?invoice=<?=rawurlencode($booking['invoice_number'])?>">Lanjutkan simulasi pembayaran lokal</a>
  <?php elseif ($isPaid): ?>
    <a class="button" id="roomPaymentBillLink" href="room-booking-bill.php?invoice=<?=rawurlencode($booking['invoice_number'])?>">Cetak / Download Bukti Booking (PDF)</a>
  <?php endif; ?>
  <p class="room-document-actions"><a href="guest-profile.php">Riwayat reservasi</a> · <a href="index.php#booking">Kembali ke website</a></p>
</section>
<?php if ($isPending && !$isSimulation): ?>
<script>
(() => {
  const form = document.getElementById('roomPaymentStatusForm');
  const button = document.getElementById('roomPaymentStatusButton');
  const badge = document.getElementById('roomPaymentStatusBadge');
  const bookingStatus = document.getElementById('roomBookingStatus');
  const message = document.getElementById('roomPaymentStatusMessage');
  let busy = false;
  let attempts = 0;
  const checkStatus = async () => {
    if (busy) return;
    busy = true;
    button.disabled = true;
    message.textContent = 'Memeriksa status terbaru ke DOKU...';
    try {
      const response = await fetch('api/room-booking-status.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          'Accept': 'application/json',
          'X-CSRF-Token': form.dataset.csrf
        },
        body: JSON.stringify({invoice: form.dataset.invoice})
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) {
        throw new Error(result.code === 'payment_gateway_not_configured'
          ? 'Kredensial DOKU untuk mode transaksi booking ini belum tersedia.'
          : 'Status belum dapat diperiksa. Coba lagi beberapa saat.');
      }
      if (result.payment_status === 'paid' && result.booking_status === 'confirmed' && result.bill_url) {
        window.location.assign(result.bill_url);
        return;
      }
      if (result.payment_status === 'failed' || result.payment_status === 'expired') {
        badge.className = 'room-document-cancelled';
        badge.textContent = result.payment_status === 'expired'
          ? 'KEDALUWARSA — BOOKING DIBATALKAN'
          : 'GAGAL — BOOKING DIBATALKAN';
        bookingStatus.textContent = 'CANCELLED';
        message.textContent = 'Pembayaran gagal atau kedaluwarsa. Stok kamar telah dilepas; silakan buat reservasi baru.';
        form.hidden = true;
        return;
      }
      if (result.payment_status === 'refunded') {
        badge.className = 'room-document-cancelled';
        badge.textContent = 'DANA DIKEMBALIKAN — BOOKING DIBATALKAN';
        bookingStatus.textContent = 'CANCELLED';
        message.textContent = 'Pembayaran telah dikembalikan dan booking dibatalkan.';
        form.hidden = true;
        return;
      }
      message.textContent = 'Pembayaran masih menunggu konfirmasi DOKU.';
    } catch (error) {
      message.textContent = error instanceof Error ? error.message : 'Status belum dapat diperiksa.';
    } finally {
      busy = false;
      button.disabled = false;
    }
  };
  form.addEventListener('submit', event => {
    event.preventDefault();
    void checkStatus();
  });
  const timer = window.setInterval(() => {
    attempts += 1;
    if (attempts > 12 || form.hidden) {
      window.clearInterval(timer);
      return;
    }
    void checkStatus();
  }, 15000);
  void checkStatus();
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
