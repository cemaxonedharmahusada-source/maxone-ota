<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';
require_once __DIR__ . '/includes/room-booking-access.php';
require_once __DIR__ . '/includes/room-booking-email.php';
guest_auth_no_store();
$guest = guest_auth_current_user($pdo);

$invoice = trim((string)($_GET['invoice'] ?? ''));
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    http_response_code(400);
    exit('Nomor reservasi tidak valid.');
}
$accessToken = is_string($_GET['access'] ?? null) ? (string)$_GET['access'] : '';
header('Referrer-Policy: no-referrer');
$statement = $pdo->prepare(
    'SELECT invoice_number, guest_account_id, guest_access_token_hash, amount, checkin, guests, adults, children, room_preference, bed_preference, extra_bed, extra_bed_rate, special_requests,
            include_breakfast, transport_addon, transport_vehicle, transport_capacity, transport_pickup_name, transport_pickup_whatsapp, transport_pickup_address,
            transport_pickup_time, transport_maps_pin, promo_code_snapshot,
            payment_status, booking_status, payment_provider, cancellation_status
     FROM room_bookings WHERE invoice_number = ?'
);
$statement->execute([$invoice]);
$booking = $statement->fetch();
if (!is_array($booking)
    || ($booking['guest_account_id'] !== null
        && ($guest === null || (int)$booking['guest_account_id'] !== (int)$guest['id']))
    || ($booking['guest_account_id'] === null && !maxone_room_booking_access_matches($booking, $accessToken))) {
    http_response_code(404);
    exit('Reservasi tidak ditemukan.');
}
if ($booking['payment_status'] === 'paid') {
    try {
        maxone_room_booking_send_confirmation_notifications($pdo, $invoice);
    } catch (Throwable $e) {
        error_log('Room booking confirmation notifications failed for ' . $invoice . ': ' . $e->getMessage());
    }
}
if ($booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed') {
    $billUrl = maxone_room_booking_bill_url(
        $invoice,
        $booking['guest_account_id'] === null ? $accessToken : null
    );
    header('Location: ' . $billUrl, true, 303);
    exit;
}

$statusLabels = [
    'paid' => 'PEMBAYARAN TERCATAT',
    'pending' => 'Menunggu konfirmasi pembayaran',
    'unknown' => 'Status pembayaran sedang direkonsiliasi',
    'failed' => 'Pembayaran gagal — booking dibatalkan',
    'expired' => 'Pembayaran kedaluwarsa — booking dibatalkan',
    'refunded' => 'Status refund tercatat dari provider',
];
$isPaid = $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed';
$isManualReview = $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'manual_review';
$isCancelled = $booking['cancellation_status'] === 'cancelled';
$isPending = !$isCancelled && in_array($booking['payment_status'], ['pending', 'unknown'], true);
$canCheckProviderStatus = in_array($booking['payment_status'], ['pending', 'unknown'], true)
    ? true
    : (!$isCancelled && in_array($booking['payment_status'], ['expired', 'failed'], true));
$shouldAutoCheckProviderStatus = in_array($booking['payment_status'], ['pending', 'unknown'], true);
$isSimulation = $booking['payment_provider'] === 'simulation';
$isDokuPending = $booking['payment_status'] === 'pending'
    && !$isCancelled
    && in_array($booking['payment_provider'], ['doku_sandbox', 'doku_production'], true);
