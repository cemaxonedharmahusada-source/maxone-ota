<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';
guest_auth_no_store();
$guest = guest_auth_require_user($pdo);

$invoice = trim((string)($_GET['invoice'] ?? ''));
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    http_response_code(400);
    exit('Nomor reservasi tidak valid.');
}
$statement = $pdo->prepare(
    "SELECT b.invoice_number, b.room_name_snapshot, b.checkin, b.checkout, b.room_count, b.guests,
            b.room_preference, b.bed_preference, b.extra_bed, b.extra_bed_rate, b.special_requests,
            b.include_breakfast, b.breakfast_rate, b.transport_addon, b.transport_rate,
            b.transport_capacity, b.transport_pickup_name, b.transport_pickup_address, b.transport_pickup_time, b.transport_maps_pin,
            b.promo_code_snapshot, b.promo_discount_amount, b.amount,
            b.currency, b.payment_status, b.booking_status, b.payment_provider, b.provider_txn_id,
            b.paid_at, b.created_at, b.price_per_night, p.title AS current_room_name,
            g.full_name, g.email, g.phone
     FROM room_bookings b
     JOIN guest_accounts g ON g.id = b.guest_account_id
     LEFT JOIN promos p ON p.id = b.room_type_id
     WHERE b.invoice_number = ? AND b.guest_account_id = ?"
);
$statement->execute([$invoice, (int)$guest['id']]);
$booking = $statement->fetch();
if (!is_array($booking)) {
    http_response_code(404);
    exit('Tagihan tidak ditemukan.');
}
$hotelStatement = $pdo->query(
    'SELECT hotel_name, city, address, phone, landline, email, logo FROM settings WHERE id = 1'
);
$hotelIdentity = $hotelStatement->fetch();
if (!is_array($hotelIdentity)) {
    throw new RuntimeException('Identitas hotel belum tersedia untuk voucher booking.');
}

