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

class RoomCheckoutConfigurationException extends RuntimeException
{
}

function room_checkout_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function room_checkout_existing_can_retry(array $booking, string $payloadHash): bool
{
    return is_string($booking['checkout_payload_hash'] ?? null)
        && hash_equals($booking['checkout_payload_hash'], $payloadHash)
        && maxone_room_payment_retry_after_reconciliation($booking);
}

function room_checkout_return_existing(
    PDO $pdo,
    array $booking,
    string $payloadHash,
    ?array $guest
): void
{
    if (!is_string($booking['checkout_payload_hash'])
        || !hash_equals((string)$booking['checkout_payload_hash'], $payloadHash)) {
        room_checkout_response(409, ['ok' => false, 'code' => 'idempotency_key_payload_mismatch']);
    }

    $invoice = (string)$booking['invoice_number'];
    $accessToken = $guest === null ? maxone_room_booking_access_token($invoice, $pdo) : null;
    $statusUrl = maxone_room_booking_status_url($invoice, $accessToken);
    $paymentExpiresAt = $booking['payment_expires_at'] ?? null;
    if (($booking['cancellation_status'] ?? null) === 'cancelled') {
        room_checkout_response(409, [
            'ok' => false,
            'code' => 'booking_cancelled',
            'invoice' => $invoice,
            'payment_status' => (string)$booking['payment_status'],
            'status_url' => $statusUrl,
        ]);
    }

    if (in_array($booking['payment_status'], ['pending', 'unknown'], true)
        && (($booking['payment_provider'] ?? '') === 'simulation'
            || (is_string($booking['payment_url']) && $booking['payment_url'] !== ''))) {
        $paymentUrl = ($booking['payment_provider'] ?? '') === 'simulation'
            ? 'room-test-payment.php?invoice=' . rawurlencode($invoice)
                . ($accessToken === null ? '' : '&access=' . rawurlencode($accessToken))
            : (string)$booking['payment_url'];
        room_checkout_response(200, [
            'ok' => true,
            'invoice' => $invoice,
            'payment_url' => $paymentUrl,
            'amount' => (int)$booking['amount'],
            'payment_status' => $booking['payment_status'],
            'payment_expires_at' => $paymentExpiresAt,
            'status_url' => $statusUrl,
        ]);
    }

    if (in_array($booking['payment_status'], ['pending', 'unknown'], true)) {
        room_checkout_response(202, [
            'ok' => true,
            'code' => 'payment_status_unknown',
            'invoice' => $invoice,
            'payment_status' => $booking['payment_status'],
            'status_url' => $statusUrl,
            'payment_expires_at' => $paymentExpiresAt,
        ]);
    }

    room_checkout_response(409, [
        'ok' => false,
        'code' => 'checkout_already_final',
        'invoice' => $invoice,
        'payment_status' => $booking['payment_status'],
        'booking_status' => $booking['booking_status'],
        'status_url' => $statusUrl,
    ]);
}

