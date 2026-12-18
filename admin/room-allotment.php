<?php
declare(strict_types=1);

require '../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
require_once __DIR__ . '/../includes/room-allotment.php';
maxone_admin_require_permission($pdo, 'room_inventory.manage');

$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('today', $timezone);
$currentMonth = (int)$today->format('n');
$currentYear = (int)$today->format('Y');
$roomTypes = $pdo->query(
    'SELECT id, title, inventory_count, price_per_night
     FROM promos WHERE is_available=1 ORDER BY sort_order, id'
)->fetchAll(PDO::FETCH_ASSOC);
$auditRoomTypes = $pdo->query('SELECT id, title FROM promos ORDER BY sort_order, id')
    ->fetchAll(PDO::FETCH_ASSOC);
$roomTypeIds = array_fill_keys(array_map(
    static fn(array $roomType): int => (int)$roomType['id'],
    $roomTypes
), true);
$auditRoomTypeIds = array_fill_keys(array_map(
    static fn(array $roomType): int => (int)$roomType['id'],
    $auditRoomTypes
), true);

$requestedMonth = filter_var($_POST['month'] ?? $_GET['month'] ?? null, FILTER_VALIDATE_INT);
$month = $requestedMonth !== false && $requestedMonth !== null && $requestedMonth >= 1 && $requestedMonth <= 12
    ? $requestedMonth
    : $currentMonth;
$requestedYear = filter_var($_POST['year'] ?? $_GET['year'] ?? null, FILTER_VALIDATE_INT);
$year = $requestedYear !== false && $requestedYear !== null && $requestedYear >= 2000 && $requestedYear <= 2100
    ? $requestedYear
    : $currentYear;
$requestedRoomTypeId = filter_var(
    $_POST['room_type_id'] ?? $_GET['room_type_id'] ?? null,
    FILTER_VALIDATE_INT
);
$selectedRoomTypeId = $requestedRoomTypeId !== false
    && $requestedRoomTypeId !== null
    && isset($roomTypeIds[$requestedRoomTypeId])
        ? (int)$requestedRoomTypeId
        : (int)($roomTypes[0]['id'] ?? 0);
$selectedRoomType = null;
foreach ($roomTypes as $roomType) {
    if ((int)$roomType['id'] === $selectedRoomTypeId) {
        $selectedRoomType = $roomType;
        break;
    }
}

