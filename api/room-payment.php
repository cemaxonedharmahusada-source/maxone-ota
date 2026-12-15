<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/doku-checkout.php';
require_once dirname(__DIR__) . '/includes/room-payment-lifecycle.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once dirname(__DIR__) . '/includes/payment-config-loader.php';
$paymentConfig = maxone_load_payment_config(dirname(__DIR__));

function room_payment_response(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $invoice = trim((string)($_GET['invoice'] ?? ''));
    if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
        http_response_code(400);
        exit('Nomor reservasi tidak valid.');
    }
    header('Location: ../room-payment-status.php?invoice=' . rawurlencode($invoice), true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    room_payment_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$rawBody = $GLOBALS['MAXONE_DOKU_NOTIFICATION_BODY'] ?? file_get_contents('php://input');
if (!is_string($rawBody) || strlen($rawBody) > 32768) {
    room_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}
try {
    $notification = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    room_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}

$invoice = $notification['order']['invoice_number'] ?? '';
$amount = maxone_doku_amount($notification['order']['amount'] ?? null);
$transactionStatus = strtoupper((string)($notification['transaction']['status'] ?? ''));
$transactionId = $notification['transaction']['id'] ?? null;
$transactionId = is_int($transactionId) ? (string)$transactionId : $transactionId;
if (!is_string($invoice) || !preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)
    || $amount === null || !in_array($transactionStatus, ['SUCCESS', 'FAILED', 'EXPIRED', 'PENDING', 'TIMEOUT', 'REDIRECT', 'VOIDED', 'REFUNDED'], true)
    || ($transactionId !== null && (!is_string($transactionId) || strlen($transactionId) > 100))) {
    room_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}

$bookingQuery = $pdo->prepare(
    'SELECT id, amount, payment_status, payment_provider FROM room_bookings WHERE invoice_number=?'
);
$bookingQuery->execute([$invoice]);
$booking = $bookingQuery->fetch();
if (!$booking || (int)$booking['amount'] !== $amount) {
    room_payment_response(404, ['ok' => false, 'code' => 'booking_not_found_or_amount_mismatch']);
}

$profile = maxone_doku_profile_for_booking($paymentConfig, (string)$booking['payment_provider']);
if ($profile === null || !maxone_doku_profile_is_configured($profile)) {
    room_payment_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
}

$clientId = $_SERVER['HTTP_CLIENT_ID'] ?? '';
$requestId = $_SERVER['HTTP_REQUEST_ID'] ?? '';
$timestamp = $_SERVER['HTTP_REQUEST_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_SIGNATURE'] ?? '';
$requestTarget = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!is_string($requestTarget) || $clientId !== $profile['client_id']
    || $requestId === '' || $timestamp === '' || strtotime($timestamp) === false || $signature === '') {
    room_payment_response(401, ['ok' => false, 'code' => 'invalid_notification']);
}
$expectedSignature = maxone_doku_checkout_signature(
    (string)$profile['client_id'],
    $requestId,
    $timestamp,
    $requestTarget,
    $rawBody,
    (string)$profile['secret_key']
);
if (!hash_equals($expectedSignature, $signature)) {
    room_payment_response(401, ['ok' => false, 'code' => 'invalid_notification_signature']);
}

$pdo->beginTransaction();
try {
    $lock = $pdo->prepare(
        'SELECT id, invoice_number, amount, payment_status, booking_status, payment_provider,
                cancellation_status,
                provider_txn_id, manual_review_reason,
                (payment_expires_at <= UTC_TIMESTAMP()) AS hold_expired
         FROM room_bookings WHERE invoice_number = ? FOR UPDATE'
    );
    $lock->execute([$invoice]);
    $lockedBooking = $lock->fetch();
    if (!is_array($lockedBooking) || (int)$lockedBooking['amount'] !== $amount
        || $lockedBooking['payment_provider'] !== $booking['payment_provider']) {
        $pdo->rollBack();
        room_payment_response(404, ['ok' => false, 'code' => 'booking_not_found_or_amount_mismatch']);
    }

    $fingerprint = maxone_room_payment_event_fingerprint(
        $invoice,
        $transactionStatus,
        $transactionId,
        $amount
    );
    $eventCheck = $pdo->prepare('SELECT id FROM room_payment_events WHERE event_fingerprint=?');
    $eventCheck->execute([$fingerprint]);
    if ($eventCheck->fetchColumn() !== false) {
        $pdo->commit();
        try {
            maxone_room_booking_send_confirmation_notifications($pdo, $invoice);
        } catch (Throwable $e) {
            error_log('Room booking confirmation notifications failed for ' . $invoice . ': ' . $e->getMessage());
            room_payment_response(500, ['ok' => false, 'code' => 'notification_processing_failed']);
        }
        room_payment_response(200, ['ok' => true, 'duplicate' => true]);
    }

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
        $amount,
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
    $pdo->commit();
    try {
        maxone_room_booking_send_confirmation_notifications($pdo, $invoice);
    } catch (Throwable $e) {
        error_log('Room booking confirmation notifications failed for ' . $invoice . ': ' . $e->getMessage());
        room_payment_response(500, ['ok' => false, 'code' => 'notification_processing_failed']);
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('DOKU room payment notification failed for ' . $invoice . ': ' . $e->getMessage());
    room_payment_response(500, ['ok' => false, 'code' => 'notification_processing_failed']);
}

room_payment_response(200, ['ok' => true]);
