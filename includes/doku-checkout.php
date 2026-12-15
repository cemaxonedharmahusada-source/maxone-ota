<?php
declare(strict_types=1);

function maxone_doku_checkout_signature(
    string $clientId,
    string $requestId,
    string $timestamp,
    string $target,
    string $body,
    string $secret,
    bool $includeDigest = true
): string {
    $components = "Client-Id:$clientId\nRequest-Id:$requestId\nRequest-Timestamp:$timestamp\nRequest-Target:$target";
    if ($includeDigest) {
        $components .= "\nDigest:" . base64_encode(hash('sha256', $body, true));
    }
    return 'HMACSHA256=' . base64_encode(hash_hmac('sha256', $components, $secret, true));
}

function maxone_doku_checkout_error_details(string $responseBody): array
{
    $response = json_decode($responseBody, true);
    if (!is_array($response)) {
        return ['code' => '', 'message' => ''];
    }

    $error = $response['error'] ?? $response['response']['error'] ?? [];
    if (!is_array($error)) {
        $error = [];
    }
    $code = $error['code'] ?? $error['error_code'] ?? $response['error_code'] ?? $response['code'] ?? '';
    $message = $error['message'] ?? $error['error_message'] ?? $response['message'] ?? '';

    return [
        'code' => is_string($code)
            ? substr((string)preg_replace('/[^A-Za-z0-9._-]/', '', $code), 0, 64)
            : '',
        'message' => is_string($message)
            ? substr(trim((string)preg_replace('/[\x00-\x1F\x7F]+/', ' ', $message)), 0, 240)
            : '',
    ];
}

function maxone_doku_checkout_customer_phone(string $phone): ?string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (!is_string($digits) || !preg_match('/^[0-9]{8,16}$/D', $digits)) {
        return null;
    }

    return $digits;
}

function maxone_doku_checkout_item_name(string $name): string
{
    $plainName = preg_replace('/[^A-Za-z0-9 ]+/', ' ', $name);
    if (!is_string($plainName)) {
        return '';
    }

    $plainName = preg_replace('/\s+/', ' ', trim($plainName));
    return is_string($plainName) ? substr($plainName, 0, 255) : '';
}

function maxone_doku_amount($value): ?int
{
    if (is_int($value)) {
        return $value >= 0 ? $value : null;
    }
    if (is_float($value)) {
        return is_finite($value) && $value >= 0 && floor($value) === $value && $value <= PHP_INT_MAX
            ? (int)$value
            : null;
    }
    if (is_string($value) && preg_match('/^(0|[1-9][0-9]*)$/D', $value)) {
        $amount = filter_var($value, FILTER_VALIDATE_INT);
        return $amount === false ? null : $amount;
    }
    return null;
}

function maxone_doku_checkout_response_matches_order(array $response, string $invoice, int $amount): bool
{
    $order = $response['response']['order'] ?? null;
    if (!is_array($order)) {
        return false;
    }

    $responseInvoice = $order['invoice_number'] ?? null;
    $responseAmount = maxone_doku_amount($order['amount'] ?? null);
    return is_string($responseInvoice)
        && hash_equals($invoice, $responseInvoice)
        && $responseAmount === $amount;
}

function maxone_doku_notification_url_is_public_https(string $url): bool
{
    $parts = parse_url($url);
    if (!is_array($parts)
        || strtolower((string)($parts['scheme'] ?? '')) !== 'https'
        || !isset($parts['host'])
        || isset($parts['user'])
        || isset($parts['pass'])
        || (isset($parts['port']) && (int)$parts['port'] !== 443)) {
        return false;
    }

    $host = strtolower(rtrim(trim((string)$parts['host'], '[]'), '.'));
    if ($host === ''
        || preg_match('/(^|\.)localhost$/D', $host) === 1
        || preg_match('/\.(local|internal|test|invalid|example)$/D', $host) === 1
        || preg_match('/(^|\.)doku\.com$/D', $host) === 1) {
        return false;
    }

    $ip = filter_var($host, FILTER_VALIDATE_IP);
    if ($ip !== false
        && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }

    return true;
}

function maxone_doku_notification_url_uses_shared_endpoint(string $url): bool
{
    $path = parse_url($url, PHP_URL_PATH);
    return is_string($path)
        && preg_match('~(?:^|/)api/doku-payment-notification\.php$~D', $path) === 1;
}

function maxone_doku_notification_public_base_url(string $url): ?string
{
    if (!maxone_doku_notification_url_is_public_https($url)
        || !maxone_doku_notification_url_uses_shared_endpoint($url)) {
        return null;
    }

    $parts = parse_url($url);
    if (!is_array($parts)) {
        return null;
    }

    $path = $parts['path'] ?? '';
    if (!is_string($path)
        || preg_match('~^(.*?)/?api/doku-payment-notification\.php$~D', $path, $matches) !== 1) {
        return null;
    }

    $basePath = rtrim($matches[1], '/');
    $baseUrl = 'https://' . $parts['host'];
    if (isset($parts['port'])) {
        $baseUrl .= ':' . $parts['port'];
    }
    return $baseUrl . $basePath;
}

function maxone_doku_notification_handler_for_invoice(string $invoice): ?string
{
    if (preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/D', $invoice) === 1) {
        return 'room-payment.php';
    }
    if (preg_match('/^FOOD[0-9A-F]{18}$/D', $invoice) === 1) {
        return 'restaurant-payment.php';
    }
    return null;
}