$message = '';
$messageClass = 'info';
$bulkSubmitted = false;
$bulkWeekdaysInvalid = false;
$bulkFormValues = [
    'date_from' => '',
    'date_through' => '',
    'apply_units' => false,
    'bulk_units_total' => '',
    'apply_price' => false,
    'bulk_price' => '',
    'apply_stop_sell' => false,
    'bulk_stop_sell' => '0',
];
$bulkWeekdays = [1, 2, 3, 4, 5, 6, 7];
$flash = $_SESSION['admin_flash'] ?? null;
if (is_array($flash)) {
    unset($_SESSION['admin_flash']);
    $message = is_string($flash['message'] ?? null) ? $flash['message'] : '';
    $messageClass = in_array($flash['class'] ?? '', ['success', 'warning', 'danger', 'info'], true)
        ? $flash['class']
        : 'info';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $bulkSubmitted = ($_POST['action'] ?? null) === 'bulk_update';
    if ($bulkSubmitted) {
        foreach (['date_from', 'date_through', 'bulk_units_total', 'bulk_price', 'bulk_stop_sell'] as $field) {
            $value = $_POST[$field] ?? '';
            $bulkFormValues[$field] = is_string($value) ? $value : '';
        }
        foreach (['apply_units', 'apply_price', 'apply_stop_sell'] as $field) {
            $bulkFormValues[$field] = ($_POST[$field] ?? null) === '1';
        }
        $bulkWeekdays = [];
        $postedWeekdays = $_POST['weekdays'] ?? [];
        if (is_array($postedWeekdays)) {
            foreach ($postedWeekdays as $weekdayValue) {
                if (is_string($weekdayValue) && preg_match('/^[1-7]$/D', $weekdayValue) === 1) {
                    $weekday = (int)$weekdayValue;
                    if (!in_array($weekday, $bulkWeekdays, true)) {
                        $bulkWeekdays[] = $weekday;
                    }
                } else {
                    $bulkWeekdaysInvalid = true;
                }
            }
        } else {
            $bulkWeekdaysInvalid = true;
        }
    }
    try {
        if ($requestedRoomTypeId === false || $requestedRoomTypeId === null
            || !isset($roomTypeIds[$requestedRoomTypeId])) {
            throw new InvalidArgumentException('Pilih tipe kamar aktif yang valid.');
        }
        $selectedRoomTypeId = (int)$requestedRoomTypeId;
        $adminId = (int)$_SESSION['admin_id'];
        $action = $_POST['action'] ?? null;
        if (!is_string($action)) {
            throw new InvalidArgumentException('Aksi allotment tidak valid.');
        }

        $pdo->beginTransaction();
        if ($action === 'save_day') {
            $stayDate = maxone_room_allotment_parse_date($_POST['stay_date'] ?? null);
            if ((int)$stayDate->format('n') !== $month || (int)$stayDate->format('Y') !== $year) {
                throw new InvalidArgumentException('Tanggal yang disimpan tidak sesuai dengan bulan kalender.');
            }
            $unitsValue = $_POST['units_total'] ?? '';
            $priceValue = $_POST['price'] ?? '';
            if (!is_string($unitsValue) || !is_string($priceValue)) {
                throw new InvalidArgumentException('Nilai allotment dan harga tidak valid.');
            }
            $unitsTotal = trim($unitsValue) === ''
                ? null
                : maxone_room_allotment_integer($unitsValue, 0, 65535, 'Allotment harus berupa bilangan 0–65.535.');
            $price = trim($priceValue) === ''
                ? null
                : maxone_room_allotment_integer($priceValue, 1, 999999999999, 'Harga harian harus berupa angka Rupiah positif.');
            $stopSellValue = $_POST['stop_sell'] ?? '';
            if (!is_string($stopSellValue) || !in_array($stopSellValue, ['', '1'], true)) {
                throw new InvalidArgumentException('Status Stop Sell tidak valid.');
            }
            maxone_room_allotment_save_day(
                $pdo,
                $selectedRoomTypeId,
                $stayDate->format('Y-m-d'),
                $unitsTotal,
                $price,
                $stopSellValue === '1',
                $adminId,
                (string)$selectedRoomType['title']
            );
            $successMessage = 'Allotment dan harga harian berhasil disimpan.';
        } elseif ($action === 'bulk_update') {
            $from = maxone_room_allotment_parse_date($_POST['date_from'] ?? null);
            $through = maxone_room_allotment_parse_date($_POST['date_through'] ?? null);
            if ($bulkWeekdaysInvalid) {
                throw new InvalidArgumentException('Pilihan hari bulk update tidak valid.');
            }
            $fields = [];
            if ($bulkFormValues['apply_units']) {
                $fields['units_total'] = maxone_room_allotment_integer(
                    $_POST['bulk_units_total'] ?? null,
                    0,
                    65535,
                    'Allotment bulk harus berupa bilangan 0–65.535.'
                );
            }
            if ($bulkFormValues['apply_price']) {
                $fields['price'] = maxone_room_allotment_integer(
                    $_POST['bulk_price'] ?? null,
                    1,
                    999999999999,
                    'Harga bulk harus berupa angka Rupiah positif.'
                );
            }
            if ($bulkFormValues['apply_stop_sell']) {
                $stopSellValue = $_POST['bulk_stop_sell'] ?? null;
                if (!is_string($stopSellValue) || !in_array($stopSellValue, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Status Stop Sell bulk tidak valid.');
                }
                $bulkFormValues['bulk_stop_sell'] = $stopSellValue;
                $fields['stop_sell'] = (int)$stopSellValue;
            }

            $updatedDays = maxone_room_allotment_bulk_update(
                $pdo,
                $selectedRoomTypeId,
                $from,
                $through,
                $fields,
                $adminId,
                $bulkWeekdays,
                (string)$selectedRoomType['title']
            );
            $successMessage = number_format($updatedDays) . ' tanggal yang cocok dengan hari terpilih berhasil diperbarui.';
        } else {
            throw new InvalidArgumentException('Aksi allotment tidak dikenal.');
        }

        $pdo->commit();
        $_SESSION['admin_flash'] = ['message' => $successMessage, 'class' => 'success'];
        header('Location: room-allotment.php?room_type_id=' . $selectedRoomTypeId
            . '&month=' . $month . '&year=' . $year);
        exit;
    } catch (InvalidArgumentException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = $e->getMessage();
        $messageClass = 'danger';
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('Room allotment update failed: ' . $e->getMessage());
        $message = 'Perubahan allotment tidak dapat disimpan. Periksa status database.';
        $messageClass = 'danger';
    }
}

$historyFilterMessage = '';
$historyFrom = '';
$historyThrough = '';
$historyRoomTypeId = 0;
$requestedHistoryRoomTypeId = filter_var($_GET['history_room_type_id'] ?? '0', FILTER_VALIDATE_INT);
if ($requestedHistoryRoomTypeId === false || $requestedHistoryRoomTypeId < 0
    || ($requestedHistoryRoomTypeId > 0 && !isset($auditRoomTypeIds[$requestedHistoryRoomTypeId]))) {
    $historyFilterMessage = 'Filter tipe kamar riwayat tidak valid.';
} else {
    $historyRoomTypeId = (int)$requestedHistoryRoomTypeId;
}

foreach (['history_from', 'history_through'] as $filterName) {
    $rawFilterValue = $_GET[$filterName] ?? '';
    if (!is_string($rawFilterValue) || $rawFilterValue === '') {
        continue;
    }
    try {
        $parsedFilterValue = maxone_room_allotment_parse_date($rawFilterValue)->format('Y-m-d');
        if ($filterName === 'history_from') {
            $historyFrom = $parsedFilterValue;
        } else {
            $historyThrough = $parsedFilterValue;
        }
    } catch (InvalidArgumentException $e) {
        $historyFilterMessage = 'Filter tanggal riwayat tidak valid.';
    }
}
if ($historyFilterMessage === '' && $historyFrom !== '' && $historyThrough !== ''
    && $historyFrom > $historyThrough) {
    $historyFilterMessage = 'Tanggal awal riwayat tidak boleh melewati tanggal akhir.';
}

$auditEntries = [];
$totalAuditEntries = 0;
$auditPageSize = 100;
$historyPage = 1;
$historyPageCount = 1;
if ($historyFilterMessage === '') {
    $requestedHistoryPage = filter_var($_GET['history_page'] ?? '1', FILTER_VALIDATE_INT);
    if ($requestedHistoryPage !== false && $requestedHistoryPage !== null && $requestedHistoryPage > 0) {
        $historyPage = (int)$requestedHistoryPage;
    }
    $history = maxone_room_allotment_history(
        $pdo,
        $historyRoomTypeId,
        $historyFrom,
        $historyThrough,
        $historyPage,
        $auditPageSize
    );
    $auditEntries = $history['entries'];
    $totalAuditEntries = $history['total'];
    $historyPage = $history['page'];
    $historyPageCount = $history['page_count'];
}
$firstAuditEntry = $historyFilterMessage === '' ? $history['first'] : 0;
$lastAuditEntry = $historyFilterMessage === '' ? $history['last'] : 0;
$historyPageParams = [
    'room_type_id' => $selectedRoomTypeId,
    'month' => $month,
    'year' => $year,
    'history_room_type_id' => $historyRoomTypeId,
    'history_from' => $historyFrom,
    'history_through' => $historyThrough,
];

$monthStart = new DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), $timezone);
$monthEnd = $monthStart->modify('+1 month');
$monthNames = [
    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
    7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
];
$weekdayNames = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];
$calendarOverrides = [];
$occupiedBookings = [];
if ($selectedRoomType !== null) {
    $overrideQuery = $pdo->prepare(
        'SELECT stay_date, units_total, price, stop_sell
         FROM room_inventory_overrides
         WHERE room_type_id=? AND stay_date>=? AND stay_date<?'
    );
    $overrideQuery->execute([
        $selectedRoomTypeId,
        $monthStart->format('Y-m-d'),
        $monthEnd->format('Y-m-d'),
    ]);
    foreach ($overrideQuery->fetchAll(PDO::FETCH_ASSOC) as $override) {
        $calendarOverrides[(string)$override['stay_date']] = $override;
    }

    $bookingQuery = $pdo->prepare(
        "SELECT checkin, checkout, room_count
         FROM room_bookings
         WHERE room_type_id=? AND checkin<? AND checkout>?
           AND (
             booking_status='confirmed'
             OR (booking_status='pending' AND payment_status IN ('pending','unknown') AND payment_expires_at>UTC_TIMESTAMP())
             OR (cancellation_status='cancelled' AND payment_status='unknown')
           )"
    );
    $bookingQuery->execute([
        $selectedRoomTypeId,
        $monthEnd->format('Y-m-d'),
        $monthStart->format('Y-m-d'),
    ]);
    $occupiedBookings = $bookingQuery->fetchAll(PDO::FETCH_ASSOC);
}

