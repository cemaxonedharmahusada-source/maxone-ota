<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';
require_once __DIR__ . '/includes/room-booking-access.php';
require_once __DIR__ . '/includes/room-booking-terms.php';
guest_auth_no_store();
$guest = guest_auth_current_user($pdo);
header('Referrer-Policy: no-referrer');

$invoice = trim((string)($_GET['invoice'] ?? ''));
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    http_response_code(400);
    exit('Nomor reservasi tidak valid.');
}
$statement = $pdo->prepare(
    "SELECT b.invoice_number, b.room_name_snapshot, b.checkin, b.checkout, b.room_count, b.guests, b.adults, b.children,
            b.room_preference, b.bed_preference, b.extra_bed, b.extra_bed_rate, b.special_requests,
            b.include_breakfast, b.breakfast_rate, b.breakfast_guest_count,
            b.transport_addon, b.transport_vehicle, b.transport_rate,
            b.transport_capacity, b.transport_pickup_name, b.transport_pickup_whatsapp, b.transport_pickup_address, b.transport_pickup_time, b.transport_maps_pin,
            b.special_greetings_json, b.nightly_rates_json,
            b.promo_code_snapshot, b.promo_discount_amount, b.amount,
            b.currency, b.payment_status, b.booking_status, b.payment_provider, b.provider_txn_id,
            b.paid_at, b.created_at, b.price_per_night, p.title AS current_room_name,
            b.guest_account_id, b.guest_access_token_hash,
            COALESCE(NULLIF(b.guest_name_snapshot, ''), g.full_name) AS full_name,
            COALESCE(NULLIF(b.guest_email_snapshot, ''), g.email) AS email,
            COALESCE(NULLIF(b.guest_phone_snapshot, ''), g.phone) AS phone
     FROM room_bookings b
     LEFT JOIN guest_accounts g ON g.id = b.guest_account_id
     LEFT JOIN promos p ON p.id = b.room_type_id
     WHERE b.invoice_number = ?"
);
$statement->execute([$invoice]);
$booking = $statement->fetch();
if (!is_array($booking)
    || ($booking['guest_account_id'] !== null
        && ($guest === null || (int)$booking['guest_account_id'] !== (int)$guest['id']))
    || ($booking['guest_account_id'] === null
        && !maxone_room_booking_access_matches($booking, is_string($_GET['access'] ?? null) ? $_GET['access'] : ''))) {
    http_response_code(404);
    exit('Tagihan tidak ditemukan.');
}
$accessToken = $booking['guest_account_id'] === null ? (string)$_GET['access'] : null;
$hotelStatement = $pdo->query(
    'SELECT hotel_name, city, address, phone, landline, email FROM settings WHERE id = 1'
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
$nightlyBreakdown = maxone_room_booking_nightly_breakdown(
    (string)$booking['checkin'],
    (string)$booking['checkout'],
    max(1, (int)$booking['room_count']),
    (int)$booking['price_per_night'],
    maxone_room_booking_decode_nightly_rates(
        is_string($booking['nightly_rates_json'] ?? null) ? $booking['nightly_rates_json'] : null
    )
);
$roomName = (string)($booking['room_name_snapshot'] ?: $booking['current_room_name'] ?: 'Kamar');
$roomAmount = array_sum(array_column($nightlyBreakdown, 'subtotal'));
$breakfastGuestCount = max(0, (int)$booking['breakfast_guest_count']);
$breakfastAmount = (int)$booking['include_breakfast'] * (int)$booking['breakfast_rate'] * $nights * $breakfastGuestCount;
$extraBedAmount = (int)$booking['extra_bed'] * (int)$booking['extra_bed_rate'] * $nights * (int)$booking['room_count'];
$transportAmount = (int)$booking['transport_addon'] * (int)$booking['transport_rate'];
$specialGreetings = maxone_room_booking_decode_special_greetings_snapshot(
    is_string($booking['special_greetings_json'] ?? null) ? $booking['special_greetings_json'] : null
);
$promoDiscountAmount = (int)$booking['promo_discount_amount'];
$checkinDisplay = (new DateTimeImmutable($booking['checkin']))->format('d/m/Y');
$checkoutDisplay = (new DateTimeImmutable($booking['checkout']))->format('d/m/Y');
$bookingDateDisplay = (new DateTimeImmutable((string)$booking['created_at']))->format('d/m/Y H:i');
$paymentDateDisplay = (new DateTimeImmutable((string)($booking['paid_at'] ?: $booking['created_at'])))->format('d/m/Y H:i');
$bookingTerms = maxone_room_booking_terms();
$cancellationItems = [];
foreach ($bookingTerms['sections'] as $termSection) {
    if (strpos($termSection['title'], 'Kebijakan Pembatalan') !== false) {
        $cancellationItems = $termSection['items'];
    }
}
$guestPageTitle = 'Bill reservasi';
$guestBodyClass = 'room-document-page room-voucher-page';
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card guest-account-shell-wide room-document" aria-labelledby="roomBillTitle">
  <div class="room-document-heading">
    <div class="room-document-heading-copy">
      <div class="room-document-brand">
        <img class="room-document-logo" src="assets/images/maxone-invoice-email-logo.png" alt="<?=h($hotelIdentity['hotel_name'])?>">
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
        <p class="room-document-kicker">E-VOUCHER · BUKTI RESERVASI</p>
        <h1 id="roomBillTitle">Voucher Reservasi Kamar</h1>
        <p class="room-document-subtitle">Tunjukkan voucher ini saat check-in di hotel.</p>
      </div>
    </div>
    <?php if ($isPaid): ?><span class="room-document-paid">CONFIRMED · LUNAS</span><?php else: ?><span class="room-document-pending">BELUM LUNAS</span><?php endif; ?>
  </div>
  <?php if ($isPaid && (int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails): ?>
    <section class="room-transport-whatsapp-notice" aria-labelledby="roomTransportNoticeTitle" role="status">
      <span class="room-transport-notice-kicker"><span class="room-transport-notice-check" aria-hidden="true">✓</span> PEMBAYARAN BERHASIL</span>
      <h2 id="roomTransportNoticeTitle">Lanjutkan konfirmasi penjemputan melalui WhatsApp</h2>
      <p>Permintaan penjemputan belum dikirim. Tekan tombol di bawah untuk meneruskan detail penjemputan ke reservasi hotel.</p>
      <?php if ($transportWhatsAppUrl !== null): ?>
        <a class="button" href="<?=h($transportWhatsAppUrl)?>" target="_blank" rel="noopener"><span class="room-transport-whatsapp-icon" aria-hidden="true">↗</span> Kirim Detail Penjemputan</a>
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
      <div><span>Tanggal pemesanan</span><strong><?=h($bookingDateDisplay)?></strong></div>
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
        <div><dt>Tipe dan jumlah kamar</dt><dd><?=h($roomName)?> · <?=h($booking['room_count'])?> kamar</dd></div>
        <div><dt>Rencana harga</dt><dd><?= (int)$booking['include_breakfast'] === 1 ? 'Include Breakfast' : 'Room Only' ?></dd></div>
        <div><dt>Tanggal menginap</dt><dd><?=h($checkinDisplay)?> · Check-in mulai 14.00 WIB</dd></div>
        <div><dt>Check-out</dt><dd><?=h($checkoutDisplay)?> · Maksimal 12.00 WIB · <?=h($nights)?> malam</dd></div>
        <div><dt>Jumlah tamu</dt><dd><?=h($booking['guests'])?></dd></div>
        <div><dt>Dewasa dan anak</dt><dd><?=h($booking['adults'])?> dewasa · <?=h($booking['children'])?> anak</dd></div>
        <?php if ($booking['bed_preference'] !== null): ?><div><dt>Pilihan bed</dt><dd><?=h(maxone_room_bed_preference_label((string)$booking['bed_preference']))?></dd></div><?php endif; ?>
        <?php if ($booking['extra_bed']): ?><div><dt>Extra bed</dt><dd>Ya</dd></div><?php endif; ?>
        <?php if (in_array($booking['room_preference'], ['smoking', 'non_smoking'], true)): ?><div><dt>Preferensi kamar</dt><dd><?= $booking['room_preference'] === 'smoking' ? 'Smoking' : 'Non-Smoking' ?></dd></div><?php endif; ?>
        <?php if ((int)$booking['transport_addon'] === 1 && $hasTransportPickupDetails): ?>
          <?php if (!empty($booking['transport_vehicle'])): ?><div><dt>Kendaraan</dt><dd><?=h(ucfirst((string)$booking['transport_vehicle']))?></dd></div><?php endif; ?>
          <div><dt>Nama penjemputan</dt><dd><?=h($booking['transport_pickup_name'])?></dd></div>
          <?php if (!empty($booking['transport_pickup_whatsapp'])): ?><div><dt>WhatsApp penjemputan</dt><dd><?=h($booking['transport_pickup_whatsapp'])?></dd></div><?php endif; ?>
          <?php if ((int)($booking['transport_capacity'] ?? 0) > 0): ?><div><dt>Kapasitas mobil</dt><dd>Maks. <?=(int)$booking['transport_capacity']?> orang<?=in_array((int)$booking['transport_capacity'],[4,13],true)?' dengan koper':' tanpa koper'?></dd></div><?php endif; ?>
          <div><dt>Tanggal dan jam penjemputan</dt><dd><?=h($checkinDisplay)?> · <?=h(substr((string)$booking['transport_pickup_time'], 0, 5))?></dd></div>
          <div><dt>Alamat penjemputan</dt><dd><?=nl2br(h($booking['transport_pickup_address']))?></dd></div>
          <div><dt>Pin lokasi</dt><dd><a href="<?=h($booking['transport_maps_pin'])?>" target="_blank" rel="noopener">Buka lokasi penjemputan di Google Maps</a></dd></div>
        <?php endif; ?>
        <?php if ($specialGreetings !== []): ?>
          <div><dt>Special Greetings</dt><dd><?=implode(' · ', array_map(static fn(array $option): string => h($option['name']) . (trim((string)($option['note'] ?? '')) !== '' ? ' — Catatan: ' . h($option['note']) : ''), $specialGreetings))?></dd></div>
        <?php endif; ?>
        <?php if ($booking['special_requests']): ?><div><dt>Permintaan khusus</dt><dd><?=nl2br(h($booking['special_requests']))?></dd></div><?php endif; ?>
      </dl>
    </section>
    <section class="room-document-section" aria-labelledby="roomNightlyBreakdownTitle">
      <h2 class="room-document-section-title" id="roomNightlyBreakdownTitle">Rincian kamar per malam</h2>
      <p class="room-document-breakdown-note">Tarif yang tercantum adalah harga per kamar per malam sesuai reservasi.</p>
      <div class="room-document-table-wrap">
        <table class="room-document-table room-document-nightly-table">
          <thead><tr><th>Tanggal malam</th><th>Tarif per kamar</th><th>Jumlah kamar</th><th class="room-document-number">Subtotal malam</th></tr></thead>
          <tbody>
            <?php foreach ($nightlyBreakdown as $night): ?>
              <tr>
                <td><?=h($night['date'])?></td>
                <td>Rp <?=number_format((int)$night['price_per_room'], 0, ',', '.')?> / kamar</td>
                <td><?=h($night['room_count'])?></td>
                <td class="room-document-number">Rp <?=number_format((int)$night['subtotal'], 0, ',', '.')?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
          <tfoot><tr><th colspan="3">Subtotal kamar · <?=h($nights)?> malam</th><th class="room-document-number">Rp <?=number_format($roomAmount, 0, ',', '.')?></th></tr></tfoot>
        </table>
      </div>
    </section>
    <section class="room-document-section" aria-labelledby="roomPaymentDetailsTitle">
      <h2 class="room-document-section-title" id="roomPaymentDetailsTitle">Rincian pembayaran</h2>
      <div class="room-document-table-wrap">
        <table class="room-document-table">
        <thead><tr><th>Rincian</th><th>Detail</th><th class="room-document-number">Jumlah</th></tr></thead>
        <tbody>
          <tr>
            <td><?=h($roomName)?></td>
            <td><?=h($checkinDisplay)?> – <?=h($checkoutDisplay)?> · <?=h($nights)?> malam · <?=h($booking['room_count'])?> kamar · <?=h($booking['guests'])?> tamu<br>Tarif setiap malam tercantum pada rincian kamar di atas.</td>
            <td class="room-document-number">Rp <?=number_format($roomAmount, 0, ',', '.')?></td>
          </tr>
          <?php if ((int)$booking['include_breakfast'] === 1): ?>
            <tr>
              <td>Include Breakfast</td>
              <td>Rp <?=number_format((int)$booking['breakfast_rate'], 0, ',', '.')?> / porsi / malam × <?=h($breakfastGuestCount)?> porsi × <?=h($nights)?> malam</td>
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
              <td><?=$hasTransportPickupDetails ? 'Penjemputan '.h(ucfirst((string)($booking['transport_vehicle'] ?? 'kendaraan lama'))) : 'Antar-jemput pulang-pergi'?></td>
              <td><?=$hasTransportPickupDetails ? 'Surabaya · '.h($checkinDisplay).' pukul '.h(substr((string)$booking['transport_pickup_time'], 0, 5)).' · maks. '.h((string)$booking['transport_capacity']).' orang'.(in_array((int)$booking['transport_capacity'],[4,13],true)?' dengan koper':' tanpa koper') : 'Satu kali per booking'?></td>
              <td class="room-document-number">Rp <?=number_format($transportAmount, 0, ',', '.')?></td>
            </tr>
          <?php else: ?>
            <tr>
              <td>Antar-jemput</td>
              <td>Tidak ditambahkan pada booking ini</td>
              <td class="room-document-number">Rp 0</td>
            </tr>
          <?php endif; ?>
          <?php foreach ($specialGreetings as $option): ?>
            <tr>
              <td>Special Greetings · <?=h($option['name'])?></td>
              <td>Rp <?=number_format($option['price'], 0, ',', '.')?> / kamar × <?=h($option['quantity'])?> kamar<?=trim((string)($option['note'] ?? '')) !== '' ? '<br>Catatan: ' . h($option['note']) : ''?></td>
              <td class="room-document-number">Rp <?=number_format($option['amount'], 0, ',', '.')?></td>
            </tr>
          <?php endforeach; ?>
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
    <section class="room-document-section room-document-policy" aria-labelledby="roomCancellationPolicyTitle">
      <h2 class="room-document-section-title" id="roomCancellationPolicyTitle">Kebijakan pembatalan dan no-show</h2>
      <ul>
        <?php foreach ($cancellationItems as $item): ?>
          <li><?= $item['lead'] !== '' ? '<strong>' . h($item['lead']) . '</strong> ' : '' ?><?=h($item['text'])?></li>
        <?php endforeach; ?>
      </ul>
    </section>
    <?php if ($booking['payment_provider'] === 'simulation'): ?>
      <p class="room-document-test-note">Bill ini berasal dari simulasi lokal untuk pengujian. Bukan bukti pembayaran DOKU atau bukti transaksi uang sungguhan.</p>
    <?php elseif ($booking['payment_provider'] === 'doku_sandbox'): ?>
      <p class="room-document-test-note">Pembayaran dilakukan melalui DOKU Sandbox untuk pengujian. Bill ini bukan bukti pembayaran uang sungguhan.</p>
    <?php endif; ?>
  <?php endif; ?>
  <div class="room-document-actions">
    <?php if ($isPaid): ?><button class="button" type="button" onclick="window.print()">Download / Cetak Bukti Booking (PDF)</button><small class="room-document-print-help">Di dialog cetak browser, pilih “Save as PDF” atau “Simpan sebagai PDF” untuk menyimpan voucher sebagai PDF.</small><?php endif; ?>
    <?php if ($guest !== null): ?><a href="guest-profile.php#guest-bookings">Kembali ke Profil Anda &gt; Booking</a><?php else: ?><a href="index.php#booking">Kembali ke website</a><?php endif; ?>
  </div>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
