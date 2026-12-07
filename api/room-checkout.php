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

class RoomCheckoutConfigurationException extends RuntimeException
{
}

function room_checkout_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function room_checkout_base_url(array $paymentConfig): string
{
    if ($paymentConfig['public_base_url'] !== '') {
        $baseUrl = rtrim($paymentConfig['public_base_url'], '/');
    } else {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (!preg_match('/^[a-z0-9.-]+(?::[0-9]{1,5})?$/i', $host)) {
            throw new RoomCheckoutConfigurationException('DOKU_PUBLIC_BASE_URL belum diatur pada server.');
        }
        $https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $scheme = $https ? 'https' : 'http';
        $apiDirectory = str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/api/room-checkout.php'));
        $basePath = rtrim(dirname($apiDirectory), '/.');
        $baseUrl = $scheme . '://' . $host . ($basePath === '' ? '' : $basePath);
    }

    $baseHost = parse_url($baseUrl, PHP_URL_HOST);
    if (is_string($baseHost) && preg_match('/(^|\.)doku\.com$/i', $baseHost) === 1) {
        throw new RoomCheckoutConfigurationException('URL publik website tidak boleh memakai domain DOKU.');
    }
    $localSandboxHost = $paymentConfig['doku']['mode'] === 'sandbox'
        && is_string($baseHost)
        && preg_match('/^(localhost|127\.0\.0\.1)$/i', $baseHost) === 1;
    if (strpos($baseUrl, 'https://') !== 0 && !$localSandboxHost) {
        throw new RoomCheckoutConfigurationException('URL callback DOKU harus HTTPS; pengecualian HTTP hanya untuk localhost Sandbox.');
    }
    return $baseUrl;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    room_checkout_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$guest = guest_auth_current_user($pdo);
if ($guest === null) {
    room_checkout_response(401, ['ok' => false, 'code' => 'authentication_required']);
}
$csrfToken = $_SESSION['csrf'] ?? null;
$requestCsrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($csrfToken) || !is_string($requestCsrfToken) || !hash_equals($csrfToken, $requestCsrfToken)) {
    room_checkout_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

try {
    $channelConfig = require dirname(__DIR__) . '/config/channel_manager.php';
    if ($channelConfig['availability_source'] === 'dedge') {
        room_checkout_response(503, ['ok' => false, 'code' => 'channel_manager_adapter_missing']);
    }
    if (!defined('HB_APP')) {
        define('HB_APP', true);
    }
    $paymentConfig = require dirname(__DIR__) . '/config/payment.php';
    $paymentMode = $paymentConfig['doku']['mode'];
    $isSimulation = $paymentMode === 'simulation';
    if (!in_array($paymentMode, ['simulation', 'sandbox', 'production'], true)) {
        error_log('Room checkout is configured with an unsupported payment mode.');
        room_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
    }
    if (!$isSimulation && (
        $paymentConfig['doku']['client_id'] === 'BRN-0000-0000000000000'
        || $paymentConfig['doku']['secret_key'] === 'SK-change-me'
        || trim($paymentConfig['doku']['client_id']) === ''
        || trim($paymentConfig['doku']['secret_key']) === ''
    )) {
        room_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
    }
    if (!$isSimulation && !extension_loaded('curl')) {
        error_log('DOKU room checkout requires the PHP cURL extension.');
        room_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
    }

    require_once dirname(__DIR__) . '/includes/room-booking.php';
    $request = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($request)) {
        throw new InvalidArgumentException('Invalid booking request.');
    }
    $search = maxone_room_booking_parse_request($request);
    if ($search['room_type'] === null) {
        throw new InvalidArgumentException('Pilih tipe kamar sebelum melanjutkan.');
    }
    if ($search['bed_preference'] === null) {
        throw new InvalidArgumentException('Pilih preferensi bed sebelum melanjutkan.');
    }
    $baseUrl = $isSimulation ? '' : room_checkout_base_url($paymentConfig);

    $pdo->beginTransaction();
    $quote = maxone_room_booking_quote(
        $pdo,
        $search['room_type'],
        $search['checkin'],
        $search['checkout'],
        true,
        $search['rooms'],
        $search['guests'],
        $search['include_breakfast'],
        $search['transport_addon'],
        $search['extra_bed']
    );
    $quote = maxone_room_booking_apply_promo($pdo, $search['promo_code'], $quote, (int)$guest['id']);
    if ($quote['available_rooms'] < $search['rooms']) {
        throw new DomainException('No rooms available for the selected dates.');
    }
    $lineItems = $isSimulation
        ? []
        : maxone_doku_room_checkout_line_items($quote, $search['rooms'], $search['guests']);

    $invoice = 'ROOM' . gmdate('ymd') . strtoupper(bin2hex(random_bytes(6)));
    $paymentProvider = $isSimulation
        ? 'simulation'
        : ($paymentMode === 'production' ? 'doku_production' : 'doku_sandbox');
    $expiry = (new DateTimeImmutable('now', new DateTimeZone('UTC')))
        ->modify('+' . $paymentConfig['doku']['payment_expiry_minutes'] . ' minutes')
        ->format('Y-m-d H:i:s');
    $insert = $pdo->prepare(
        "INSERT INTO room_bookings
            (invoice_number, guest_account_id, room_type_id, room_name_snapshot, checkin, checkout, room_count, guests,
             room_preference, bed_preference, extra_bed, extra_bed_rate, special_requests,
             include_breakfast, breakfast_rate, transport_addon, transport_rate, transport_capacity,
             transport_pickup_name, transport_pickup_address, transport_pickup_time, transport_maps_pin,
             promo_code_snapshot,
             promo_discount_amount, amount, price_per_night, payment_provider, payment_status, booking_status,
             payment_expires_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending', ?)"
    );
    $insert->execute([
        $invoice,
        (int)$guest['id'],
        $quote['room_id'],
        $quote['room_name'],
        $search['checkin']->format('Y-m-d'),
        $search['checkout']->format('Y-m-d'),
        $search['rooms'],
        $search['guests'],
        $search['room_preference'],
        $search['bed_preference'],
        (int)$search['extra_bed'],
        $quote['extra_bed_rate'],
        $search['special_requests'] !== '' ? $search['special_requests'] : null,
        (int)$quote['include_breakfast'],
        $quote['breakfast_rate'],
        (int)$quote['transport_addon'],
        $quote['transport_rate'],
        $search['transport_capacity'],
        $search['transport_pickup_name'],
        $search['transport_pickup_address'],
        $search['transport_pickup_time'],
        $search['transport_maps_pin'],
        $quote['promo_code'] !== '' ? $quote['promo_code'] : null,
        $quote['promo_discount_amount'],
        $quote['total_amount'],
        $quote['price_per_night'],
        $paymentProvider,
        $expiry,
    ]);
    $bookingId = (int)$pdo->lastInsertId();
    if ($quote['promo_type'] === 'voucher_claim') {
        $promoIdQuery = $pdo->prepare('SELECT id FROM promo_codes WHERE code=?');
        $promoIdQuery->execute([$quote['promo_code']]);
        $promoCodeId = $promoIdQuery->fetchColumn();
        if ($promoCodeId === false) {
            throw new RuntimeException('Claim voucher record is missing.');
        }
        $claimRedemption = $pdo->prepare(
            'UPDATE promo_claims SET redeemed_booking_id=? WHERE promo_code_id=? AND guest_account_id=?'
        );
        $claimRedemption->execute([$bookingId, (int)$promoCodeId, (int)$guest['id']]);
        if ($claimRedemption->rowCount() !== 1) {
            throw new RoomPromoUnavailableException('Klaim voucher ini tidak tersedia.', 'voucher_not_claimed');
        }
    }
    $pdo->commit();

    if ($isSimulation) {
        room_checkout_response(200, [
            'ok' => true,
            'invoice' => $invoice,
            'payment_url' => 'room-test-payment.php?invoice=' . rawurlencode($invoice),
            'amount' => $quote['total_amount'],
            'payment_mode' => 'simulation',
        ]);
    }

    $notificationUrl = $paymentConfig['callback_url'] !== ''
        ? $paymentConfig['callback_url']
        : $baseUrl . '/api/room-payment.php';
    $returnUrl = $baseUrl . '/room-payment-status.php?invoice=';
    $sendNotificationUrl = strtolower((string)parse_url($notificationUrl, PHP_URL_SCHEME)) === 'https';
    $order = [
        'amount' => $quote['total_amount'],
        'invoice_number' => $invoice,
        'currency' => 'IDR',
        'callback_url_result' => $returnUrl . rawurlencode($invoice),
        'auto_redirect' => true,
        'language' => 'ID',
        'line_items' => $lineItems,
    ];
    if ($sendNotificationUrl) {
        $order['callback_url'] = $notificationUrl;
    }
    $customer = ['name' => (string)$guest['full_name']];
    $customerEmail = trim((string)$guest['email']);
    if (strlen($customerEmail) <= 128 && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        $customer['email'] = $customerEmail;
    }
    $customerPhone = maxone_doku_checkout_customer_phone((string)$guest['phone']);
    if ($customerPhone !== null) {
        $customer['phone'] = $customerPhone;
    }
    $payload = [
        'order' => $order,
        'payment' => [
            'payment_due_date' => $paymentConfig['doku']['payment_expiry_minutes'],
        ],
        'customer' => $customer,
    ];
    if ($sendNotificationUrl) {
        $payload['additional_info'] = ['override_notification_url' => $notificationUrl];
    }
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
        $providerError = is_string($responseBody)
            ? maxone_doku_checkout_error_details($responseBody)
            : ['code' => '', 'message' => ''];
        $pdo->prepare("UPDATE room_bookings SET payment_status='failed', booking_status='cancelled' WHERE id=? AND payment_status='pending'")
            ->execute([$bookingId]);
        error_log(
            'DOKU checkout request failed for room booking ' . $invoice . ' (HTTP ' . $httpStatus
            . '; ' . $curlError . '; provider code ' . $providerError['code']
            . '; provider message ' . $providerError['message'] . ').'
        );
        room_checkout_response(502, [
            'ok' => false,
            'code' => 'payment_provider_error',
            'provider_http_status' => $httpStatus,
            'provider_error_code' => $providerError['code'],
        ]);
    }

    try {
        $gatewayResponse = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        $pdo->prepare("UPDATE room_bookings SET payment_status='failed', booking_status='cancelled' WHERE id=? AND payment_status='pending'")
            ->execute([$bookingId]);
        error_log('DOKU checkout returned invalid JSON for room booking ' . $invoice . '.');
        room_checkout_response(502, ['ok' => false, 'code' => 'payment_provider_error']);
    }
    $paymentUrl = $gatewayResponse['response']['payment']['url'] ?? $gatewayResponse['payment']['url'] ?? null;
    $paymentHost = is_string($paymentUrl) ? parse_url($paymentUrl, PHP_URL_HOST) : false;
    if (!is_string($paymentUrl) || strpos($paymentUrl, 'https://') !== 0
        || !is_string($paymentHost) || !preg_match('/(^|\.)doku\.com$/i', $paymentHost)) {
        $pdo->prepare("UPDATE room_bookings SET payment_status='failed', booking_status='cancelled' WHERE id=? AND payment_status='pending'")
            ->execute([$bookingId]);
        error_log('DOKU checkout response did not contain a valid payment URL for room booking ' . $invoice . '.');
        room_checkout_response(502, ['ok' => false, 'code' => 'payment_provider_error']);
    }

    $pdo->prepare('UPDATE room_bookings SET payment_url=? WHERE id=? AND payment_status=?')
        ->execute([$paymentUrl, $bookingId, 'pending']);
    room_checkout_response(200, [
        'ok' => true,
        'invoice' => $invoice,
        'payment_url' => $paymentUrl,
        'amount' => $quote['total_amount'],
    ]);
} catch (JsonException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    room_checkout_response(400, ['ok' => false, 'code' => 'invalid_booking']);
} catch (RoomPromoUnavailableException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    room_checkout_response(422, ['ok' => false, 'code' => $e->reason]);
} catch (InvalidArgumentException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    room_checkout_response(400, ['ok' => false, 'code' => 'invalid_booking']);
} catch (DomainException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    room_checkout_response(409, ['ok' => false, 'code' => 'room_no_longer_available']);
} catch (RoomCheckoutConfigurationException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Room checkout configuration error: ' . $e->getMessage());
    room_checkout_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('Room checkout failed: ' . $e->getMessage());
    room_checkout_response(500, ['ok' => false, 'code' => 'checkout_failed']);
}
