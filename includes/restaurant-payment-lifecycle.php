<?php
declare(strict_types=1);

function maxone_restaurant_checkout_scope_hash(?int $guestAccountId, string $sessionSecret): string
{
    if ($guestAccountId === null && $sessionSecret === '') {
        throw new InvalidArgumentException('A session is required for anonymous restaurant checkout.');
    }

    return hash('sha256', $guestAccountId === null ? 'session:' . $sessionSecret : 'guest:' . $guestAccountId);
}

function maxone_restaurant_receipt_session_hash(string $sessionSecret): string
{
    if ($sessionSecret === '') {
        throw new InvalidArgumentException('A session is required to access a restaurant receipt.');
    }

    return hash('sha256', 'restaurant-receipt:' . $sessionSecret);
}

function maxone_restaurant_receipt_can_access(
    array $order,
    string $sessionHash,
    ?int $guestAccountId
): bool {
    $storedSessionHash = $order['receipt_session_hash'] ?? null;
    if (is_string($storedSessionHash) && $storedSessionHash !== ''
        && $sessionHash !== '' && hash_equals($storedSessionHash, $sessionHash)) {
        return true;
    }

    return $guestAccountId !== null
        && $guestAccountId > 0
        && isset($order['guest_account_id'])
        && (int)$order['guest_account_id'] === $guestAccountId;
}

function maxone_restaurant_order_can_cancel_pending_payment(array $order): bool
{
    return ($order['payment_status'] ?? null) === 'pending'
        && ($order['order_fulfillment_status'] ?? null) === 'pending'
        && is_string($order['payment_url'] ?? null)
        && trim((string)$order['payment_url']) !== ''
        && ($order['provider_reconciled_at'] ?? null) === null
        && (int)($order['hold_active'] ?? 0) === 1;
}

function maxone_restaurant_effective_provider_profile(array $order): string
{
    $receiptHash = $order['receipt_session_hash'] ?? null;
    $profile = $order['provider_profile'] ?? null;
    if (!is_string($receiptHash) || !preg_match('/^[a-f0-9]{64}$/D', $receiptHash)
        || !is_string($profile) || !in_array($profile, ['sandbox', 'production'], true)) {
        return 'legacy_unknown';
    }

    return $profile;
}

function maxone_restaurant_sandbox_status_inquiry_allowed(string $applicationMode, string $orderProfile): bool
{
    return $applicationMode === 'sandbox' && $orderProfile === 'sandbox';
}

function maxone_restaurant_fulfillment_schema_ready(PDO $pdo): bool
{
    $query = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE()
           AND TABLE_NAME='restaurant_orders'
           AND COLUMN_NAME='order_fulfillment_status'"
    );
    return (int)$query->fetchColumn() === 1;
}

function maxone_restaurant_fee_schema_ready(PDO $pdo): bool
{
    $query = $pdo->query(
        "SELECT COUNT(DISTINCT COLUMN_NAME) FROM information_schema.COLUMNS
         WHERE TABLE_SCHEMA=DATABASE()
           AND TABLE_NAME='restaurant_orders'
           AND COLUMN_NAME IN (
             'service_charge_percent',
             'service_charge_amount',
             'tax_percent',
             'tax_amount'
           )"
    );
    if ((int)$query->fetchColumn() !== 4) {
        return false;
    }

    $settingsTableQuery = $pdo->query(
        "SELECT COUNT(*) FROM information_schema.TABLES
         WHERE TABLE_SCHEMA=DATABASE()
           AND TABLE_NAME='restaurant_order_fee_settings'"
    );
    if ((int)$settingsTableQuery->fetchColumn() !== 1) {
        return false;
    }

    $settingsRowQuery = $pdo->query('SELECT COUNT(*) FROM restaurant_order_fee_settings WHERE id=1');
    return (int)$settingsRowQuery->fetchColumn() === 1;
}

function maxone_restaurant_callback_matches_order(array $order, string $invoice, int $amount): bool
{
    return isset($order['invoice_number'], $order['amount'])
        && is_string($order['invoice_number'])
        && hash_equals($order['invoice_number'], $invoice)
        && (int)$order['amount'] === $amount;
}

function maxone_restaurant_callback_signature_is_valid(
    array $profile,
    string $clientId,
    string $requestId,
    string $timestamp,
    string $requestTarget,
    string $body,
    string $signature
): bool {
    if (!isset($profile['client_id'], $profile['secret_key'])
        || !is_string($profile['client_id']) || !is_string($profile['secret_key'])
        || $profile['client_id'] === '' || $profile['secret_key'] === ''
        || !hash_equals($profile['client_id'], $clientId)
        || $requestId === '' || strlen($requestId) > 100
        || $timestamp === '' || strtotime($timestamp) === false
        || $requestTarget === '' || $signature === ''
        || !function_exists('maxone_doku_checkout_signature')) {
        return false;
    }

    $expectedSignature = maxone_doku_checkout_signature(
        $profile['client_id'],
        $requestId,
        $timestamp,
        $requestTarget,
        $body,
        $profile['secret_key']
    );
    return hash_equals($expectedSignature, $signature);
}

