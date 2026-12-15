<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/restaurant-payment-lifecycle.php';
require_once __DIR__ . '/../includes/doku-checkout.php';

function restaurant_fixture_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function restaurant_fixture_pdo(string $database): PDO
{
    if (!preg_match('/^maxone_ota_restaurant_test_[a-z0-9_]+$/D', $database)) {
        throw new InvalidArgumentException('Use a dedicated restaurant test fixture database.');
    }
    $host = getenv('MAXONE_TEST_DB_HOST') ?: 'localhost';
    $user = getenv('MAXONE_TEST_DB_USER') ?: 'root';
    $password = getenv('MAXONE_TEST_DB_PASSWORD');
    return new PDO(
        'mysql:host=' . $host . ';dbname=' . $database . ';charset=utf8mb4',
        $user,
        $password === false ? '' : $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
}

function restaurant_fixture_invoice(): string
{
    return 'FOOD' . gmdate('ymd') . strtoupper(bin2hex(random_bytes(6)));
}

function restaurant_fixture_checkout(
    PDO $pdo,
    string $scope,
    string $key,
    string $payloadHash,
    string $sessionHash,
    string $invoice,
    bool $delay
): string {
    $pdo->beginTransaction();
    $pdo->prepare(
        'INSERT IGNORE INTO restaurant_checkout_scopes (scope_hash, created_at) VALUES (?, UTC_TIMESTAMP())'
    )->execute([$scope]);
    $scopeLock = $pdo->prepare('SELECT scope_hash FROM restaurant_checkout_scopes WHERE scope_hash=? FOR UPDATE');
    $scopeLock->execute([$scope]);
    restaurant_fixture_assert($scopeLock->fetchColumn() !== false, 'Checkout scope lock was not acquired.');

    $existing = $pdo->prepare(
        'SELECT o.invoice_number, i.payload_hash
         FROM restaurant_checkout_idempotency i
         JOIN restaurant_orders o ON o.id=i.order_id
         WHERE (i.scope_hash=? OR o.receipt_session_hash=?) AND i.idempotency_key=?
         ORDER BY i.created_at DESC LIMIT 1'
    );
    $existing->execute([$scope, $sessionHash, $key]);
    $order = $existing->fetch();
    if (is_array($order)) {
        $pdo->commit();
        return hash_equals((string)$order['payload_hash'], $payloadHash)
            ? 'reused:' . (string)$order['invoice_number']
            : 'mismatch';
    }

    $unresolved = $pdo->prepare(
        "SELECT o.invoice_number
         FROM restaurant_checkout_idempotency i
         JOIN restaurant_orders o ON o.id=i.order_id
         WHERE (i.scope_hash=? OR o.receipt_session_hash=?)
           AND o.payment_status IN ('pending','unknown','expired','failed','voided','refunded')
           AND o.provider_reconciled_at IS NULL
         ORDER BY o.created_at LIMIT 1 FOR UPDATE"
    );
    $unresolved->execute([$scope, $sessionHash]);
    if ($unresolved->fetchColumn() !== false) {
        $pdo->commit();
        return 'blocked';
    }

    if ($delay) {
        usleep(700000);
    }
    $pdo->prepare(
        'INSERT INTO restaurant_checkout_idempotency
         (scope_hash, idempotency_key, payload_hash, order_id, created_at)
         VALUES (?, ?, ?, NULL, UTC_TIMESTAMP())'
    )->execute([$scope, $key, $payloadHash]);
    $pdo->prepare(
        "INSERT INTO restaurant_orders
         (invoice_number, guest, delivery_time, amount, payment_status,
          order_fulfillment_status, provider_profile, receipt_session_hash)
         VALUES (?, 'Fixture', 'ASAP', 1000, 'unknown', 'pending', 'sandbox', ?)"
    )->execute([$invoice, $sessionHash]);
    $orderId = (int)$pdo->lastInsertId();
    $pdo->prepare(
        'UPDATE restaurant_checkout_idempotency SET order_id=? WHERE scope_hash=? AND idempotency_key=?'
    )->execute([$orderId, $scope, $key]);
    $pdo->commit();
    return 'created';
}

function restaurant_fixture_callback(
    PDO $pdo,
    string $invoice,
    string $status,
    string $transactionId,
    int $callbackAmount,
    bool $validSignature = true,
    bool $delay = false,
    ?string $providerDate = null
): string {
    $profile = ['client_id' => 'sandbox-fixture-client', 'secret_key' => 'fixture-only-secret'];
    $transaction = ['status' => $status, 'id' => $transactionId];
    if ($providerDate !== null) {
        $transaction['date'] = $providerDate;
    }
    $body = json_encode([
        'order' => ['invoice_number' => $invoice, 'amount' => $callbackAmount],
        'transaction' => $transaction,
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $requestId = bin2hex(random_bytes(16));
    $timestamp = '2026-12-07T04:45:00Z';
    $target = '/api/restaurant-payment.php';
    $signature = maxone_doku_checkout_signature(
        $profile['client_id'],
        $requestId,
        $timestamp,
        $target,
        $body,
        $profile['secret_key']
    );
    if (!$validSignature) {
        $signature = str_repeat('0', strlen($signature));
    }

    $orderQuery = $pdo->prepare(
        'SELECT id, invoice_number, amount, payment_status, provider_txn_id,
                provider_profile, receipt_session_hash
         FROM restaurant_orders WHERE invoice_number=?'
    );
    $orderQuery->execute([$invoice]);
    $order = $orderQuery->fetch();
    if (!is_array($order) || !maxone_restaurant_callback_matches_order($order, $invoice, $callbackAmount)) {
        return 'amount_or_invoice_mismatch';
    }
    if (maxone_restaurant_effective_provider_profile($order) !== 'sandbox') {
        return 'legacy_unknown';
    }
    if (!maxone_restaurant_callback_signature_is_valid(
        $profile,
        $profile['client_id'],
        $requestId,
        $timestamp,
        $target,
        $body,
        $signature
    )) {
        return 'invalid_signature';
    }

    $pdo->beginTransaction();
    $lock = $pdo->prepare(
        'SELECT id, invoice_number, amount, payment_status, provider_txn_id, provider_profile,
                receipt_session_hash, order_fulfillment_status,
                (payment_expires_at IS NOT NULL AND payment_expires_at<=UTC_TIMESTAMP()) AS hold_expired
         FROM restaurant_orders WHERE invoice_number=? FOR UPDATE'
    );
    $lock->execute([$invoice]);
    $lockedOrder = $lock->fetch();
    restaurant_fixture_assert(is_array($lockedOrder), 'Callback fixture order not found.');
    if ($delay) {
        usleep(700000);
    }
    $result = maxone_restaurant_apply_provider_event(
        $pdo,
        $lockedOrder,
        $invoice,
        $status,
        $transactionId,
        $callbackAmount,
        maxone_restaurant_provider_payment_time($transaction)
    );
    $pdo->commit();
    return $result['duplicate'] ? 'duplicate' : 'event_added';
}

$database = (string)($argv[1] ?? '');
$mode = (string)($argv[2] ?? 'suite');
$pdo = restaurant_fixture_pdo($database);

if ($mode === 'checkout-worker') {
    echo restaurant_fixture_checkout(
        $pdo,
        (string)$argv[3],
        (string)$argv[4],
        (string)$argv[5],
        (string)$argv[6],
        (string)$argv[7],
        (string)$argv[8] === 'delay'
    );
    exit;
}

if ($mode === 'callback-worker') {
    echo restaurant_fixture_callback(
        $pdo,
        (string)$argv[3],
        'SUCCESS',
        'TX-FIXTURE',
        1000,
        true,
        (string)$argv[4] === 'delay'
    );
    exit;
}

$createdInvoices = [];
$invoice = restaurant_fixture_invoice();
$createdInvoices[] = $invoice;
$scope = hash('sha256', 'suite:' . bin2hex(random_bytes(16)));
$sessionHash = hash('sha256', 'receipt:' . bin2hex(random_bytes(32)));
$key = '11111111-1111-4111-8111-111111111111';
$payloadHash = hash('sha256', 'fixture-payload');
restaurant_fixture_assert(
    restaurant_fixture_checkout($pdo, $scope, $key, $payloadHash, $sessionHash, $invoice, false) === 'created',
    'First checkout request must create one order.'
);
restaurant_fixture_assert(
    restaurant_fixture_checkout($pdo, $scope, $key, $payloadHash, $sessionHash, restaurant_fixture_invoice(), false)
        === 'reused:' . $invoice,
    'Retry with the same idempotency key and payload must return the original invoice.'
);
restaurant_fixture_assert(
    restaurant_fixture_checkout($pdo, $scope, $key, hash('sha256', 'different-payload'), $sessionHash, restaurant_fixture_invoice(), false) === 'mismatch',
    'Reusing a key with a different payload must be rejected.'
);
restaurant_fixture_assert(
    restaurant_fixture_checkout($pdo, $scope, '22222222-2222-4222-8222-222222222222', $payloadHash, $sessionHash, restaurant_fixture_invoice(), false) === 'blocked',
    'A new key must not create another checkout while payment remains unresolved.'
);

$callbackInvoice = restaurant_fixture_invoice();
$createdInvoices[] = $callbackInvoice;
$callbackScope = hash('sha256', 'callback:' . bin2hex(random_bytes(16)));
$callbackSessionHash = hash('sha256', 'callback-receipt:' . bin2hex(random_bytes(32)));
restaurant_fixture_assert(
    restaurant_fixture_checkout(
        $pdo,
        $callbackScope,
        '33333333-3333-4333-8333-333333333333',
        $payloadHash,
        $callbackSessionHash,
        $callbackInvoice,
        false
    ) === 'created',
    'Callback fixture order must be created.'
);

$profileOrder = restaurant_fixture_invoice();
$createdInvoices[] = $profileOrder;
$pdo->prepare(
    "INSERT INTO restaurant_orders
     (invoice_number, guest, delivery_time, amount, payment_status)
     VALUES (?, 'Legacy fixture', 'ASAP', 1000, 'unknown')"
)->execute([$profileOrder]);
$profiles = $pdo->prepare(
    'SELECT provider_profile FROM restaurant_orders WHERE invoice_number IN (?, ?) ORDER BY invoice_number'
);
$profiles->execute([$callbackInvoice, $profileOrder]);
$profileValues = array_column($profiles->fetchAll(), 'provider_profile');
restaurant_fixture_assert(
    in_array('sandbox', $profileValues, true) && in_array('legacy_unknown', $profileValues, true),
    'Sandbox and legacy-unknown provider profiles must remain distinct per order.'
);

$expiredInvoice = restaurant_fixture_invoice();
$createdInvoices[] = $expiredInvoice;
$pdo->prepare(
    "INSERT INTO restaurant_orders
     (invoice_number, guest, delivery_time, amount, payment_status, provider_profile,
      receipt_session_hash, provider_reconciled_at, payment_expires_at)
     VALUES (?, 'Expired fixture', 'ASAP', 1000, 'expired', 'sandbox', ?,
             UTC_TIMESTAMP(), DATE_SUB(UTC_TIMESTAMP(), INTERVAL 1 MINUTE))"
)->execute([$expiredInvoice, hash('sha256', 'expired-receipt:' . bin2hex(random_bytes(32)))]);
restaurant_fixture_assert(
    restaurant_fixture_callback(
        $pdo,
        $expiredInvoice,
        'SUCCESS',
        'TX-LATE',
        1000,
        true,
        false,
        '2026-12-07T04:45:00Z'
    ) === 'event_added',
    'Late success fixture callback should be recorded for review.'
);
$lateOrderQuery = $pdo->prepare(
    'SELECT payment_status, order_fulfillment_status, provider_txn_id, provider_reconciled_at, paid_at
     FROM restaurant_orders WHERE invoice_number=?'
);
$lateOrderQuery->execute([$expiredInvoice]);
$lateOrder = $lateOrderQuery->fetch();
$lateEventQuery = $pdo->prepare(
    'SELECT event_outcome FROM restaurant_payment_events WHERE invoice_number=?'
);
$lateEventQuery->execute([$expiredInvoice]);
restaurant_fixture_assert(
    is_array($lateOrder) && $lateOrder['payment_status'] === 'paid'
        && $lateOrder['order_fulfillment_status'] === 'manual_review'
        && $lateOrder['provider_txn_id'] === 'TX-LATE'
        && $lateOrder['provider_reconciled_at'] !== null
        && $lateOrder['paid_at'] === '2026-12-07 04:45:00'
        && $lateEventQuery->fetchColumn() === 'late_success_manual_review',
    'Valid late SUCCESS must be recorded paid, retain provider time, and require fulfillment review.'
);

$failedAfterPaid = restaurant_fixture_callback(
    $pdo,
    $expiredInvoice,
    'FAILED',
    'TX-LATE',
    1000
);
$failedOrderQuery = $pdo->prepare(
    'SELECT payment_status, order_fulfillment_status FROM restaurant_orders WHERE invoice_number=?'
);
$failedOrderQuery->execute([$expiredInvoice]);
$failedOrder = $failedOrderQuery->fetch();
restaurant_fixture_assert(
    $failedAfterPaid === 'event_added'
        && is_array($failedOrder)
        && $failedOrder['payment_status'] === 'paid'
        && $failedOrder['order_fulfillment_status'] === 'manual_review',
    'FAILED after paid must be recorded without changing the paid or fulfillment state.'
);

$expiredAfterPaid = restaurant_fixture_callback(
    $pdo,
    $expiredInvoice,
    'EXPIRED',
    'TX-LATE',
    1000
);
$voidedAfterPaid = restaurant_fixture_callback(
    $pdo,
    $expiredInvoice,
    'VOIDED',
    'TX-LATE',
    1000
);
$terminalOrderQuery = $pdo->prepare(
    'SELECT payment_status, order_fulfillment_status FROM restaurant_orders WHERE invoice_number=?'
);
$terminalOrderQuery->execute([$expiredInvoice]);
$terminalOrder = $terminalOrderQuery->fetch();
restaurant_fixture_assert(
    $expiredAfterPaid === 'event_added'
        && $voidedAfterPaid === 'event_added'
        && is_array($terminalOrder)
        && $terminalOrder['payment_status'] === 'paid'
        && $terminalOrder['order_fulfillment_status'] === 'manual_review',
    'EXPIRED and VOIDED after paid must be recorded without downgrading payment or fulfillment.'
);

$paidAtBeforeRefund = (string)$lateOrder['paid_at'];
$refundedResult = restaurant_fixture_callback(
    $pdo,
    $expiredInvoice,
    'REFUNDED',
    'TX-LATE',
    1000
);
$refundOrderQuery = $pdo->prepare(
    'SELECT payment_status, order_fulfillment_status, paid_at FROM restaurant_orders WHERE invoice_number=?'
);
$refundOrderQuery->execute([$expiredInvoice]);
$refundOrder = $refundOrderQuery->fetch();
$refundEventCount = $pdo->prepare(
    "SELECT COUNT(*) FROM restaurant_payment_events
     WHERE invoice_number=? AND provider_status IN ('SUCCESS','FAILED','EXPIRED','VOIDED','REFUNDED')"
);
$refundEventCount->execute([$expiredInvoice]);
restaurant_fixture_assert(
    $refundedResult === 'event_added'
        && is_array($refundOrder)
        && $refundOrder['payment_status'] === 'refunded'
        && $refundOrder['order_fulfillment_status'] === 'manual_review'
        && $refundOrder['paid_at'] === $paidAtBeforeRefund
        && (int)$refundEventCount->fetchColumn() === 5,
    'REFUNDED after paid must preserve paid_at and the provider-event history.'
);

$invalidSignatureInvoice = restaurant_fixture_invoice();
$createdInvoices[] = $invalidSignatureInvoice;
$pdo->prepare(
    "INSERT INTO restaurant_orders
     (invoice_number, guest, delivery_time, amount, payment_status, provider_profile, receipt_session_hash)
     VALUES (?, 'Signature fixture', 'ASAP', 1000, 'pending', 'sandbox', ?)"
)->execute([$invalidSignatureInvoice, hash('sha256', 'signature:' . bin2hex(random_bytes(32)))]);
restaurant_fixture_assert(
    restaurant_fixture_callback($pdo, $invalidSignatureInvoice, 'SUCCESS', 'TX-BAD-SIGNATURE', 1000, false)
        === 'invalid_signature',
    'SUCCESS with an invalid signature must be rejected.'
);
$invalidSignatureStatus = $pdo->prepare('SELECT payment_status FROM restaurant_orders WHERE invoice_number=?');
$invalidSignatureStatus->execute([$invalidSignatureInvoice]);
$invalidSignatureEventCount = $pdo->prepare('SELECT COUNT(*) FROM restaurant_payment_events WHERE invoice_number=?');
$invalidSignatureEventCount->execute([$invalidSignatureInvoice]);
restaurant_fixture_assert(
    $invalidSignatureStatus->fetchColumn() === 'pending'
        && (int)$invalidSignatureEventCount->fetchColumn() === 0,
    'An invalid signature must not change payment state or create a payment event.'
);

$amountMismatchInvoice = restaurant_fixture_invoice();
$createdInvoices[] = $amountMismatchInvoice;
$pdo->prepare(
    "INSERT INTO restaurant_orders
     (invoice_number, guest, delivery_time, amount, payment_status, provider_profile, receipt_session_hash)
     VALUES (?, 'Amount fixture', 'ASAP', 1000, 'pending', 'sandbox', ?)"
)->execute([$amountMismatchInvoice, hash('sha256', 'amount:' . bin2hex(random_bytes(32)))]);
restaurant_fixture_assert(
    restaurant_fixture_callback($pdo, $amountMismatchInvoice, 'SUCCESS', 'TX-WRONG-AMOUNT', 999)
        === 'amount_or_invoice_mismatch',
    'SUCCESS with a mismatched amount must be rejected.'
);
$amountMismatchStatus = $pdo->prepare('SELECT payment_status FROM restaurant_orders WHERE invoice_number=?');
$amountMismatchStatus->execute([$amountMismatchInvoice]);
$amountMismatchEventCount = $pdo->prepare('SELECT COUNT(*) FROM restaurant_payment_events WHERE invoice_number=?');
$amountMismatchEventCount->execute([$amountMismatchInvoice]);
restaurant_fixture_assert(
    $amountMismatchStatus->fetchColumn() === 'pending'
        && (int)$amountMismatchEventCount->fetchColumn() === 0,
    'An amount mismatch must not change payment state or create a payment event.'
);

$legacyInvoice = restaurant_fixture_invoice();
$createdInvoices[] = $legacyInvoice;
$pdo->prepare(
    "INSERT INTO restaurant_orders
     (invoice_number, guest, delivery_time, amount, payment_status)
     VALUES (?, 'Legacy fixture', 'ASAP', 1000, 'pending')"
)->execute([$legacyInvoice]);
$legacyOrderQuery = $pdo->prepare(
    'SELECT provider_profile, receipt_session_hash, guest_account_id
     FROM restaurant_orders WHERE invoice_number=?'
);
$legacyOrderQuery->execute([$legacyInvoice]);
$legacyOrder = $legacyOrderQuery->fetch();
restaurant_fixture_assert(
    is_array($legacyOrder)
        && maxone_restaurant_effective_provider_profile($legacyOrder) === 'legacy_unknown'
        && restaurant_fixture_callback($pdo, $legacyInvoice, 'SUCCESS', 'TX-LEGACY', 1000) === 'legacy_unknown'
        && !maxone_restaurant_receipt_can_access($legacyOrder, '', null)
        && maxone_restaurant_receipt_can_access(
            ['guest_account_id' => 23, 'receipt_session_hash' => null],
            '',
            23
        ),
    'Unknown-profile legacy orders must reject automatic callbacks and invoice-only receipt access while preserving authenticated-owner access.'
);

$mismatchInvoice = restaurant_fixture_invoice();
$createdInvoices[] = $mismatchInvoice;
$pdo->prepare(
    "INSERT INTO restaurant_orders
     (invoice_number, guest, delivery_time, amount, payment_status, provider_profile,
      provider_txn_id, receipt_session_hash)
     VALUES (?, 'Mismatch fixture', 'ASAP', 1000, 'pending', 'sandbox', 'TX-ORIGINAL', ?)"
)->execute([$mismatchInvoice, hash('sha256', 'mismatch-receipt:' . bin2hex(random_bytes(32)))]);
restaurant_fixture_assert(
    restaurant_fixture_callback($pdo, $mismatchInvoice, 'SUCCESS', 'TX-FIXTURE', 1000) === 'event_added',
    'Transaction mismatch callback should be recorded.'
);
$mismatchQuery = $pdo->prepare(
    'SELECT payment_status, provider_txn_id FROM restaurant_orders WHERE invoice_number=?'
);
$mismatchQuery->execute([$mismatchInvoice]);
$mismatchOrder = $mismatchQuery->fetch();
$mismatchEventQuery = $pdo->prepare(
    'SELECT event_outcome FROM restaurant_payment_events WHERE invoice_number=?'
);
$mismatchEventQuery->execute([$mismatchInvoice]);
restaurant_fixture_assert(
    is_array($mismatchOrder) && $mismatchOrder['payment_status'] === 'unknown'
        && $mismatchOrder['provider_txn_id'] === 'TX-ORIGINAL'
        && $mismatchEventQuery->fetchColumn() === 'transaction_id_mismatch',
    'A new provider transaction ID must never replace the original transaction ID.'
);

echo "Restaurant payment isolated fixture suite passed.\n";
