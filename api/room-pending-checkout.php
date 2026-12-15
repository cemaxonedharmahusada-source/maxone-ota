<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';
require_once dirname(__DIR__) . '/includes/room-payment-lifecycle.php';

function room_pending_checkout_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$guest = guest_auth_current_user($pdo);
if ($guest === null) {
    room_pending_checkout_response(401, ['ok' => false, 'code' => 'authentication_required']);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $invoice = trim((string)($_GET['invoice'] ?? ''));
    if ($invoice !== '' && !preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
        room_pending_checkout_response(400, ['ok' => false, 'code' => 'invalid_invoice']);
    }

    $sql =     "SELECT invoice_number, room_name_snapshot, payment_provider,
                   DATE_FORMAT(payment_expires_at, '%Y-%m-%dT%H:%i:%sZ') AS payment_expires_at,
                   payment_url
            FROM room_bookings
            WHERE guest_account_id = ?
              AND payment_provider IN ('doku_sandbox', 'doku_production', 'simulation')
              AND payment_status = 'pending'
              AND booking_status = 'pending'
              AND cancellation_status IS NULL
              AND (
                    payment_provider = 'simulation'
                    OR (payment_url IS NOT NULL AND payment_url <> '')
                  )
              AND payment_expires_at > UTC_TIMESTAMP()";
    $parameters = [(int)$guest['id']];
    if ($invoice !== '') {
        $sql .= ' AND invoice_number = ?';
        $parameters[] = $invoice;
    }
    $sql .= ' ORDER BY created_at DESC LIMIT 1';
    $bookingQuery = $pdo->prepare($sql);
    $bookingQuery->execute($parameters);
    $booking = $bookingQuery->fetch();
    if (!is_array($booking)) {
        room_pending_checkout_response(200, ['ok' => true, 'booking' => null]);
    }

    $paymentUrl = (string)$booking['payment_url'];
    if ($booking['payment_provider'] === 'simulation') {
        $paymentUrl = 'room-test-payment.php?invoice=' . rawurlencode((string)$booking['invoice_number']);
    } else {
        $paymentHost = parse_url($paymentUrl, PHP_URL_HOST);
        if (strpos($paymentUrl, 'https://') !== 0
            || !is_string($paymentHost)
            || !preg_match('/(^|\.)doku\.com$/i', $paymentHost)) {
            error_log('Stored DOKU payment URL failed validation for room booking ' . $booking['invoice_number'] . '.');
            room_pending_checkout_response(503, ['ok' => false, 'code' => 'payment_url_invalid']);
        }
    }

    room_pending_checkout_response(200, [
        'ok' => true,
        'booking' => [
            'invoice' => (string)$booking['invoice_number'],
            'room_name' => (string)($booking['room_name_snapshot'] ?: 'Kamar'),
            'payment_expires_at' => (string)$booking['payment_expires_at'],
            'payment_url' => $paymentUrl,
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    room_pending_checkout_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$sessionToken = $_SESSION['csrf'] ?? null;
$requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
    room_pending_checkout_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

try {
    $request = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    room_pending_checkout_response(400, ['ok' => false, 'code' => 'invalid_request']);
}
$invoice = is_array($request) ? trim((string)($request['invoice'] ?? '')) : '';
if (!preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/', $invoice)) {
    room_pending_checkout_response(400, ['ok' => false, 'code' => 'invalid_invoice']);
}

$pdo->beginTransaction();
try {
    $lock = $pdo->prepare(
        'SELECT id, payment_status, booking_status, payment_provider, cancellation_status, payment_url,
                (payment_expires_at <= UTC_TIMESTAMP()) AS hold_expired
         FROM room_bookings
         WHERE invoice_number = ? AND guest_account_id = ?
         FOR UPDATE'
    );
    $lock->execute([$invoice, (int)$guest['id']]);
    $booking = $lock->fetch();
    if (!is_array($booking)) {
        $pdo->rollBack();
        room_pending_checkout_response(404, ['ok' => false, 'code' => 'booking_not_found']);
    }
    if (!maxone_room_payment_can_cancel($booking) || (bool)$booking['hold_expired']) {
        $pdo->rollBack();
        room_pending_checkout_response(409, ['ok' => false, 'code' => 'booking_not_cancelable']);
    }

    $cancel = $pdo->prepare(
        "UPDATE room_bookings
         SET cancellation_status='cancelled',
             booking_status='cancelled',
             checkout_idempotency_key=NULL,
             checkout_payload_hash=NULL
         WHERE id=? AND payment_status='pending' AND booking_status='pending'
           AND cancellation_status IS NULL AND payment_expires_at>UTC_TIMESTAMP()"
    );
    $cancel->execute([(int)$booking['id']]);
    if ($cancel->rowCount() !== 1) {
        $pdo->rollBack();
        room_pending_checkout_response(409, ['ok' => false, 'code' => 'booking_not_cancelable']);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Guest room booking cancellation failed for ' . $invoice . ': ' . $e->getMessage());
    room_pending_checkout_response(500, ['ok' => false, 'code' => 'cancellation_failed']);
}

room_pending_checkout_response(200, ['ok' => true, 'cancelled' => true]);
