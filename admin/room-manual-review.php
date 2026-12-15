<?php
declare(strict_types=1);

require '../config.php';
require_once dirname(__DIR__) . '/includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'room_booking.manual_review');
require_once dirname(__DIR__) . '/includes/room-booking.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';

$adminId = (int)$_SESSION['admin_id'];

$message = '';
$messageClass = 'info';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $invoice = trim((string)($_POST['invoice'] ?? ''));
    $decisionReason = trim((string)($_POST['reason'] ?? ''));
    if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/D', $invoice)
        || mb_strlen($decisionReason) < 5
        || mb_strlen($decisionReason) > 255) {
        $message = 'Invoice atau catatan keputusan tidak valid.';
        $messageClass = 'danger';
    } else {
        $referenceQuery = $pdo->prepare(
            'SELECT id, room_type_id, checkin, checkout, room_count, guests, adults, include_breakfast,
                    transport_addon, transport_vehicle, extra_bed, cancellation_status
             FROM room_bookings WHERE invoice_number=?'
        );
        $referenceQuery->execute([$invoice]);
        $reference = $referenceQuery->fetch();
        if (!is_array($reference)) {
            $message = 'Booking tidak ditemukan.';
            $messageClass = 'danger';
        } else {
            try {
                $pdo->beginTransaction();
                $availabilityError = null;
                $adultCapacityError = false;
                try {
                    $quote = maxone_room_booking_quote(
                        $pdo,
                        (int)$reference['room_type_id'],
                        new DateTimeImmutable((string)$reference['checkin'], new DateTimeZone('UTC')),
                        new DateTimeImmutable((string)$reference['checkout'], new DateTimeZone('UTC')),
                        true,
                        (int)$reference['room_count'],
                        (int)$reference['guests'],
                        (bool)$reference['include_breakfast'],
                        (bool)$reference['transport_addon'],
                        (bool)$reference['extra_bed'],
                        (string)($reference['transport_vehicle'] ?? 'avanza'),
                        (int)$reference['adults']
                    );
                    $availableRooms = (int)$quote['available_rooms'];
                    if (!$quote['adult_capacity_ok']) {
                        $availableRooms = 0;
                        $adultCapacityError = true;
                    }
                } catch (DomainException $e) {
                    $availableRooms = 0;
                    $availabilityError = $e->getMessage();
                }

                $bookingLock = $pdo->prepare(
                    'SELECT id, invoice_number, room_type_id, checkin, checkout, room_count, adults,
                            payment_status, booking_status, cancellation_status
                     FROM room_bookings WHERE id=? FOR UPDATE'
                );
                $bookingLock->execute([(int)$reference['id']]);
                $booking = $bookingLock->fetch();
                if (!is_array($booking)
                    || $booking['invoice_number'] !== $invoice
                    || (int)$booking['room_type_id'] !== (int)$reference['room_type_id']
                    || $booking['checkin'] !== $reference['checkin']
                    || $booking['checkout'] !== $reference['checkout']
                    || (int)$booking['room_count'] !== (int)$reference['room_count']
                    || (int)$booking['adults'] !== (int)$reference['adults']) {
                    throw new RuntimeException('Data booking berubah selama pemeriksaan kapasitas.');
                }
                if ($booking['payment_status'] !== 'paid' || $booking['booking_status'] !== 'manual_review') {
                    throw new DomainException('Booking tidak lagi berada dalam antrean pembayaran berhasil yang perlu ditinjau.');
                }
                if ($booking['cancellation_status'] === 'cancelled') {
                    throw new DomainException('Booking yang sudah dibatalkan tidak dapat dikonfirmasi.');
                }

                if ($availableRooms < (int)$booking['room_count']) {
                    $audit = $pdo->prepare(
                        "INSERT INTO room_booking_admin_audit
                         (room_booking_id, admin_id, action, previous_booking_status,
                          resulting_booking_status, reason, available_rooms, created_at)
                         VALUES (?, ?, 'confirm_denied_capacity', 'manual_review', 'manual_review', ?, ?, UTC_TIMESTAMP())"
                    );
                    $audit->execute([
                        $booking['id'],
                        $adminId,
                        $decisionReason,
                        max(0, $availableRooms),
                    ]);
                    $pdo->commit();
                    $message = $adultCapacityError
                        ? 'Jumlah tamu dewasa melebihi kapasitas tipe kamar. Booking tetap dalam tinjauan manual.'
                        : ($availabilityError === null
                            ? 'Kapasitas kamar tidak mencukupi. Booking tetap dalam tinjauan manual.'
                            : 'Kapasitas kamar tidak dapat diverifikasi. Booking tetap dalam tinjauan manual.');
                    $messageClass = 'warning';
                } else {
                    $update = $pdo->prepare(
                        "UPDATE room_bookings
                         SET booking_status='confirmed', manual_review_reason=NULL,
                             confirmation_email_sent_at=NULL, confirmation_email_claimed_at=NULL
                         WHERE id=? AND payment_status='paid' AND booking_status='manual_review'
                           AND cancellation_status IS NULL"
                    );
                    $update->execute([(int)$booking['id']]);
                    if ($update->rowCount() !== 1) {
                        throw new RuntimeException('Status booking berubah sebelum konfirmasi.');
                    }
                    $audit = $pdo->prepare(
                        "INSERT INTO room_booking_admin_audit
                         (room_booking_id, admin_id, action, previous_booking_status,
                          resulting_booking_status, reason, available_rooms, created_at)
                         VALUES (?, ?, 'confirm', 'manual_review', 'confirmed', ?, ?, UTC_TIMESTAMP())"
                    );
                    $audit->execute([
                        $booking['id'],
                        $adminId,
                        $decisionReason,
                        $availableRooms,
                    ]);
                    $pdo->commit();
                    try {
                        maxone_room_booking_send_confirmation_notifications($pdo, $invoice);
                        $message = 'Booking berhasil dikonfirmasi; email voucher tamu dan notifikasi hotel telah diproses.';
                        $messageClass = 'success';
                    } catch (Throwable $e) {
                        error_log('Room booking confirmation notifications failed for ' . $invoice . ': ' . $e->getMessage());
                        $message = 'Booking berhasil dikonfirmasi, tetapi email belum berhasil dikirim. Periksa konfigurasi SMTP lalu buka ulang bukti booking untuk mencoba kembali.';
                        $messageClass = 'warning';
                    }
                }
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if ($e instanceof DomainException) {
                    $message = $e->getMessage();
                    $messageClass = 'warning';
                } else {
                    error_log('Room manual review failed for ' . $invoice . ': ' . $e->getMessage());
                    $message = 'Keputusan tidak dapat diproses. Booking tidak diubah; periksa log aplikasi.';
                    $messageClass = 'danger';
                }
            }
        }
    }
}