$hasTransportPickupDetails = maxone_room_transport_has_pickup_details($booking);
$transportWhatsAppUrl = null;
if ($isPaid && (int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails) {
    $hotelIdentity = $pdo->query('SELECT hotel_name, address, phone FROM settings WHERE id=1')->fetch();
    if (!is_array($hotelIdentity)) {
        throw new RuntimeException('Identitas hotel belum tersedia untuk permintaan penjemputan.');
    }
    $transportWhatsAppUrl = maxone_room_transport_whatsapp_url(array_merge($booking, $guest ?? []), $hotelIdentity);
}
$guestPageTitle = 'Status pembayaran';
$guestBodyClass = 'room-document-page';
include __DIR__ . '/includes/guest-page-header.php';
?>
<?php if ($isDokuPending): $roomPendingInvoice = (string)$booking['invoice_number']; include __DIR__ . '/includes/room-pending-payment-modal.php'; unset($roomPendingInvoice); ?>
<?php endif; ?>
<section class="guest-account-card guest-account-shell-wide room-document" aria-labelledby="roomPaymentStatusTitle">
  <p class="guest-account-kicker">STATUS RESERVASI</p>
  <div class="room-document-heading">
    <div>
      <h1 id="roomPaymentStatusTitle">Status pembayaran</h1>
      <p class="guest-profile-email">Invoice <?=h($booking['invoice_number'])?></p>
    </div>
    <span class="<?=$isPaid ? 'room-document-paid' : (($isPending || $isManualReview) ? 'room-document-pending' : 'room-document-cancelled')?>" id="roomPaymentStatusBadge" role="status"><?=h($isCancelled ? 'PESANAN DIBATALKAN' : ($isManualReview ? 'LUNAS — MENUNGGU TINJAUAN MANUAL' : ($statusLabels[$booking['payment_status']] ?? 'Status tidak tersedia')))?></span>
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
    <div><dt>Tamu</dt><dd><?=h($booking['guests'])?> (<?=h($booking['adults'])?> dewasa · <?=h($booking['children'])?> anak)</dd></div>
    <?php if ($booking['bed_preference'] !== null): ?><div><dt>Pilihan bed</dt><dd><?=h(maxone_room_bed_preference_label((string)$booking['bed_preference']))?></dd></div><?php endif; ?>
    <?php if ($booking['extra_bed']): ?><div><dt>Extra bed</dt><dd>Ya · Rp <?=number_format((int)$booking['extra_bed_rate'], 0, ',', '.')?> / kamar / malam</dd></div><?php endif; ?>
    <?php if ($booking['room_preference'] === 'smoking'): ?><div><dt>Preferensi kamar</dt><dd>Smoking</dd></div><?php endif; ?>
    <?php if ($booking['special_requests']): ?><div><dt>Permintaan khusus</dt><dd><?=nl2br(h($booking['special_requests']))?></dd></div><?php endif; ?>
    <div><dt>Paket kamar</dt><dd><?= (int)$booking['include_breakfast'] === 1 ? 'Include Breakfast' : 'Room Only' ?></dd></div>
    <?php if ((int)$booking['transport_addon'] === 1): ?>
      <?php if ($hasTransportPickupDetails): ?>
        <div><dt>Layanan tambahan</dt><dd>Penjemputan satu arah ke hotel</dd></div>
        <?php if (!empty($booking['transport_vehicle'])): ?><div><dt>Kendaraan</dt><dd><?=h(ucfirst((string)$booking['transport_vehicle']))?></dd></div><?php endif; ?>
        <div><dt>Nama</dt><dd><?=h($booking['transport_pickup_name'])?></dd></div>
        <?php if (!empty($booking['transport_pickup_whatsapp'])): ?><div><dt>WhatsApp penjemputan</dt><dd><?=h($booking['transport_pickup_whatsapp'])?></dd></div><?php endif; ?>
        <?php if ((int)($booking['transport_capacity'] ?? 0) > 0): ?><div><dt>Kapasitas mobil</dt><dd>Maks. <?=(int)$booking['transport_capacity']?> orang<?=in_array((int)$booking['transport_capacity'],[4,13],true)?' dengan koper':' tanpa koper'?></dd></div><?php endif; ?>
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
    <?php if ($isCancelled && $booking['payment_status'] === 'paid'): ?>
      Booking dibatalkan; pembayaran tetap tercatat dan kewajiban refund harus ditangani manual.
    <?php elseif ($isCancelled && $booking['payment_status'] === 'unknown'): ?>
      Booking dibatalkan, tetapi pembayaran belum dapat dipastikan. Hold kamar dipertahankan sampai rekonsiliasi provider.
    <?php elseif ($isCancelled): ?>
      Pesanan dibatalkan. Status pembayaran tetap <?=h($booking['payment_status'])?>.
    <?php elseif ($isSimulation): ?>
      Pembayaran simulasi lokal; tidak ada transaksi DOKU atau uang yang ditagihkan.
    <?php elseif ($isManualReview): ?>
      Pembayaran telah diterima, tetapi reservasi menunggu pemeriksaan manual hotel. Booking belum dikonfirmasi; jangan melakukan pembayaran ulang.
    <?php elseif ($isPending): ?>
      Status akan diperiksa otomatis ke DOKU. Anda juga dapat menekan tombol cek status.
    <?php elseif ($isPaid): ?>
      Pembayaran telah dikonfirmasi.
    <?php elseif ($booking['payment_status'] === 'refunded'): ?>
      Provider melaporkan status refund. Status booking tidak diubah otomatis; hubungi hotel untuk penanganan.
    <?php elseif (in_array($booking['payment_status'], ['expired', 'failed'], true)): ?>
      Pembayaran gagal atau kedaluwarsa. Jika pembayaran sebenarnya berhasil, status akan ditangani melalui pemeriksaan manual.
    <?php else: ?>
      Status pembayaran belum dapat dipastikan.
    <?php endif; ?>
  </p>
  <?php if ($canCheckProviderStatus && !$isSimulation): ?>
    <form id="roomPaymentStatusForm" data-invoice="<?=h($booking['invoice_number'])?>" data-access="<?=h($accessToken)?>" data-csrf="<?=h(csrf())?>">
      <button class="button" type="submit" id="roomPaymentStatusButton">Cek Status Pembayaran</button>
    </form>
  <?php elseif ($isPending && $isSimulation): ?>
    <a class="button" href="room-test-payment.php?invoice=<?=rawurlencode($booking['invoice_number'])?><?= $accessToken !== '' ? '&amp;access='.rawurlencode($accessToken) : '' ?>">Lanjutkan simulasi pembayaran lokal</a>
  <?php elseif ($isPaid): ?>
    <a class="button" id="roomPaymentBillLink" href="<?=h(maxone_room_booking_bill_url((string)$booking['invoice_number'], $booking['guest_account_id'] === null ? $accessToken : null))?>">Cetak / Download Bukti Booking (PDF)</a>
  <?php endif; ?>
  <p class="room-document-actions"><?php if ($guest !== null): ?><a href="guest-profile.php">Riwayat reservasi</a><?php else: ?><a href="guest-login.php">Masuk untuk melihat riwayat reservasi</a><?php endif; ?> · <a href="index.php#booking">Kembali ke website</a></p>
</section>
<?php if ($canCheckProviderStatus && !$isSimulation): ?>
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
        body: JSON.stringify({invoice: form.dataset.invoice, access: form.dataset.access})
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) {
        throw new Error(result.code === 'payment_gateway_not_configured'
          ? 'Kredensial DOKU untuk mode transaksi booking ini belum tersedia.'
          : 'Status belum dapat diperiksa. Coba lagi beberapa saat.');
      }
      window.dispatchEvent(new CustomEvent('room-payment-status-updated', {
        detail: {...result, invoice: form.dataset.invoice}
      }));
      if (result.cancellation_status === 'cancelled' && result.payment_status === 'paid') {
        badge.className = 'room-document-cancelled';
        badge.textContent = 'PESANAN DIBATALKAN — PEMBAYARAN DITERIMA';
        bookingStatus.textContent = 'CANCELLED';
        message.textContent = 'Pembayaran diterima setelah booking dibatalkan. Hotel perlu memeriksa transaksi dan menangani refund secara manual.';
        form.hidden = true;
        return;
      }
      if (result.payment_status === 'paid' && result.booking_status === 'manual_review') {
        badge.className = 'room-document-pending';
        badge.textContent = 'LUNAS — MENUNGGU TINJAUAN MANUAL';
        bookingStatus.textContent = 'MANUAL_REVIEW';
        message.textContent = 'Pembayaran telah diterima, tetapi reservasi menunggu pemeriksaan manual hotel. Jangan melakukan pembayaran ulang.';
        form.hidden = true;
        return;
      }
      if (result.payment_status === 'paid' && result.booking_status === 'confirmed' && result.bill_url) {
        window.location.assign(result.bill_url);
        return;
      }
      if (result.payment_status === 'failed' || result.payment_status === 'expired') {
        badge.className = 'room-document-cancelled';
        badge.textContent = result.payment_status === 'expired'
          ? 'KEDALUWARSA — PESANAN DIBATALKAN'
          : 'GAGAL — PESANAN DIBATALKAN';
        bookingStatus.textContent = 'CANCELLED';
        message.textContent = 'Pembayaran gagal atau kedaluwarsa. Silakan buat reservasi baru.';
        form.hidden = true;
        return;
      }
      if (result.payment_status === 'refunded') {
        badge.className = 'room-document-cancelled';
        badge.textContent = 'STATUS REFUND TERCATAT DARI PROVIDER';
        bookingStatus.textContent = String(result.booking_status || '').toUpperCase();
        message.textContent = 'Provider melaporkan status refund. Status booking tidak diubah otomatis; hubungi hotel untuk penanganan.';
        form.hidden = true;
        return;
      }
      if (result.payment_status === 'unknown') {
        message.textContent = 'Status pembayaran belum diketahui. Transaksi sedang direkonsiliasi; jangan melakukan pembayaran baru.';
        return;
      }
      if (result.cancellation_status === 'cancelled') {
        message.textContent = 'Booking dibatalkan. Jika DOKU masih memproses transaksi, pembayaran yang terlambat akan ditinjau hotel.';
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
  window.addEventListener('room-pending-payment-cancelled', event => {
    if (event.detail.invoice !== form.dataset.invoice) return;
    badge.className = 'room-document-cancelled';
    badge.textContent = 'PESANAN DIBATALKAN';
    bookingStatus.textContent = 'CANCELLED';
    message.textContent = 'Pesanan berhasil dibatalkan. Jangan lanjutkan pembayaran di DOKU.';
  });
  if (<?= $shouldAutoCheckProviderStatus ? 'true' : 'false' ?>) {
    const timer = window.setInterval(() => {
      attempts += 1;
      if (attempts > 60 || form.hidden) {
        window.clearInterval(timer);
        return;
      }
      void checkStatus();
    }, 15000);
    void checkStatus();
  }
})();
</script>
<?php endif; ?>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
