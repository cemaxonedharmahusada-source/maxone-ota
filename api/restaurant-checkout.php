<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/doku-checkout.php';
require_once __DIR__ . '/../includes/guest-auth.php';
require_once __DIR__ . '/../includes/room-booking-access.php';
require_once __DIR__ . '/../includes/restaurant-payment-lifecycle.php';
require_once __DIR__ . '/../includes/restaurant-promo.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once __DIR__ . '/../includes/payment-config-loader.php';
$paymentConfig = maxone_load_payment_config(dirname(__DIR__));

function restaurant_checkout_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function restaurant_public_base_url(array $paymentConfig): string
{
    if ($paymentConfig['public_base_url'] !== '') {
        $baseUrl = rtrim($paymentConfig['public_base_url'], '/');
    } else {
        $baseUrl = maxone_doku_notification_public_base_url($paymentConfig['callback_url']);
        if ($baseUrl === null) {
            $host = $_SERVER['HTTP_HOST'] ?? '';
            if (!preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/i', $host)) {
                throw new RuntimeException('DOKU_PUBLIC_BASE_URL belum diatur pada server.');
            }
            $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
            $scheme = $https ? 'https' : 'http';
            $apiDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/restaurant-checkout.php'));
            $basePath = rtrim(dirname($apiDirectory), '/.');
            $baseUrl = $scheme . '://' . $host . ($basePath === '' ? '' : $basePath);
        }
    }
    $baseUrl = maxone_public_site_base_url($baseUrl);

    $baseHost = parse_url($baseUrl, PHP_URL_HOST);
    if (is_string($baseHost) && preg_match('/(^|\.)doku\.com$/i', $baseHost) === 1) {
        throw new RuntimeException('URL publik website tidak boleh memakai domain DOKU.');
    }

    return $baseUrl;
}

function restaurant_checkout_find_existing(
    PDO $pdo,
    string $scopeHash,
    string $idempotencyKey,
    string $sessionHash
): ?array {
    $query = $pdo->prepare(
        'SELECT o.invoice_number, o.amount, o.payment_status, o.payment_url,
                o.order_fulfillment_status,
                o.provider_reconciled_at,
                i.payload_hash
         FROM restaurant_checkout_idempotency i
         JOIN restaurant_orders o ON o.id=i.order_id
         WHERE (i.scope_hash=? OR o.receipt_session_hash=?)
           AND i.idempotency_key=?
         ORDER BY i.created_at DESC
         LIMIT 1'
    );
    $query->execute([$scopeHash, $sessionHash, $idempotencyKey]);
    $order = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($order) ? $order : null;
}

function restaurant_checkout_return_existing(array $order, string $payloadHash): void
{
    if (!hash_equals((string)$order['payload_hash'], $payloadHash)) {
        restaurant_checkout_response(409, [
            'ok' => false,
            'code' => 'idempotency_key_reused',
            'invoice' => (string)$order['invoice_number'],
            'receipt_url' => 'api/restaurant-payment.php?invoice='
                . rawurlencode((string)$order['invoice_number']),
        ]);
    }

    $invoice = (string)$order['invoice_number'];
    $receiptUrl = 'api/restaurant-payment.php?invoice=' . rawurlencode($invoice);
    if (($order['order_fulfillment_status'] ?? null) === 'cancelled') {
        restaurant_checkout_response(409, [
            'ok' => false,
            'code' => 'order_cancelled',
            'invoice' => $invoice,
            'payment_status' => (string)$order['payment_status'],
            'receipt_url' => $receiptUrl,
        ]);
    }

    if ($order['payment_status'] === 'pending' && is_string($order['payment_url'])
        && $order['payment_url'] !== '') {
        restaurant_checkout_response(200, [
            'ok' => true,
            'invoice' => $invoice,
            'payment_url' => $order['payment_url'],
            'receipt_url' => $receiptUrl,
            'amount' => (int)$order['amount'],
            'reused' => true,
        ]);
    }

    if ($order['payment_status'] === 'paid'
        || (in_array($order['payment_status'], ['failed', 'expired', 'voided', 'refunded'], true)
            && $order['provider_reconciled_at'] !== null)) {
        restaurant_checkout_response(200, [
            'ok' => true,
            'invoice' => $invoice,
            'payment_status' => (string)$order['payment_status'],
            'receipt_url' => $receiptUrl,
            'reused' => true,
        ]);
    }

    restaurant_checkout_response(409, [
        'ok' => false,
        'code' => 'payment_reconciliation_required',
        'invoice' => $invoice,
        'payment_status' => (string)$order['payment_status'],
        'receipt_url' => $receiptUrl,
    ]);
}