$calendarDays = [];
$stopSellDateCount = 0;
if ($selectedRoomType !== null) {
    for ($stayDate = $monthStart; $stayDate < $monthEnd; $stayDate = $stayDate->modify('+1 day')) {
        $dateKey = $stayDate->format('Y-m-d');
        $override = $calendarOverrides[$dateKey] ?? [];
        $occupied = maxone_room_allotment_booked_rooms_for_date($occupiedBookings, $dateKey);
        $totalUnits = array_key_exists('units_total', $override) && $override['units_total'] !== null
            ? (int)$override['units_total']
            : (int)$selectedRoomType['inventory_count'];
        $price = array_key_exists('price', $override) && $override['price'] !== null
            ? (int)$override['price']
            : (int)$selectedRoomType['price_per_night'];
        $stopSell = (int)($override['stop_sell'] ?? 0) === 1;
        if ($stopSell) {
            $stopSellDateCount++;
        }
        $calendarDays[] = [
            'date' => $stayDate,
            'date_key' => $dateKey,
            'override' => $override,
            'occupied' => $occupied,
            'total_units' => $totalUnits,
            'available_units' => $stopSell ? 0 : max(0, $totalUnits - $occupied),
            'price' => $price,
            'stop_sell' => $stopSell,
        ];
    }
}

