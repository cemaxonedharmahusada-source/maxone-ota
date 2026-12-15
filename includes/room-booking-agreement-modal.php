<?php
require_once __DIR__ . '/room-booking-terms.php';
$bookingTerms = maxone_room_booking_terms();
$escapeBookingTerm = static fn(string $value): string => htmlspecialchars(
    $value,
    ENT_QUOTES | ENT_SUBSTITUTE,
    'UTF-8'
);
?>
<dialog class="booking-agreement-dialog" id="bookingAgreementDialog" aria-labelledby="bookingAgreementTitle">
  <header class="booking-agreement-header">
    <div>
      <h2 id="bookingAgreementTitle">SYARAT &amp; KETENTUAN PEMESANAN KAMAR</h2>
      <p>MAXONE Hotel Dharmahusada Surabaya</p>
    </div>
    <button class="booking-agreement-close" type="button" aria-label="Tutup syarat dan ketentuan" data-booking-agreement-close>×</button>
  </header>
  <div class="booking-agreement-content">
    <p><?= $escapeBookingTerm($bookingTerms['intro']) ?></p>
    <?php foreach ($bookingTerms['sections'] as $section): ?>
      <section>
        <h3><?= $escapeBookingTerm($section['title']) ?></h3>
        <ul>
          <?php foreach ($section['items'] as $item): ?>
            <li><?php if ($item['lead'] !== ''): ?><strong><?= $escapeBookingTerm($item['lead']) ?></strong> <?php endif; ?><?= $escapeBookingTerm($item['text']) ?></li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endforeach; ?>
  </div>
</dialog>
