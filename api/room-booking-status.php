<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';
require_once dirname(__DIR__) . '/includes/doku-checkout.php';
require_once dirname(__DIR__) . '/includes/room-payment-lifecycle.php';
require_once dirname(__DIR__) . '/includes/room-booking-access.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once dirname(__DIR__) . '/includes/payment-config-loader.php';
$paymentConfig = maxone_load_payment_config(dirname(__DIR__));

function room_booking_status_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function room_booking_status_confirmation_email(PDO $pdo, array $booking, string $invoice): string
{
    if (($booking['payment_status'] ?? null) !== 'paid') {
        return 'not_applicable';
    }
    try {
        $sent = maxone_room_booking_send_confirmation_notifications($pdo, $invoice);
        return ($sent['guest'] || $sent['hotel'])
            ? 'sent'
            : 'already_sent_or_in_progress';
    } catch (Throwable $e) {
        error_log('Room booking confirmation notifications failed for ' . $invoice . ': ' . $e->getMessage());
        return 'failed';
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    room_booking_status_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$guest = guest_auth_current_user($pdo);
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
$accessToken = is_array($request) && is_string($request['access'] ?? null)
    ? (string)$request['access']
    : '';
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    room_booking_status_response(400, ['ok' => false, 'code' => 'invalid_invoice']);
}

$bookingQuery = $pdo->prepare(
    'SELECT invoice_number, guest_account_id, guest_access_token_hash, amount,
            payment_status, booking_status, payment_provider, cancellation_status
     FROM room_bookings WHERE invoice_number = ?'
);
$bookingQuery->execute([$invoice]);
$booking = $bookingQuery->fetch();
if (!is_array($booking)
    || ($booking['guest_account_id'] !== null
        && ($guest === null || (int)$booking['guest_account_id'] !== (int)$guest['id']))
    || ($booking['guest_account_id'] === null && !maxone_room_booking_access_matches($booking, $accessToken))) {
    room_booking_status_response(404, ['ok' => false, 'code' => 'booking_not_found']);
}
$statusUrlToken = $booking['guest_account_id'] === null ? $accessToken : null;
$statusUrl = maxone_room_booking_status_url($invoice, $statusUrlToken);

if (($booking['cancellation_status'] ?? null) === 'cancelled'
    && !in_array($booking['payment_status'], ['pending', 'unknown'], true)) {
    $confirmationEmail = room_booking_status_confirmation_email($pdo, $booking, $invoice);
    room_booking_status_response(200, [
        'ok' => true,
        'payment_status' => $booking['payment_status'],
        'booking_status' => $booking['booking_status'],
        'cancellation_status' => 'cancelled',
        'confirmation_email' => $confirmationEmail,
        'bill_url' => null,
    ]);
}

if (!in_array($booking['payment_status'], ['pending', 'unknown', 'expired', 'failed'], true)) {
    $confirmationEmail = room_booking_status_confirmation_email($pdo, $booking, $invoice);
    room_booking_status_response(200, [
        'ok' => true,
        'payment_status' => $booking['payment_status'],
        'booking_status' => $booking['booking_status'],
        'cancellation_status' => $booking['cancellation_status'],
        'confirmation_email' => $confirmationEmail,
        'bill_url' => $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed'
            ? maxone_room_booking_bill_url($invoice, $statusUrlToken)
            : null,
    ]);
}

$profile = maxone_doku_profile_for_booking($paymentConfig, (string)$booking['payment_provider']);
if ($profile === null) {
    $confirmationEmail = room_booking_status_confirmation_email($pdo, $booking, $invoice);
    room_booking_status_response(200, [
        'ok' => true,
        'payment_status' => $booking['payment_status'],
        'booking_status' => $booking['booking_status'],
        'cancellation_status' => $booking['cancellation_status'],
        'confirmation_email' => $confirmationEmail,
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
$statusData = is_array($gatewayResponse)
    ? maxone_doku_status_response_data($gatewayResponse, $invoice, (int)$booking['amount'])
    : null;
if (!is_array($statusData)) {
    error_log('DOKU status response failed validation for room booking ' . $invoice . '.');
    room_booking_status_response(502, ['ok' => false, 'code' => 'payment_status_provider_error']);
}
$transactionStatus = $statusData['status'];
$transactionId = $statusData['transaction_id'];

if (in_array($transactionStatus, ['SUCCESS', 'FAILED', 'EXPIRED', 'TIMEOUT', 'VOIDED', 'REFUNDED'], true)) {
    $pdo->beginTransaction();
    try {
        $lock = $pdo->prepare(
            'SELECT id, invoice_number, guest_account_id, guest_access_token_hash,
                    amount, payment_status, booking_status, payment_provider,
                    cancellation_status,
                    provider_txn_id, manual_review_reason,
                    (payment_expires_at <= UTC_TIMESTAMP()) AS hold_expired
             FROM room_bookings
             WHERE invoice_number = ? FOR UPDATE'
        );
        $lock->execute([$invoice]);
        $lockedBooking = $lock->fetch();
        if (is_array($lockedBooking)
            && (($lockedBooking['guest_account_id'] !== null && $guest !== null
                 && (int)$lockedBooking['guest_account_id'] === (int)$guest['id'])
                || ($lockedBooking['guest_account_id'] === null
                    && maxone_room_booking_access_matches($lockedBooking, $accessToken)))) {
            $fingerprint = maxone_room_payment_event_fingerprint(
                $invoice,
                $transactionStatus,
                $transactionId,
                (int)$booking['amount']
            );
            $eventCheck = $pdo->prepare('SELECT id FROM room_payment_events WHERE event_fingerprint=?');
            $eventCheck->execute([$fingerprint]);
            if ($eventCheck->fetchColumn() === false) {
                $transition = maxone_room_payment_transition(
                    $lockedBooking,
                    $transactionStatus,
                    $transactionId,
                    (bool)$lockedBooking['hold_expired']
                );
                $event = $pdo->prepare(
                    'INSERT INTO room_payment_events
                     (room_booking_id, invoice_number, event_fingerprint, provider_status,
                      provider_transaction_id, amount, event_outcome, received_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())'
                );
                $event->execute([
                    $lockedBooking['id'],
                    $invoice,
                    $fingerprint,
                    $transactionStatus,
                    $transactionId,
                    (int)$booking['amount'],
                    $transition['outcome'],
                ]);
                $update = $pdo->prepare(
                    'UPDATE room_bookings
                     SET payment_status=?, booking_status=?, provider_txn_id=?, manual_review_reason=?,
                         provider_reconciled_at=CASE WHEN ?=1 THEN COALESCE(provider_reconciled_at, UTC_TIMESTAMP())
                                                     ELSE provider_reconciled_at END,
                         paid_at=CASE WHEN ? = 1 THEN COALESCE(paid_at, UTC_TIMESTAMP()) ELSE paid_at END
                     WHERE id=?'
                );
                $update->execute([
                    $transition['payment_status'],
                    $transition['booking_status'],
                    $transition['provider_txn_id'],
                    $transition['manual_review_reason'],
                    in_array($transactionStatus, ['SUCCESS', 'EXPIRED', 'VOIDED', 'REFUNDED'], true) ? 1 : 0,
                    $transition['payment_status'] === 'paid' ? 1 : 0,
                    $lockedBooking['id'],
                ]);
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
    'SELECT payment_status, booking_status, cancellation_status, guest_account_id
     FROM room_bookings WHERE invoice_number = ?'
);
$refresh->execute([$invoice]);
$updatedBooking = $refresh->fetch();
if (!is_array($updatedBooking)) {
    room_booking_status_response(404, ['ok' => false, 'code' => 'booking_not_found']);
}
$confirmationEmail = room_booking_status_confirmation_email($pdo, $updatedBooking, $invoice);
room_booking_status_response(200, [
    'ok' => true,
    'payment_status' => $updatedBooking['payment_status'],
    'booking_status' => $updatedBooking['booking_status'],
    'cancellation_status' => $updatedBooking['cancellation_status'],
    'confirmation_email' => $confirmationEmail,
    'bill_url' => $updatedBooking['payment_status'] === 'paid' && $updatedBooking['booking_status'] === 'confirmed'
        ? maxone_room_booking_bill_url($invoice, $statusUrlToken)
        : null,
]);
