<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config.php';

function cancellation_expected_ids(string $environmentKey): array
{
    $value = getenv($environmentKey);
    if (!is_string($value) || $value === '') {
        throw new RuntimeException('Expected snapshot order IDs are required.');
    }

    $ids = array_map('intval', explode(',', $value));
    if (in_array(0, $ids, true) || count($ids) !== count(array_unique($ids))) {
        throw new RuntimeException('Snapshot order IDs are invalid.');
    }
    sort($ids, SORT_NUMERIC);
    return $ids;
}

function cancellation_assert_ids_match(array $rows, array $expected): void
{
    $actual = array_map(static fn(array $row): int => (int)$row['id'], $rows);
    sort($actual, SORT_NUMERIC);
    if ($actual !== $expected) {
        throw new RuntimeException('Active order IDs differ from the verified snapshot.');
    }
}

function cancellation_uuid(): string
{
    $bytes = random_bytes(16);
    $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
    $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
    $hex = bin2hex($bytes);
    return substr($hex, 0, 8) . '-' . substr($hex, 8, 4) . '-'
        . substr($hex, 12, 4) . '-' . substr($hex, 16, 4) . '-' . substr($hex, 20);
}

function cancellation_schema_ready(PDO $pdo): bool
{
    $query = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE()
           AND ((TABLE_NAME='room_bookings' AND COLUMN_NAME='cancellation_status')
             OR (TABLE_NAME='restaurant_orders' AND COLUMN_NAME='order_fulfillment_status'))"
    );
    if ((int)$query->fetchColumn() !== 2) {
        return false;
    }

    $query = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE()
           AND TABLE_NAME IN ('order_cancellation_batches','order_cancellation_events')"
    );
    return (int)$query->fetchColumn() === 2;
}

$dryRun = in_array('--dry-run', $argv, true);
if (!$dryRun && getenv('MAXONE_CANCEL_ALL_ORDERS') !== 'CONFIRM') {
    fwrite(STDERR, "Explicit cancellation confirmation is required." . PHP_EOL);
    exit(2);
}

$snapshotHash = getenv('MAXONE_CANCEL_SNAPSHOT_SHA256');
if (!is_string($snapshotHash) || !preg_match('/^[a-f0-9]{64}$/iD', $snapshotHash)) {
    fwrite(STDERR, "A verified snapshot SHA-256 is required." . PHP_EOL);
    exit(2);
}

try {
    if (!cancellation_schema_ready($pdo)) {
        throw new RuntimeException('Cancellation schema is not ready.');
    }
    $expectedRoomIds = cancellation_expected_ids('MAXONE_CANCEL_EXPECTED_ROOM_IDS');
    $expectedRestaurantIds = cancellation_expected_ids('MAXONE_CANCEL_EXPECTED_RESTAURANT_IDS');
} catch (Throwable $e) {
    fwrite(STDERR, 'CANCELLATION_PREFLIGHT_FAILED ' . get_class($e) . PHP_EOL);
    exit(2);
}

$lockName = 'maxone_ota_all_orders_cancellation';
$lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
$lock->execute([$lockName]);
if ((int)$lock->fetchColumn() !== 1) {
    fwrite(STDERR, "Another all-orders cancellation process is active." . PHP_EOL);
    exit(2);
}

$batchId = cancellation_uuid();
$roomChanged = 0;
$restaurantChanged = 0;
$unknownCount = 0;
$paidManualRefundCount = 0;
$committed = false;

