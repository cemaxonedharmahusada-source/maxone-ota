<?php
declare(strict_types=1);

function maxone_room_allotment_parse_date($value): DateTimeImmutable
{
    if (!is_string($value)) {
        throw new InvalidArgumentException('Tanggal allotment tidak valid.');
    }

    $timezone = new DateTimeZone('Asia/Jakarta');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, $timezone);
    if (!$date || $date->format('Y-m-d') !== $value) {
        throw new InvalidArgumentException('Tanggal allotment tidak valid.');
    }

    return $date;
}

function maxone_room_allotment_integer($value, int $minimum, int $maximum, string $message): int
{
    if ((!is_string($value) && !is_int($value))
        || preg_match('/^\d+$/D', (string)$value) !== 1) {
        throw new InvalidArgumentException($message);
    }

    $number = filter_var((string)$value, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => $minimum, 'max_range' => $maximum],
    ]);
    if ($number === false) {
        throw new InvalidArgumentException($message);
    }

    return (int)$number;
}

function maxone_room_allotment_get_override(PDO $pdo, int $roomTypeId, string $stayDate): array
{
    $query = $pdo->prepare(
        'SELECT units_total, price, stop_sell
         FROM room_inventory_overrides WHERE room_type_id=? AND stay_date=?'
    );
    $query->execute([$roomTypeId, $stayDate]);
    $override = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($override)) {
        return ['units_total' => null, 'price' => null, 'stop_sell' => 0];
    }

    return [
        'units_total' => $override['units_total'] === null ? null : (int)$override['units_total'],
        'price' => $override['price'] === null ? null : (int)$override['price'],
        'stop_sell' => (int)$override['stop_sell'],
    ];
}

function maxone_room_allotment_booked_rooms_for_date(array $bookings, string $stayDate): int
{
    $stayDate = maxone_room_allotment_parse_date($stayDate)->format('Y-m-d');
    $bookedRooms = 0;
    foreach ($bookings as $booking) {
        if ((string)$booking['checkin'] <= $stayDate && (string)$booking['checkout'] > $stayDate) {
            $bookedRooms += (int)$booking['room_count'];
        }
    }

    return $bookedRooms;
}

function maxone_room_allotment_availability_state(int $availableRooms, bool $stopSell): string
{
    if ($stopSell) {
        return 'stop_sell';
    }
    if ($availableRooms <= 0) {
        return 'sold_out';
    }
    if ($availableRooms <= 2) {
        return 'low';
    }

    return 'available';
}

function maxone_room_allotment_history(
    PDO $pdo,
    int $roomTypeId,
    ?string $from,
    ?string $through,
    int $page,
    int $pageSize = 100
): array {
    if ($roomTypeId < 0 || $page < 1 || $pageSize < 1 || $pageSize > 500) {
        throw new InvalidArgumentException('Filter riwayat allotment tidak valid.');
    }
    $from = $from === null || $from === ''
        ? null
        : maxone_room_allotment_parse_date($from)->format('Y-m-d');
    $through = $through === null || $through === ''
        ? null
        : maxone_room_allotment_parse_date($through)->format('Y-m-d');
    if ($from !== null && $through !== null && $from > $through) {
        throw new InvalidArgumentException('Tanggal awal riwayat tidak boleh melewati tanggal akhir.');
    }

    $allotmentConditions = [];
    $bookingConditions = [];
    $parameters = [];
    if ($roomTypeId > 0) {
        $allotmentConditions[] = 'ria.room_type_id=?';
        $bookingConditions[] = 'booking.room_type_id=?';
        $parameters[] = $roomTypeId;
    }
    if ($from !== null) {
        $allotmentConditions[] = 'ria.stay_date>=?';
        $bookingConditions[] = 'booking.checkout>?';
        $parameters[] = $from;
    }
    if ($through !== null) {
        $allotmentConditions[] = 'ria.stay_date<=?';
        $bookingConditions[] = 'booking.checkin<=?';
        $parameters[] = $through;
    }

    $allotmentWhere = $allotmentConditions === [] ? '' : ' WHERE ' . implode(' AND ', $allotmentConditions);
    $bookingWhere = $bookingConditions === [] ? '' : ' WHERE ' . implode(' AND ', $bookingConditions);
    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    $bookingCreatedAtUtc = $driver === 'mysql'
        ? 'DATE_SUB(booking.created_at, INTERVAL TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), CURRENT_TIMESTAMP()) SECOND)'
        : 'booking.created_at';
    $historyRowsSql = "SELECT 'allotment' AS event_type, ria.id AS event_id, ria.room_type_id,
                              ria.room_type_title, ria.stay_date AS stay_from, ria.stay_date AS stay_through,
                              ria.admin_id, ria.action, ria.changes_json, NULL AS room_count,
                              NULL AS booking_status, NULL AS payment_status, ria.created_at
                       FROM room_inventory_admin_audit ria"
        . $allotmentWhere
        . " UNION ALL
           SELECT 'booking' AS event_type, booking.id AS event_id, booking.room_type_id,
                  COALESCE(NULLIF(booking.room_name_snapshot, ''), room_type.title) AS room_type_title,
                  booking.checkin AS stay_from, booking.checkout AS stay_through, NULL AS admin_id,
                  'booking' AS action, NULL AS changes_json, booking.room_count,
                  booking.booking_status, booking.payment_status, " . $bookingCreatedAtUtc . " AS created_at
           FROM room_bookings booking
           LEFT JOIN promos room_type ON room_type.id=booking.room_type_id"
        . $bookingWhere;

    $countQuery = $pdo->prepare('SELECT COUNT(*) FROM (' . $historyRowsSql . ') allotment_history');
    $countQuery->execute(array_merge($parameters, $parameters));
    $total = (int)$countQuery->fetchColumn();
    $pageCount = max(1, (int)ceil($total / $pageSize));
    $page = min($page, $pageCount);
    $offset = ($page - 1) * $pageSize;

    $historyQuery = $pdo->prepare(
        'SELECT history.*, account.username
         FROM (' . $historyRowsSql . ') history
         LEFT JOIN admins account ON account.id=history.admin_id
         ORDER BY history.created_at DESC, history.event_type ASC, history.event_id DESC
         LIMIT ' . $pageSize . ' OFFSET ' . $offset
    );
    $historyQuery->execute(array_merge($parameters, $parameters));
    $entries = $historyQuery->fetchAll(PDO::FETCH_ASSOC);

    return [
        'entries' => $entries,
        'total' => $total,
        'page' => $page,
        'page_count' => $pageCount,
        'first' => $total === 0 ? 0 : $offset + 1,
        'last' => min($offset + $pageSize, $total),
    ];
}