$isPaid = $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed';
$hasTransportPickupDetails = maxone_room_transport_has_pickup_details($booking);
$transportWhatsAppUrl = $isPaid && (int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails
    ? maxone_room_transport_whatsapp_url($booking, $hotelIdentity)
    : null;
$providerLabels = [
    'simulation' => 'Simulasi lokal (uji; bukan transaksi DOKU)',
    'doku_sandbox' => 'DOKU Sandbox',
    'doku_production' => 'DOKU',
    'legacy' => 'Metode pembayaran sebelumnya',
];
$providerLabel = $providerLabels[$booking['payment_provider']] ?? 'Pembayaran';
$nights = (int)(new DateTimeImmutable($booking['checkout']))->diff(new DateTimeImmutable($booking['checkin']))->days;
$roomName = (string)($booking['room_name_snapshot'] ?: $booking['current_room_name'] ?: 'Kamar');
$unitPrice = (int)$booking['price_per_night'];
$roomAmount = $unitPrice * $nights * (int)$booking['room_count'];
$breakfastAmount = (int)$booking['include_breakfast'] * (int)$booking['breakfast_rate'] * $nights * (int)$booking['guests'];
$extraBedAmount = (int)$booking['extra_bed'] * (int)$booking['extra_bed_rate'] * $nights * (int)$booking['room_count'];
$transportAmount = (int)$booking['transport_addon'] * (int)$booking['transport_rate'];
$promoDiscountAmount = (int)$booking['promo_discount_amount'];
$checkinDisplay = (new DateTimeImmutable($booking['checkin']))->format('d/m/Y');
$checkoutDisplay = (new DateTimeImmutable($booking['checkout']))->format('d/m/Y');
$paymentDateDisplay = (new DateTimeImmutable((string)($booking['paid_at'] ?: $booking['created_at'])))->format('d/m/Y H:i');
$guestPageTitle = 'Bill reservasi';
$guestBodyClass = 'room-document-page';
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card guest-account-shell-wide room-document" aria-labelledby="roomBillTitle">
  <div class="room-document-heading">
    <div class="room-document-heading-copy">
      <div class="room-document-brand">
        <?php if (trim((string)$hotelIdentity['logo']) !== ''): ?>
          <img class="room-document-logo" src="<?=h($hotelIdentity['logo'])?>" alt="<?=h($hotelIdentity['hotel_name'])?>">
        <?php endif; ?>
        <div>
          <p class="room-document-hotel-name"><?=h($hotelIdentity['hotel_name'])?></p>
          <?php if (trim((string)$hotelIdentity['address']) !== ''): ?><p class="room-document-hotel-contact"><?=nl2br(h($hotelIdentity['address']))?></p><?php endif; ?>
          <p class="room-document-hotel-contact">
            <?=h($hotelIdentity['city'])?>
            <?php if (trim((string)$hotelIdentity['phone']) !== ''): ?> · <?=h($hotelIdentity['phone'])?><?php endif; ?>
            <?php if (trim((string)$hotelIdentity['landline']) !== ''): ?> · <?=h($hotelIdentity['landline'])?><?php endif; ?>
            <?php if (trim((string)$hotelIdentity['email']) !== ''): ?> · <?=h($hotelIdentity['email'])?><?php endif; ?>
          </p>
        </div>
      </div>
      <div class="room-document-title">
        <p class="room-document-kicker">BUKTI RESERVASI</p>
        <h1 id="roomBillTitle">Voucher Reservasi Kamar</h1>
        <p class="room-document-subtitle">Ringkasan masa inap, detail tamu, dan pembayaran</p>
      </div>
    </div>
    <?php if ($isPaid): ?><span class="room-document-paid">CONFIRMED · LUNAS</span><?php else: ?><span class="room-document-pending">BELUM LUNAS</span><?php endif; ?>
  </div>
  <?php if ($isPaid && (int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails): ?>
    <section class="room-transport-whatsapp-notice" aria-labelledby="roomTransportNoticeTitle" role="status">
      <span class="room-transport-notice-kicker">PEMBAYARAN BERHASIL</span>
      <h2 id="roomTransportNoticeTitle">Lanjutkan konfirmasi penjemputan melalui WhatsApp</h2>
      <p>Permintaan penjemputan belum dikirim. Tekan tombol di bawah untuk meneruskan detail penjemputan ke reservasi hotel.</p>
      <?php if ($transportWhatsAppUrl !== null): ?>
        <a class="button" href="<?=h($transportWhatsAppUrl)?>" target="_blank" rel="noopener">Lanjutkan ke WhatsApp Reservasi <span aria-hidden="true">↗</span></a>
      <?php else: ?>
        <p>Nomor WhatsApp reservasi hotel belum tersedia. Silakan hubungi hotel melalui kontak pada kop invoice.</p>
      <?php endif; ?>
    </section>
  <?php endif; ?>
  <?php if (!$isPaid): ?>
    <p class="guest-account-message" role="status">Bill final hanya tersedia setelah pembayaran dikonfirmasi. Status saat ini: <?=h($booking['payment_status'])?>.</p>
  <?php else: ?>
    <div class="room-document-reference">
      <div><span>Nomor invoice</span><strong><?=h($booking['invoice_number'])?></strong></div>
      <div><span>Tanggal pembayaran</span><strong><?=h($paymentDateDisplay)?></strong></div>
    </div>
    <section class="room-document-section" aria-labelledby="roomGuestDetailsTitle">
      <h2 class="room-document-section-title" id="roomGuestDetailsTitle">Informasi tamu</h2>
      <dl class="room-document-details room-document-guest-details">
        <div><dt>Nama lengkap</dt><dd><?=h($booking['full_name'])?></dd></div>
        <div><dt>Email</dt><dd><?=h($booking['email'])?></dd></div>
        <div><dt>Nomor telepon</dt><dd><?=h($booking['phone'])?></dd></div>
      </dl>
    </section>
    <section class="room-document-section" aria-labelledby="roomReservationDetailsTitle">
      <h2 class="room-document-section-title" id="roomReservationDetailsTitle">Detail reservasi</h2>
      <dl class="room-document-details">
        <div><dt>Tipe kamar</dt><dd><?=h($roomName)?></dd></div>
        <div><dt>Tanggal menginap</dt><dd><?=h($checkinDisplay)?> – <?=h($checkoutDisplay)?> · <?=h($nights)?> malam</dd></div>
        <div><dt>Jumlah kamar</dt><dd><?=h($booking['room_count'])?></dd></div>
        <div><dt>Jumlah tamu</dt><dd><?=h($booking['guests'])?></dd></div>
        <div><dt>Pilihan bed</dt><dd><?=h(maxone_room_bed_preference_label($booking['bed_preference'] !== null ? (string)$booking['bed_preference'] : null))?></dd></div>
        <div><dt>Extra bed</dt><dd><?=$booking['extra_bed'] ? 'Ya' : 'Tidak'?></dd></div>
        <div><dt>Preferensi kamar</dt><dd><?=$booking['room_preference'] === 'smoking' ? 'Smoking' : 'Non-Smoking'?></dd></div>
        <?php if ((int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails): ?>
          <div><dt>Nama penjemputan</dt><dd><?=h($booking['transport_pickup_name'])?></dd></div>
          <?php if ((int)($booking['transport_capacity'] ?? 0) > 0): ?><div><dt>Kapasitas mobil</dt><dd>Maks. <?=(int)$booking['transport_capacity']?> orang</dd></div><?php endif; ?>
          <div><dt>Tanggal dan jam penjemputan</dt><dd><?=h($checkinDisplay)?> · <?=h(substr((string)$booking['transport_pickup_time'], 0, 5))?></dd></div>
          <div><dt>Alamat penjemputan</dt><dd><?=nl2br(h($booking['transport_pickup_address']))?></dd></div>
          <div><dt>Pin lokasi</dt><dd><a href="<?=h($booking['transport_maps_pin'])?>" target="_blank" rel="noopener">Buka lokasi penjemputan di Google Maps</a></dd></div>
        <?php endif; ?>
        <?php if ($booking['special_requests']): ?><div><dt>Permintaan khusus</dt><dd><?=nl2br(h($booking['special_requests']))?></dd></div><?php endif; ?>
      </dl>
    </section>
    <section class="room-document-section" aria-labelledby="roomPaymentDetailsTitle">
      <h2 class="room-document-section-title" id="roomPaymentDetailsTitle">Rincian pembayaran</h2>
      <div class="room-document-table-wrap">
        <table class="room-document-table">
        <thead><tr><th>Rincian</th><th>Detail</th><th class="room-document-number">Jumlah</th></tr></thead>
        <tbody>
          <tr>
            <td><?=h($roomName)?></td>
            <td><?=h($checkinDisplay)?> – <?=h($checkoutDisplay)?> · <?=h($nights)?> malam · <?=h($booking['room_count'])?> kamar · <?=h($booking['guests'])?> tamu<?= $unitPrice > 0 ? '<br>Rp ' . number_format($unitPrice, 0, ',', '.') . ' / kamar / malam × ' . h($nights) . ' malam × ' . h($booking['room_count']) . ' kamar' : '' ?></td>
            <td class="room-document-number">Rp <?=number_format($roomAmount, 0, ',', '.')?></td>
          </tr>
          <?php if ((int)$booking['include_breakfast'] === 1): ?>
            <tr>
              <td>Include Breakfast</td>
              <td>Rp <?=number_format((int)$booking['breakfast_rate'], 0, ',', '.')?> / tamu / malam × <?=h($booking['guests'])?> tamu × <?=h($nights)?> malam</td>
              <td class="room-document-number">Rp <?=number_format($breakfastAmount, 0, ',', '.')?></td>
            </tr>
          <?php else: ?>
            <tr>
              <td>Sarapan</td>
              <td>Tidak termasuk — paket Room Only</td>
              <td class="room-document-number">Rp 0</td>
            </tr>
          <?php endif; ?>
          <?php if ((int)$booking['extra_bed'] === 1): ?>
            <tr>
              <td>Extra bed</td>
              <td>Rp <?=number_format((int)$booking['extra_bed_rate'], 0, ',', '.')?> / kamar / malam × <?=h($booking['room_count'])?> kamar × <?=h($nights)?> malam</td>
              <td class="room-document-number">Rp <?=number_format($extraBedAmount, 0, ',', '.')?></td>
            </tr>
          <?php endif; ?>
          <?php if ((int)$booking['transport_addon'] === 1): ?>
            <tr>
              <td><?=$hasTransportPickupDetails ? 'Penjemputan satu arah ke hotel' : 'Antar-jemput pulang-pergi'?></td>
              <td><?=$hasTransportPickupDetails ? 'Surabaya · '.h($checkinDisplay).' pukul '.h(substr((string)$booking['transport_pickup_time'], 0, 5)) : 'Satu kali per booking'?></td>
              <td class="room-document-number">Rp <?=number_format($transportAmount, 0, ',', '.')?></td>
            </tr>
          <?php else: ?>
            <tr>
              <td>Antar-jemput</td>
              <td>Tidak ditambahkan pada booking ini</td>
              <td class="room-document-number">Rp 0</td>
            </tr>
          <?php endif; ?>
          <?php if ($promoDiscountAmount > 0): ?>
            <tr>
              <td>Diskon promo <?=h($booking['promo_code_snapshot'])?></td>
              <td>Potongan kode promo untuk subtotal kamar</td>
              <td class="room-document-number">−Rp <?=number_format($promoDiscountAmount, 0, ',', '.')?></td>
            </tr>
          <?php else: ?>
            <tr>
              <td>Potongan diskon</td>
              <td>Tidak ada promo yang diterapkan</td>
              <td class="room-document-number">Rp 0</td>
            </tr>
          <?php endif; ?>
        </tbody>
        <tfoot><tr><th colspan="2">Total dibayar</th><th class="room-document-number">Rp <?=number_format((int)$booking['amount'], 0, ',', '.')?></th></tr></tfoot>
        </table>
      </div>
    </section>
    <section class="room-document-section room-document-payment-section" aria-labelledby="roomPaymentMethodTitle">
      <h2 class="room-document-section-title" id="roomPaymentMethodTitle">Informasi pembayaran</h2>
      <dl class="room-document-details room-document-payment">
        <div><dt>Metode pembayaran</dt><dd><?=h($providerLabel)?></dd></div>
        <?php if ($booking['provider_txn_id'] !== null && $booking['provider_txn_id'] !== ''): ?>
          <div><dt>ID transaksi</dt><dd><?=h($booking['provider_txn_id'])?></dd></div>
        <?php endif; ?>
      </dl>
    </section>
    <?php if ($booking['payment_provider'] === 'simulation'): ?>
      <p class="room-document-test-note">Bill ini berasal dari simulasi lokal untuk pengujian. Bukan bukti pembayaran DOKU atau bukti transaksi uang sungguhan.</p>
    <?php elseif ($booking['payment_provider'] === 'doku_sandbox'): ?>
      <p class="room-document-test-note">Pembayaran dilakukan melalui DOKU Sandbox untuk pengujian. Bill ini bukan bukti pembayaran uang sungguhan.</p>
    <?php endif; ?>
  <?php endif; ?>
  <div class="room-document-actions">
    <?php if ($isPaid): ?><button class="button" type="button" onclick="window.print()">Download / Cetak Bukti Booking (PDF)</button><small class="room-document-print-help">Di dialog cetak browser, pilih “Save as PDF” atau “Simpan sebagai PDF” untuk menyimpan voucher sebagai PDF.</small><?php endif; ?>
    <a href="guest-profile.php">Kembali ke riwayat reservasi</a>
  </div>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