try {
    $pdo->exec('SET TRANSACTION ISOLATION LEVEL SERIALIZABLE');
    $pdo->beginTransaction();

    $roomRows = $pdo->query(
        'SELECT id, invoice_number, booking_status, payment_status,
                cancellation_status, manual_review_reason
         FROM room_bookings ORDER BY id FOR UPDATE'
    )->fetchAll(PDO::FETCH_ASSOC);
    $restaurantRows = $pdo->query(
        'SELECT id, invoice_number, order_fulfillment_status, payment_status
         FROM restaurant_orders ORDER BY id FOR UPDATE'
    )->fetchAll(PDO::FETCH_ASSOC);

    cancellation_assert_ids_match($roomRows, $expectedRoomIds);
    cancellation_assert_ids_match($restaurantRows, $expectedRestaurantIds);

    $startedAt = (string)$pdo->query('SELECT UTC_TIMESTAMP(6)')->fetchColumn();
    $roomToCancel = array_values(array_filter(
        $roomRows,
        static fn(array $row): bool => ($row['cancellation_status'] ?? null) !== 'cancelled'
    ));
    $restaurantToCancel = array_values(array_filter(
        $restaurantRows,
        static fn(array $row): bool => ($row['order_fulfillment_status'] ?? null) !== 'cancelled'
    ));
    if ($dryRun) {
        $paidManualRefund = 0;
        $unknownManualReconciliation = 0;
        foreach (array_merge($roomToCancel, $restaurantToCancel) as $row) {
            if (($row['payment_status'] ?? null) === 'paid') {
                $paidManualRefund++;
            } elseif (($row['payment_status'] ?? null) === 'unknown') {
                $unknownManualReconciliation++;
            }
        }
        $pdo->rollBack();
        $output = [
            'mode' => 'dry-run',
            'room_orders_to_cancel' => count($roomToCancel),
            'restaurant_orders_to_cancel' => count($restaurantToCancel),
            'already_cancelled' => count($roomRows) + count($restaurantRows)
                - count($roomToCancel) - count($restaurantToCancel),
            'paid_manual_refund' => $paidManualRefund,
            'unknown_manual_reconciliation' => $unknownManualReconciliation,
            'snapshot_ids_match' => true,
            'transaction_rolled_back' => true,
        ];
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        echo json_encode($output, JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }

    if ($roomToCancel === [] && $restaurantToCancel === []) {
        $pdo->rollBack();
        $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
        echo json_encode([
            'mode' => 'already_cancelled',
            'room_orders_to_cancel' => 0,
            'restaurant_orders_to_cancel' => 0,
            'transaction_rolled_back' => true,
        ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
        exit(0);
    }

    $batchInsert = $pdo->prepare(
        "INSERT INTO order_cancellation_batches
         (batch_id, authorization_source, snapshot_sha256, status, started_at)
         VALUES (?, 'user_authorized_request', ?, 'running', ?)"
    );
    $batchInsert->execute([$batchId, strtoupper($snapshotHash), $startedAt]);

    $eventInsert = $pdo->prepare(
        'INSERT INTO order_cancellation_events
         (batch_id, order_type, order_id, invoice_number, previous_order_status,
          resulting_order_status, previous_cancellation_status, resulting_cancellation_status,
          previous_payment_status, resulting_payment_status, manual_action, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6))'
    );
    $roomUpdate = $pdo->prepare(
        'UPDATE room_bookings
         SET cancellation_status=?, booking_status=?, manual_review_reason=?
         WHERE id=? AND payment_status=? AND booking_status=?
           AND cancellation_status <=> ?'
    );

    foreach ($roomRows as $row) {
        $previousCancellation = $row['cancellation_status'];
        if ($previousCancellation === 'cancelled') {
            continue;
        }

        $paymentStatus = (string)$row['payment_status'];
        $previousBookingStatus = (string)$row['booking_status'];
        $bookingStatus = $paymentStatus === 'unknown'
            ? $previousBookingStatus
            : 'cancelled';
        $reason = $row['manual_review_reason'];
        $manualAction = 'cancelled';
        if ($paymentStatus === 'paid') {
            $manualAction = 'manual_refund_required';
            if (!is_string($reason) || $reason === '') {
                $reason = 'cancellation_refund_manual';
            }
            $paidManualRefundCount++;
        } elseif ($paymentStatus === 'unknown') {
            $manualAction = 'manual_reconciliation_hold_retained';
            $reason = is_string($reason) && $reason !== ''
                ? $reason
                : 'cancellation_unknown_reconciliation';
            $unknownCount++;
        }

        $roomUpdate->execute([
            'cancelled',
            $bookingStatus,
            $reason,
            (int)$row['id'],
            $paymentStatus,
            $previousBookingStatus,
            $previousCancellation,
        ]);
        if ($roomUpdate->rowCount() !== 1) {
            throw new RuntimeException('A room booking changed during cancellation.');
        }

        $eventInsert->execute([
            $batchId,
            'room',
            (int)$row['id'],
            (string)$row['invoice_number'],
            $previousBookingStatus,
            $bookingStatus,
            $previousCancellation,
            'cancelled',
            $paymentStatus,
            $paymentStatus,
            $manualAction,
        ]);
        $roomChanged++;
    }

    $restaurantUpdate = $pdo->prepare(
        'UPDATE restaurant_orders
         SET order_fulfillment_status=?
         WHERE id=? AND payment_status=?
           AND order_fulfillment_status <=> ?'
    );
    foreach ($restaurantRows as $row) {
        $previousFulfillment = $row['order_fulfillment_status'];
        if ($previousFulfillment === 'cancelled') {
            continue;
        }

        $paymentStatus = (string)$row['payment_status'];
        $manualAction = 'cancelled';
        if ($paymentStatus === 'paid') {
            $manualAction = 'manual_refund_required';
            $paidManualRefundCount++;
        } elseif ($paymentStatus === 'unknown') {
            $manualAction = 'manual_reconciliation_required';
            $unknownCount++;
        }

        $restaurantUpdate->execute([
            'cancelled',
            (int)$row['id'],
            $paymentStatus,
            $previousFulfillment,
        ]);
        if ($restaurantUpdate->rowCount() !== 1) {
            throw new RuntimeException('A restaurant order changed during cancellation.');
        }

        $eventInsert->execute([
            $batchId,
            'restaurant',
            (int)$row['id'],
            (string)$row['invoice_number'],
            $previousFulfillment,
            'cancelled',
            null,
            null,
            $paymentStatus,
            $paymentStatus,
            $manualAction,
        ]);
        $restaurantChanged++;
    }

    $roomUncancelled = (int)$pdo->query(
        "SELECT COUNT(*) FROM room_bookings WHERE cancellation_status IS NULL OR cancellation_status<>'cancelled'"
    )->fetchColumn();
    $restaurantUncancelled = (int)$pdo->query(
        "SELECT COUNT(*) FROM restaurant_orders
         WHERE order_fulfillment_status IS NULL OR order_fulfillment_status<>'cancelled'"
    )->fetchColumn();
    if ($roomUncancelled !== 0 || $restaurantUncancelled !== 0) {
        throw new RuntimeException('Post-update cancellation verification failed.');
    }

    $batchUpdate = $pdo->prepare(
        "UPDATE order_cancellation_batches
         SET status='completed', completed_at=UTC_TIMESTAMP(6),
             room_order_count=?, restaurant_order_count=?,
             payment_unknown_count=?, paid_manual_refund_count=?
         WHERE batch_id=? AND status='running'"
    );
    $batchUpdate->execute([
        count($roomRows),
        count($restaurantRows),
        $unknownCount,
        $paidManualRefundCount,
        $batchId,
    ]);
    if ($batchUpdate->rowCount() !== 1) {
        throw new RuntimeException('Cancellation audit batch could not be completed.');
    }

    $pdo->commit();
    $committed = true;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('All-orders cancellation transaction failed (' . get_class($e) . ').');
    fwrite(STDERR, 'CANCELLATION_ROLLED_BACK ' . get_class($e) . PHP_EOL);
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    exit(1);
}

$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
echo json_encode([
    'mode' => 'completed',
    'batch_id' => $batchId,
    'room_orders_marked_cancelled' => $roomChanged,
    'restaurant_orders_marked_cancelled' => $restaurantChanged,
    'paid_manual_refund' => $paidManualRefundCount,
    'unknown_manual_reconciliation' => $unknownCount,
    'committed' => $committed,
], JSON_UNESCAPED_SLASHES) . PHP_EOL;
