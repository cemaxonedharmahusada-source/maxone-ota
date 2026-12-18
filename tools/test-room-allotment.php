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
    'CREATE TABLE admins (id INTEGER PRIMARY KEY, is_superadmin INTEGER NOT NULL, is_active INTEGER NOT NULL);
     CREATE TABLE admin_permissions (admin_id INTEGER NOT NULL, permission_code TEXT NOT NULL);
     INSERT INTO admins VALUES (9, 0, 1), (10, 0, 1);
     INSERT INTO admin_permissions VALUES (9, "room_inventory.manage")'
);
room_allotment_assert(
    maxone_admin_has_permission($pdo, 9, 'room_inventory.manage')
        && !maxone_admin_has_permission($pdo, 10, 'room_inventory.manage'),
    'Room allotment access should be granted only to accounts with the module permission.'
);

maxone_room_allotment_save_day($pdo, 4, '2027-04-10', 5, 250000, false, 9);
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
maxone_room_allotment_save_day($pdo, 4, '2027-04-13', 6, null, false, 9);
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
    new DateTimeImmutable('2027-04-11'),
    new DateTimeImmutable('2027-04-12'),
    ['stop_sell' => 1],
    9
);
room_allotment_assert($bulkCount === 2, 'Bulk updates should apply to every selected date inclusively.');
$bulkQuery = $pdo->query(
    "SELECT COUNT(*) FROM room_inventory_overrides WHERE room_type_id=4 AND stop_sell=1"
);
room_allotment_assert(
    (int)$bulkQuery->fetchColumn() === 2,
    'Bulk updates should persist Stop Sell for all dates in the selected range.'
);

maxone_room_allotment_save_day($pdo, 4, '2027-04-10', null, null, false, 9);
$remainingRows = (int)$pdo->query(
    "SELECT COUNT(*) FROM room_inventory_overrides WHERE room_type_id=4"
)->fetchColumn();
room_allotment_assert($remainingRows === 3, 'Clearing all per-day overrides should remove that day override.');

try {
    maxone_room_allotment_bulk_update(
        $pdo,
        4,
        new DateTimeImmutable('2027-01-01'),
        new DateTimeImmutable('2028-01-02'),
        ['units_total' => 2],
        9
    );
    throw new RuntimeException('Bulk updates longer than 366 inclusive days should be rejected.');
} catch (InvalidArgumentException $exception) {
}

echo "Room allotment tests passed." . PHP_EOL;
