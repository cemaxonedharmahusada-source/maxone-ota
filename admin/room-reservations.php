<?php
declare(strict_types=1);

require '../config.php';
require_once dirname(__DIR__) . '/includes/admin-permissions.php';
require_once dirname(__DIR__) . '/includes/room-booking.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';
maxone_admin_require_permission($pdo, 'room_bookings.view');
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once dirname(__DIR__) . '/includes/payment-config-loader.php';
$bookingPaymentConfig = maxone_load_payment_config(dirname(__DIR__));

$bookingStatusLabels = [
    'pending' => 'Menunggu pembayaran',
    'confirmed' => 'Terkonfirmasi',
    'manual_review' => 'Perlu tinjauan manual',
    'cancelled' => 'Dibatalkan',
];
$paymentStatusLabels = [
    'pending' => 'Menunggu pembayaran',
    'unknown' => 'Perlu rekonsiliasi',
    'paid' => 'Lunas',
    'failed' => 'Gagal',
    'expired' => 'Kedaluwarsa',
    'refunded' => 'Refund tercatat',
    'voided' => 'Dibatalkan provider',
];

$adminId = (int)$_SESSION['admin_id'];
$timezone = new DateTimeZone('Asia/Jakarta');
$todayDate = (new DateTimeImmutable('today', $timezone))->format('Y-m-d');
$minimumRescheduleDate = $todayDate;
$message = '';
$messageClass = 'info';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $actionValue = $_POST['action'] ?? '';
    $invoiceValue = $_POST['invoice'] ?? '';
    $newCheckinValue = $_POST['new_checkin'] ?? '';
    $newCheckoutValue = $_POST['new_checkout'] ?? '';
    $reasonValue = $_POST['reason'] ?? '';

    if ($actionValue !== 'reschedule'
        || !is_string($invoiceValue)
        || preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/D', $invoiceValue) !== 1
        || !is_string($newCheckinValue)
        || !is_string($newCheckoutValue)
        || !is_string($reasonValue)) {
        $message = 'Data reschedule tidak valid.';
        $messageClass = 'danger';
    } else {
        $reasonValue = trim($reasonValue);
        if (mb_strlen($reasonValue) > 160 || preg_match('/[\x00-\x1F\x7F]/', $reasonValue) === 1) {
            $message = 'Catatan reschedule terlalu panjang atau berisi karakter yang tidak valid.';
            $messageClass = 'danger';
        } else {
            $previousCheckin = '';
            $previousCheckout = '';
            try {
                $newDates = maxone_room_booking_reschedule_dates($newCheckinValue, $newCheckoutValue);
                $pdo->beginTransaction();
                $bookingLock = $pdo->prepare(
                    'SELECT id, room_type_id, invoice_number, room_count, guests, adults, include_breakfast,
                            transport_addon, transport_vehicle, extra_bed, checkin, checkout,
                            price_per_night, nightly_rates_json,
                            payment_status, booking_status, cancellation_status
                     FROM room_bookings WHERE invoice_number=? FOR UPDATE'
                );
                $bookingLock->execute([$invoiceValue]);
                $booking = $bookingLock->fetch(PDO::FETCH_ASSOC);
                if (!is_array($booking)) {
                    throw new DomainException('Reservasi tidak ditemukan.');
                }
                if ($booking['payment_status'] !== 'paid'
                    || $booking['booking_status'] !== 'confirmed'
                    || $booking['cancellation_status'] !== null) {
                    throw new DomainException('Reschedule hanya tersedia untuk reservasi lunas dan terkonfirmasi.');
                }
                if ((string)$booking['checkin'] < $todayDate) {
                    throw new DomainException('Reschedule hanya dapat dilakukan sampai tanggal check-in.');
                }

                $previousCheckin = (string)$booking['checkin'];
                $previousCheckout = (string)$booking['checkout'];
                $newCheckin = $newDates['checkin']->format('Y-m-d');
                $newCheckout = $newDates['checkout']->format('Y-m-d');
                if ($newCheckin === $previousCheckin && $newCheckout === $previousCheckout) {
                    throw new DomainException('Tanggal baru sama dengan jadwal reservasi saat ini.');
                }

                $quote = maxone_room_booking_quote(
                    $pdo,
                    (int)$booking['room_type_id'],
                    $newDates['checkin'],
                    $newDates['checkout'],
                    true,
                    (int)$booking['room_count'],
                    (int)$booking['guests'],
                    (bool)$booking['include_breakfast'],
                    (bool)$booking['transport_addon'],
                    (bool)$booking['extra_bed'],
                    (string)($booking['transport_vehicle'] ?? 'avanza'),
                    (int)$booking['adults'],
                    (int)$booking['id']
                );
                if (!$quote['adult_capacity_ok']) {
                    throw new DomainException('Kapasitas tamu dewasa tipe kamar tidak mencukupi untuk reservasi ini.');
                }
                if ((int)$quote['available_rooms'] < (int)$booking['room_count']) {
                    throw new DomainException('Kamar tidak tersedia untuk tanggal baru yang dipilih.');
                }

                $originalNightlyRates = maxone_room_booking_decode_nightly_rates(
                    is_string($booking['nightly_rates_json'] ?? null) ? $booking['nightly_rates_json'] : null
                );
                $originalNightlyBreakdown = maxone_room_booking_nightly_breakdown(
                    $previousCheckin,
                    $previousCheckout,
                    (int)$booking['room_count'],
                    (int)$booking['price_per_night'],
                    $originalNightlyRates
                );
                $roomAmount = array_sum(array_column($originalNightlyBreakdown, 'subtotal'));
                $roomAmountPerRoom = intdiv($roomAmount, (int)$booking['room_count']);
                $newNightCount = (int)$newDates['checkout']->diff($newDates['checkin'])->days;
                $baseNightlyRate = intdiv($roomAmountPerRoom, $newNightCount);
                $nightlyRateRemainder = $roomAmountPerRoom % $newNightCount;
                $rescheduledNightlyRates = [];
                for ($nightIndex = 0; $nightIndex < $newNightCount; $nightIndex++) {
                    $stayDate = $newDates['checkin']->modify('+' . $nightIndex . ' days')->format('Y-m-d');
                    $rescheduledNightlyRates[$stayDate] = $baseNightlyRate
                        + ($nightIndex < $nightlyRateRemainder ? 1 : 0);
                }
                $rescheduledNightlyRatesJson = json_encode(
                    $rescheduledNightlyRates,
                    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
                );
                $update = $pdo->prepare(
                    "UPDATE room_bookings
                     SET checkin=?, checkout=?, nightly_rates_json=?
                     WHERE id=? AND payment_status='paid' AND booking_status='confirmed'
                       AND cancellation_status IS NULL"
                );
                $update->execute([$newCheckin, $newCheckout, $rescheduledNightlyRatesJson, (int)$booking['id']]);
                if ($update->rowCount() !== 1) {
                    throw new RuntimeException('Status reservasi berubah sebelum reschedule disimpan.');
                }

                $auditReason = 'Jadwal diubah dari ' . $previousCheckin . '–' . $previousCheckout
                    . ' menjadi ' . $newCheckin . '–' . $newCheckout;
                if ($reasonValue !== '') {
                    $auditReason .= '. Catatan admin: ' . $reasonValue;
                }
                if (mb_strlen($auditReason) > 255) {
                    throw new InvalidArgumentException('Catatan reschedule terlalu panjang.');
                }
                $audit = $pdo->prepare(
                    "INSERT INTO room_booking_admin_audit
                     (room_booking_id, admin_id, action, previous_booking_status,
                      resulting_booking_status, reason, available_rooms, created_at)
                     VALUES (?, ?, 'reschedule', 'confirmed', 'confirmed', ?, ?, UTC_TIMESTAMP())"
                );
                $audit->execute([
                    (int)$booking['id'],
                    $adminId,
                    $auditReason,
                    max(0, (int)$quote['available_rooms']),
                ]);
                $pdo->commit();

                try {
                    $emailResults = maxone_room_booking_send_reschedule_email(
                        $pdo,
                        $invoiceValue,
                        $previousCheckin,
                        $previousCheckout
                    );
                    if ($emailResults['guest'] && $emailResults['hotel']) {
                        $message = 'Jadwal reservasi berhasil diperbarui dan email notifikasi telah dikirim kepada tamu dan email reservasi hotel.';
                        $messageClass = 'success';
                    } elseif ($emailResults['guest']) {
                        $message = 'Jadwal reservasi diperbarui dan email tamu terkirim, tetapi email reservasi hotel gagal dikirim. Periksa alamat email notifikasi hotel dan log server.';
                        $messageClass = 'warning';
                    } elseif ($emailResults['hotel']) {
                        $message = 'Jadwal reservasi diperbarui dan email reservasi hotel terkirim, tetapi email tamu gagal dikirim.';
                        $messageClass = 'warning';
                    } else {
                        $message = 'Jadwal reservasi diperbarui, tetapi email notifikasi kepada tamu dan email reservasi hotel gagal dikirim.';
                        $messageClass = 'warning';
                    }
                } catch (Throwable $e) {
                    error_log('Room booking reschedule email failed for ' . $invoiceValue . ': ' . $e->getMessage());
                    $message = 'Jadwal reservasi diperbarui, tetapi email notifikasi tidak dapat diproses. Periksa konfigurasi email dan log server.';
                    $messageClass = 'warning';
                }
            } catch (InvalidArgumentException|DomainException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $message = $e->getMessage();
                $messageClass = 'warning';
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Room booking reschedule failed for ' . $invoiceValue . ': ' . $e->getMessage());
                $message = 'Reschedule tidak dapat disimpan. Reservasi tidak diubah; periksa log aplikasi.';
                $messageClass = 'danger';
            }
        }
    }
}

