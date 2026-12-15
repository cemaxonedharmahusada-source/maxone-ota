<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/guest-auth.php';
require_once __DIR__ . '/../includes/restaurant-payment-lifecycle.php';

function restaurant_pending_checkout_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function restaurant_pending_checkout_payment_url_is_valid(string $url): bool
{
    $host = parse_url($url, PHP_URL_HOST);
    return strpos($url, 'https://') === 0
        && is_string($host)
        && preg_match('/(^|\.)doku\.com$/i', $host) === 1;
}

if (!maxone_restaurant_fulfillment_schema_ready($pdo)) {
    restaurant_pending_checkout_response(503, ['ok' => false, 'code' => 'payment_schema_update_required']);
}

if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    restaurant_pending_checkout_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$guest = guest_auth_current_user($pdo);
$guestAccountId = $guest === null ? null : (int)$guest['id'];
$receiptAccessKey = $_SESSION['restaurant_receipt_access_key'] ?? '';
$sessionHash = is_string($receiptAccessKey) && preg_match('/^[a-f0-9]{64}$/D', $receiptAccessKey)
    ? maxone_restaurant_receipt_session_hash($receiptAccessKey)
    : '';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $accountScope = $guestAccountId ?? 0;
    $query = $pdo->prepare(
        "SELECT id, invoice_number, amount, payment_status, payment_url,
                DATE_FORMAT(payment_expires_at, '%Y-%m-%dT%H:%i:%sZ') AS payment_expires_at,
                CASE WHEN payment_expires_at>UTC_TIMESTAMP() THEN 1 ELSE 0 END AS hold_active
         FROM restaurant_orders
         WHERE order_fulfillment_status='pending'
           AND payment_status IN ('pending','unknown','expired','failed','voided','refunded')
           AND provider_reconciled_at IS NULL
           AND ((? > 0 AND guest_account_id=?)
             OR (? <> '' AND receipt_session_hash=?))
         ORDER BY created_at DESC
         LIMIT 1"
    );
    $query->execute([$accountScope, $accountScope, $sessionHash, $sessionHash]);
    $order = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($order)) {
        restaurant_pending_checkout_response(200, ['ok' => true, 'order' => null]);
    }

    $paymentUrl = is_string($order['payment_url']) ? trim($order['payment_url']) : '';
    $canResume = $order['payment_status'] === 'pending'
        && (int)$order['hold_active'] === 1
        && $paymentUrl !== ''
        && restaurant_pending_checkout_payment_url_is_valid($paymentUrl);
    if ($paymentUrl !== '' && !restaurant_pending_checkout_payment_url_is_valid($paymentUrl)) {
        error_log('Stored DOKU payment URL failed validation for restaurant order ' . $order['invoice_number'] . '.');
    }

    $itemsQuery = $pdo->prepare(
        'SELECT item_name, quantity, line_total
         FROM restaurant_order_items
         WHERE order_id=?
         ORDER BY id'
    );
    $itemsQuery->execute([(int)$order['id']]);
    $items = array_map(
        static fn(array $item): array => [
            'name' => (string)$item['item_name'],
            'quantity' => (int)$item['quantity'],
            'line_total' => (int)$item['line_total'],
        ],
        $itemsQuery->fetchAll(PDO::FETCH_ASSOC)
    );

    $invoice = (string)$order['invoice_number'];
    restaurant_pending_checkout_response(200, [
        'ok' => true,
        'order' => [
            'invoice' => $invoice,
            'amount' => (int)$order['amount'],
            'payment_status' => (string)$order['payment_status'],
            'payment_expires_at' => $order['payment_expires_at'],
            'payment_url' => $canResume ? $paymentUrl : null,
            'can_resume' => $canResume,
            'can_cancel' => maxone_restaurant_order_can_cancel_pending_payment($order),
            'status_url' => 'api/restaurant-payment.php?invoice=' . rawurlencode($invoice),
            'items' => $items,
        ],
    ]);
}

$sessionCsrfToken = $_SESSION['csrf'] ?? null;
$requestCsrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionCsrfToken) || !is_string($requestCsrfToken)
    || !hash_equals($sessionCsrfToken, $requestCsrfToken)) {
    restaurant_pending_checkout_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

$rawRequest = file_get_contents('php://input');
if (!is_string($rawRequest) || strlen($rawRequest) > 4096) {
    restaurant_pending_checkout_response(400, ['ok' => false, 'code' => 'invalid_request']);
}
try {
    $request = json_decode($rawRequest, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    restaurant_pending_checkout_response(400, ['ok' => false, 'code' => 'invalid_request']);
}
$invoice = is_array($request) && is_string($request['invoice'] ?? null)
    ? trim($request['invoice'])
    : '';
if (!preg_match('/^FOOD[0-9A-F]{18}$/D', $invoice)) {
    restaurant_pending_checkout_response(400, ['ok' => false, 'code' => 'invalid_invoice']);
}

try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare(
        "SELECT id, guest_account_id, receipt_session_hash, payment_status, payment_url,
                order_fulfillment_status, provider_reconciled_at,
                CASE WHEN payment_expires_at>UTC_TIMESTAMP() THEN 1 ELSE 0 END AS hold_active
         FROM restaurant_orders
         WHERE invoice_number=?
         FOR UPDATE"
    );
    $lock->execute([$invoice]);
    $order = $lock->fetch(PDO::FETCH_ASSOC);
    if (!is_array($order)
        || !maxone_restaurant_receipt_can_access($order, $sessionHash, $guestAccountId)) {
        $pdo->rollBack();
        restaurant_pending_checkout_response(404, ['ok' => false, 'code' => 'order_not_found']);
    }
    if (!maxone_restaurant_order_can_cancel_pending_payment($order)) {
        $pdo->rollBack();
        restaurant_pending_checkout_response(409, ['ok' => false, 'code' => 'order_not_cancelable']);
    }

    $cancel = $pdo->prepare(
        "UPDATE restaurant_orders
         SET order_fulfillment_status='cancelled'
         WHERE id=?
           AND payment_status='pending'
           AND order_fulfillment_status='pending'
           AND provider_reconciled_at IS NULL
           AND payment_expires_at>UTC_TIMESTAMP()"
    );
    $cancel->execute([(int)$order['id']]);
    if ($cancel->rowCount() !== 1) {
        $pdo->rollBack();
        restaurant_pending_checkout_response(409, ['ok' => false, 'code' => 'order_not_cancelable']);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Restaurant pending order cancellation failed for ' . $invoice . ': ' . $e->getMessage());
    restaurant_pending_checkout_response(500, ['ok' => false, 'code' => 'cancellation_failed']);
}

restaurant_pending_checkout_response(200, ['ok' => true, 'cancelled' => true]);
