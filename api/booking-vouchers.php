<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';

if (!defined('HB_APP')) {
    define('HB_APP', true);
}

function booking_vouchers_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    booking_vouchers_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$guest = guest_auth_current_user($pdo);
if ($guest === null) {
    booking_vouchers_response(401, ['ok' => false, 'code' => 'authentication_required']);
}
$scope = $_GET['scope'] ?? 'room';
if (!is_string($scope) || !in_array($scope, ['room', 'restaurant'], true)) {
    booking_vouchers_response(400, ['ok' => false, 'code' => 'invalid_voucher_scope']);
}

$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');

try {
    $query = $pdo->prepare(
        "SELECT p.code, p.applies_to, p.discount_type, p.discount_value, p.maximum_discount_amount,
                p.minimum_transaction_amount, p.valid_until,
                CASE
                  WHEN p.valid_until IS NOT NULL AND p.valid_until<? THEN 'expired'
                  WHEN p.is_active<>1 THEN 'inactive'
                  WHEN p.valid_from IS NOT NULL AND p.valid_from>? THEN 'upcoming'
                  ELSE 'active'
                END AS status
         FROM promo_codes p
         INNER JOIN promo_claims c ON c.promo_code_id=p.id AND c.guest_account_id=?
         LEFT JOIN room_bookings redeemed ON redeemed.id=c.redeemed_booking_id
         LEFT JOIN restaurant_orders restaurant_redeemed ON restaurant_redeemed.id=c.redeemed_restaurant_order_id
         WHERE p.promo_type='voucher_claim'
           AND p.applies_to=?
           AND (
             p.audience<>'assigned_users'
             OR EXISTS (
               SELECT 1 FROM promo_voucher_assignments assignment
               WHERE assignment.promo_code_id=p.id
                 AND assignment.guest_account_id=c.guest_account_id
             )
           )
           AND (p.valid_until IS NULL OR DATE_ADD(p.valid_until, INTERVAL 1 MONTH)>=?)
           AND (
             (p.applies_to='room' AND (
               c.redeemed_booking_id IS NULL OR redeemed.id IS NULL
               OR NOT (
                 (redeemed.payment_status='paid' AND redeemed.booking_status='confirmed')
                 OR (redeemed.payment_status='pending' AND redeemed.booking_status='pending'
                     AND redeemed.payment_expires_at>UTC_TIMESTAMP())
               )
             ))
             OR (p.applies_to='restaurant' AND (
               c.redeemed_restaurant_order_id IS NULL OR restaurant_redeemed.id IS NULL
               OR NOT (
                 restaurant_redeemed.payment_status='paid'
                 OR (restaurant_redeemed.payment_status='pending'
                     AND restaurant_redeemed.payment_expires_at>UTC_TIMESTAMP())
               )
             ))
           )
         ORDER BY c.claimed_at DESC, p.id DESC"
    );
    $query->execute([$today, $today, (int)$guest['id'], $scope, $today]);
    booking_vouchers_response(200, ['ok' => true, 'vouchers' => $query->fetchAll(PDO::FETCH_ASSOC)]);
} catch (Throwable $error) {
    error_log('Unable to load active booking vouchers: ' . $error->getMessage());
    booking_vouchers_response(500, ['ok' => false, 'code' => 'booking_vouchers_unavailable']);
}
