<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/room-allotment.php';
require_once dirname(__DIR__) . '/includes/admin-permissions.php';

function room_allotment_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$permissionCatalog = maxone_admin_permission_catalog();
room_allotment_assert(
    ($permissionCatalog['room_inventory.manage'] ?? null) === 'Allotment & Harga',
    'The daily allotment permission should be available to account-level access management.'
);

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec(
    'CREATE TABLE room_inventory_overrides (
        id INTEGER PRIMARY KEY,
        room_type_id INTEGER NOT NULL,
        stay_date TEXT NOT NULL,
        units_total INTEGER NULL,
        price INTEGER NULL,
        stop_sell INTEGER NOT NULL DEFAULT 0,
        source TEXT NOT NULL DEFAULT "admin",
        updated_by_admin_id INTEGER NULL,
        created_at TEXT DEFAULT CURRENT_TIMESTAMP,
        updated_at TEXT DEFAULT CURRENT_TIMESTAMP,
        UNIQUE(room_type_id, stay_date)
    )'
);
$pdo->exec(
    'CREATE TABLE promos (
        id INTEGER PRIMARY KEY, title TEXT NOT NULL, inventory_count INTEGER NOT NULL,
        price_per_night INTEGER NOT NULL
     );
     INSERT INTO promos VALUES (4, "Test Room", 5, 100000);
     CREATE TABLE room_inventory_admin_audit (
        id INTEGER PRIMARY KEY,
        room_type_id INTEGER NOT NULL,
        room_type_title TEXT NOT NULL,
        stay_date TEXT NOT NULL,
        admin_id INTEGER NULL,
        action TEXT NOT NULL,
        changes_json TEXT NOT NULL,
        batch_id TEXT NULL,
        created_at TEXT NOT NULL
     );
     CREATE TABLE admins (
        id INTEGER PRIMARY KEY, is_superadmin INTEGER NOT NULL, is_active INTEGER NOT NULL,
        username TEXT NOT NULL
     );
     CREATE TABLE admin_permissions (admin_id INTEGER NOT NULL, permission_code TEXT NOT NULL);
     INSERT INTO admins VALUES (9, 0, 1, "operator"), (10, 0, 1, "other");
     INSERT INTO admin_permissions VALUES (9, "room_inventory.manage");
     CREATE TABLE room_bookings (
        id INTEGER PRIMARY KEY, room_type_id INTEGER NOT NULL, room_name_snapshot TEXT,
        checkin TEXT NOT NULL, checkout TEXT NOT NULL, room_count INTEGER NOT NULL,
        booking_status TEXT NOT NULL, payment_status TEXT NOT NULL, created_at TEXT NOT NULL
     )'
);
room_allotment_assert(
    maxone_admin_has_permission($pdo, 9, 'room_inventory.manage')
        && !maxone_admin_has_permission($pdo, 10, 'room_inventory.manage'),
    'Room allotment access should be granted only to accounts with the module permission.'
);

maxone_room_allotment_save_day($pdo, 4, '2027-04-10', 5, 250000, false, 9, 'Test Room');
$dayQuery = $pdo->prepare(
    'SELECT units_total, price, stop_sell, updated_by_admin_id
     FROM room_inventory_overrides WHERE room_type_id=? AND stay_date=?'
);
$dayQuery->execute([4, '2027-04-10']);
$savedDay = $dayQuery->fetch();
room_allotment_assert(
    (int)$savedDay['units_total'] === 5 && (int)$savedDay['price'] === 250000
        && (int)$savedDay['stop_sell'] === 0 && (int)$savedDay['updated_by_admin_id'] === 9,
    'Daily allotment edits should persist the supplied values and acting admin.'
);
maxone_room_allotment_save_day($pdo, 4, '2027-04-13', 6, null, false, 9, 'Test Room');
$partialDay = $pdo->query(
    "SELECT units_total, price FROM room_inventory_overrides WHERE stay_date='2027-04-13'"
)->fetch();
room_allotment_assert(
    (int)$partialDay['units_total'] === 6 && $partialDay['price'] === null,
    'A daily edit should allow one value to inherit its room-type default.'
);

$bulkCount = maxone_room_allotment_bulk_update(
    $pdo,
    4,
    new DateTimeImmutable('2027-04-10'),
    new DateTimeImmutable('2027-04-11'),
    ['stop_sell' => 1],
    9,
    [6, 7],
    'Test Room'
);
room_allotment_assert($bulkCount === 2, 'Weekend bulk updates should apply only to Saturday and Sunday in range.');
$bulkQuery = $pdo->query(
    "SELECT COUNT(*) FROM room_inventory_overrides WHERE room_type_id=4 AND stop_sell=1"
);
room_allotment_assert(
    (int)$bulkQuery->fetchColumn() === 2,
    'Bulk updates should persist Stop Sell for all dates in the selected range.'
);

