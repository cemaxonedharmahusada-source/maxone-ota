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
$roomTypeIds = array_fill_keys(array_map(
    static fn(array $roomType): int => (int)$roomType['id'],
    $roomTypes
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

$message = '';
$messageClass = 'info';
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
                $adminId
            );
            $successMessage = 'Allotment dan harga harian berhasil disimpan.';
        } elseif ($action === 'bulk_update') {
            $from = maxone_room_allotment_parse_date($_POST['date_from'] ?? null);
            $through = maxone_room_allotment_parse_date($_POST['date_through'] ?? null);
            $fields = [];
            if (($_POST['apply_units'] ?? null) === '1') {
                $fields['units_total'] = maxone_room_allotment_integer(
                    $_POST['bulk_units_total'] ?? null,
                    0,
                    65535,
                    'Allotment bulk harus berupa bilangan 0–65.535.'
                );
            }
            if (($_POST['apply_price'] ?? null) === '1') {
                $fields['price'] = maxone_room_allotment_integer(
                    $_POST['bulk_price'] ?? null,
                    1,
                    999999999999,
                    'Harga bulk harus berupa angka Rupiah positif.'
                );
            }
            if (($_POST['apply_stop_sell'] ?? null) === '1') {
                $stopSellValue = $_POST['bulk_stop_sell'] ?? null;
                if (!is_string($stopSellValue) || !in_array($stopSellValue, ['0', '1'], true)) {
                    throw new InvalidArgumentException('Status Stop Sell bulk tidak valid.');
                }
                $fields['stop_sell'] = (int)$stopSellValue;
            }

            $updatedDays = maxone_room_allotment_bulk_update(
                $pdo,
                $selectedRoomTypeId,
                $from,
                $through,
                $fields,
                $adminId
            );
            $successMessage = number_format($updatedDays) . ' tanggal berhasil diperbarui.';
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

$selectedRoomType = null;
foreach ($roomTypes as $roomType) {
    if ((int)$roomType['id'] === $selectedRoomTypeId) {
        $selectedRoomType = $roomType;
        break;
    }
}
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
        $occupied = 0;
        foreach ($occupiedBookings as $booking) {
            if ((string)$booking['checkin'] <= $dateKey && (string)$booking['checkout'] > $dateKey) {
                $occupied += (int)$booking['room_count'];
            }
        }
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
        <a class="btn btn-outline-secondary" href="room-allotment.php?room_type_id=<?=$selectedRoomTypeId?>&month=<?=$monthStart->modify('-1 month')->format('n')?>&year=<?=$monthStart->modify('-1 month')->format('Y')?>" aria-label="Bulan sebelumnya"><i class="fas fa-chevron-left" aria-hidden="true"></i></a>
        <span><?=number_format($stopSellDateCount)?> tanggal Stop Sell</span>
        <a class="btn btn-outline-secondary" href="room-allotment.php?room_type_id=<?=$selectedRoomTypeId?>&month=<?=$monthEnd->format('n')?>&year=<?=$monthEnd->format('Y')?>" aria-label="Bulan berikutnya"><i class="fas fa-chevron-right" aria-hidden="true"></i></a>
      </div>
    </div>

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
          ?>
          <article class="room-allotment-day<?=$day['stop_sell'] ? ' is-stop-sell' : ''?><?=$isToday ? ' is-today' : ''?>">
            <div class="room-allotment-day-heading">
              <strong><?=h($day['date']->format('j'))?></strong>
              <span class="room-allotment-day-weekday"><?=h($weekdayNames[(int)$day['date']->format('N') - 1])?></span>
              <?php if ($isToday): ?><span>Hari ini</span><?php elseif ($hasOverride): ?><span>Diatur</span><?php else: ?><span>Default</span><?php endif; ?>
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

    <section class="card admin-settings-card room-allotment-bulk-card">
      <div class="card-header">
        <h2 class="card-title">Bulk update</h2>
        <p class="mb-0 mt-2 text-muted">Terapkan satu atau beberapa nilai ke rentang tanggal (maksimal 366 hari).</p>
      </div>
      <form method="post">
        <input type="hidden" name="csrf" value="<?=h(csrf())?>">
        <input type="hidden" name="action" value="bulk_update">
        <input type="hidden" name="room_type_id" value="<?=$selectedRoomTypeId?>">
        <input type="hidden" name="month" value="<?=$month?>">
        <input type="hidden" name="year" value="<?=$year?>">
        <div class="card-body room-allotment-bulk-form">
          <div class="form-group">
            <label for="allotmentDateFrom">Dari tanggal</label>
            <input class="form-control" id="allotmentDateFrom" name="date_from" type="date" value="<?=$monthStart->format('Y-m-d')?>" required>
          </div>
          <div class="form-group">
            <label for="allotmentDateThrough">Sampai tanggal</label>
            <input class="form-control" id="allotmentDateThrough" name="date_through" type="date" value="<?=$monthEnd->modify('-1 day')->format('Y-m-d')?>" required>
          </div>
          <label class="room-allotment-bulk-option">
            <input type="checkbox" name="apply_units" value="1">
            <span>Atur kuota</span>
          </label>
          <div class="form-group">
            <label for="allotmentBulkUnits">Kuota total</label>
            <input class="form-control" id="allotmentBulkUnits" name="bulk_units_total" type="number" min="0" max="65535" value="">
          </div>
          <label class="room-allotment-bulk-option">
            <input type="checkbox" name="apply_price" value="1">
            <span>Atur harga</span>
          </label>
          <div class="form-group">
            <label for="allotmentBulkPrice">Harga per malam (Rp)</label>
            <input class="form-control" id="allotmentBulkPrice" name="bulk_price" type="number" min="1" max="999999999999" step="1" value="">
          </div>
          <label class="room-allotment-bulk-option">
            <input type="checkbox" name="apply_stop_sell" value="1">
            <span>Atur status Stop Sell</span>
          </label>
          <div class="form-group">
            <label for="allotmentBulkStopSell">Status</label>
            <select class="form-control" id="allotmentBulkStopSell" name="bulk_stop_sell">
              <option value="0">Tidak Stop Sell</option>
              <option value="1">Stop Sell</option>
            </select>
          </div>
        </div>
        <div class="card-footer admin-form-actions">
          <button class="btn btn-primary" type="submit"><i class="fas fa-layer-group mr-2" aria-hidden="true"></i>Terapkan bulk update</button>
        </div>
      </form>
    </section>
  <?php endif; ?>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
