<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once dirname(__DIR__) . '/config.php';

$dryRun = in_array('--dry-run', $argv, true);
$lockName = 'maxone_room_hold_expiry';
$lock = $pdo->prepare('SELECT GET_LOCK(?, 0)');
$lock->execute([$lockName]);
if ((int)$lock->fetchColumn() !== 1) {
    fwrite(STDOUT, "Expiry worker is already running; no work started." . PHP_EOL);
    exit(0);
}

if ($dryRun) {
    $count = (int)$pdo->query(
        "SELECT COUNT(*) FROM room_bookings
         WHERE booking_status='pending'
           AND payment_status IN ('pending','unknown')
           AND NOT (cancellation_status='cancelled' AND payment_status='unknown')
           AND payment_expires_at<=UTC_TIMESTAMP()"
    )->fetchColumn();
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    fwrite(STDOUT, 'Would expire ' . $count . ' room hold(s).' . PHP_EOL);
    exit(0);
}

$expiredCount = 0;
try {
    do {
        $pdo->beginTransaction();
        $expiredBookings = $pdo->query(
            "SELECT id
             FROM room_bookings
             WHERE booking_status='pending'
               AND payment_status IN ('pending','unknown')
               AND NOT (cancellation_status='cancelled' AND payment_status='unknown')
               AND payment_expires_at<=UTC_TIMESTAMP()
             ORDER BY id
             LIMIT 100
             FOR UPDATE"
        )->fetchAll(PDO::FETCH_COLUMN);

        if (!$expiredBookings) {
            $pdo->commit();
            break;
        }

        $placeholders = implode(',', array_fill(0, count($expiredBookings), '?'));
        $expire = $pdo->prepare(
            "UPDATE room_bookings
             SET payment_status='expired', booking_status='cancelled'
             WHERE id IN ($placeholders)
               AND booking_status='pending'
               AND payment_status IN ('pending','unknown')
               AND NOT (cancellation_status='cancelled' AND payment_status='unknown')
               AND payment_expires_at<=UTC_TIMESTAMP()"
        );
        $expire->execute(array_map('intval', $expiredBookings));
        $expiredCount += $expire->rowCount();
        $pdo->commit();
    } while (count($expiredBookings) === 100);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Room hold expiry worker failed: ' . $e->getMessage());
    fwrite(STDERR, "Expiry worker failed; check application logs." . PHP_EOL);
    $pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
    exit(1);
}

$pdo->prepare('SELECT RELEASE_LOCK(?)')->execute([$lockName]);
fwrite(
    STDOUT,
    'Expired ' . $expiredCount . ' room hold(s).' . PHP_EOL
);
