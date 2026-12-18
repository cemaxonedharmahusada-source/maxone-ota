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

function maxone_room_allotment_upsert_fields(
    PDO $pdo,
    int $roomTypeId,
    string $stayDate,
    array $fields,
    int $adminId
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
}

function maxone_room_allotment_save_day(
    PDO $pdo,
    int $roomTypeId,
    string $stayDate,
    ?int $unitsTotal,
    ?int $price,
    bool $stopSell,
    int $adminId
): void {
    if ($roomTypeId < 1 || $adminId < 1) {
        throw new InvalidArgumentException('Data allotment tidak lengkap.');
    }
    maxone_room_allotment_parse_date($stayDate);
    if ($unitsTotal === null && $price === null && !$stopSell) {
        $delete = $pdo->prepare(
            'DELETE FROM room_inventory_overrides WHERE room_type_id=? AND stay_date=?'
        );
        $delete->execute([$roomTypeId, $stayDate]);
        return;
    }

    maxone_room_allotment_upsert_fields($pdo, $roomTypeId, $stayDate, [
        'units_total' => $unitsTotal,
        'price' => $price,
        'stop_sell' => $stopSell ? 1 : 0,
    ], $adminId);
}

function maxone_room_allotment_bulk_update(
    PDO $pdo,
    int $roomTypeId,
    DateTimeImmutable $from,
    DateTimeImmutable $through,
    array $fields,
    int $adminId
): int {
    if ($through < $from || $through->diff($from)->days > 365) {
        throw new InvalidArgumentException('Rentang bulk update harus maksimal 366 hari.');
    }
    if ($fields === []) {
        throw new InvalidArgumentException('Pilih setidaknya satu nilai untuk bulk update.');
    }

    $updatedDays = 0;
    for ($stayDate = $from; $stayDate <= $through; $stayDate = $stayDate->modify('+1 day')) {
        maxone_room_allotment_upsert_fields(
            $pdo,
            $roomTypeId,
            $stayDate->format('Y-m-d'),
            $fields,
            $adminId
        );
        $updatedDays++;
    }

    return $updatedDays;
}
