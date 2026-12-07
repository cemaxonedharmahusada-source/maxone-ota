<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/doku-checkout.php';
require_once __DIR__ . '/../includes/guest-auth.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
$paymentConfig = require __DIR__ . '/../config/payment.php';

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

    $baseHost = parse_url($baseUrl, PHP_URL_HOST);
    if (is_string($baseHost) && preg_match('/(^|\.)doku\.com$/i', $baseHost) === 1) {
        throw new RuntimeException('URL publik website tidak boleh memakai domain DOKU.');
    }

    return $baseUrl;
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

if (!in_array($paymentConfig['doku']['mode'], ['sandbox', 'production'], true)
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

    require_once __DIR__ . '/../includes/restaurant-promo.php';
    $menuQuote = maxone_restaurant_order_quote($pdo, $requestedItems);
    $lineItems = $menuQuote['line_items'];
    $guestAccount = guest_auth_current_user($pdo);
    $guestAccountId = $guestAccount === null ? null : (int)$guestAccount['id'];
    $baseUrl = restaurant_public_base_url($paymentConfig);
    $notificationUrl = $paymentConfig['callback_url'] !== ''
        ? $paymentConfig['callback_url']
        : $baseUrl . '/api/restaurant-payment.php';
    $returnUrl = $baseUrl . '/api/restaurant-payment.php?invoice=';
    if ($paymentConfig['doku']['mode'] === 'production'
        && (strpos($baseUrl, 'https://') !== 0 || strpos($notificationUrl, 'https://') !== 0)) {
        restaurant_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
    }

    $pdo->beginTransaction();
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
          promo_code_snapshot, promo_discount_amount, payment_status, payment_expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)"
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
        $expiry,
    ]);
    $orderId = (int)$pdo->lastInsertId();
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

    $curl = curl_init(rtrim($paymentConfig['doku']['base_url'], '/') . $target);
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
    $curlError = curl_error($curl);
    $httpStatus = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
    curl_close($curl);
    if (!is_string($responseBody) || $httpStatus < 200 || $httpStatus >= 300) {
        $pdo->prepare("UPDATE restaurant_orders SET payment_status='failed' WHERE id=? AND payment_status='pending'")
            ->execute([$orderId]);
        error_log('DOKU checkout request failed for restaurant order ' . $invoice . ' (HTTP ' . $httpStatus . '; ' . $curlError . ').');
        restaurant_checkout_response(502, ['ok' => false, 'code' => 'payment_provider_error']);
    }

    try {
        $gatewayResponse = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        $pdo->prepare("UPDATE restaurant_orders SET payment_status='failed' WHERE id=? AND payment_status='pending'")
            ->execute([$orderId]);
        error_log('DOKU checkout returned invalid JSON for restaurant order ' . $invoice . '.');
        restaurant_checkout_response(502, ['ok' => false, 'code' => 'payment_provider_error']);
    }
    $paymentUrl = $gatewayResponse['response']['payment']['url'] ?? $gatewayResponse['payment']['url'] ?? null;
    $paymentHost = is_string($paymentUrl) ? parse_url($paymentUrl, PHP_URL_HOST) : false;
    if (!is_string($paymentUrl) || strpos($paymentUrl, 'https://') !== 0
        || !is_string($paymentHost) || !preg_match('/(^|\.)doku\.com$/i', $paymentHost)) {
        $pdo->prepare("UPDATE restaurant_orders SET payment_status='failed' WHERE id=? AND payment_status='pending'")
            ->execute([$orderId]);
        error_log('DOKU checkout response did not contain a valid payment URL for restaurant order ' . $invoice . '.');
        restaurant_checkout_response(502, ['ok' => false, 'code' => 'payment_provider_error']);
    }

    $pdo->prepare('UPDATE restaurant_orders SET payment_url=? WHERE id=?')->execute([$paymentUrl, $orderId]);
    restaurant_checkout_response(200, [
        'ok' => true,
        'invoice' => $invoice,
        'payment_url' => $paymentUrl,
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
    error_log('Restaurant checkout failed: ' . $e->getMessage());
    restaurant_checkout_response(500, ['ok' => false, 'code' => 'checkout_failed']);
}