$weekdayBulkCount = maxone_room_allotment_bulk_update(
    $pdo,
    4,
    new DateTimeImmutable('2027-04-10'),
    new DateTimeImmutable('2027-04-13'),
    ['price' => 275000],
    9,
    [1, 2, 3, 4, 5],
    'Test Room'
);
room_allotment_assert($weekdayBulkCount === 2, 'Weekday bulk updates should skip Saturday and Sunday in range.');
$weekdayRows = $pdo->query(
    "SELECT stay_date, units_total, price, stop_sell
     FROM room_inventory_overrides WHERE stay_date BETWEEN '2027-04-10' AND '2027-04-13'
     ORDER BY stay_date"
)->fetchAll();
room_allotment_assert(
    count($weekdayRows) === 4
        && (int)$weekdayRows[0]['units_total'] === 5
        && (int)$weekdayRows[0]['price'] === 250000
        && (int)$weekdayRows[1]['stop_sell'] === 1
        && (int)$weekdayRows[2]['stop_sell'] === 0
        && (int)$weekdayRows[2]['price'] === 275000
        && (int)$weekdayRows[3]['units_total'] === 6
        && (int)$weekdayRows[3]['price'] === 275000,
    'Weekday-filtered partial updates should leave weekend values and unrelated fields unchanged.'
);
$masterInventory = (int)$pdo->query(
    'SELECT inventory_count FROM promos WHERE id=4'
)->fetchColumn();
$roomAllotmentBookings = $pdo->query(
    'SELECT checkin, checkout, room_count FROM room_bookings WHERE room_type_id=4'
)->fetchAll();
room_allotment_assert(
    $masterInventory === 5
        && maxone_room_allotment_booked_rooms_for_date($roomAllotmentBookings, '2027-04-10') === 0
        && maxone_room_allotment_availability_state($masterInventory, false) === 'available',
    'Calendar default availability should use the current room-type inventory value.'
);
room_allotment_assert(
    maxone_room_allotment_availability_state(2, true) === 'stop_sell'
        && maxone_room_allotment_availability_state(0, false) === 'sold_out'
        && maxone_room_allotment_availability_state(2, false) === 'low'
        && maxone_room_allotment_availability_state(3, false) === 'available',
    'Availability status should distinguish Stop Sell, sold out, low inventory, and normal inventory.'
);
$bulkAudit = $pdo->query(
    "SELECT COUNT(*) AS entry_count, COUNT(DISTINCT batch_id) AS batch_count, MIN(action) AS action
     FROM room_inventory_admin_audit WHERE action='bulk'"
)->fetch();
room_allotment_assert(
    (int)$bulkAudit['entry_count'] === 4
        && (int)$bulkAudit['batch_count'] === 2
        && $bulkAudit['action'] === 'bulk',
    'Bulk changes should create per-date audit entries grouped by their update batches.'
);
$dailyAudit = $pdo->query(
    "SELECT room_type_title, stay_date, admin_id, changes_json
     FROM room_inventory_admin_audit WHERE action='daily' ORDER BY id LIMIT 1"
)->fetch();
$dailyChanges = json_decode((string)$dailyAudit['changes_json'], true);
room_allotment_assert(
    $dailyAudit['room_type_title'] === 'Test Room'
        && $dailyAudit['stay_date'] === '2027-04-10'
        && (int)$dailyAudit['admin_id'] === 9
        && isset($dailyChanges['units_total'], $dailyChanges['price']),
    'Single-day edits should audit the admin, room type, date, and changed values.'
);

maxone_room_allotment_save_day($pdo, 4, '2027-04-10', null, null, false, 9, 'Test Room');
$remainingRows = (int)$pdo->query(
    "SELECT COUNT(*) FROM room_inventory_overrides WHERE room_type_id=4"
)->fetchColumn();
room_allotment_assert($remainingRows === 3, 'Clearing all per-day overrides should remove that day override.');

