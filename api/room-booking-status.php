<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';
require_once dirname(__DIR__) . '/includes/doku-checkout.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
$paymentConfig = require dirname(__DIR__) . '/config/payment.php';

function room_booking_status_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    room_booking_status_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$guest = guest_auth_current_user($pdo);
if ($guest === null) {
    room_booking_status_response(401, ['ok' => false, 'code' => 'authentication_required']);
}
$sessionToken = $_SESSION['csrf'] ?? null;
$requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
    room_booking_status_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

try {
    $request = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    room_booking_status_response(400, ['ok' => false, 'code' => 'invalid_request']);
}
$invoice = is_array($request) ? trim((string)($request['invoice'] ?? '')) : '';
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    room_booking_status_response(400, ['ok' => false, 'code' => 'invalid_invoice']);
}

$bookingQuery = $pdo->prepare(
    'SELECT invoice_number, amount, payment_status, booking_status, payment_provider
     FROM room_bookings WHERE invoice_number = ? AND guest_account_id = ?'
);
$bookingQuery->execute([$invoice, (int)$guest['id']]);
$booking = $bookingQuery->fetch();
if (!is_array($booking)) {
    room_booking_status_response(404, ['ok' => false, 'code' => 'booking_not_found']);
}

if ($booking['payment_status'] !== 'pending') {
    room_booking_status_response(200, [
        'ok' => true,
        'payment_status' => $booking['payment_status'],
        'booking_status' => $booking['booking_status'],
        'bill_url' => $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed'
            ? 'room-booking-bill.php?invoice=' . rawurlencode($invoice)
            : null,
    ]);
}

$profile = maxone_doku_profile_for_booking($paymentConfig, (string)$booking['payment_provider']);
if ($profile === null) {
    room_booking_status_response(200, [
        'ok' => true,
        'payment_status' => $booking['payment_status'],
        'booking_status' => $booking['booking_status'],
        'bill_url' => null,
    ]);
}
if (!maxone_doku_profile_is_configured($profile)) {
    room_booking_status_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
}
if (!extension_loaded('curl')) {
    error_log('DOKU room payment status check requires the PHP cURL extension.');
    room_booking_status_response(503, ['ok' => false, 'code' => 'payment_gateway_unavailable']);
}

$target = '/orders/v1/status/' . rawurlencode($invoice);
$body = '';
$requestId = bin2hex(random_bytes(16));
$timestamp = gmdate('Y-m-d\TH:i:s\Z');
$signature = maxone_doku_checkout_signature(
    (string)$profile['client_id'],
    $requestId,
    $timestamp,
    $target,
    $body,
    (string)$profile['secret_key'],
    false
);
$curl = curl_init(rtrim((string)$profile['base_url'], '/') . $target);
curl_setopt_array($curl, [
    CURLOPT_CUSTOMREQUEST => 'GET',
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_CONNECTTIMEOUT => min(8, $paymentConfig['doku']['request_timeout_seconds']),
    CURLOPT_TIMEOUT => $paymentConfig['doku']['request_timeout_seconds'],
    CURLOPT_HTTPHEADER => [
        'Accept: application/json',
        'Content-Type: application/json',
        'Client-Id: ' . $profile['client_id'],
        'Request-Id: ' . $requestId,
        'Request-Timestamp: ' . $timestamp,
        'Request-Target: ' . $target,
        'Signature: ' . $signature,
    ],
]);
$responseBody = curl_exec($curl);
$curlError = curl_error($curl);
$httpStatus = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
curl_close($curl);
if (!is_string($responseBody) || $httpStatus < 200 || $httpStatus >= 300) {
    error_log('DOKU status check failed for room booking ' . $invoice . ' (HTTP ' . $httpStatus . '; ' . $curlError . ').');
    room_booking_status_response(502, ['ok' => false, 'code' => 'payment_status_provider_error']);
}