function maxone_restaurant_provider_payment_time(array $transaction): ?string
{
    $value = $transaction['date'] ?? $transaction['transaction_date'] ?? null;
    if (!is_string($value) || trim($value) === '') {
        return null;
    }

    try {
        return (new DateTimeImmutable($value))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
    } catch (Exception $e) {
        return null;
    }
}

function maxone_restaurant_checkout_payload_hash(
    string $guest,
    string $delivery,
    string $notes,
    array $items,
    string $promoCode
): string {
    $hasExplicitVariant = false;
    foreach ($items as $item) {
        if (($item['variant'] ?? 'primary') !== 'primary') {
            $hasExplicitVariant = true;
            break;
        }
    }
    usort($items, static function (array $left, array $right): int {
        $idOrder = (int)$left['id'] <=> (int)$right['id'];
        if ($idOrder !== 0) {
            return $idOrder;
        }
        return strcmp((string)($left['variant'] ?? 'primary'), (string)($right['variant'] ?? 'primary'));
    });
    if (!$hasExplicitVariant) {
        $items = array_map(static fn(array $item): array => [
            'id' => (int)$item['id'],
            'quantity' => (int)$item['quantity'],
        ], $items);
    }
    return hash('sha256', json_encode([
        'guest' => $guest,
        'delivery' => $delivery,
        'notes' => $notes,
        'items' => array_values($items),
        'promo_code' => $promoCode,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
}

function maxone_restaurant_payment_event_fingerprint(
    string $invoice,
    string $providerStatus,
    ?string $transactionId,
    int $amount
): string {
    return hash('sha256', implode("\n", [
        $invoice,
        strtoupper($providerStatus),
        $transactionId ?? '',
        (string)$amount,
    ]));
}

function maxone_restaurant_checkout_gateway_outcome(
    bool $transportSucceeded,
    int $httpStatus,
    ?string $responseBody,
    string $expectedInvoice,
    int $expectedAmount
): array {
    if (!$transportSucceeded || $httpStatus < 200 || $httpStatus >= 300 || $responseBody === null) {
        return ['status' => 'unknown', 'payment_url' => null];
    }

    try {
        $response = json_decode($responseBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $e) {
        return ['status' => 'unknown', 'payment_url' => null];
    }
    if (!is_array($response)) {
        return ['status' => 'unknown', 'payment_url' => null];
    }

    if (!maxone_doku_checkout_response_matches_order($response, $expectedInvoice, $expectedAmount)) {
        return ['status' => 'unknown', 'payment_url' => null];
    }

    $paymentUrl = $response['response']['payment']['url'] ?? $response['payment']['url'] ?? null;
    $paymentHost = is_string($paymentUrl) ? parse_url($paymentUrl, PHP_URL_HOST) : false;
    if (!is_string($paymentUrl) || strpos($paymentUrl, 'https://') !== 0
        || !is_string($paymentHost) || preg_match('/(^|\.)doku\.com$/i', $paymentHost) !== 1) {
        return ['status' => 'unknown', 'payment_url' => null];
    }

    return ['status' => 'pending', 'payment_url' => $paymentUrl];
}

function maxone_restaurant_payment_transition(
    array $order,
    string $providerStatus,
    ?string $transactionId,
    bool $holdExpired = false
): array
{
    $currentStatus = (string)($order['payment_status'] ?? 'pending');
    $existingTransactionId = isset($order['provider_txn_id']) && $order['provider_txn_id'] !== ''
        ? (string)$order['provider_txn_id']
        : null;
    $status = strtoupper($providerStatus);
    $result = [
        'payment_status' => $currentStatus,
        'order_fulfillment_status' => (string)($order['order_fulfillment_status'] ?? 'pending'),
        'provider_txn_id' => $existingTransactionId ?? $transactionId,
        'event_outcome' => 'status_ignored',
        'reconciled' => false,
        'clear_reconciled' => false,
        'set_paid_at' => false,
    ];

    if ($status === 'FAILED') {
        $result['provider_txn_id'] = $existingTransactionId;
        $result['event_outcome'] = 'checkout_failure_ignored';
        return $result;
    }

    if ($status !== 'REFUNDED' && $existingTransactionId !== null && $transactionId !== null
        && !hash_equals($existingTransactionId, $transactionId)) {
        if (!in_array($currentStatus, ['paid', 'refunded'], true)) {
            $result['payment_status'] = 'unknown';
        }
        $result['provider_txn_id'] = $existingTransactionId;
        $result['event_outcome'] = 'transaction_id_mismatch';
        if (!in_array($result['order_fulfillment_status'], ['completed', 'cancelled'], true)) {
            $result['order_fulfillment_status'] = 'manual_review';
        }
        $result['clear_reconciled'] = true;
        return $result;
    }

    if ($currentStatus === 'refunded') {
        $result['provider_txn_id'] = $existingTransactionId;
        $result['event_outcome'] = $status === 'REFUNDED' ? 'refund_recorded' : 'terminal_status_ignored';
        $result['reconciled'] = true;
        return $result;
    }

    if ($result['order_fulfillment_status'] === 'cancelled' && $status === 'SUCCESS') {
        $result['payment_status'] = 'paid';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        $result['event_outcome'] = 'cancelled_order_paid_manual_refund';
        $result['reconciled'] = true;
        $result['set_paid_at'] = true;
        return $result;
    }

    if ($status === 'SUCCESS') {
        if ($holdExpired || in_array($currentStatus, ['failed', 'expired', 'voided'], true)) {
            $result['payment_status'] = 'paid';
            $result['order_fulfillment_status'] = 'manual_review';
            $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
            $result['event_outcome'] = 'late_success_manual_review';
            $result['reconciled'] = true;
            $result['set_paid_at'] = true;
            return $result;
        }
        $result['payment_status'] = 'paid';
        $result['event_outcome'] = 'paid';
        $result['reconciled'] = true;
        $result['set_paid_at'] = true;
        return $result;
    }

    if ($status === 'REFUNDED') {
        $result['payment_status'] = 'refunded';
        $result['provider_txn_id'] = $existingTransactionId;
        $result['event_outcome'] = 'refund_recorded';
        $result['reconciled'] = true;
        return $result;
    }

    if (in_array($status, ['FAILED', 'EXPIRED', 'VOIDED'], true)) {
        if ($currentStatus !== 'paid') {
            $result['payment_status'] = strtolower($status);
            $result['event_outcome'] = strtolower($status);
        } else {
            $result['event_outcome'] = 'terminal_status_ignored_after_paid';
        }
        $result['reconciled'] = true;
        return $result;
    }

    if (in_array($status, ['PENDING', 'TIMEOUT', 'REDIRECT'], true)) {
        if ($currentStatus === 'pending') {
            $result['payment_status'] = 'unknown';
        }
        $result['event_outcome'] = 'provider_status_unresolved';
    }

    return $result;
}

function maxone_restaurant_apply_provider_event(
    PDO $pdo,
    array $order,
    string $invoice,
    string $providerStatus,
    ?string $transactionId,
    int $amount,
    ?string $providerPaymentTime = null
): array {
    $fingerprint = maxone_restaurant_payment_event_fingerprint(
        $invoice,
        $providerStatus,
        $transactionId,
        $amount
    );
    $eventCheck = $pdo->prepare('SELECT id FROM restaurant_payment_events WHERE event_fingerprint=?');
    $eventCheck->execute([$fingerprint]);
    if ($eventCheck->fetchColumn() !== false) {
        return ['duplicate' => true, 'event_outcome' => 'duplicate'];
    }

    $transition = maxone_restaurant_payment_transition(
        $order,
        $providerStatus,
        $transactionId,
        (bool)($order['hold_expired'] ?? false)
    );
    $event = $pdo->prepare(
        'INSERT INTO restaurant_payment_events
         (restaurant_order_id, invoice_number, event_fingerprint, provider_status,
          provider_transaction_id, amount, event_outcome, received_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())'
    );
    $event->execute([
        $order['id'],
        $invoice,
        $fingerprint,
        strtoupper($providerStatus),
        $transactionId,
        $amount,
        $transition['event_outcome'],
    ]);

    $update = $pdo->prepare(
        'UPDATE restaurant_orders
         SET payment_status=?, order_fulfillment_status=?, provider_txn_id=?,
             provider_reconciled_at=CASE WHEN ?=1 THEN NULL
                                         WHEN ?=1 THEN UTC_TIMESTAMP()
                                         ELSE provider_reconciled_at END,
             paid_at=CASE WHEN ?=1 THEN COALESCE(paid_at, ?, UTC_TIMESTAMP()) ELSE paid_at END
         WHERE id=?'
    );
    $update->execute([
        $transition['payment_status'],
        $transition['order_fulfillment_status'],
        $transition['provider_txn_id'],
        $transition['clear_reconciled'] ? 1 : 0,
        $transition['reconciled'] ? 1 : 0,
        $transition['set_paid_at'] ? 1 : 0,
        $providerPaymentTime,
        $order['id'],
    ]);

    return ['duplicate' => false] + $transition;
}
