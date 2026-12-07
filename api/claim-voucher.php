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
require_once dirname(__DIR__) . '/includes/room-booking.php';

function claim_voucher_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    claim_voucher_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$guest = guest_auth_current_user($pdo);
if ($guest === null) {
    claim_voucher_response(401, ['ok' => false, 'code' => 'authentication_required']);
}

$sessionToken = $_SESSION['csrf'] ?? null;
$requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
    claim_voucher_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody)) {
    claim_voucher_response(400, ['ok' => false, 'code' => 'invalid_request']);
}
try {
    $request = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    claim_voucher_response(400, ['ok' => false, 'code' => 'invalid_request']);
}
if (!is_array($request) || !isset($request['promo_code']) || !is_string($request['promo_code'])) {
    claim_voucher_response(400, ['ok' => false, 'code' => 'invalid_request']);
}

try {
    $claimedCode = maxone_room_booking_claim_voucher($pdo, $request['promo_code'], (int)$guest['id']);
    claim_voucher_response(200, ['ok' => true, 'code' => 'voucher_claimed', 'promo_code' => $claimedCode]);
} catch (RoomPromoUnavailableException $e) {
    $status = $e->reason === 'voucher_already_claimed' ? 409 : 422;
    claim_voucher_response($status, ['ok' => false, 'code' => $e->reason]);
} catch (Throwable $e) {
    error_log('Landing voucher claim failed: ' . $e->getMessage());
    claim_voucher_response(500, ['ok' => false, 'code' => 'voucher_claim_failed']);
}