$adminPageTitle = 'Allotment & Harga Harian';
include __DIR__ . '/layout-header.php';
?>
<section class="content room-allotment-page">
  <div class="admin-page-heading">
    <div>
      <span class="admin-kicker">OPERASIONAL KAMAR</span>
      <h1>Kelola Allotment &amp; Harga Harian</h1>
      <p>Atur kuota kamar, tarif harian, dan Stop Sell per tipe kamar.</p>
    </div>
    <a class="btn btn-outline-primary" href="index.php"><i class="fas fa-th-large mr-2" aria-hidden="true"></i>Menu utama</a>
  </div>

  <?php if ($message !== ''): ?>
    <div class="alert alert-<?=h($messageClass)?>" role="<?=$messageClass === 'danger' ? 'alert' : 'status'?>"><?=h($message)?></div>
  <?php endif; ?>

  <section class="card admin-settings-card room-allotment-filter-card">
    <form method="get" class="room-allotment-filter-form">
      <div class="form-group">
        <label for="roomAllotmentRoomType">Tipe kamar</label>
        <select class="form-control" id="roomAllotmentRoomType" name="room_type_id" required <?=$roomTypes === [] ? 'disabled' : ''?>>
          <?php foreach ($roomTypes as $roomType): ?>
            <option value="<?=(int)$roomType['id']?>" <?=(int)$roomType['id'] === $selectedRoomTypeId ? 'selected' : ''?>>
              <?=h($roomType['title'])?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="roomAllotmentMonth">Bulan</label>
        <select class="form-control" id="roomAllotmentMonth" name="month">
          <?php foreach ($monthNames as $monthNumber => $monthName): ?>
            <option value="<?=$monthNumber?>" <?=$monthNumber === $month ? 'selected' : ''?>><?=h($monthName)?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="form-group">
        <label for="roomAllotmentYear">Tahun</label>
        <input class="form-control" id="roomAllotmentYear" name="year" type="number" min="2000" max="2100" value="<?=$year?>">
      </div>
      <button class="btn btn-primary room-allotment-filter-submit" type="submit" <?=$roomTypes === [] ? 'disabled' : ''?>>
        <i class="fas fa-filter mr-2" aria-hidden="true"></i>Tampilkan kalender
      </button>
    </form>
  </section>

  <?php if ($selectedRoomType === null): ?>
    <div class="alert alert-info" role="status">Belum ada tipe kamar aktif untuk dikelola. Aktifkan tipe kamar terlebih dahulu melalui menu Tipe Kamar.</div>
  <?php else: ?>
    <div class="room-allotment-calendar-heading">
      <div>
        <h2><?=h($selectedRoomType['title'])?></h2>
        <p><?=h($monthNames[$month])?> <?=$year?> · <?=number_format((int)$selectedRoomType['inventory_count'])?> kamar default · Rp <?=number_format((int)$selectedRoomType['price_per_night'], 0, ',', '.')?> / malam</p>
      </div>
      <div class="room-allotment-month-navigation">
        <a class="btn btn-outline-secondary" href="#roomAllotmentBulk"><i class="fas fa-layer-group mr-1" aria-hidden="true"></i>Bulk update</a>
        <a class="btn btn-outline-secondary" href="#roomAllotmentHistory"><i class="fas fa-history mr-1" aria-hidden="true"></i>Riwayat</a>
        <a class="btn btn-outline-secondary" href="room-allotment.php?room_type_id=<?=$selectedRoomTypeId?>&month=<?=$monthStart->modify('-1 month')->format('n')?>&year=<?=$monthStart->modify('-1 month')->format('Y')?>" aria-label="Bulan sebelumnya"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
        <span><?=number_format($stopSellDateCount)?> tanggal Stop Sell</span>
        <a class="btn btn-outline-secondary" href="room-allotment.php?room_type_id=<?=$selectedRoomTypeId?>&month=<?=$monthEnd->format('n')?>&year=<?=$monthEnd->format('Y')?>" aria-label="Bulan berikutnya"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
      </div>
    </div>

    <details class="card admin-settings-card room-allotment-bulk-card" id="roomAllotmentBulk" <?=($bulkSubmitted && $messageClass === 'danger') ? 'open' : ''?>>
      <summary class="card-header room-allotment-bulk-summary">
        <span>
          <strong>Bulk update</strong>
          <small>Terapkan kuota, harga, atau Stop Sell hanya pada tanggal dan hari yang dipilih.</small>
        </span>
        <i class="fas fa-chevron-down" aria-hidden="true"></i>
      </summary>
      <form method="post">
        <input type="hidden" name="csrf" value="<?=h(csrf())?>">
        <input type="hidden" name="action" value="bulk_update">
        <input type="hidden" name="room_type_id" value="<?=$selectedRoomTypeId?>">
        <input type="hidden" name="month" value="<?=$month?>">
        <input type="hidden" name="year" value="<?=$year?>">
        <div class="card-body room-allotment-bulk-form">
          <div class="form-group">
            <label for="allotmentDateFrom">Dari tanggal</label>
            <input class="form-control" id="allotmentDateFrom" name="date_from" type="date" value="<?=h($bulkFormValues['date_from'] !== '' ? $bulkFormValues['date_from'] : $monthStart->format('Y-m-d'))?>" required>
          </div>
          <div class="form-group">
            <label for="allotmentDateThrough">Sampai tanggal</label>
            <input class="form-control" id="allotmentDateThrough" name="date_through" type="date" value="<?=h($bulkFormValues['date_through'] !== '' ? $bulkFormValues['date_through'] : $monthEnd->modify('-1 day')->format('Y-m-d'))?>" required>
          </div>
          <fieldset class="room-allotment-weekday-fieldset">
            <legend>Hari yang diterapkan</legend>
            <div class="room-allotment-weekday-presets" role="group" aria-label="Pilih cepat hari">
              <button class="btn btn-sm btn-outline-secondary" type="button" data-weekday-preset="all">Pilih semua</button>
              <button class="btn btn-sm btn-outline-secondary" type="button" data-weekday-preset="weekday">Weekday</button>
              <button class="btn btn-sm btn-outline-secondary" type="button" data-weekday-preset="weekend">Weekend</button>
            </div>
            <div class="room-allotment-weekday-options">
              <?php foreach ($weekdayNames as $weekdayIndex => $weekdayName): ?>
                <?php $weekdayValue = $weekdayIndex + 1; ?>
                <label><input type="checkbox" name="weekdays[]" value="<?=$weekdayValue?>" <?=in_array($weekdayValue, $bulkWeekdays, true) ? 'checked' : ''?>><span><?=h($weekdayName)?></span></label>
              <?php endforeach; ?>
            </div>
          </fieldset>
          <div class="room-allotment-bulk-field">
            <label class="room-allotment-bulk-option" for="allotmentApplyUnits">
              <input id="allotmentApplyUnits" type="checkbox" name="apply_units" value="1" <?=$bulkFormValues['apply_units'] ? 'checked' : ''?>>
              <span>Atur kuota</span>
            </label>
            <label for="allotmentBulkUnits">Kuota total</label>
            <input class="form-control" id="allotmentBulkUnits" name="bulk_units_total" type="number" min="0" max="65535" value="<?=h($bulkFormValues['bulk_units_total'])?>" placeholder="0–65.535">
          </div>
          <div class="room-allotment-bulk-field">
            <label class="room-allotment-bulk-option" for="allotmentApplyPrice">
              <input id="allotmentApplyPrice" type="checkbox" name="apply_price" value="1" <?=$bulkFormValues['apply_price'] ? 'checked' : ''?>>
              <span>Atur harga</span>
            </label>
            <label for="allotmentBulkPrice">Harga per malam (Rp)</label>
            <input class="form-control" id="allotmentBulkPrice" name="bulk_price" type="number" min="1" max="999999999999" step="1" value="<?=h($bulkFormValues['bulk_price'])?>" placeholder="Harga dalam Rupiah">
          </div>
          <div class="room-allotment-bulk-field">
            <label class="room-allotment-bulk-option" for="allotmentApplyStopSell">
              <input id="allotmentApplyStopSell" type="checkbox" name="apply_stop_sell" value="1" <?=$bulkFormValues['apply_stop_sell'] ? 'checked' : ''?>>
              <span>Atur status Stop Sell</span>
            </label>
            <label for="allotmentBulkStopSell">Status</label>
            <select class="form-control" id="allotmentBulkStopSell" name="bulk_stop_sell">
              <option value="0" <?=$bulkFormValues['bulk_stop_sell'] === '0' ? 'selected' : ''?>>Tidak Stop Sell</option>
              <option value="1" <?=$bulkFormValues['bulk_stop_sell'] === '1' ? 'selected' : ''?>>Stop Sell</option>
            </select>
          </div>
        </div>
        <div class="room-allotment-bulk-notice">
          Kuota allotment adalah kuota khusus website direct booking, bukan otomatis kapasitas fisik seluruh hotel.
          Bulk update tidak mengubah jumlah kamar terjual atau reservasi yang sudah tercatat; hanya field yang dipilih yang diperbarui.
        </div>
        <div class="card-footer admin-form-actions">
          <span class="room-allotment-range-note">Maksimal 366 hari dalam satu pembaruan.</span>
          <button class="btn btn-primary" type="submit"><i class="fas fa-layer-group mr-2" aria-hidden="true"></i>Terapkan bulk update</button>
        </div>
      </form>
    </details>

    <div class="room-allotment-calendar-scroll">
      <div class="room-allotment-calendar">
        <?php foreach (['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'] as $weekday): ?>
          <div class="room-allotment-weekday"><?=h($weekday)?></div>
        <?php endforeach; ?>
        <?php for ($blank = 1; $blank < (int)$monthStart->format('N'); $blank++): ?>
          <div class="room-allotment-day room-allotment-day-empty" aria-hidden="true"></div>
        <?php endfor; ?>
        <?php foreach ($calendarDays as $day): ?>
          <?php
            $dayOverride = $day['override'];
            $hasOverride = $dayOverride !== [];
            $isToday = $day['date_key'] === $today->format('Y-m-d');
            $availabilityState = maxone_room_allotment_availability_state(
                (int)$day['available_units'],
                (bool)$day['stop_sell']
            );
            $availabilityPresentation = [
                'available' => ['class' => 'is-available', 'label' => 'Tersedia'],
                'low' => ['class' => 'is-low', 'label' => 'Menipis'],
                'sold_out' => ['class' => 'is-sold-out', 'label' => 'Habis'],
                'stop_sell' => ['class' => 'is-stop-sell', 'label' => 'Stop Sell'],
            ][$availabilityState];
            $availabilityClass = $availabilityPresentation['class'];
            $availabilityLabel = $availabilityPresentation['label'];
          ?>
          <article class="room-allotment-day <?=$availabilityClass?><?=$isToday ? ' is-today' : ''?>">
            <div class="room-allotment-day-heading">
              <strong><?=h($day['date']->format('j'))?></strong>
              <span class="room-allotment-day-weekday"><?=h($weekdayNames[(int)$day['date']->format('N') - 1])?></span>
              <span class="room-allotment-day-markers">
                <span class="room-allotment-status-badge"><?=$availabilityLabel?></span>
                <?php if ($isToday): ?><span class="room-allotment-today-label">Hari ini</span><?php elseif ($hasOverride): ?><span>Diatur</span><?php else: ?><span>Default</span><?php endif; ?>
              </span>
            </div>
            <p class="room-allotment-day-availability">
              <?=$day['stop_sell'] ? 'Stop Sell' : 'Sisa ' . number_format($day['available_units']) . ' / ' . number_format($day['total_units'])?>
            </p>
            <p class="room-allotment-day-price">Rp <?=number_format($day['price'], 0, ',', '.')?></p>
            <small class="room-allotment-day-booked"><?=number_format($day['occupied'])?> kamar terpesan</small>
            <form method="post" class="room-allotment-day-form">
              <input type="hidden" name="csrf" value="<?=h(csrf())?>">
              <input type="hidden" name="action" value="save_day">
              <input type="hidden" name="room_type_id" value="<?=$selectedRoomTypeId?>">
              <input type="hidden" name="month" value="<?=$month?>">
              <input type="hidden" name="year" value="<?=$year?>">
              <input type="hidden" name="stay_date" value="<?=h($day['date_key'])?>">
              <label>Kuota
                <input class="form-control" name="units_total" type="number" min="0" max="65535" value="<?=h($dayOverride['units_total'] ?? '')?>" placeholder="Default">
              </label>
              <label>Harga / malam
                <input class="form-control" name="price" type="number" min="1" max="999999999999" step="1" value="<?=h($dayOverride['price'] ?? '')?>" placeholder="Default">
              </label>
              <label class="room-allotment-stop-sell">
                <input type="checkbox" name="stop_sell" value="1" <?=$day['stop_sell'] ? 'checked' : ''?>>
                <span>Stop Sell</span>
              </label>
              <button class="btn btn-sm btn-outline-primary" type="submit">Simpan</button>
            </form>
          </article>
        <?php endforeach; ?>
      </div>
    </div>

    <section class="card room-allotment-history-card" id="roomAllotmentHistory">
      <div class="card-header room-allotment-history-header">
        <div>
          <h2>Riwayat Perubahan</h2>
          <p>Perubahan kuota, harga, Stop Sell, dan reservasi kamar.</p>
        </div>
        <span class="room-allotment-history-count">
          Menampilkan <?=number_format($firstAuditEntry)?>–<?=number_format($lastAuditEntry)?> dari <?=number_format($totalAuditEntries)?>
        </span>
      </div>
      <form method="get" class="room-allotment-history-filter" aria-label="Filter riwayat perubahan">
        <input type="hidden" name="room_type_id" value="<?=$selectedRoomTypeId?>">
        <input type="hidden" name="month" value="<?=$month?>">
        <input type="hidden" name="year" value="<?=$year?>">
        <div class="form-group">
          <label for="allotmentHistoryRoomType">Tipe kamar</label>
          <select class="form-control" id="allotmentHistoryRoomType" name="history_room_type_id">
            <option value="0">Semua tipe kamar</option>
            <?php foreach ($auditRoomTypes as $auditRoomType): ?>
              <option value="<?=(int)$auditRoomType['id']?>" <?=(int)$auditRoomType['id'] === $historyRoomTypeId ? 'selected' : ''?>><?=h($auditRoomType['title'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group">
          <label for="allotmentHistoryFrom">Dari tanggal menginap</label>
          <input class="form-control" id="allotmentHistoryFrom" name="history_from" type="date" value="<?=h($historyFrom)?>">
        </div>
        <div class="form-group">
          <label for="allotmentHistoryThrough">Sampai tanggal menginap</label>
          <input class="form-control" id="allotmentHistoryThrough" name="history_through" type="date" value="<?=h($historyThrough)?>">
        </div>
        <button class="btn btn-outline-primary" type="submit"><i class="fas fa-filter mr-1" aria-hidden="true"></i>Filter riwayat</button>
      </form>
      <div class="card-body">
        <?php if ($historyFilterMessage !== ''): ?>
          <div class="alert alert-danger" role="alert"><?=h($historyFilterMessage)?></div>
        <?php elseif ($auditEntries === []): ?>
          <p class="room-allotment-history-empty" role="status">Belum ada riwayat perubahan yang cocok dengan filter.</p>
        <?php else: ?>
          <div class="table-responsive">
            <table class="table table-hover align-middle room-allotment-history-table">
              <thead>
                <tr>
                  <th scope="col">Waktu perubahan</th>
                  <th scope="col">Admin</th>
                  <th scope="col">Tipe kamar</th>
                  <th scope="col">Tanggal menginap</th>
                  <th scope="col">Aksi</th>
                  <th scope="col">Ringkasan perubahan</th>
                </tr>
              </thead>
              <tbody>
                <?php foreach ($auditEntries as $auditEntry): ?>
                  <?php
                    $isBooking = $auditEntry['event_type'] === 'booking';
                    $changeSummary = '';
                    $stayFromDate = new DateTimeImmutable((string)$auditEntry['stay_from'], $timezone);
                    $stayThroughDate = new DateTimeImmutable((string)$auditEntry['stay_through'], $timezone);
                    if ($isBooking) {
                        $stayThroughDate = $stayThroughDate->modify('-1 day');
                        $bookingStatusLabels = [
                            'pending' => 'Menunggu pembayaran',
                            'confirmed' => 'Terkonfirmasi',
                            'manual_review' => 'Tinjauan manual',
                            'cancelled' => 'Dibatalkan',
                        ];
                        $paymentStatusLabels = [
                            'pending' => 'Pembayaran menunggu',
                            'paid' => 'Lunas',
                            'unknown' => 'Pembayaran diverifikasi',
                            'expired' => 'Pembayaran kedaluwarsa',
                            'failed' => 'Pembayaran gagal',
                        ];
                        $bookingStatusLabel = $bookingStatusLabels[$auditEntry['booking_status']]
                            ?? (string)$auditEntry['booking_status'];
                        $paymentStatusLabel = $paymentStatusLabels[$auditEntry['payment_status']]
                            ?? (string)$auditEntry['payment_status'];
                        $changeSummary = number_format((int)$auditEntry['room_count']) . ' kamar dipesan · '
                            . $bookingStatusLabel . ' · ' . $paymentStatusLabel;
                    } else {
                        $decodedChanges = json_decode((string)$auditEntry['changes_json'], true);
                        $changeLabels = [
                            'units_total' => 'Kuota',
                            'price' => 'Harga',
                            'stop_sell' => 'Stop Sell',
                        ];
                        $changeParts = [];
                        if (is_array($decodedChanges)) {
                            foreach ($changeLabels as $changeField => $changeLabel) {
                                if (!isset($decodedChanges[$changeField]) || !is_array($decodedChanges[$changeField])) {
                                    continue;
                                }
                                $change = $decodedChanges[$changeField];
                                $formatChangeValue = static function (string $field, $value): string {
                                    if ($field === 'units_total') {
                                        return $value === null ? 'Default' : number_format((int)$value) . ' kamar';
                                    }
                                    if ($field === 'price') {
                                        return $value === null ? 'Default' : 'Rp ' . number_format((int)$value, 0, ',', '.');
                                    }
                                    return (int)$value === 1 ? 'Stop Sell' : 'Tidak Stop Sell';
                                };
                                $changeParts[] = $changeLabel . ': '
                                    . $formatChangeValue($changeField, $change['before'] ?? null)
                                    . ' → ' . $formatChangeValue($changeField, $change['after'] ?? null);
                            }
                        }
                        $changeSummary = $changeParts === []
                            ? 'Ringkasan perubahan tidak tersedia.'
                            : implode(' · ', $changeParts);
                    }
                    $auditDateTime = new DateTimeImmutable((string)$auditEntry['created_at'], new DateTimeZone('UTC'));
                    $auditDateTime = $auditDateTime->setTimezone($timezone);
                  ?>
                  <tr>
                    <td><?=h($auditDateTime->format('d/m/Y H:i'))?> WIB</td>
                    <td><?=h($isBooking ? 'Sistem reservasi' : ($auditEntry['username'] ?? 'Admin dihapus'))?></td>
                    <td><?=h($auditEntry['room_type_title'])?></td>
                    <td><?=h($stayFromDate->format('d/m/Y'))?><?=$stayFromDate->format('Y-m-d') !== $stayThroughDate->format('Y-m-d') ? '–' . h($stayThroughDate->format('d/m/Y')) : ''?></td>
                    <td><?=$isBooking ? 'Reservasi' : ($auditEntry['action'] === 'bulk' ? 'Bulk update' : 'Per tanggal')?></td>
                    <td><?=h($changeSummary)?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          </div>
          <?php if ($historyPageCount > 1): ?>
            <?php
              $previousHistoryParams = $historyPageParams;
              $previousHistoryParams['history_page'] = $historyPage - 1;
              $nextHistoryParams = $historyPageParams;
              $nextHistoryParams['history_page'] = $historyPage + 1;
            ?>
            <nav class="room-allotment-history-pagination" aria-label="Halaman riwayat perubahan">
              <?php if ($historyPage > 1): ?>
                <a class="btn btn-sm btn-outline-secondary" href="?<?=h(http_build_query($previousHistoryParams))?>">Sebelumnya</a>
              <?php endif; ?>
              <span>Halaman <?=number_format($historyPage)?> dari <?=number_format($historyPageCount)?></span>
              <?php if ($historyPage < $historyPageCount): ?>
                <a class="btn btn-sm btn-outline-secondary" href="?<?=h(http_build_query($nextHistoryParams))?>">Berikutnya</a>
              <?php endif; ?>
            </nav>
          <?php endif; ?>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>
</section>
<script src="room-allotment.js?v=<?=filemtime(__DIR__ . '/room-allotment.js')?>" defer></script>
<?php include __DIR__ . '/layout-footer.php'; ?>
