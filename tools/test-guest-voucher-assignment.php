<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/room-booking.php';
require_once dirname(__DIR__) . '/includes/restaurant-promo.php';
require_once dirname(__DIR__) . '/includes/admin-guest-vouchers.php';
require_once dirname(__DIR__) . '/includes/admin-guest-accounts.php';

function guest_voucher_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function guest_voucher_expect_reason(callable $action, string $reason): void
{
    try {
        $action();
    } catch (RoomPromoUnavailableException|RestaurantPromoUnavailableException|AdminGuestVoucherAssignmentException|AdminGuestAccountDeletionException $error) {
        guest_voucher_assert($error->reason === $reason, 'Unexpected voucher rejection reason.');
        return;
    }
    throw new RuntimeException('Expected voucher action to be rejected.');
}

try {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->sqliteCreateFunction('UTC_TIMESTAMP', static function (): string {
        return gmdate('Y-m-d H:i:s');
    });
    $pdo->exec(
        'CREATE TABLE promo_codes (
            id INTEGER PRIMARY KEY AUTOINCREMENT, code TEXT UNIQUE, promo_type TEXT, audience TEXT,
            applies_to TEXT, discount_type TEXT, discount_value INTEGER, maximum_discount_amount INTEGER,
            valid_from TEXT, valid_until TEXT, minimum_transaction_amount INTEGER, total_quota INTEGER,
            per_account_limit INTEGER, is_active INTEGER
        )'
    );
    $pdo->exec('CREATE TABLE guest_accounts (id INTEGER PRIMARY KEY, created_at TEXT)');
    $pdo->exec('CREATE TABLE admins (id INTEGER PRIMARY KEY, username TEXT)');
    $pdo->exec(
        'CREATE TABLE promo_claims (
            id INTEGER PRIMARY KEY AUTOINCREMENT, promo_code_id INTEGER, guest_account_id INTEGER,
            redeemed_booking_id INTEGER, redeemed_restaurant_order_id INTEGER,
            UNIQUE(promo_code_id, guest_account_id)
        )'
    );
    $pdo->exec(
        'CREATE TABLE promo_voucher_assignments (
            id INTEGER PRIMARY KEY AUTOINCREMENT, promo_code_id INTEGER, guest_account_id INTEGER,
            assigned_by_admin_id INTEGER, assigned_at TEXT DEFAULT CURRENT_TIMESTAMP,
            UNIQUE(promo_code_id, guest_account_id)
        )'
    );
    $pdo->exec(
        'CREATE TABLE room_bookings (
            id INTEGER PRIMARY KEY AUTOINCREMENT, promo_code_snapshot TEXT, payment_status TEXT,
            booking_status TEXT, payment_expires_at TEXT, guest_account_id INTEGER
        )'
    );
    $pdo->exec(
        'CREATE TABLE restaurant_orders (
            id INTEGER PRIMARY KEY AUTOINCREMENT, promo_code_snapshot TEXT, payment_status TEXT,
            payment_expires_at TEXT, guest_account_id INTEGER
        )'
    );
    $pdo->exec("INSERT INTO guest_accounts (id) VALUES (101),(102),(103)");
    $pdo->exec("INSERT INTO admins (id, username) VALUES (1, 'admin')");

    $insertPromo = $pdo->prepare(
        'INSERT INTO promo_codes
            (code,promo_type,audience,applies_to,discount_type,discount_value,valid_until,
             minimum_transaction_amount,total_quota,per_account_limit,is_active)
        VALUES (?,\'voucher_claim\',\'assigned_users\',?,\'fixed\',?,NULL,0,?,?,1)'
    );
    $insertPromo->execute(['ROOMVIP', 'room', 1000, 1, 1]);
    $roomPromoId = (int)$pdo->lastInsertId();
    $insertPromo->execute(['RESTVIP', 'restaurant', 500, null, null]);
    $restaurantPromoId = (int)$pdo->lastInsertId();
    $pdo->exec("UPDATE promo_codes SET discount_type='percent', discount_value=10, maximum_discount_amount=300 WHERE code='RESTVIP'");
    $insertPromoCode = $pdo->prepare(
        'INSERT INTO promo_codes
            (code,promo_type,audience,applies_to,discount_type,discount_value,valid_until,
             minimum_transaction_amount,total_quota,per_account_limit,is_active)
         VALUES (?,\'promo_code\',\'assigned_users\',?,\'fixed\',?,NULL,0,?,?,1)'
    );
    $insertPromoCode->execute(['ROOMCODEVIP', 'room', 1000, 1, 1]);
    $roomCodePromoId = (int)$pdo->lastInsertId();
    $insertPromoCode->execute(['RESTCODEVIP', 'restaurant', 500, null, null]);
    $restaurantCodePromoId = (int)$pdo->lastInsertId();

    $roomQuote = ['room_amount' => 10000, 'total_amount' => 15000];
    guest_voucher_expect_reason(
        static fn() => maxone_room_booking_apply_promo($pdo, 'ROOMVIP', $roomQuote, 102),
        'voucher_not_assigned'
    );
    guest_voucher_expect_reason(
        static fn() => maxone_room_booking_claim_voucher($pdo, 'ROOMVIP', 102),
        'voucher_assigned_only'
    );
    guest_voucher_expect_reason(
        static fn() => maxone_room_booking_apply_promo($pdo, 'ROOMCODEVIP', $roomQuote, 102),
        'voucher_not_assigned'
    );
    guest_voucher_expect_reason(
        static fn() => maxone_room_booking_apply_promo($pdo, 'ROOMCODEVIP', $roomQuote, null),
        'account_required'
    );

    guest_voucher_assert(
        maxone_admin_assign_guest_voucher($pdo, $roomPromoId, 101, 1) === 'ROOMVIP',
        'Admin should be able to assign a targeted room voucher.'
    );
    guest_voucher_assert(
        (int)$pdo->query('SELECT COUNT(*) FROM promo_claims WHERE promo_code_id=' . $roomPromoId)->fetchColumn() === 1,
        'An assigned voucher should be available in the guest claim ledger.'
    );
    $roomDiscount = maxone_room_booking_apply_promo($pdo, 'ROOMVIP', $roomQuote, 101);
    guest_voucher_assert($roomDiscount['promo_discount_amount'] === 1000, 'The assigned guest should be able to redeem the voucher.');
    guest_voucher_expect_reason(
        static fn() => maxone_admin_assign_guest_voucher($pdo, $roomPromoId, 101, 1),
        'already_assigned'
    );
    guest_voucher_expect_reason(
        static fn() => maxone_admin_assign_guest_voucher($pdo, $roomPromoId, 102, 1),
        'quota_exceeded'
    );

    guest_voucher_assert(
        maxone_admin_assign_guest_voucher($pdo, $roomCodePromoId, 101, 1) === 'ROOMCODEVIP',
        'Admin should be able to assign a targeted room Redeem Code.'
    );
    guest_voucher_assert(
        (int)$pdo->query('SELECT COUNT(*) FROM promo_claims WHERE promo_code_id=' . $roomCodePromoId)->fetchColumn() === 0,
        'Assigning a Redeem Code should not create a voucher claim.'
    );
    $roomCodeDiscount = maxone_room_booking_apply_promo($pdo, 'ROOMCODEVIP', $roomQuote, 101);
    guest_voucher_assert($roomCodeDiscount['promo_discount_amount'] === 1000, 'The assigned guest should be able to redeem the room Redeem Code.');
    guest_voucher_expect_reason(
        static fn() => maxone_admin_assign_guest_voucher($pdo, $roomCodePromoId, 102, 1),
        'quota_exceeded'
    );

    maxone_admin_assign_guest_voucher($pdo, $restaurantPromoId, 101, 1);
    $restaurantDiscount = maxone_restaurant_apply_promo($pdo, 'RESTVIP', 5000, 101);
    guest_voucher_assert($restaurantDiscount['discount_amount'] === 500, 'Stored legacy caps should not limit restaurant percentage discounts.');
    guest_voucher_expect_reason(
        static fn() => maxone_restaurant_apply_promo($pdo, 'RESTVIP', 5000, 102),
        'voucher_not_assigned'
    );
    guest_voucher_expect_reason(
        static fn() => maxone_restaurant_apply_promo($pdo, 'RESTCODEVIP', 5000, 102),
        'voucher_not_assigned'
    );
    maxone_admin_assign_guest_voucher($pdo, $restaurantCodePromoId, 101, 1);
    $restaurantCodeDiscount = maxone_restaurant_apply_promo($pdo, 'RESTCODEVIP', 5000, 101);
    guest_voucher_assert($restaurantCodeDiscount['discount_amount'] === 500, 'The assigned guest should be able to redeem the restaurant Redeem Code.');

    guest_voucher_expect_reason(
        static fn() => maxone_admin_delete_guest_account($pdo, 101),
        'linked_records'
    );
    guest_voucher_assert(
        (int)$pdo->query('SELECT COUNT(*) FROM guest_accounts WHERE id=101')->fetchColumn() === 1,
        'An account with voucher history must remain intact when deletion is blocked.'
    );
    $pdo->exec("INSERT INTO room_bookings (guest_account_id, payment_status, booking_status) VALUES (102, 'pending', 'pending')");
    guest_voucher_expect_reason(
        static fn() => maxone_admin_delete_guest_account($pdo, 102),
        'linked_records'
    );
    guest_voucher_assert(
        (int)$pdo->query('SELECT COUNT(*) FROM guest_accounts WHERE id=102')->fetchColumn() === 1
            && (int)$pdo->query('SELECT COUNT(*) FROM room_bookings WHERE guest_account_id=102')->fetchColumn() === 1,
        'An account with booking history and its booking must remain intact when deletion is blocked.'
    );
    maxone_admin_delete_guest_account($pdo, 103);
    guest_voucher_assert(
        (int)$pdo->query('SELECT COUNT(*) FROM guest_accounts WHERE id=103')->fetchColumn() === 0,
        'An account without related history should be deleted.'
    );
    guest_voucher_expect_reason(
        static fn() => maxone_admin_delete_guest_account($pdo, 999),
        'guest_not_found'
    );

    echo "Guest voucher and account admin tests passed." . PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, 'Guest voucher assignment tests failed: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