$beforeBookingCount = maxone_room_allotment_booked_rooms_for_date(
    $pdo->query('SELECT checkin, checkout, room_count FROM room_bookings WHERE room_type_id=4')->fetchAll(),
    '2027-04-12'
);
$pdo->prepare(
    'INSERT INTO room_bookings
     (id, room_type_id, room_name_snapshot, checkin, checkout, room_count, booking_status, payment_status, created_at)
     VALUES (1, 4, ?, ?, ?, ?, ?, ?, ?)'
)->execute([
    'Test Room',
    '2027-04-12',
    '2027-04-14',
    3,
    'confirmed',
    'paid',
    '2027-04-01 10:00:00',
]);
$simulatedBookings = $pdo->query(
    'SELECT checkin, checkout, room_count FROM room_bookings WHERE room_type_id=4'
)->fetchAll();
$afterBookingCount = maxone_room_allotment_booked_rooms_for_date($simulatedBookings, '2027-04-12');
room_allotment_assert(
    $beforeBookingCount === 0
        && $afterBookingCount === 3
        && maxone_room_allotment_booked_rooms_for_date($simulatedBookings, '2027-04-13') === 3
        && maxone_room_allotment_booked_rooms_for_date($simulatedBookings, '2027-04-14') === 0
        && maxone_room_allotment_availability_state($masterInventory - $afterBookingCount, false) === 'low',
    'A simulated booking should increase sold rooms and reduce only the occupied nights to low inventory.'
);
$stopSellOverride = $pdo->query(
    "SELECT stop_sell FROM room_inventory_overrides WHERE room_type_id=4 AND stay_date='2027-04-11'"
)->fetchColumn();
room_allotment_assert(
    (int)$stopSellOverride === 1
        && maxone_room_allotment_availability_state(
            $masterInventory - maxone_room_allotment_booked_rooms_for_date($simulatedBookings, '2027-04-11'),
            (bool)$stopSellOverride
        ) === 'stop_sell',
    'An active Stop Sell should keep the calendar status above the remaining-room threshold.'
);
maxone_room_allotment_save_day($pdo, 4, '2027-04-11', null, null, false, 9, 'Test Room');
$stopSellAfterDeactivation = $pdo->query(
    "SELECT stop_sell FROM room_inventory_overrides WHERE room_type_id=4 AND stay_date='2027-04-11'"
)->fetchColumn();
room_allotment_assert(
    $stopSellAfterDeactivation === false
        && maxone_room_allotment_availability_state(
            $masterInventory - maxone_room_allotment_booked_rooms_for_date($simulatedBookings, '2027-04-11'),
            false
        ) === 'available',
    'Deactivating Stop Sell should restore the normal availability status.'
);
$historyPage = maxone_room_allotment_history($pdo, 4, '2027-04-12', '2027-04-13', 1, 2);
$bookingHistory = null;
foreach ($historyPage['entries'] as $historyEntry) {
    if ($historyEntry['event_type'] === 'booking') {
        $bookingHistory = $historyEntry;
        break;
    }
}
room_allotment_assert(
    $historyPage['total'] > 2
        && $historyPage['page_count'] > 1
        && count($historyPage['entries']) === 2
        && is_array($bookingHistory)
        && (int)$bookingHistory['room_count'] === 3
        && $bookingHistory['stay_from'] === '2027-04-12'
        && $bookingHistory['stay_through'] === '2027-04-14',
    'History should show the simulated booking in the filtered date range and paginate without truncation.'
);
$secondHistoryPage = maxone_room_allotment_history($pdo, 4, '2027-04-12', '2027-04-13', 2, 2);
room_allotment_assert(
    $secondHistoryPage['total'] === $historyPage['total']
        && $secondHistoryPage['page'] === 2
        && count($secondHistoryPage['entries']) === 2,
    'History pagination should return additional matching changes on subsequent pages.'
);
$wrongRoomHistory = maxone_room_allotment_history($pdo, 99, '2027-04-12', '2027-04-13', 1, 20);
room_allotment_assert(
    $wrongRoomHistory['total'] === 0,
    'Room type filtering should exclude unrelated reservation and allotment history.'
);
$checkoutDateHistory = maxone_room_allotment_history($pdo, 4, '2027-04-14', '2027-04-14', 1, 20);
room_allotment_assert(
    count(array_filter(
        $checkoutDateHistory['entries'],
        static fn(array $entry): bool => $entry['event_type'] === 'booking'
    )) === 0,
    'A booking should not occupy its checkout date when filtering history by stay dates.'
);

try {
    maxone_room_allotment_bulk_update(
        $pdo,
        4,
        new DateTimeImmutable('2027-01-01'),
        new DateTimeImmutable('2028-01-02'),
        ['units_total' => 2],
        9,
        [1, 2, 3, 4, 5, 6, 7],
        'Test Room'
    );
    throw new RuntimeException('Bulk updates longer than 366 inclusive days should be rejected.');
} catch (InvalidArgumentException $exception) {
}

try {
    maxone_room_allotment_bulk_update(
        $pdo,
        4,
        new DateTimeImmutable('2027-04-10'),
        new DateTimeImmutable('2027-04-13'),
        ['units_total' => 2],
        9,
        [],
        'Test Room'
    );
    throw new RuntimeException('Bulk updates without selected weekdays should be rejected.');
} catch (InvalidArgumentException $exception) {
}

echo "Room allotment tests passed." . PHP_EOL;
