<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';
require_once dirname(__DIR__) . '/includes/doku-checkout.php';
require_once dirname(__DIR__) . '/includes/restaurant-payment-lifecycle.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once dirname(__DIR__) . '/includes/payment-config-loader.php';
$paymentConfig = maxone_load_payment_config(dirname(__DIR__));

function restaurant_payment_status_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    restaurant_payment_status_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$sessionToken = $_SESSION['csrf'] ?? null;
$requestToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionToken) || !is_string($requestToken) || !hash_equals($sessionToken, $requestToken)) {
    restaurant_payment_status_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

$guestAccount = guest_auth_current_user($pdo);
$guestAccountId = $guestAccount === null ? null : (int)$guestAccount['id'];
$rawRequest = file_get_contents('php://input');
if (!is_string($rawRequest) || strlen($rawRequest) > 4096) {
    restaurant_payment_status_response(413, ['ok' => false, 'code' => 'invalid_request']);
}
try {
    $request = json_decode($rawRequest, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    restaurant_payment_status_response(400, ['ok' => false, 'code' => 'invalid_request']);
}
$invoice = is_array($request) && is_string($request['invoice'] ?? null)
    ? trim($request['invoice'])
    : '';
if (!preg_match('/^FOOD[0-9A-F]{18}$/D', $invoice)) {
    restaurant_payment_status_response(400, ['ok' => false, 'code' => 'invalid_invoice']);
}
if (!maxone_restaurant_fulfillment_schema_ready($pdo)) {
    restaurant_payment_status_response(503, ['ok' => false, 'code' => 'payment_schema_update_required']);
}

$receiptAccessKey = $_SESSION['restaurant_receipt_access_key'] ?? '';
$sessionHash = is_string($receiptAccessKey) && preg_match('/^[a-f0-9]{64}$/D', $receiptAccessKey)
    ? maxone_restaurant_receipt_session_hash($receiptAccessKey)
    : '';
$query = $pdo->prepare(
    'SELECT id, invoice_number, amount, payment_status, provider_txn_id, provider_profile,
            receipt_session_hash, guest_account_id, payment_expires_at, provider_reconciled_at,
            order_fulfillment_status
     FROM restaurant_orders WHERE invoice_number=?'
);
$query->execute([$invoice]);
$order = $query->fetch(PDO::FETCH_ASSOC);
if (!is_array($order) || !maxone_restaurant_receipt_can_access($order, $sessionHash, $guestAccountId)) {
    restaurant_payment_status_response(404, ['ok' => false, 'code' => 'order_not_found']);
}

$currentStatus = (string)$order['payment_status'];
if (in_array($currentStatus, ['paid', 'refunded'], true)
    || ($order['provider_reconciled_at'] !== null
        && in_array($currentStatus, ['expired', 'failed', 'voided'], true))) {
    restaurant_payment_status_response(200, [
        'ok' => true,
        'payment_status' => $currentStatus,
        'order_fulfillment_status' => (string)$order['order_fulfillment_status'],
    ]);
}

$providerProfile = maxone_restaurant_effective_provider_profile($order);
if ($providerProfile === 'legacy_unknown') {
    restaurant_payment_status_response(409, ['ok' => false, 'code' => 'manual_reconciliation_required']);
}
if (!maxone_restaurant_sandbox_status_inquiry_allowed(
    (string)($paymentConfig['doku']['mode'] ?? ''),
    $providerProfile
)) {
    restaurant_payment_status_response(409, ['ok' => false, 'code' => 'sandbox_status_inquiry_only']);
}
$profile = maxone_doku_profile_for_booking($paymentConfig, 'doku_' . $providerProfile);
if (!is_array($profile) || !maxone_doku_profile_is_configured($profile)) {
    restaurant_payment_status_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
}
if (!extension_loaded('curl')) {
    error_log('DOKU restaurant payment status check requires the PHP cURL extension.');
    restaurant_payment_status_response(503, ['ok' => false, 'code' => 'payment_gateway_unavailable']);
}
$lastStatusCheck = $_SESSION['restaurant_status_check_at'] ?? 0;
if (is_int($lastStatusCheck) && $lastStatusCheck > 0 && time() - $lastStatusCheck < 5) {
    restaurant_payment_status_response(429, ['ok' => false, 'code' => 'status_check_rate_limited']);
}
$_SESSION['restaurant_status_check_at'] = time();

$target = '/orders/v1/status/' . rawurlencode($invoice);
$requestId = bin2hex(random_bytes(16));
$timestamp = gmdate('Y-m-d\TH:i:s\Z');
$signature = maxone_doku_checkout_signature(
    (string)$profile['client_id'],
    $requestId,
    $timestamp,
    $target,
    '',
    (string)$profile['secret_key'],
    false
);
$curl = curl_init(rtrim((string)$profile['base_url'], '/') . $target);
if ($curl === false) {
    error_log('DOKU restaurant status check could not initialize cURL for ' . $invoice . '.');
    restaurant_payment_status_response(503, ['ok' => false, 'code' => 'payment_gateway_unavailable']);
}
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
    error_log('DOKU restaurant status check failed for ' . $invoice . ' (HTTP ' . $httpStatus . '; ' . $curlError . ').');
    restaurant_payment_status_response(502, ['ok' => false, 'code' => 'payment_status_provider_error']);
}

try {
    $gatewayResponse = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    error_log('DOKU restaurant status check returned invalid JSON for ' . $invoice . '.');
    restaurant_payment_status_response(502, ['ok' => false, 'code' => 'payment_status_provider_error']);
}
$statusData = is_array($gatewayResponse)
    ? maxone_doku_status_response_data($gatewayResponse, $invoice, (int)$order['amount'])
    : null;
if (!is_array($statusData)) {
    error_log('DOKU restaurant status response failed validation for ' . $invoice . '.');
    restaurant_payment_status_response(502, ['ok' => false, 'code' => 'payment_status_provider_error']);
}

try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare(
        'SELECT id, invoice_number, amount, payment_status, provider_txn_id, provider_profile,
                receipt_session_hash, guest_account_id, order_fulfillment_status,
                (payment_expires_at IS NOT NULL AND payment_expires_at<=UTC_TIMESTAMP()) AS hold_expired
         FROM restaurant_orders WHERE invoice_number=? FOR UPDATE'
    );
    $lock->execute([$invoice]);
    $lockedOrder = $lock->fetch(PDO::FETCH_ASSOC);
    if (!is_array($lockedOrder)
        || !maxone_restaurant_receipt_can_access($lockedOrder, $sessionHash, $guestAccountId)
        || !maxone_restaurant_callback_matches_order($lockedOrder, $invoice, (int)$order['amount'])
        || maxone_restaurant_effective_provider_profile($lockedOrder) !== $providerProfile) {
        $pdo->rollBack();
        restaurant_payment_status_response(404, ['ok' => false, 'code' => 'order_not_found']);
    }

    maxone_restaurant_apply_provider_event(
        $pdo,
        $lockedOrder,
        $invoice,
        $statusData['status'],
        $statusData['transaction_id'],
        (int)$order['amount'],
        maxone_restaurant_provider_payment_time($statusData['transaction'])
    );
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('DOKU restaurant status reconciliation failed for ' . $invoice . '.');
    restaurant_payment_status_response(500, ['ok' => false, 'code' => 'status_reconciliation_failed']);
}

$refresh = $pdo->prepare(
    'SELECT payment_status, order_fulfillment_status
     FROM restaurant_orders WHERE invoice_number=?'
);
$refresh->execute([$invoice]);
$updatedOrder = $refresh->fetch(PDO::FETCH_ASSOC);
if (!is_array($updatedOrder)) {
    restaurant_payment_status_response(404, ['ok' => false, 'code' => 'order_not_found']);
}
restaurant_payment_status_response(200, [
    'ok' => true,
    'payment_status' => (string)$updatedOrder['payment_status'],
    'order_fulfillment_status' => (string)$updatedOrder['order_fulfillment_status'],
]);