$rawBookingStatus = $_GET['booking_status'] ?? '';
$selectedBookingStatus = is_string($rawBookingStatus) ? $rawBookingStatus : '';
if ($selectedBookingStatus !== '' && !array_key_exists($selectedBookingStatus, $bookingStatusLabels)) {
    $selectedBookingStatus = '';
}
$rawPaymentStatus = $_GET['payment_status'] ?? '';
$selectedPaymentStatus = is_string($rawPaymentStatus) ? $rawPaymentStatus : '';
if ($selectedPaymentStatus !== '' && !array_key_exists($selectedPaymentStatus, $paymentStatusLabels)) {
    $selectedPaymentStatus = '';
}
$rawSearchTerm = $_GET['q'] ?? '';
$searchTerm = is_string($rawSearchTerm) ? mb_substr(trim($rawSearchTerm), 0, 100) : '';
$rawHistoryPeriod = $_GET['period'] ?? '90_days';
$selectedHistoryPeriod = is_string($rawHistoryPeriod) && in_array($rawHistoryPeriod, ['90_days', 'all'], true)
    ? $rawHistoryPeriod
    : '90_days';
if ($searchTerm !== '') {
    $selectedHistoryPeriod = 'all';
}
$pageSize = 50;
$requestedPage = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT);
$currentPage = $requestedPage !== false && $requestedPage !== null && $requestedPage > 0
    ? $requestedPage
    : 1;