$reviewQuery = $pdo->query(
    "SELECT b.invoice_number, b.amount, b.checkin, b.checkout, b.room_count, b.payment_status,
            b.booking_status, b.paid_at, b.payment_expires_at, b.manual_review_reason,
            b.include_breakfast, b.transport_addon, b.transport_vehicle, b.transport_pickup_name, b.transport_pickup_whatsapp,
            COALESCE(NULLIF(b.guest_name_snapshot,''),g.full_name) AS full_name,
            COALESCE(NULLIF(b.guest_email_snapshot,''),g.email) AS email,
            b.room_name_snapshot
     FROM room_bookings b
     LEFT JOIN guest_accounts g ON g.id=b.guest_account_id
     WHERE b.booking_status='manual_review'
     ORDER BY b.paid_at ASC, b.created_at ASC"
);
$reviewBookings = $reviewQuery->fetchAll();
$adminPageTitle = 'Tinjauan Booking Kamar';
include __DIR__ . '/layout-header.php';
?>
<section class="content-header">
  <h1>Tinjauan booking kamar</h1>
  <p class="text-muted">Periksa pembayaran terlambat dan anomali transaksi sebelum mengambil keputusan.</p>
</section>
<?php if ($message !== ''): ?>
  <div class="alert alert-<?=h($messageClass)?>" role="status"><?=h($message)?></div>
<?php endif; ?>
<?php if (!$reviewBookings): ?>
  <div class="alert alert-info">Tidak ada booking yang menunggu tinjauan manual.</div>
<?php else: ?>
  <div class="table-responsive">
    <table class="table table-striped align-middle">
      <thead>
        <tr>
          <th>Invoice / Tamu</th><th>Pembayaran</th><th>Menginap</th><th>Waktu</th><th>Alasan</th><th>Keputusan admin</th>
        </tr>
      </thead>
      <tbody>
      <?php foreach ($reviewBookings as $booking): ?>
        <tr>
          <td>
            <strong><?=h($booking['invoice_number'])?></strong><br>
            <?=h($booking['full_name'])?><br>
            <small><?=h($booking['email'])?></small><br>
            <small><?=h($booking['room_name_snapshot'] ?? 'Tipe kamar')?></small><br>
            <small><?=!empty($booking['include_breakfast']) ? 'With Breakfast' : 'Room Only'?></small>
            <?php if (!empty($booking['transport_addon'])): ?><br><small>Penjemputan <?=h(ucfirst((string)($booking['transport_vehicle'] ?? '')) ?: 'kendaraan lama')?>: <?=h($booking['transport_pickup_name'] ?? 'Detail tersedia')?></small><?php if (!empty($booking['transport_pickup_whatsapp'])): ?><br><small>WhatsApp penjemputan: <?=h($booking['transport_pickup_whatsapp'])?></small><?php endif; ?><?php endif; ?>
          </td>
          <td>Rp <?=number_format((int)$booking['amount'], 0, ',', '.')?><br>
            <small><?=h($booking['payment_status'])?></small></td>
          <td><?=h($booking['checkin'])?> – <?=h($booking['checkout'])?><br>
            <small><?=number_format((int)$booking['room_count'])?> kamar</small></td>
          <td>
            Dibayar (UTC): <?=h($booking['paid_at'] ?? 'Belum tercatat')?><br>
            Hold expiry (UTC): <?=h($booking['payment_expires_at'])?>
          </td>
          <td><?=h($booking['manual_review_reason'] ?? 'Tidak ada keterangan')?></td>
          <td>
            <?php if ($booking['payment_status'] === 'paid'): ?>
              <form method="post" class="d-grid gap-2">
                <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                <input type="hidden" name="invoice" value="<?=h($booking['invoice_number'])?>">
                <label class="form-label" for="reason-<?=h($booking['invoice_number'])?>">Catatan keputusan</label>
                <textarea class="form-control" id="reason-<?=h($booking['invoice_number'])?>" name="reason" minlength="5" maxlength="255" required></textarea>
                <button class="btn btn-primary" type="submit">Periksa kapasitas &amp; konfirmasi</button>
              </form>
            <?php else: ?>
              <span class="text-warning">Pembayaran belum tercatat lunas; konfirmasi dinonaktifkan.</span>
            <?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>
<?php include __DIR__ . '/layout-footer.php'; ?>