function maxone_doku_status_response_data(array $response, string $invoice, int $amount): ?array
{
    $order = $response['order'] ?? $response['response']['order'] ?? null;
    $transaction = $response['transaction'] ?? $response['response']['transaction'] ?? null;
    if (!is_array($order) || !is_array($transaction)
        || ($order['invoice_number'] ?? null) !== $invoice
        || maxone_doku_amount($order['amount'] ?? null) !== $amount) {
        return null;
    }

    $status = strtoupper((string)($transaction['status'] ?? ''));
    $transactionId = $transaction['id'] ?? null;
    if (!in_array($status, ['SUCCESS', 'FAILED', 'EXPIRED', 'PENDING', 'TIMEOUT', 'REDIRECT', 'VOIDED', 'REFUNDED'], true)
        || ($transactionId !== null
            && (!is_string($transactionId) && !is_int($transactionId)
                || strlen((string)$transactionId) > 100))) {
        return null;
    }

    return [
        'status' => $status,
        'transaction_id' => $transactionId === null ? null : (string)$transactionId,
        'transaction' => $transaction,
    ];
}

function maxone_doku_room_checkout_line_items(array $quote, int $roomCount, int $guestCount): array
{
    $nights = (int)($quote['nights'] ?? 0);
    $roomAmount = (int)($quote['room_amount'] ?? 0);
    $promoDiscount = (int)($quote['promo_discount_amount'] ?? 0);
    $totalAmount = (int)($quote['total_amount'] ?? 0);
    $pricePerNight = (int)($quote['price_per_night'] ?? 0);
    $breakfastGuestCount = (int)($quote['breakfast_guest_count'] ?? $guestCount);
    if ($nights < 1 || $roomCount < 1 || $guestCount < 1 || $roomAmount < 1
        || $promoDiscount < 0 || $promoDiscount > $roomAmount || $totalAmount < 1
        || $pricePerNight < 1 || !isset($quote['room_id'], $quote['room_name'])) {
        throw new InvalidArgumentException('DOKU checkout line items are invalid.');
    }

    $discountedRoomAmount = $roomAmount - $promoDiscount;
    $lineItems = [];
    if ($discountedRoomAmount > 0) {
        $hasDiscount = $promoDiscount > 0;
        $roomItemName = (string)$quote['room_name'] . ' ' . $nights . ' malam ' . $roomCount . ' kamar';
        $lineItems[] = [
            'id' => (string)$quote['room_id'],
            'name' => maxone_doku_checkout_item_name($roomItemName),
            'price' => $hasDiscount ? $discountedRoomAmount : $pricePerNight * $nights,
            'quantity' => $hasDiscount ? 1 : $roomCount,
        ];
    }
    if (!empty($quote['include_breakfast']) && (int)($quote['breakfast_amount'] ?? 0) > 0) {
        $lineItems[] = [
            'id' => 'BREAKFAST',
            'name' => 'Sarapan ' . $nights . ' malam',
            'price' => (int)$quote['breakfast_rate'] * $nights,
            'quantity' => $breakfastGuestCount,
        ];
    }
    if (!empty($quote['extra_bed']) && (int)($quote['extra_bed_amount'] ?? 0) > 0) {
        $lineItems[] = [
            'id' => 'EXTRA-BED',
            'name' => 'Extra bed ' . $nights . ' malam',
            'price' => (int)$quote['extra_bed_rate'] * $nights,
            'quantity' => $roomCount,
        ];
    }
    if (!empty($quote['transport_addon']) && (int)($quote['transport_amount'] ?? 0) > 0) {
        $lineItems[] = [
            'id' => 'TRANSPORT',
            'name' => 'Penjemputan ' . ucfirst((string)($quote['transport_vehicle'] ?? 'avanza')),
            'price' => (int)$quote['transport_rate'],
            'quantity' => 1,
        ];
    }
    foreach (($quote['special_greetings'] ?? []) as $option) {
        if (!is_array($option)
            || !is_string($option['id'] ?? null)
            || !is_string($option['name'] ?? null)
            || !is_int($option['price'] ?? null)
            || !is_int($option['quantity'] ?? null)
            || (int)($option['amount'] ?? -1) !== $option['price'] * $option['quantity']) {
            throw new InvalidArgumentException('DOKU Special Greetings line item is invalid.');
        }
        if ($option['amount'] > 0) {
            $lineItems[] = [
                'id' => 'GREETING-' . strtoupper($option['id']),
                'name' => maxone_doku_checkout_item_name($option['name']),
                'price' => $option['price'],
                'quantity' => $option['quantity'],
            ];
        }
    }

    $lineItemsAmount = 0;
    foreach ($lineItems as $item) {
        $lineItemsAmount += $item['price'] * $item['quantity'];
    }
    if ($lineItemsAmount !== $totalAmount) {
        throw new LogicException('DOKU checkout line items do not match the booking total.');
    }
    return $lineItems;
}

function maxone_doku_profile_for_booking(array $paymentConfig, string $paymentProvider): ?array
{
    $profileName = [
        'doku_sandbox' => 'sandbox',
        'doku_production' => 'production',
    ][$paymentProvider] ?? null;
    if ($profileName === null) {
        return null;
    }

    $profile = $paymentConfig['doku']['profiles'][$profileName] ?? null;
    return is_array($profile) ? $profile : null;
}

function maxone_doku_profile_is_configured(array $profile): bool
{
    $clientId = trim((string)($profile['client_id'] ?? ''));
    $secretKey = trim((string)($profile['secret_key'] ?? ''));
    return $clientId !== ''
        && $clientId !== 'BRN-0000-0000000000000'
        && $secretKey !== ''
        && $secretKey !== 'SK-change-me'
        && filter_var((string)($profile['base_url'] ?? ''), FILTER_VALIDATE_URL) !== false;
}