function room_checkout_base_url(array $paymentConfig): string
{
    if ($paymentConfig['public_base_url'] !== '') {
        $baseUrl = rtrim($paymentConfig['public_base_url'], '/');
    } else {
        $baseUrl = maxone_doku_notification_public_base_url($paymentConfig['callback_url']);
        if ($baseUrl === null) {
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
    }
    $baseUrl = maxone_public_site_base_url($baseUrl);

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
    require_once dirname(__DIR__) . '/includes/payment-config-loader.php';
    $paymentConfig = maxone_load_payment_config(dirname(__DIR__));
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
    $rawRequest = file_get_contents('php://input');
    if (!is_string($rawRequest) || strlen($rawRequest) > 32768) {
        room_checkout_response(413, ['ok' => false, 'code' => 'invalid_booking']);
    }
    $request = json_decode($rawRequest, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($request)) {
        throw new InvalidArgumentException('Invalid booking request.');
    }
    $search = maxone_room_booking_parse_request($request);
    if ($search['room_type'] === null) {
        throw new InvalidArgumentException('Pilih tipe kamar sebelum melanjutkan.');
    }
    try {
        maxone_smtp_configuration($pdo);
        maxone_room_booking_hotel_notification_email($pdo);
        if ($guest === null) {
            maxone_room_booking_access_token('ROOM00000000000000000000', $pdo);
            maxone_room_booking_absolute_url('');
        }
    } catch (Throwable $e) {
        error_log('Room booking email/access configuration is not ready: ' . $e->getMessage());
        room_checkout_response(503, ['ok' => false, 'code' => 'email_delivery_not_configured']);
    }
    if ($guest === null) {
        $guestNameValue = $request['guest_name'] ?? null;
        $guestEmailValue = $request['guest_email'] ?? null;
        $guestPhoneValue = $request['guest_phone'] ?? null;
        if (!is_string($guestNameValue) || !is_string($guestEmailValue) || !is_string($guestPhoneValue)) {
            throw new InvalidArgumentException('Data tamu wajib diisi untuk reservasi tanpa akun.');
        }
        $guestName = trim($guestNameValue);
        $guestEmail = strtolower(trim($guestEmailValue));
        $guestPhone = trim($guestPhoneValue);
        if ($guestName === '' || mb_strlen($guestName) > 160 || preg_match('/[\x00-\x1F\x7F]/', $guestName)
            || strlen($guestEmail) > 254 || filter_var($guestEmail, FILTER_VALIDATE_EMAIL) === false
            || strlen($guestPhone) > 40
            || !preg_match('/^\+?[0-9][0-9 ()-]{5,38}[0-9]$/D', $guestPhone)) {
            throw new InvalidArgumentException('Nama, email, atau nomor telepon tamu tidak valid.');
        }
    } else {
        $guestName = (string)$guest['full_name'];
        $guestEmail = strtolower((string)$guest['email']);
        $guestPhone = (string)$guest['phone'];
    }
    $idempotencyKey = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
    if (!is_string($idempotencyKey) || !preg_match('/^[a-f0-9]{64}$/D', $idempotencyKey)) {
        room_checkout_response(400, ['ok' => false, 'code' => 'invalid_idempotency_key']);
    }
    $guestAccountId = $guest === null ? null : (int)$guest['id'];
    $checkoutScopeKey = $guestAccountId === null
        ? hash('sha256', 'anonymous:' . session_id())
        : hash('sha256', 'guest:' . $guestAccountId);
    $checkoutPayload = [
        'guest_account_id' => $guestAccountId,
        'guest_name' => $guestName,
        'guest_email' => $guestEmail,
        'guest_phone' => $guestPhone,
        'room_type' => $search['room_type'],
        'checkin' => $search['checkin']->format('Y-m-d'),
        'checkout' => $search['checkout']->format('Y-m-d'),
        'rooms' => $search['rooms'],
        'guests' => $search['guests'],
        'adults' => $search['adults'],
        'children' => $search['children'],
        'include_breakfast' => $search['include_breakfast'],
        'transport_addon' => $search['transport_addon'],
        'transport_vehicle' => $search['transport_vehicle'],
        'special_greetings' => $search['special_greetings'],
        'extra_bed' => $search['extra_bed'],
        'transport_pickup_name' => $search['transport_pickup_name'],
        'transport_pickup_whatsapp' => $search['transport_pickup_whatsapp'],
        'transport_capacity' => $search['transport_capacity'],
        'transport_pickup_address' => $search['transport_pickup_address'],
        'transport_time_period' => $search['transport_time_period'],
        'transport_pickup_time' => $search['transport_pickup_time'],
        'transport_maps_pin' => $search['transport_maps_pin'],
        'room_preference' => $search['room_preference'],
        'bed_preference' => $search['bed_preference'],
        'special_requests' => $search['special_requests'],
        'promo_code' => $search['promo_code'],
    ];
    if ($search['special_greetings_notes'] !== []) {
        $checkoutPayload['special_greetings_notes'] = $search['special_greetings_notes'];
    }
    $checkoutPayloadHash = hash('sha256', json_encode(
        $checkoutPayload,
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    ));
    $baseUrl = $isSimulation ? '' : room_checkout_base_url($paymentConfig);
    $notificationUrl = $isSimulation
        ? ''
        : ($paymentConfig['callback_url'] !== ''
            ? $paymentConfig['callback_url']
            : $baseUrl . '/api/doku-payment-notification.php');
    $sendNotificationUrl = !$isSimulation
        && maxone_doku_notification_url_is_public_https($notificationUrl)
        && maxone_doku_notification_url_uses_shared_endpoint($notificationUrl);

    $pdo->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
    $pdo->beginTransaction();
    $findIdempotentBooking = $pdo->prepare(
        "SELECT invoice_number, amount, payment_status, booking_status, payment_url, checkout_payload_hash,
                checkout_scope_key, guest_account_id, payment_provider, reservation_email_sent_at,
                cancellation_status, provider_reconciled_at,
                DATE_FORMAT(payment_expires_at, '%Y-%m-%dT%H:%i:%sZ') AS payment_expires_at
         FROM room_bookings WHERE checkout_scope_key=? AND checkout_idempotency_key=?"
    );
    $findIdempotentBooking->execute([$checkoutScopeKey, $idempotencyKey]);
    $existingBooking = $findIdempotentBooking->fetch(PDO::FETCH_ASSOC);
    if (is_array($existingBooking) && !room_checkout_existing_can_retry($existingBooking, $checkoutPayloadHash)) {
        $pdo->commit();
        room_checkout_return_existing($pdo, $existingBooking, $checkoutPayloadHash, $guest);
    }

    if ($guest !== null) {
        $guestLock = $pdo->prepare('SELECT id FROM guest_accounts WHERE id=? FOR UPDATE');
        $guestLock->execute([$guestAccountId]);
        if ($guestLock->fetchColumn() === false) {
            throw new RuntimeException('Guest account disappeared during checkout.');
        }
    }
    $findLockedIdempotentBooking = $pdo->prepare(
        "SELECT invoice_number, amount, payment_status, booking_status, payment_url, checkout_payload_hash,
                checkout_scope_key, guest_account_id, payment_provider, reservation_email_sent_at,
                cancellation_status, provider_reconciled_at,
                DATE_FORMAT(payment_expires_at, '%Y-%m-%dT%H:%i:%sZ') AS payment_expires_at
         FROM room_bookings WHERE checkout_scope_key=? AND checkout_idempotency_key=? FOR UPDATE"
    );
    $findLockedIdempotentBooking->execute([$checkoutScopeKey, $idempotencyKey]);
    $existingBooking = $findLockedIdempotentBooking->fetch(PDO::FETCH_ASSOC);
    if (is_array($existingBooking)) {
        if (!room_checkout_existing_can_retry($existingBooking, $checkoutPayloadHash)) {
            $pdo->commit();
            room_checkout_return_existing($pdo, $existingBooking, $checkoutPayloadHash, $guest);
        }
        $releaseTerminalIdempotencyKey = $pdo->prepare(
            "UPDATE room_bookings
             SET checkout_idempotency_key=NULL, checkout_payload_hash=NULL
             WHERE checkout_scope_key=? AND invoice_number=? AND checkout_idempotency_key=?
               AND payment_status IN ('expired','failed') AND booking_status='cancelled'
               AND provider_reconciled_at IS NOT NULL"
        );
        $releaseTerminalIdempotencyKey->execute([
            $checkoutScopeKey,
            (string)$existingBooking['invoice_number'],
            $idempotencyKey,
        ]);
        if ($releaseTerminalIdempotencyKey->rowCount() !== 1) {
            $pdo->commit();
            room_checkout_return_existing($pdo, $existingBooking, $checkoutPayloadHash, $guest);
        }
    }
    if (!$isSimulation && !$sendNotificationUrl) {
        $pdo->rollBack();
        room_checkout_response(503, ['ok' => false, 'code' => 'notification_url_not_ready']);
    }

    $unreconciledQuery = $pdo->prepare(
        "SELECT invoice_number, payment_status
         FROM room_bookings
         WHERE checkout_scope_key=?
           AND checkout_idempotency_key IS NOT NULL
           AND payment_provider IN ('doku_sandbox','doku_production')
           AND payment_status IN ('pending','unknown','expired','failed')
           AND provider_reconciled_at IS NULL
         ORDER BY created_at
           LIMIT 1"
    );
    $unreconciledQuery->execute([$checkoutScopeKey]);
    $unreconciledBooking = $unreconciledQuery->fetch(PDO::FETCH_ASSOC);
    if (is_array($unreconciledBooking)) {
        $pdo->commit();
        $unreconciledInvoice = (string)$unreconciledBooking['invoice_number'];
        $unreconciledToken = $guest === null
            ? maxone_room_booking_access_token($unreconciledInvoice, $pdo)
            : null;
        room_checkout_response(409, [
            'ok' => false,
            'code' => 'payment_reconciliation_required',
            'invoice' => $unreconciledInvoice,
            'payment_status' => (string)$unreconciledBooking['payment_status'],
            'status_url' => maxone_room_booking_status_url($unreconciledInvoice, $unreconciledToken),
        ]);
    }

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
        $search['extra_bed'],
        $search['transport_vehicle'] ?? 'avanza',
        $search['adults'],
        null,
        $search['special_greetings'],
        $search['special_greetings_notes']
    );
    if (!$quote['adult_capacity_ok']) {
        throw new DomainException('Jumlah tamu dewasa melebihi kapasitas tipe kamar yang dipilih.');
    }
    if ($quote['available_rooms'] < $search['rooms']) {
        throw new DomainException('No rooms available for the selected dates.');
    }
    $quote = maxone_room_booking_apply_promo($pdo, $search['promo_code'], $quote, $guestAccountId);
    $lineItems = $isSimulation
        ? []
        : maxone_doku_room_checkout_line_items($quote, $search['rooms'], $search['guests']);

    $invoice = 'ROOM' . gmdate('ymd') . strtoupper(bin2hex(random_bytes(6)));
    $accessToken = $guest === null ? maxone_room_booking_access_token($invoice, $pdo) : null;
    $statusUrl = maxone_room_booking_status_url($invoice, $accessToken);
    $paymentProvider = $isSimulation
        ? 'simulation'
        : ($paymentMode === 'production' ? 'doku_production' : 'doku_sandbox');
    $specialGreetingsJson = json_encode(
        $quote['special_greetings'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
    $nightlyRatesJson = json_encode(
        $quote['nightly_rates'],
        JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
    );
    $insert = $pdo->prepare(
        "INSERT INTO room_bookings
            (invoice_number, guest_account_id, guest_name_snapshot, guest_email_snapshot, guest_phone_snapshot,
             guest_access_token_hash, checkout_scope_key, room_type_id, room_name_snapshot, checkin, checkout, room_count, guests, adults, children,
             room_preference, bed_preference, extra_bed, extra_bed_rate, special_requests,
             include_breakfast, breakfast_rate, breakfast_guest_count, transport_addon, transport_vehicle, transport_rate, transport_capacity,
             transport_pickup_name, transport_pickup_whatsapp, transport_pickup_address, transport_pickup_time, transport_maps_pin,
             special_greetings_json,
             promo_code_snapshot,
             promo_discount_amount, amount, price_per_night, payment_provider,
             checkout_idempotency_key, checkout_payload_hash, payment_status, booking_status, payment_expires_at,
             nightly_rates_json)
         VALUES (
             ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
             ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?,
             ?,
             'pending', 'pending',
             DATE_ADD(UTC_TIMESTAMP(), INTERVAL 15 MINUTE),
             ?)"
    );
    $insert->execute([
        $invoice,
        $guestAccountId,
        $guestName,
        $guestEmail,
        $guestPhone,
        $accessToken === null ? null : hash('sha256', $accessToken),
        $checkoutScopeKey,
        $quote['room_id'],
        $quote['room_name'],
        $search['checkin']->format('Y-m-d'),
        $search['checkout']->format('Y-m-d'),
        $search['rooms'],
        $search['guests'],
        $search['adults'],
        $search['children'],
        $search['room_preference'],
        $search['bed_preference'],
        (int)$search['extra_bed'],
        $quote['extra_bed_rate'],
        $search['special_requests'] !== '' ? $search['special_requests'] : null,
        (int)$quote['include_breakfast'],
        $quote['breakfast_rate'],
        $quote['include_breakfast'] ? $quote['breakfast_guest_count'] : 0,
        (int)$quote['transport_addon'],
        $search['transport_vehicle'],
        $quote['transport_rate'],
        $search['transport_capacity'],
        $search['transport_pickup_name'],
        $search['transport_pickup_whatsapp'],
        $search['transport_pickup_address'],
        $search['transport_pickup_time'],
        $search['transport_maps_pin'],
        $specialGreetingsJson,
        $quote['promo_code'] !== '' ? $quote['promo_code'] : null,
        $quote['promo_discount_amount'],
        $quote['total_amount'],
        $quote['price_per_night'],
        $paymentProvider,
        $idempotencyKey,
        $checkoutPayloadHash,
        $nightlyRatesJson,
    ]);
    $bookingId = (int)$pdo->lastInsertId();
    $expiryQuery = $pdo->prepare(
        "SELECT DATE_FORMAT(payment_expires_at, '%Y-%m-%dT%H:%i:%sZ')
         FROM room_bookings WHERE id=?"
    );
    $expiryQuery->execute([$bookingId]);
    $paymentExpiresAt = $expiryQuery->fetchColumn();
    if (!is_string($paymentExpiresAt) || $paymentExpiresAt === '') {
        throw new RuntimeException('Room checkout expiry could not be loaded.');
    }
    if ($quote['promo_type'] === 'voucher_claim') {
        if ($guestAccountId === null) {
            throw new RoomPromoUnavailableException('Voucher ini memerlukan akun tamu.', 'account_required');
        }
        $promoIdQuery = $pdo->prepare('SELECT id FROM promo_codes WHERE code=?');
        $promoIdQuery->execute([$quote['promo_code']]);
        $promoCodeId = $promoIdQuery->fetchColumn();
        if ($promoCodeId === false) {
            throw new RuntimeException('Claim voucher record is missing.');
        }
        $claimRedemption = $pdo->prepare(
            'UPDATE promo_claims SET redeemed_booking_id=? WHERE promo_code_id=? AND guest_account_id=?'
        );
        $claimRedemption->execute([$bookingId, (int)$promoCodeId, $guestAccountId]);
        if ($claimRedemption->rowCount() !== 1) {
            throw new RoomPromoUnavailableException('Klaim voucher ini tidak tersedia.', 'voucher_not_claimed');
        }
        if ($isSimulation) {
            $simulationPaymentUrl = 'room-test-payment.php?invoice=' . rawurlencode($invoice)
                . ($accessToken === null ? '' : '&access=' . rawurlencode($accessToken));
            $pdo->prepare('UPDATE room_bookings SET payment_url=? WHERE id=?')
                ->execute([$simulationPaymentUrl, $bookingId]);
        }
    }
    $pdo->commit();

    if ($isSimulation) {
        $simulationPaymentUrl = 'room-test-payment.php?invoice=' . rawurlencode($invoice)
            . ($accessToken === null ? '' : '&access=' . rawurlencode($accessToken));
        room_checkout_response(200, [
            'ok' => true,
            'invoice' => $invoice,
            'payment_url' => $simulationPaymentUrl,
            'amount' => $quote['total_amount'],
            'payment_mode' => 'simulation',
            'payment_expires_at' => $paymentExpiresAt,
            'status_url' => $statusUrl,
        ]);
    }

    $returnUrl = $baseUrl . '/room-payment-status.php?invoice=' . rawurlencode($invoice)
        . ($accessToken === null ? '' : '&access=' . rawurlencode($accessToken));
    $order = [
        'amount' => $quote['total_amount'],
        'invoice_number' => $invoice,
        'currency' => 'IDR',
        'callback_url_result' => $returnUrl,
        'auto_redirect' => true,
        'language' => 'ID',
        'line_items' => $lineItems,
    ];
    if ($sendNotificationUrl) {
        $order['callback_url'] = $notificationUrl;
    }
    $customer = ['name' => $guestName];
    $customerEmail = trim($guestEmail);
    if (strlen($customerEmail) <= 128 && filter_var($customerEmail, FILTER_VALIDATE_EMAIL)) {
        $customer['email'] = $customerEmail;
    }
    $customerPhone = maxone_doku_checkout_customer_phone($guestPhone);
    if ($customerPhone !== null) {
        $customer['phone'] = $customerPhone;
    }
    $payload = [
        'order' => $order,
        'payment' => [
            'payment_due_date' => 15,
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
        $definitiveRejection = is_string($responseBody)
            && $httpStatus >= 400 && $httpStatus < 500
            && !in_array($httpStatus, [408, 409, 425, 429], true);
        if ($definitiveRejection) {
            $pdo->prepare(
                "UPDATE room_bookings
                 SET payment_status='failed', booking_status='cancelled',
                     provider_reconciled_at=UTC_TIMESTAMP()
                 WHERE id=? AND payment_status='pending'"
            )->execute([$bookingId]);
            error_log('DOKU definitively rejected room checkout ' . $invoice . ' (HTTP ' . $httpStatus . ').');
            room_checkout_response(502, [
                'ok' => false,
                'code' => 'payment_provider_rejected',
                'provider_http_status' => $httpStatus,
            ]);
        }

        $pdo->prepare(
            "UPDATE room_bookings SET payment_status='unknown'
             WHERE id=? AND payment_status='pending'"
        )->execute([$bookingId]);
        error_log('DOKU room checkout result is unknown for ' . $invoice . ' (HTTP ' . $httpStatus . '; ' . $curlError . ').');
        room_checkout_response(202, [
            'ok' => true,
            'code' => 'payment_status_unknown',
            'invoice' => $invoice,
            'payment_status' => 'unknown',
            'status_url' => $statusUrl,
            'payment_expires_at' => $paymentExpiresAt,
        ]);
    }

    try {
        $gatewayResponse = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if (($e->errorInfo[1] ?? null) === 1062
            && isset($checkoutScopeKey, $idempotencyKey, $checkoutPayloadHash)) {
            $duplicateQuery = $pdo->prepare(
                "SELECT invoice_number, amount, payment_status, booking_status, payment_url, checkout_payload_hash,
                        checkout_scope_key, guest_account_id, payment_provider, reservation_email_sent_at,
                        cancellation_status, provider_reconciled_at,
                        DATE_FORMAT(payment_expires_at, '%Y-%m-%dT%H:%i:%sZ') AS payment_expires_at
                 FROM room_bookings WHERE checkout_scope_key=? AND checkout_idempotency_key=?"
            );
            $duplicateQuery->execute([$checkoutScopeKey, $idempotencyKey]);
            $duplicateBooking = $duplicateQuery->fetch(PDO::FETCH_ASSOC);
            if (is_array($duplicateBooking)) {
                room_checkout_return_existing($pdo, $duplicateBooking, $checkoutPayloadHash, $guest);
            }
        }
        error_log('Room checkout database failure: ' . $e->getMessage());
        room_checkout_response(500, ['ok' => false, 'code' => 'checkout_failed']);
    } catch (JsonException $e) {
        $pdo->prepare("UPDATE room_bookings SET payment_status='unknown' WHERE id=? AND payment_status='pending'")
            ->execute([$bookingId]);
        error_log('DOKU room checkout returned an unparseable response for ' . $invoice . '.');
        room_checkout_response(202, [
            'ok' => true,
            'code' => 'payment_status_unknown',
            'invoice' => $invoice,
            'payment_status' => 'unknown',
            'status_url' => $statusUrl,
            'payment_expires_at' => $paymentExpiresAt,
        ]);
    }
    if (!is_array($gatewayResponse)
        || !maxone_doku_checkout_response_matches_order($gatewayResponse, $invoice, (int)$quote['total_amount'])) {
        $pdo->prepare("UPDATE room_bookings SET payment_status='unknown' WHERE id=? AND payment_status='pending'")
            ->execute([$bookingId]);
        error_log('DOKU room checkout response did not match the requested invoice and amount for ' . $invoice . '.');
        room_checkout_response(202, [
            'ok' => true,
            'code' => 'payment_status_unknown',
            'invoice' => $invoice,
            'payment_status' => 'unknown',
            'status_url' => $statusUrl,
            'payment_expires_at' => $paymentExpiresAt,
        ]);
    }
    $paymentUrl = $gatewayResponse['response']['payment']['url'] ?? $gatewayResponse['payment']['url'] ?? null;
    $paymentHost = is_string($paymentUrl) ? parse_url($paymentUrl, PHP_URL_HOST) : false;
    if (!is_string($paymentUrl) || strpos($paymentUrl, 'https://') !== 0
        || !is_string($paymentHost) || !preg_match('/(^|\.)doku\.com$/i', $paymentHost)) {
        $pdo->prepare("UPDATE room_bookings SET payment_status='unknown' WHERE id=? AND payment_status='pending'")
            ->execute([$bookingId]);
        error_log('DOKU room checkout response did not contain a valid payment URL for ' . $invoice . '.');
        room_checkout_response(202, [
            'ok' => true,
            'code' => 'payment_status_unknown',
            'invoice' => $invoice,
            'payment_status' => 'unknown',
            'status_url' => $statusUrl,
            'payment_expires_at' => $paymentExpiresAt,
        ]);
    }

    $pdo->prepare('UPDATE room_bookings SET payment_url=? WHERE id=? AND payment_status=?')
        ->execute([$paymentUrl, $bookingId, 'pending']);
    room_checkout_response(200, [
        'ok' => true,
        'invoice' => $invoice,
        'payment_url' => $paymentUrl,
        'amount' => $quote['total_amount'],
        'payment_expires_at' => $paymentExpiresAt,
        'status_url' => $statusUrl,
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
