<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/room-booking.php';

function promo_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function promo_test_rejects(PDO $pdo, string $code, ?int $guestId, array $quote, string $reason): void
{
    try {
        maxone_room_booking_apply_promo($pdo, $code, $quote, $guestId);
    } catch (RoomPromoUnavailableException $e) {
        promo_test_assert($e->reason === $reason, $code . ' returned an unexpected rejection reason.');
        return;
    }
    throw new RuntimeException($code . ' should have been rejected.');
}

function promo_test_claim_rejects(PDO $pdo, string $code, int $guestId, string $reason): void
{
    try {
        maxone_room_booking_claim_voucher($pdo, $code, $guestId);
    } catch (RoomPromoUnavailableException $e) {
        promo_test_assert($e->reason === $reason, $code . ' claim returned an unexpected rejection reason.');
        return;
    }
    throw new RuntimeException($code . ' claim should have been rejected.');
}

try {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->sqliteCreateFunction('UTC_TIMESTAMP', static function (): string {
        return gmdate('Y-m-d H:i:s');
    });
    $pdo->exec(
        'CREATE TABLE promo_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT, promo_type TEXT,
            audience TEXT NOT NULL DEFAULT \'all_users\', applies_to TEXT NOT NULL DEFAULT \'room\', discount_type TEXT,
            discount_value INTEGER, maximum_discount_amount INTEGER, valid_from TEXT, valid_until TEXT,
            minimum_transaction_amount INTEGER, total_quota INTEGER, per_account_limit INTEGER, is_active INTEGER
        )'
    );
    $pdo->exec(
        'CREATE TABLE guest_accounts (
            id INTEGER PRIMARY KEY, created_at TEXT NOT NULL
        )'
    );
    $pdo->exec(
        "INSERT INTO guest_accounts (id,created_at)
         VALUES (11,datetime('now','-31 days')),(14,datetime('now','-29 days'))"
    );
    $pdo->exec(
        'CREATE TABLE promo_claims (
            id INTEGER PRIMARY KEY AUTOINCREMENT, promo_code_id INTEGER, guest_account_id INTEGER,
            redeemed_booking_id INTEGER, UNIQUE(promo_code_id, guest_account_id)
        )'
    );
    $pdo->exec(
        'CREATE TABLE room_bookings (
            id INTEGER PRIMARY KEY AUTOINCREMENT, promo_code_snapshot TEXT, payment_status TEXT,
            booking_status TEXT, payment_expires_at TEXT, guest_account_id INTEGER
        )'
    );

    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    $tomorrow = (new DateTimeImmutable('tomorrow', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    $yesterday = (new DateTimeImmutable('yesterday', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    $insert = $pdo->prepare(
        'INSERT INTO promo_codes
            (code,promo_type,discount_type,discount_value,maximum_discount_amount,valid_from,valid_until,
             minimum_transaction_amount,total_quota,per_account_limit,is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insert->execute(['VALID25', 'promo_code', 'percent', 25, null, $today, $today, 100000, 3, 2, 1]);
    $insert->execute(['CAPPED25', 'promo_code', 'percent', 25, 3000, null, null, 0, null, null, 1]);
    $insert->execute(['FUTURE', 'promo_code', 'fixed', 1000, null, $tomorrow, null, 0, null, null, 1]);
    $insert->execute(['EXPIRED', 'promo_code', 'fixed', 1000, null, null, $yesterday, 0, null, null, 1]);
    $insert->execute(['MINIMUM', 'promo_code', 'fixed', 1000, null, null, null, 100001, null, null, 1]);
    $insert->execute(['GLOBAL', 'promo_code', 'fixed', 1000, null, null, null, 0, 1, null, 1]);
    $insert->execute(['ACCOUNT', 'promo_code', 'fixed', 1000, null, null, null, 0, null, 1, 1]);
    $insert->execute(['PENDING_ACCOUNT', 'promo_code', 'fixed', 1000, null, null, null, 0, null, 1, 1]);
    $insert->execute(['EXPIRED_ACCOUNT', 'promo_code', 'fixed', 1000, null, null, null, 0, null, 1, 1]);
    $insert->execute(['VOUCHER', 'voucher_claim', 'percent', 20, 2500, null, null, 0, 1, 1, 1]);
    $voucherPromoId = (int)$pdo->lastInsertId();
    $insert->execute(['VOUCHER_REDEEMED', 'voucher_claim', 'fixed', 1000, null, null, null, 0, null, null, 1]);
    $redeemedPromoId = (int)$pdo->lastInsertId();
    $insert->execute(['NEWONLY', 'voucher_claim', 'fixed', 2000, null, null, null, 0, null, null, 1]);
    $insert->execute(['NEWCODE', 'promo_code', 'fixed', 2000, null, null, null, 0, null, null, 1]);
    $pdo->exec("UPDATE promo_codes SET audience='new_users' WHERE code='NEWONLY'");
    $pdo->exec("UPDATE promo_codes SET audience='new_users' WHERE code='NEWCODE'");

    $quote = ['room_amount' => 20000, 'total_amount' => 100000];
    promo_test_assert(!maxone_room_booking_guest_is_new($pdo, 11), 'Accounts older than 30 days should not be treated as new.');
    promo_test_assert(maxone_room_booking_guest_is_new($pdo, 14), 'Accounts created within 30 days should be treated as new.');
    $valid = maxone_room_booking_apply_promo($pdo, 'VALID25', $quote, 7);
    promo_test_assert($valid['promo_discount_amount'] === 5000, 'Percentage discount should use the room subtotal.');
    promo_test_assert($valid['total_amount'] === 95000, 'Discount should reduce the booking total.');
    $previouslyCapped = maxone_room_booking_apply_promo($pdo, 'CAPPED25', $quote, 7);
    promo_test_assert($previouslyCapped['promo_discount_amount'] === 5000, 'Stored legacy caps should not limit percentage discounts.');
    promo_test_assert(!array_key_exists('promo_maximum_discount_amount', $previouslyCapped), 'Applied promos should not expose a maximum discount cap.');
    promo_test_rejects($pdo, 'FUTURE', 7, $quote, 'promo_not_started');
    promo_test_rejects($pdo, 'EXPIRED', 7, $quote, 'promo_expired');
    promo_test_rejects($pdo, 'MINIMUM', 7, $quote, 'promo_minimum_not_met');

    $bookingInsert = $pdo->prepare(
        'INSERT INTO room_bookings
            (promo_code_snapshot, payment_status, booking_status, payment_expires_at, guest_account_id)
         VALUES (?, ?, ?, ?, ?)'
    );
    $bookingInsert->execute(['GLOBAL', 'failed', 'cancelled', '2099-01-01 00:00:00', 7]);
    maxone_room_booking_apply_promo($pdo, 'GLOBAL', $quote, 7);
    $bookingInsert->execute(['GLOBAL', 'pending', 'pending', '2099-01-01 00:00:00', 7]);
    promo_test_rejects($pdo, 'GLOBAL', 7, $quote, 'promo_total_quota_exceeded');

    promo_test_rejects($pdo, 'ACCOUNT', null, $quote, 'account_required');
    $bookingInsert->execute(['ACCOUNT', 'paid', 'confirmed', '2000-01-01 00:00:00', 7]);
    promo_test_rejects($pdo, 'ACCOUNT', 7, $quote, 'promo_account_limit_reached');
    maxone_room_booking_apply_promo($pdo, 'ACCOUNT', $quote, 8);
    $bookingInsert->execute(['PENDING_ACCOUNT', 'pending', 'pending', '2099-01-01 00:00:00', 9]);
    promo_test_rejects($pdo, 'PENDING_ACCOUNT', 9, $quote, 'promo_account_limit_reached');
    $bookingInsert->execute(['EXPIRED_ACCOUNT', 'pending', 'pending', '2000-01-01 00:00:00', 10]);
    maxone_room_booking_apply_promo($pdo, 'EXPIRED_ACCOUNT', $quote, 10);

    promo_test_rejects($pdo, 'VOUCHER', null, $quote, 'account_required');
    promo_test_rejects($pdo, 'VOUCHER', 11, $quote, 'voucher_not_claimed');
    promo_test_assert(
        maxone_room_booking_claim_voucher($pdo, 'VOUCHER', 11) === 'VOUCHER',
        'Guest should be able to claim an available voucher.'
    );
    promo_test_claim_rejects($pdo, 'VOUCHER', 11, 'voucher_already_claimed');
    promo_test_claim_rejects($pdo, 'VOUCHER', 12, 'promo_total_quota_exceeded');
    $claimedVoucher = maxone_room_booking_apply_promo($pdo, 'VOUCHER', $quote, 11);
    promo_test_assert($claimedVoucher['promo_discount_amount'] === 4000, 'Claim vouchers should apply the full percentage discount.');
    $bookingInsert->execute(['unrelated', 'pending', 'pending', '2099-01-01 00:00:00', 12]);
    $activeBookingId = (int)$pdo->lastInsertId();
    $pdo->prepare('UPDATE promo_claims SET redeemed_booking_id=? WHERE promo_code_id=? AND guest_account_id=?')
        ->execute([$activeBookingId, $voucherPromoId, 11]);
    promo_test_rejects($pdo, 'VOUCHER', 11, $quote, 'voucher_already_redeemed');

    $bookingInsert->execute(['unrelated', 'failed', 'cancelled', '2000-01-01 00:00:00', 13]);
    $failedBookingId = (int)$pdo->lastInsertId();
    maxone_room_booking_claim_voucher($pdo, 'VOUCHER_REDEEMED', 13);
    $pdo->prepare('UPDATE promo_claims SET redeemed_booking_id=? WHERE promo_code_id=? AND guest_account_id=?')
        ->execute([$failedBookingId, $redeemedPromoId, 13]);
    maxone_room_booking_apply_promo($pdo, 'VOUCHER_REDEEMED', $quote, 13);

    promo_test_claim_rejects($pdo, 'NEWONLY', 11, 'new_user_only');
    promo_test_rejects($pdo, 'NEWONLY', 11, $quote, 'new_user_only');
    promo_test_rejects($pdo, 'NEWCODE', null, $quote, 'account_required');
    promo_test_rejects($pdo, 'NEWCODE', 11, $quote, 'new_user_only');
    $newUserPromoCode = maxone_room_booking_apply_promo($pdo, 'NEWCODE', $quote, 14);
    promo_test_assert($newUserPromoCode['promo_discount_amount'] === 2000, 'New users should be able to redeem a targeted promo code.');
    promo_test_assert(
        maxone_room_booking_claim_voucher($pdo, 'NEWONLY', 14) === 'NEWONLY',
        'Accounts created within 30 days should be able to claim new-user vouchers.'
    );
    $pdo->exec("UPDATE guest_accounts SET created_at=datetime('now','-31 days') WHERE id=14");
    $newUserVoucher = maxone_room_booking_apply_promo($pdo, 'NEWONLY', $quote, 14);
    promo_test_assert($newUserVoucher['promo_discount_amount'] === 2000, 'An already-claimed new-user voucher should remain usable after the account ages out.');

    echo "Room promo rule tests passed." . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Room promo rule tests failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