try {
    $gatewayResponse = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    error_log('DOKU status check returned invalid JSON for room booking ' . $invoice . '.');
    room_booking_status_response(502, ['ok' => false, 'code' => 'payment_status_provider_error']);
}
$order = $gatewayResponse['order'] ?? $gatewayResponse['response']['order'] ?? null;
$transaction = $gatewayResponse['transaction'] ?? $gatewayResponse['response']['transaction'] ?? null;
$returnedInvoice = is_array($order) ? ($order['invoice_number'] ?? null) : null;
$returnedAmount = is_array($order) ? maxone_doku_amount($order['amount'] ?? null) : null;
$transactionStatus = is_array($transaction) ? strtoupper((string)($transaction['status'] ?? '')) : '';
$transactionId = is_array($transaction) ? ($transaction['id'] ?? null) : null;
$transactionId = is_int($transactionId) ? (string)$transactionId : $transactionId;
if ($returnedInvoice !== $invoice || $returnedAmount === null || $returnedAmount !== (int)$booking['amount']
    || !in_array($transactionStatus, ['SUCCESS', 'FAILED', 'EXPIRED', 'PENDING', 'TIMEOUT', 'REDIRECT', 'VOIDED', 'REFUNDED'], true)
    || ($transactionId !== null && (!is_string($transactionId) || strlen($transactionId) > 100))) {
    error_log('DOKU status response failed validation for room booking ' . $invoice . '.');
    room_booking_status_response(502, ['ok' => false, 'code' => 'payment_status_provider_error']);
}

if (in_array($transactionStatus, ['SUCCESS', 'FAILED', 'EXPIRED', 'VOIDED', 'REFUNDED'], true)) {
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare(
            'SELECT id, payment_status FROM room_bookings
             WHERE invoice_number = ? AND guest_account_id = ? FOR UPDATE'
        );
        $lock->execute([$invoice, (int)$guest['id']]);
        $lockedBooking = $lock->fetch();
        if (is_array($lockedBooking) && $lockedBooking['payment_status'] === 'pending') {
            if ($transactionStatus === 'SUCCESS') {
                $pdo->prepare(
                    "UPDATE room_bookings SET payment_status = 'paid', booking_status = 'confirmed',
                     provider_txn_id = COALESCE(?, provider_txn_id), paid_at = COALESCE(paid_at, UTC_TIMESTAMP())
                     WHERE id = ? AND payment_status = 'pending'"
                )->execute([$transactionId, $lockedBooking['id']]);
            } elseif ($transactionStatus === 'REFUNDED') {
                $pdo->prepare(
                    "UPDATE room_bookings SET payment_status = 'refunded', booking_status = 'cancelled'
                     WHERE id = ? AND payment_status = 'pending'"
                )->execute([$lockedBooking['id']]);
            } else {
                $paymentStatus = $transactionStatus === 'EXPIRED' ? 'expired' : 'failed';
                $pdo->prepare(
                    "UPDATE room_bookings SET payment_status = ?, booking_status = 'cancelled'
                     WHERE id = ? AND payment_status = 'pending'"
                )->execute([$paymentStatus, $lockedBooking['id']]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

$refresh = $pdo->prepare(
    'SELECT payment_status, booking_status FROM room_bookings
     WHERE invoice_number = ? AND guest_account_id = ?'
);
$refresh->execute([$invoice, (int)$guest['id']]);
$updatedBooking = $refresh->fetch();
if (!is_array($updatedBooking)) {
    room_booking_status_response(404, ['ok' => false, 'code' => 'booking_not_found']);
}
room_booking_status_response(200, [
    'ok' => true,
    'payment_status' => $updatedBooking['payment_status'],
    'booking_status' => $updatedBooking['booking_status'],
    'bill_url' => $updatedBooking['payment_status'] === 'paid' && $updatedBooking['booking_status'] === 'confirmed'
        ? 'room-booking-bill.php?invoice=' . rawurlencode($invoice)
        : null,
]);