$conditions = [];
$params = [];
if ($selectedHistoryPeriod === '90_days') {
    $conditions[] = 'b.created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 90 DAY)';
}
if ($selectedBookingStatus !== '') {
    $conditions[] = 'b.booking_status=?';
    $params[] = $selectedBookingStatus;
}
if ($selectedPaymentStatus !== '') {
    $conditions[] = 'b.payment_status=?';
    $params[] = $selectedPaymentStatus;
}
if ($searchTerm !== '') {
    $conditions[] = '(b.invoice_number LIKE ? OR COALESCE(NULLIF(b.guest_name_snapshot, \'\'), g.full_name, \'\') LIKE ?
                      OR COALESCE(NULLIF(b.guest_email_snapshot, \'\'), g.email, \'\') LIKE ?
                      OR COALESCE(NULLIF(b.guest_phone_snapshot, \'\'), g.phone, \'\') LIKE ?)';
    $searchPattern = '%' . $searchTerm . '%';
    array_push($params, $searchPattern, $searchPattern, $searchPattern, $searchPattern);
}
$whereSql = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

$summary = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(payment_status IN ('pending', 'unknown')), 0) AS awaiting_payment,
            COALESCE(SUM(payment_status='paid' AND booking_status='confirmed'), 0) AS confirmed,
            COALESCE(SUM(booking_status='manual_review'), 0) AS manual_review
     FROM room_bookings"
)->fetch(PDO::FETCH_ASSOC);

$countQuery = $pdo->prepare(
    'SELECT COUNT(*)
     FROM room_bookings b
     LEFT JOIN guest_accounts g ON g.id=b.guest_account_id'
     . $whereSql
);
$countQuery->execute($params);
$matchingCount = (int)$countQuery->fetchColumn();
$totalPages = max(1, (int)ceil($matchingCount / $pageSize));
$currentPage = min($currentPage, $totalPages);
$offset = ($currentPage - 1) * $pageSize;

$reservationQuery = $pdo->prepare(
    "SELECT b.id, b.room_type_id, b.invoice_number, b.guest_name_snapshot, b.guest_email_snapshot, b.guest_phone_snapshot,
            b.room_name_snapshot, b.checkin, b.checkout, b.room_count, b.guests, b.adults, b.children,
            b.include_breakfast, b.transport_addon, b.transport_vehicle, b.extra_bed, b.amount, b.currency,
            b.booking_status, b.payment_status, b.cancellation_status, b.paid_at, b.created_at,
            b.special_requests, b.special_greetings_json,
            COALESCE(NULLIF(b.guest_name_snapshot,''), g.full_name, 'Tamu') AS display_guest_name,
            COALESCE(NULLIF(b.guest_email_snapshot,''), g.email, '') AS display_guest_email,
            COALESCE(NULLIF(b.guest_phone_snapshot,''), g.phone, '') AS display_guest_phone,
            COALESCE(NULLIF(b.room_name_snapshot,''), p.title, 'Tipe kamar') AS display_room_name
     FROM room_bookings b
     LEFT JOIN guest_accounts g ON g.id=b.guest_account_id
     LEFT JOIN promos p ON p.id=b.room_type_id"
     . $whereSql
     . ' ORDER BY b.created_at DESC, b.id DESC LIMIT ' . $pageSize . ' OFFSET ' . $offset
);
$reservationQuery->execute($params);
$reservations = $reservationQuery->fetchAll(PDO::FETCH_ASSOC);

$adminPageTitle = 'Reservasi Masuk';
include __DIR__ . '/layout-header.php';
?>
<section class="content-header">
  <div class="room-reservations-heading">
    <div>
      <span class="room-reservations-eyebrow"><i class="fas fa-calendar-check" aria-hidden="true"></i> OPERASIONAL FRONT OFFICE</span>
      <h1>Reservasi masuk</h1>
      <p class="text-muted mb-0">Lihat reservasi kamar dan jadwalkan ulang reservasi lunas yang terkonfirmasi.</p>
    </div>
    <a class="btn btn-outline-secondary room-reservations-refresh" href="room-reservations.php">
      <i class="fas fa-sync-alt" aria-hidden="true"></i><span>Perbarui data</span>
    </a>
  </div>
</section>
<section class="content">
  <?php if ($message !== ''): ?>
    <div class="alert alert-<?=h($messageClass)?>" role="<?=$messageClass === 'danger' ? 'alert' : 'status'?>"><?=h($message)?></div>
  <?php endif; ?>
  <div class="row room-reservations-summary">
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-info room-reservations-stat is-total">
        <div class="inner"><h3><?=number_format((int)($summary['total'] ?? 0))?></h3><p>Total reservasi</p><small>Seluruh riwayat kamar</small></div>
        <div class="icon"><i class="fas fa-calendar-alt" aria-hidden="true"></i></div>
      </div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-warning room-reservations-stat is-pending">
        <div class="inner"><h3><?=number_format((int)($summary['awaiting_payment'] ?? 0))?></h3><p>Belum terselesaikan</p><small>Menunggu pembayaran atau rekonsiliasi</small></div>
        <div class="icon"><i class="fas fa-clock" aria-hidden="true"></i></div>
      </div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-success room-reservations-stat is-paid">
        <div class="inner"><h3><?=number_format((int)($summary['confirmed'] ?? 0))?></h3><p>Lunas &amp; terkonfirmasi</p><small>Pembayaran berhasil</small></div>
        <div class="icon"><i class="fas fa-check-circle" aria-hidden="true"></i></div>
      </div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-secondary room-reservations-stat is-review">
        <div class="inner"><h3><?=number_format((int)($summary['manual_review'] ?? 0))?></h3><p>Perlu tinjauan manual</p><small>Periksa modul tinjauan booking</small></div>
        <div class="icon"><i class="fas fa-clipboard-check" aria-hidden="true"></i></div>
      </div>
    </div>
  </div>

  <div class="card room-reservations-history">
    <div class="card-header room-reservations-toolbar">
      <h2 class="h5">Daftar reservasi</h2>
      <form method="get" class="room-reservations-filter" aria-label="Cari dan filter reservasi">
        <div class="room-reservations-search">
          <label class="sr-only" for="reservationSearch">Cari invoice, nama, email, atau telepon</label>
          <input class="form-control" type="search" id="reservationSearch" name="q" value="<?=h($searchTerm)?>" maxlength="100" placeholder="Cari invoice, nama, email, atau telepon..." autocomplete="off">
        </div>
        <div>
          <label class="sr-only" for="reservationPeriod">Rentang riwayat</label>
          <select class="form-control" id="reservationPeriod" name="period">
            <option value="90_days" <?=$selectedHistoryPeriod==='90_days'?'selected':''?>>90 hari terakhir</option>
            <option value="all" <?=$selectedHistoryPeriod==='all'?'selected':''?>>Semua riwayat</option>
          </select>
        </div>
        <div>
          <label class="sr-only" for="bookingStatus">Status reservasi</label>
          <select class="form-control" id="bookingStatus" name="booking_status">
            <option value="">Semua status reservasi</option>
            <?php foreach ($bookingStatusLabels as $status => $label): ?>
              <option value="<?=h($status)?>" <?=$selectedBookingStatus===$status?'selected':''?>><?=h($label)?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label class="sr-only" for="paymentStatus">Status pembayaran</label>
          <select class="form-control" id="paymentStatus" name="payment_status">
            <option value="">Semua status pembayaran</option>
            <?php foreach ($paymentStatusLabels as $status => $label): ?>
              <option value="<?=h($status)?>" <?=$selectedPaymentStatus===$status?'selected':''?>><?=h($label)?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <button class="btn btn-primary" type="submit"><i class="fas fa-search" aria-hidden="true"></i><span>Cari</span></button>
      </form>
    </div>
    <div class="card-body room-reservations-body">
      <?php if ($reservations === []): ?>
        <div class="room-reservations-empty" role="status">
          <span><i class="fas fa-inbox" aria-hidden="true"></i></span>
          <strong><?=($searchTerm !== '' || $selectedBookingStatus !== '' || $selectedPaymentStatus !== '' || $selectedHistoryPeriod === 'all')
            ? 'Tidak ada reservasi yang cocok'
            : 'Belum ada reservasi dalam 90 hari terakhir'?></strong>
          <p><?=($searchTerm !== '' || $selectedBookingStatus !== '' || $selectedPaymentStatus !== '' || $selectedHistoryPeriod === 'all')
            ? 'Coba ubah kata pencarian atau filter status.'
            : 'Pilih Semua riwayat untuk melihat reservasi yang lebih lama.'?></p>
        </div>
      <?php else: ?>
        <?php
        $firstResult = $offset + 1;
        $lastResult = min($offset + count($reservations), $matchingCount);
        $pageQuery = [
            'q' => $searchTerm,
            'period' => $selectedHistoryPeriod,
            'booking_status' => $selectedBookingStatus,
            'payment_status' => $selectedPaymentStatus,
        ];
        ?>
        <div class="room-reservations-results">
          <span>Menampilkan <?=number_format($firstResult)?>–<?=number_format($lastResult)?> dari <?=number_format($matchingCount)?> reservasi</span>
          <span>Diurutkan dari yang terbaru</span>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle room-reservations-table">
            <thead>
              <tr>
                <th scope="col">Invoice / masuk</th>
                <th scope="col">Tamu</th>
                <th scope="col">Kamar / menginap</th>
                <th scope="col">Pembayaran</th>
                <th scope="col">Total</th>
                <th scope="col">Aksi</th>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($reservations as $reservation): ?>
                <?php
                $bookingStatus = (string)$reservation['booking_status'];
                $paymentStatus = (string)$reservation['payment_status'];
                $bookingBadge = $bookingStatus === 'confirmed'
                    ? 'success'
                    : ($bookingStatus === 'manual_review' ? 'warning' : ($bookingStatus === 'cancelled' ? 'secondary' : 'primary'));
                $paymentBadge = $paymentStatus === 'paid'
                    ? 'success'
                    : (in_array($paymentStatus, ['pending', 'unknown'], true) ? 'warning' : 'secondary');
                $canReschedule = $paymentStatus === 'paid'
                    && $bookingStatus === 'confirmed'
                    && $reservation['cancellation_status'] === null
                    && (string)$reservation['checkin'] >= $todayDate;
                $specialGreetings = maxone_room_booking_decode_special_greetings_snapshot(
                    is_string($reservation['special_greetings_json'] ?? null) ? $reservation['special_greetings_json'] : null
                );
                ?>
                <tr>
                  <td class="room-reservation-invoice">
                    <strong><?=h($reservation['invoice_number'])?></strong><br>
                    <small class="room-reservation-created-at"><i class="far fa-calendar-alt mr-1" aria-hidden="true"></i><?=h($reservation['created_at'])?></small>
                  </td>
                  <td>
                    <strong><?=h($reservation['display_guest_name'])?></strong><br>
                    <?php if ($reservation['display_guest_email'] !== ''): ?><small class="room-reservation-contact"><?=h($reservation['display_guest_email'])?></small><?php endif; ?>
                    <?php if ($reservation['display_guest_phone'] !== ''): ?><small class="room-reservation-contact"><?=h($reservation['display_guest_phone'])?></small><?php endif; ?>
                  </td>
                  <td class="room-reservation-room">
                    <strong><?=h($reservation['display_room_name'])?></strong><br>
                    <small><?=h($reservation['checkin'])?> – <?=h($reservation['checkout'])?></small><br>
                    <small><?=number_format((int)$reservation['room_count'])?> kamar · <?=number_format((int)$reservation['adults'])?> dewasa, <?=number_format((int)$reservation['children'])?> anak</small><br>
                    <small><?=!empty($reservation['include_breakfast']) ? 'With Breakfast' : 'Room Only'?><?=!empty($reservation['transport_addon']) ? ' · Pickup ' . h(ucfirst((string)$reservation['transport_vehicle'])) : ''?></small>
                    <?php if ($specialGreetings !== []): ?>
                      <small>Special Greetings: <?=implode(' · ', array_map(static fn(array $option): string => h($option['name']) . (trim((string)($option['note'] ?? '')) !== '' ? ' — Catatan: ' . h($option['note']) : ''), $specialGreetings))?></small>
                    <?php endif; ?>
                    <?php if (trim((string)($reservation['special_requests'] ?? '')) !== ''): ?>
                      <small class="room-reservation-request">Permintaan: <?=h($reservation['special_requests'])?></small>
                    <?php endif; ?>
                  </td>
                  <td>
                    <span class="badge badge-<?=$paymentBadge?> room-reservation-status-badge"><?=h($paymentStatusLabels[$paymentStatus] ?? $paymentStatus)?></span><br>
                    <span class="badge badge-<?=$bookingBadge?> room-reservation-status-badge mt-1"><?=h($bookingStatusLabels[$bookingStatus] ?? $bookingStatus)?></span>
                    <?php if ($reservation['paid_at'] !== null): ?><small class="room-reservation-paid-at">Dibayar <?=h($reservation['paid_at'])?></small><?php endif; ?>
                    <?php if (!empty($reservation['cancellation_status'])): ?><small class="room-reservation-request">Pembatalan: <?=h($reservation['cancellation_status'])?></small><?php endif; ?>
                  </td>
                  <td class="room-reservation-total"><strong>Rp <?=number_format((int)$reservation['amount'], 0, ',', '.')?></strong><small><?=h($reservation['currency'])?></small></td>
                  <td class="room-reservation-actions">
                    <?php if ($canReschedule): ?>
                      <details class="room-reservation-reschedule">
                        <summary class="btn btn-outline-primary btn-sm">Jadwalkan ulang</summary>
                        <form method="post">
                          <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                          <input type="hidden" name="action" value="reschedule">
                          <input type="hidden" name="invoice" value="<?=h($reservation['invoice_number'])?>">
                          <label for="rescheduleCheckin-<?= (int)$reservation['id'] ?>">Check-in baru</label>
                          <input class="form-control" type="date" id="rescheduleCheckin-<?= (int)$reservation['id'] ?>" name="new_checkin" value="<?=h($reservation['checkin'])?>" min="<?=h($minimumRescheduleDate)?>" required>
                          <label for="rescheduleCheckout-<?= (int)$reservation['id'] ?>">Check-out baru</label>
                          <input class="form-control" type="date" id="rescheduleCheckout-<?= (int)$reservation['id'] ?>" name="new_checkout" value="<?=h($reservation['checkout'])?>" min="<?=h($minimumRescheduleDate)?>" required>
                          <label for="rescheduleReason-<?= (int)$reservation['id'] ?>">Catatan admin (opsional)</label>
                          <textarea class="form-control" id="rescheduleReason-<?= (int)$reservation['id'] ?>" name="reason" maxlength="160" rows="2"></textarea>
                          <small class="text-muted">Nominal dibayar tetap; selisih harga ditangani terpisah.</small>
                          <button class="btn btn-primary" type="submit">Simpan &amp; kirim email</button>
                        </form>
                      </details>
                    <?php else: ?>
                      <small class="text-muted">Tersedia untuk reservasi lunas dan terkonfirmasi hingga tanggal check-in.</small>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php if ($totalPages > 1): ?>
          <nav class="room-reservations-pagination" aria-label="Halaman daftar reservasi">
            <a class="btn btn-outline-secondary <?=$currentPage <= 1 ? 'disabled' : ''?>"
               href="<?=h('room-reservations.php?' . http_build_query($pageQuery + ['page' => max(1, $currentPage - 1)]))?>"
               <?=$currentPage <= 1 ? 'aria-disabled="true" tabindex="-1"' : ''?>>Sebelumnya</a>
            <span>Halaman <?=number_format($currentPage)?> dari <?=number_format($totalPages)?></span>
            <a class="btn btn-outline-secondary <?=$currentPage >= $totalPages ? 'disabled' : ''?>"
               href="<?=h('room-reservations.php?' . http_build_query($pageQuery + ['page' => min($totalPages, $currentPage + 1)]))?>"
               <?=$currentPage >= $totalPages ? 'aria-disabled="true" tabindex="-1"' : ''?>>Berikutnya</a>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