function restaurant_checkout_return_unreconciled(array $order): void
{
    $invoice = (string)$order['invoice_number'];
    restaurant_checkout_response(409, [
        'ok' => false,
        'code' => 'payment_reconciliation_required',
        'invoice' => $invoice,
        'payment_status' => (string)$order['payment_status'],
        'receipt_url' => 'api/restaurant-payment.php?invoice=' . rawurlencode($invoice),
    ]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    restaurant_checkout_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$sessionCsrfToken = $_SESSION['csrf'] ?? null;
$requestCsrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionCsrfToken) || !is_string($requestCsrfToken)
    || !hash_equals($sessionCsrfToken, $requestCsrfToken)) {
    restaurant_checkout_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

if (!maxone_restaurant_fulfillment_schema_ready($pdo)
    || !maxone_restaurant_fee_schema_ready($pdo)) {
    restaurant_checkout_response(503, ['ok' => false, 'code' => 'payment_schema_update_required']);
}

if ($paymentConfig['doku']['mode'] !== 'sandbox'
    || $paymentConfig['doku']['client_id'] === 'BRN-0000-0000000000000'
    || $paymentConfig['doku']['secret_key'] === 'SK-change-me'
    || trim($paymentConfig['doku']['client_id']) === ''
    || trim($paymentConfig['doku']['secret_key']) === '') {
    restaurant_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
}

if ($paymentConfig['doku']['mode'] === 'production'
    && $paymentConfig['public_base_url'] === '') {
    restaurant_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
}

if (!extension_loaded('curl')) {
    error_log('Restaurant checkout requires the PHP cURL extension.');
    restaurant_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
}

try {
    $rawRequest = file_get_contents('php://input');
    if (!is_string($rawRequest) || strlen($rawRequest) > 32768) {
        restaurant_checkout_response(413, ['ok' => false, 'code' => 'invalid_order']);
    }
    try {
        $request = json_decode($rawRequest, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        restaurant_checkout_response(400, ['ok' => false, 'code' => 'invalid_order']);
    }
    if (!is_array($request)) {
        throw new InvalidArgumentException('Invalid order request.');
    }

    $guestValue = $request['guest'] ?? null;
    $deliveryValue = $request['delivery'] ?? null;
    $notesValue = $request['notes'] ?? '';
    if (!is_string($guestValue) || !is_string($deliveryValue) || !is_string($notesValue)) {
        throw new InvalidArgumentException('Invalid order details.');
    }
    $guest = trim($guestValue);
    $delivery = trim($deliveryValue);
    $notes = trim($notesValue);
    $requestedItems = $request['items'] ?? null;
    $promoCode = $request['promo_code'] ?? '';
    $allowedDeliveryTimes = ['ASAP', '15 minutes', '30 minutes', 'pickup'];
    if (!is_string($promoCode)) {
        throw new InvalidArgumentException('Invalid promo code.');
    }
    $promoCode = strtoupper(trim($promoCode));
    if ($guest === '' || mb_strlen($guest) > 120 || preg_match('/[\x00-\x1F\x7F]/', $guest)
        || !in_array($delivery, $allowedDeliveryTimes, true)
        || mb_strlen($notes) > 2000 || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $notes)
        || mb_strlen($promoCode) > 32
        || ($promoCode !== '' && !preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $promoCode))
        || !is_array($requestedItems)) {
        throw new InvalidArgumentException('Invalid order details.');
    }
    $idempotencyKey = strtolower(trim((string)($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '')));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $idempotencyKey)) {
        restaurant_checkout_response(400, ['ok' => false, 'code' => 'invalid_idempotency_key']);
    }

    $normalizedItems = maxone_restaurant_normalize_requested_items($requestedItems);

    $guestAccount = guest_auth_current_user($pdo);
    $guestAccountId = $guestAccount === null ? null : (int)$guestAccount['id'];
    if (session_id() === '') {
        throw new RuntimeException('Restaurant checkout requires an active session.');
    }
    $receiptAccessKey = $_SESSION['restaurant_receipt_access_key'] ?? null;
    if (!is_string($receiptAccessKey) || !preg_match('/^[a-f0-9]{64}$/D', $receiptAccessKey)) {
        $receiptAccessKey = bin2hex(random_bytes(32));
        $_SESSION['restaurant_receipt_access_key'] = $receiptAccessKey;
    }
    $sessionHash = maxone_restaurant_receipt_session_hash($receiptAccessKey);
    $scopeHash = maxone_restaurant_checkout_scope_hash($guestAccountId, $receiptAccessKey);
    $payloadHash = maxone_restaurant_checkout_payload_hash(
        $guest,
        $delivery,
        $notes,
        $normalizedItems,
        $promoCode
    );
    $existingOrder = restaurant_checkout_find_existing($pdo, $scopeHash, $idempotencyKey, $sessionHash);
    if ($existingOrder !== null) {
        restaurant_checkout_return_existing($existingOrder, $payloadHash);
    }
    $menuQuote = maxone_restaurant_order_quote($pdo, $requestedItems);
    $lineItems = $menuQuote['line_items'];
    $baseUrl = restaurant_public_base_url($paymentConfig);
    $notificationUrl = $paymentConfig['callback_url'] !== ''
        ? $paymentConfig['callback_url']
        : $baseUrl . '/api/doku-payment-notification.php';
    if (!maxone_doku_notification_url_is_public_https($notificationUrl)
        || !maxone_doku_notification_url_uses_shared_endpoint($notificationUrl)) {
        restaurant_checkout_response(503, ['ok' => false, 'code' => 'notification_url_not_ready']);
    }
    $returnUrl = $baseUrl . '/api/restaurant-payment.php?invoice=';
    $pdo->beginTransaction();
    $scopeInsert = $pdo->prepare(
        'INSERT IGNORE INTO restaurant_checkout_scopes (scope_hash, created_at) VALUES (?, UTC_TIMESTAMP())'
    );
    $scopeInsert->execute([$scopeHash]);
    $scopeLock = $pdo->prepare('SELECT scope_hash FROM restaurant_checkout_scopes WHERE scope_hash=? FOR UPDATE');
    $scopeLock->execute([$scopeHash]);
    if ($scopeLock->fetchColumn() === false) {
        throw new RuntimeException('Restaurant checkout scope lock could not be acquired.');
    }

    $existingOrder = restaurant_checkout_find_existing($pdo, $scopeHash, $idempotencyKey, $sessionHash);
    if ($existingOrder !== null) {
        $pdo->commit();
        restaurant_checkout_return_existing($existingOrder, $payloadHash);
    }

    $legacyPendingQuery = $pdo->prepare(
        "SELECT o.invoice_number, o.payment_status
         FROM restaurant_orders o
         LEFT JOIN restaurant_checkout_idempotency i ON i.order_id=o.id
         WHERE i.order_id IS NULL
           AND ((? > 0 AND o.guest_account_id=?)
             OR (? <> '' AND o.receipt_session_hash=?))
           AND o.payment_status IN ('pending','unknown','expired','failed','voided','refunded')
           AND o.provider_reconciled_at IS NULL
           AND COALESCE(o.order_fulfillment_status,'pending')<>'cancelled'
         ORDER BY o.created_at
         LIMIT 1
         FOR UPDATE"
    );
    $legacyPendingQuery->execute([
        $guestAccountId ?? 0,
        $guestAccountId ?? 0,
        $sessionHash,
        $sessionHash,
    ]);
    $legacyPending = $legacyPendingQuery->fetch(PDO::FETCH_ASSOC);
    if (is_array($legacyPending)) {
        $pdo->commit();
        restaurant_checkout_return_unreconciled($legacyPending);
    }

    $scopePendingQuery = $pdo->prepare(
        "SELECT o.invoice_number, o.payment_status
         FROM restaurant_checkout_idempotency i
         JOIN restaurant_orders o ON o.id=i.order_id
         WHERE (i.scope_hash=? OR o.receipt_session_hash=?)
           AND o.payment_status IN ('pending','unknown','expired','failed','voided','refunded')
           AND o.provider_reconciled_at IS NULL
           AND COALESCE(o.order_fulfillment_status,'pending')<>'cancelled'
         ORDER BY o.created_at
         LIMIT 1
         FOR UPDATE"
    );
    $scopePendingQuery->execute([$scopeHash, $sessionHash]);
    $scopePending = $scopePendingQuery->fetch(PDO::FETCH_ASSOC);
    if (is_array($scopePending)) {
        $pdo->commit();
        restaurant_checkout_return_unreconciled($scopePending);
    }

    $reserveKey = $pdo->prepare(
        'INSERT INTO restaurant_checkout_idempotency
         (scope_hash, idempotency_key, payload_hash, order_id, created_at)
         VALUES (?, ?, ?, NULL, UTC_TIMESTAMP())'
    );
    $reserveKey->execute([$scopeHash, $idempotencyKey, $payloadHash]);

    $promo = maxone_restaurant_apply_promo(
        $pdo,
        $promoCode,
        (int)$menuQuote['subtotal'],
        $guestAccountId
    );
    $amount = (int)$promo['total_amount'];

    $invoice = 'FOOD' . date('ymd') . strtoupper(bin2hex(random_bytes(6)));
    $expiry = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->modify('+' . $paymentConfig['doku']['payment_expiry_minutes'] . ' minutes')
        ->format('Y-m-d H:i:s');
    $insertOrder = $pdo->prepare(
        "INSERT INTO restaurant_orders
         (invoice_number, guest_account_id, guest, delivery_time, notes, amount,
          promo_code_snapshot, promo_discount_amount, service_charge_percent, service_charge_amount,
          tax_percent, tax_amount, payment_status, order_fulfillment_status, payment_expires_at,
          provider_profile, receipt_session_hash)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?, ?, ?)"
    );
    $insertOrder->execute([
        $invoice,
        $guestAccountId,
        $guest,
        $delivery,
        $notes,
        $amount,
        $promo['promo_code'] !== '' ? $promo['promo_code'] : null,
        $promo['discount_amount'],
        $promo['service_charge_percent'],
        $promo['service_charge_amount'],
        $promo['tax_percent'],
        $promo['tax_amount'],
        $expiry,
        $paymentConfig['doku']['mode'],
        $sessionHash,
    ]);
    $orderId = (int)$pdo->lastInsertId();
    $attachKey = $pdo->prepare(
        'UPDATE restaurant_checkout_idempotency SET order_id=? WHERE scope_hash=? AND idempotency_key=?'
    );
    $attachKey->execute([$orderId, $scopeHash, $idempotencyKey]);
    $insertItem = $pdo->prepare(
        'INSERT INTO restaurant_order_items (order_id, menu_item_id, item_name, quantity, unit_price, line_total)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($lineItems as $item) {
        $insertItem->execute([
            $orderId,
            (int)$item['id'],
            $item['name'],
            $item['quantity'],
            $item['price'],
            $item['price'] * $item['quantity'],
        ]);
    }
    if ($promo['promo_type'] === 'voucher_claim') {
        $promoIdQuery = $pdo->prepare('SELECT id FROM promo_codes WHERE code=? AND applies_to=\'restaurant\'');
        $promoIdQuery->execute([$promo['promo_code']]);
        $promoCodeId = $promoIdQuery->fetchColumn();
        if ($promoCodeId === false || $guestAccountId === null) {
            throw new RuntimeException('Restaurant voucher claim record is missing.');
        }
        $claimRedemption = $pdo->prepare(
            'UPDATE promo_claims SET redeemed_restaurant_order_id=? WHERE promo_code_id=? AND guest_account_id=?'
        );
        $claimRedemption->execute([$orderId, (int)$promoCodeId, $guestAccountId]);
        if ($claimRedemption->rowCount() !== 1) {
            throw new RestaurantPromoUnavailableException('Klaim voucher ini tidak tersedia.', 'voucher_not_claimed');
        }
    }
    $pdo->commit();

    $paymentLineItems = $lineItems;
    if ((int)$promo['discount_amount'] > 0) {
        $paymentLineItems = [[
            'id' => 'RESTAURANT-ORDER',
            'name' => 'Pesanan restoran dengan promo ' . $promo['promo_code'],
            'price' => $amount,
            'quantity' => 1,
        ]];
    } else {
        if ((int)$promo['service_charge_amount'] > 0) {
            $paymentLineItems[] = [
                'id' => 'RESTAURANT-SERVICE',
                'name' => 'Service charge (' . $promo['service_charge_percent'] . '%)',
                'price' => (int)$promo['service_charge_amount'],
                'quantity' => 1,
            ];
        }
        if ((int)$promo['tax_amount'] > 0) {
            $paymentLineItems[] = [
                'id' => 'RESTAURANT-TAX',
                'name' => 'Tax (' . $promo['tax_percent'] . '%)',
                'price' => (int)$promo['tax_amount'],
                'quantity' => 1,
            ];
        }
    }
    $payload = [
        'order' => [
            'amount' => $amount,
            'invoice_number' => $invoice,
            'currency' => 'IDR',
            'callback_url' => $returnUrl . rawurlencode($invoice),
            'callback_url_result' => $returnUrl . rawurlencode($invoice),
            'auto_redirect' => true,
            'language' => 'ID',
            'line_items' => $paymentLineItems,
        ],
        'payment' => [
            'payment_due_date' => $paymentConfig['doku']['payment_expiry_minutes'],
        ],
        'customer' => ['name' => $guest],
        'additional_info' => ['override_notification_url' => $notificationUrl],
    ];
    $body = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $requestId = bin2hex(random_bytes(16));
    $timestamp = gmdate('Y-m-d\TH:i:s\Z');
    $target = '/checkout/v1/payment';
    $signature = maxone_doku_checkout_signature(
        $paymentConfig['doku']['client_id'],
        $requestId,
        $timestamp,
        $target,
        $body,
        $paymentConfig['doku']['secret_key']
    );

    $pdo->prepare("UPDATE restaurant_orders SET payment_status='unknown' WHERE id=? AND payment_status='pending'")
        ->execute([$orderId]);
    $responseBody = false;
    $httpStatus = 0;
    try {
        $curl = curl_init(rtrim($paymentConfig['doku']['base_url'], '/') . $target);
        if ($curl === false) {
            throw new RuntimeException('Unable to initialize DOKU checkout transport.');
        }
        curl_setopt_array($curl, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => min(8, $paymentConfig['doku']['request_timeout_seconds']),
            CURLOPT_TIMEOUT => $paymentConfig['doku']['request_timeout_seconds'],
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Client-Id: ' . $paymentConfig['doku']['client_id'],
                'Request-Id: ' . $requestId,
                'Request-Timestamp: ' . $timestamp,
                'Request-Target: ' . $target,
                'Digest: ' . base64_encode(hash('sha256', $body, true)),
                'Signature: ' . $signature,
            ],
        ]);
        $responseBody = curl_exec($curl);
        $httpStatus = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        curl_close($curl);
    } catch (Throwable $e) {
        error_log('DOKU checkout transport could not be completed for restaurant order ' . $invoice . '.');
    }
    $gatewayOutcome = maxone_restaurant_checkout_gateway_outcome(
        is_string($responseBody),
        $httpStatus,
        is_string($responseBody) ? $responseBody : null,
        $invoice,
        $amount
    );
    if ($gatewayOutcome['status'] === 'unknown') {
        $providerFailure = !is_string($responseBody) ? 'transport failure' : 'ambiguous response';
        error_log('DOKU checkout returned an unresolved result for restaurant order ' . $invoice . ' (' . $providerFailure . '; HTTP ' . $httpStatus . ').');
        restaurant_checkout_response(202, [
            'ok' => false,
            'code' => 'payment_status_unknown',
            'invoice' => $invoice,
            'payment_status' => 'unknown',
            'receipt_url' => 'api/restaurant-payment.php?invoice=' . rawurlencode($invoice),
        ]);
    }

    $paymentUrl = (string)$gatewayOutcome['payment_url'];
    $pdo->prepare(
        "UPDATE restaurant_orders
         SET payment_url=?, payment_status='pending'
         WHERE id=? AND payment_status='unknown'
           AND provider_reconciled_at IS NULL AND provider_txn_id IS NULL"
    )->execute([$paymentUrl, $orderId]);
    $finalStateQuery = $pdo->prepare(
        'SELECT payment_status, payment_url FROM restaurant_orders WHERE id=?'
    );
    $finalStateQuery->execute([$orderId]);
    $finalState = $finalStateQuery->fetch(PDO::FETCH_ASSOC);
    if (!is_array($finalState) || $finalState['payment_status'] !== 'pending'
        || !is_string($finalState['payment_url']) || $finalState['payment_url'] === '') {
        restaurant_checkout_response(200, [
            'ok' => true,
            'invoice' => $invoice,
            'payment_status' => is_array($finalState) ? (string)$finalState['payment_status'] : 'unknown',
            'receipt_url' => 'api/restaurant-payment.php?invoice=' . rawurlencode($invoice),
        ]);
    }
    restaurant_checkout_response(200, [
        'ok' => true,
        'invoice' => $invoice,
        'payment_url' => $finalState['payment_url'],
        'receipt_url' => 'api/restaurant-payment.php?invoice=' . rawurlencode($invoice),
        'subtotal' => $menuQuote['subtotal'],
        'discount_amount' => $promo['discount_amount'],
        'amount' => $amount,
    ]);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    restaurant_checkout_response(400, ['ok' => false, 'code' => 'invalid_order']);
} catch (RestaurantPromoUnavailableException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $status = $e->reason === 'account_required' ? 401 : 422;
    restaurant_checkout_response($status, ['ok' => false, 'code' => $e->reason]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if (isset($orderId) && $orderId > 0) {
        $pdo->prepare(
            "UPDATE restaurant_orders SET payment_status='unknown'
             WHERE id=? AND payment_status='pending'"
        )->execute([$orderId]);
    }
    error_log('Restaurant checkout failed: ' . $e->getMessage());
    restaurant_checkout_response(500, ['ok' => false, 'code' => 'checkout_failed']);
}
