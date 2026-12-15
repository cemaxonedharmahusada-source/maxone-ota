<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';
require_once dirname(__DIR__) . '/includes/room-booking-access.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';

guest_auth_no_store();

function room_booking_email_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    room_booking_email_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$guest = guest_auth_current_user($pdo);
$sessionToken = $_SESSION['csrf'] ?? null;
$requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
    room_booking_email_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

try {
    $rawRequest = file_get_contents('php://input');
    if (!is_string($rawRequest) || strlen($rawRequest) > 4096) {
        room_booking_email_response(400, ['ok' => false, 'code' => 'invalid_request']);
    }
    $request = json_decode($rawRequest, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    room_booking_email_response(400, ['ok' => false, 'code' => 'invalid_request']);
}

$invoiceValue = is_array($request) ? ($request['invoice'] ?? null) : null;
$invoice = is_string($invoiceValue) ? trim($invoiceValue) : '';
$accessToken = is_array($request) && is_string($request['access'] ?? null)
    ? (string)$request['access']
    : '';
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    room_booking_email_response(400, ['ok' => false, 'code' => 'invalid_invoice']);
}

$bookingQuery = $pdo->prepare(
    'SELECT invoice_number, guest_account_id, guest_access_token_hash, payment_url,
            payment_status, cancellation_status
     FROM room_bookings WHERE invoice_number=?'
);
$bookingQuery->execute([$invoice]);
$booking = $bookingQuery->fetch(PDO::FETCH_ASSOC);
if (!is_array($booking)
    || ($booking['guest_account_id'] !== null
        && ($guest === null || (int)$booking['guest_account_id'] !== (int)$guest['id']))
    || ($booking['guest_account_id'] === null && !maxone_room_booking_access_matches($booking, $accessToken))) {
    room_booking_email_response(404, ['ok' => false, 'code' => 'booking_not_found']);
}

room_booking_email_response(200, ['ok' => true, 'sent' => false]);