function maxone_room_allotment_record_audit(
    PDO $pdo,
    int $roomTypeId,
    string $roomTypeTitle,
    string $stayDate,
    int $adminId,
    string $action,
    array $before,
    array $after,
    ?string $batchId
): void {
    $changes = [];
    foreach (['units_total', 'price', 'stop_sell'] as $field) {
        if ($before[$field] !== $after[$field]) {
            $changes[$field] = ['before' => $before[$field], 'after' => $after[$field]];
        }
    }
    if ($changes === []) {
        return;
    }

    $statement = $pdo->prepare(
        'INSERT INTO room_inventory_admin_audit
         (room_type_id, room_type_title, stay_date, admin_id, action, changes_json, batch_id, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([
        $roomTypeId,
        $roomTypeTitle,
        $stayDate,
        $adminId,
        $action,
        json_encode($changes, JSON_THROW_ON_ERROR),
        $batchId,
        gmdate('Y-m-d H:i:s'),
    ]);
}

function maxone_room_allotment_upsert_fields(
    PDO $pdo,
    int $roomTypeId,
    string $stayDate,
    array $fields,
    int $adminId,
    string $roomTypeTitle = '',
    string $action = 'daily',
    ?string $batchId = null
): void {
    if ($roomTypeId < 1 || $adminId < 1 || $fields === []) {
        throw new InvalidArgumentException('Data allotment tidak lengkap.');
    }
    maxone_room_allotment_parse_date($stayDate);

    $allowedFields = ['units_total', 'price', 'stop_sell'];
    foreach ($fields as $field => $value) {
        if (!in_array($field, $allowedFields, true)
            || ($field === 'units_total' && $value !== null
                && (!is_int($value) || $value < 0 || $value > 65535))
            || ($field === 'price' && $value !== null
                && (!is_int($value) || $value < 1 || $value > 999999999999))
            || ($field === 'stop_sell' && !in_array($value, [0, 1], true))) {
            throw new InvalidArgumentException('Nilai allotment tidak valid.');
        }
    }
    if ($roomTypeTitle === '') {
        $roomQuery = $pdo->prepare('SELECT title FROM promos WHERE id=?');
        $roomQuery->execute([$roomTypeId]);
        $roomTypeTitle = (string)$roomQuery->fetchColumn();
        if ($roomTypeTitle === '') {
            throw new InvalidArgumentException('Tipe kamar allotment tidak ditemukan.');
        }
    }

    $before = maxone_room_allotment_get_override($pdo, $roomTypeId, $stayDate);
    $columns = array_merge(['room_type_id', 'stay_date'], array_keys($fields), ['source', 'updated_by_admin_id']);
    $values = array_merge([$roomTypeId, $stayDate], array_values($fields), ['admin', $adminId]);
    $updates = [];
    foreach (array_keys($fields) as $field) {
        $updates[] = $field . '=' . ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
            ? 'excluded.' . $field
            : 'VALUES(' . $field . ')');
    }
    $updates[] = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'source=excluded.source'
        : 'source=VALUES(source)';
    $updates[] = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'updated_by_admin_id=excluded.updated_by_admin_id'
        : 'updated_by_admin_id=VALUES(updated_by_admin_id)';
    $updates[] = 'updated_at=CURRENT_TIMESTAMP';
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $conflictClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite'
        ? 'ON CONFLICT(room_type_id, stay_date) DO UPDATE SET '
        : 'ON DUPLICATE KEY UPDATE ';

    $statement = $pdo->prepare(
        'INSERT INTO room_inventory_overrides (' . implode(', ', $columns) . ') VALUES (' . $placeholders . ') '
            . $conflictClause . implode(', ', $updates)
    );
    $statement->execute($values);
    $after = maxone_room_allotment_get_override($pdo, $roomTypeId, $stayDate);
    maxone_room_allotment_record_audit(
        $pdo,
        $roomTypeId,
        $roomTypeTitle,
        $stayDate,
        $adminId,
        $action,
        $before,
        $after,
        $batchId
    );
}

function maxone_room_allotment_save_day(
    PDO $pdo,
    int $roomTypeId,
    string $stayDate,
    ?int $unitsTotal,
    ?int $price,
    bool $stopSell,
    int $adminId,
    string $roomTypeTitle = ''
): void {
    if ($roomTypeId < 1 || $adminId < 1) {
        throw new InvalidArgumentException('Data allotment tidak lengkap.');
    }
    maxone_room_allotment_parse_date($stayDate);
    $before = maxone_room_allotment_get_override($pdo, $roomTypeId, $stayDate);
    if ($unitsTotal === null && $price === null && !$stopSell) {
        $delete = $pdo->prepare(
            'DELETE FROM room_inventory_overrides WHERE room_type_id=? AND stay_date=?'
        );
        $delete->execute([$roomTypeId, $stayDate]);
        if ($roomTypeTitle === '') {
            $roomQuery = $pdo->prepare('SELECT title FROM promos WHERE id=?');
            $roomQuery->execute([$roomTypeId]);
            $roomTypeTitle = (string)$roomQuery->fetchColumn();
            if ($roomTypeTitle === '') {
                throw new InvalidArgumentException('Tipe kamar allotment tidak ditemukan.');
            }
        }
        maxone_room_allotment_record_audit(
            $pdo,
            $roomTypeId,
            $roomTypeTitle,
            $stayDate,
            $adminId,
            'daily',
            $before,
            maxone_room_allotment_get_override($pdo, $roomTypeId, $stayDate),
            null
        );
        return;
    }

    maxone_room_allotment_upsert_fields($pdo, $roomTypeId, $stayDate, [
        'units_total' => $unitsTotal,
        'price' => $price,
        'stop_sell' => $stopSell ? 1 : 0,
    ], $adminId, $roomTypeTitle);
}

function maxone_room_allotment_bulk_update(
    PDO $pdo,
    int $roomTypeId,
    DateTimeImmutable $from,
    DateTimeImmutable $through,
    array $fields,
    int $adminId,
    array $weekdays = [1, 2, 3, 4, 5, 6, 7],
    string $roomTypeTitle = ''
): int {
    if ($through < $from || $through->diff($from)->days > 365) {
        throw new InvalidArgumentException('Rentang bulk update harus maksimal 366 hari.');
    }
    if ($fields === []) {
        throw new InvalidArgumentException('Pilih setidaknya satu nilai untuk bulk update.');
    }
    if ($weekdays === []) {
        throw new InvalidArgumentException('Pilih setidaknya satu hari untuk bulk update.');
    }
    foreach ($weekdays as $weekday) {
        if (!is_int($weekday) || $weekday < 1 || $weekday > 7) {
            throw new InvalidArgumentException('Pilihan hari bulk update tidak valid.');
        }
    }

    $matchingDays = 0;
    for ($stayDate = $from; $stayDate <= $through; $stayDate = $stayDate->modify('+1 day')) {
        if (in_array((int)$stayDate->format('N'), $weekdays, true)) {
            $matchingDays++;
        }
    }
    if ($matchingDays === 0) {
        throw new InvalidArgumentException('Tidak ada tanggal dalam rentang yang cocok dengan hari terpilih.');
    }

    $updatedDays = 0;
    $batchId = bin2hex(random_bytes(16));
    for ($stayDate = $from; $stayDate <= $through; $stayDate = $stayDate->modify('+1 day')) {
        if (!in_array((int)$stayDate->format('N'), $weekdays, true)) {
            continue;
        }
        maxone_room_allotment_upsert_fields(
            $pdo,
            $roomTypeId,
            $stayDate->format('Y-m-d'),
            $fields,
            $adminId,
            $roomTypeTitle,
            'bulk',
            $batchId
        );
        $updatedDays++;
    }

    return $updatedDays;
}
