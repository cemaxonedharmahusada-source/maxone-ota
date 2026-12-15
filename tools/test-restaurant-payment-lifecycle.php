<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/restaurant-payment-lifecycle.php';
require_once __DIR__ . '/../includes/doku-checkout.php';

function assert_restaurant_payment_state(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

assert_restaurant_payment_state(
    maxone_restaurant_sandbox_status_inquiry_allowed('sandbox', 'sandbox')
        && !maxone_restaurant_sandbox_status_inquiry_allowed('sandbox', 'production')
        && !maxone_restaurant_sandbox_status_inquiry_allowed('production', 'sandbox'),
    'Restaurant status inquiry must be restricted to Sandbox mode and Sandbox orders.'
);

$pendingOrder = ['payment_status' => 'pending', 'provider_txn_id' => null];
$success = maxone_restaurant_payment_transition($pendingOrder, 'SUCCESS', 'TX-1');
assert_restaurant_payment_state(
    $success['payment_status'] === 'paid' && $success['provider_txn_id'] === 'TX-1'
        && $success['order_fulfillment_status'] === 'pending'
        && $success['reconciled'] && $success['set_paid_at'],
    'SUCCESS must mark the payment paid without completing fulfillment.'
);

$failedAfterPaid = maxone_restaurant_payment_transition(
    ['payment_status' => 'paid', 'provider_txn_id' => 'TX-1'],
    'FAILED',
    'TX-1'
);
assert_restaurant_payment_state(
    $failedAfterPaid['payment_status'] === 'paid'
        && $failedAfterPaid['event_outcome'] === 'checkout_failure_ignored',
    'Checkout FAILED must be ignored and must not downgrade a paid order.'
);
$failedPending = maxone_restaurant_payment_transition($pendingOrder, 'FAILED', 'TX-FAILED-ATTEMPT');
assert_restaurant_payment_state(
    $failedPending['payment_status'] === 'pending'
        && $failedPending['provider_txn_id'] === null
        && !$failedPending['reconciled']
        && $failedPending['event_outcome'] === 'checkout_failure_ignored',
    'Checkout FAILED must not finalize an order or reserve an attempt transaction ID.'
);
foreach (['EXPIRED', 'VOIDED'] as $terminalProviderStatus) {
    $terminalAfterPaid = maxone_restaurant_payment_transition(
        ['payment_status' => 'paid', 'provider_txn_id' => 'TX-1'],
        $terminalProviderStatus,
        'TX-1'
    );
    assert_restaurant_payment_state(
        $terminalAfterPaid['payment_status'] === 'paid'
            && $terminalAfterPaid['event_outcome'] === 'terminal_status_ignored_after_paid',
        $terminalProviderStatus . ' must not downgrade a paid order.'
    );
}

$expiredThenSuccess = maxone_restaurant_payment_transition(
    ['payment_status' => 'expired', 'provider_txn_id' => null],
    'SUCCESS',
    'TX-LATE',
    false
);
assert_restaurant_payment_state(
    $expiredThenSuccess['payment_status'] === 'paid'
        && $expiredThenSuccess['order_fulfillment_status'] === 'manual_review'
        && $expiredThenSuccess['provider_txn_id'] === 'TX-LATE'
        && $expiredThenSuccess['event_outcome'] === 'late_success_manual_review'
        && $expiredThenSuccess['reconciled']
        && $expiredThenSuccess['set_paid_at'],
    'Late SUCCESS must be recorded paid while fulfillment waits for manual review.'
);

$expiredDeadlineSuccess = maxone_restaurant_payment_transition(
    ['payment_status' => 'pending', 'provider_txn_id' => null],
    'SUCCESS',
    'TX-LATE-2',
    true
);
assert_restaurant_payment_state(
    $expiredDeadlineSuccess['payment_status'] === 'paid'
        && $expiredDeadlineSuccess['order_fulfillment_status'] === 'manual_review'
        && $expiredDeadlineSuccess['event_outcome'] === 'late_success_manual_review',
    'SUCCESS received after the payment deadline must be paid without automatic fulfillment.'
);

$cancelledUnknownSuccess = maxone_restaurant_payment_transition(
    [
        'payment_status' => 'unknown',
        'provider_txn_id' => null,
        'order_fulfillment_status' => 'cancelled',
    ],
    'SUCCESS',
    'TX-CANCELLED',
    true
);
assert_restaurant_payment_state(
    $cancelledUnknownSuccess['payment_status'] === 'paid'
        && $cancelledUnknownSuccess['order_fulfillment_status'] === 'cancelled'
        && $cancelledUnknownSuccess['event_outcome'] === 'cancelled_order_paid_manual_refund'
        && $cancelledUnknownSuccess['set_paid_at'],
    'A valid SUCCESS for a cancelled order must record payment and preserve cancellation for manual refund review.'
);

$cancelledPaidMismatch = maxone_restaurant_payment_transition(
    [
        'payment_status' => 'paid',
        'provider_txn_id' => 'TX-ORIGINAL',
        'order_fulfillment_status' => 'cancelled',
    ],
    'SUCCESS',
    'TX-DIFFERENT'
);
assert_restaurant_payment_state(
    $cancelledPaidMismatch['payment_status'] === 'paid'
        && $cancelledPaidMismatch['order_fulfillment_status'] === 'cancelled'
        && $cancelledPaidMismatch['provider_txn_id'] === 'TX-ORIGINAL',
    'A transaction mismatch must not undo the cancellation state or replace the original transaction ID.'
);

$refunded = maxone_restaurant_payment_transition(
    ['payment_status' => 'paid', 'provider_txn_id' => 'TX-1'],
    'REFUNDED',
    'TX-1'
);
assert_restaurant_payment_state(
    $refunded['payment_status'] === 'refunded' && $refunded['reconciled'],
    'REFUNDED must be recorded as a provider fact.'
);
$refundWithSeparateTransactionId = maxone_restaurant_payment_transition(
    ['payment_status' => 'paid', 'provider_txn_id' => 'TX-1'],
    'REFUNDED',
    'REFUND-TX-1'
);
assert_restaurant_payment_state(
    $refundWithSeparateTransactionId['payment_status'] === 'refunded'
        && $refundWithSeparateTransactionId['provider_txn_id'] === 'TX-1',
    'A refund event must not replace the original payment transaction ID.'
);
$refundBeforeOriginalTransaction = maxone_restaurant_payment_transition(
    $pendingOrder,
    'REFUNDED',
    'REFUND-TX-2'
);
assert_restaurant_payment_state(
    $refundBeforeOriginalTransaction['payment_status'] === 'refunded'
        && $refundBeforeOriginalTransaction['provider_txn_id'] === null,
    'A refund event must not be stored as the original payment transaction ID.'
);

$voided = maxone_restaurant_payment_transition($pendingOrder, 'VOIDED', 'TX-2');
assert_restaurant_payment_state(
    $voided['payment_status'] === 'voided' && $voided['reconciled'],
    'VOIDED must be represented as a reconciled provider status.'
);

$ambiguous = maxone_restaurant_payment_transition($pendingOrder, 'TIMEOUT', null);
assert_restaurant_payment_state(
    $ambiguous['payment_status'] === 'unknown' && !$ambiguous['reconciled'],
    'TIMEOUT must remain unresolved rather than be treated as a definitive failure.'
);

$mismatch = maxone_restaurant_payment_transition(
    ['payment_status' => 'pending', 'provider_txn_id' => 'TX-ORIGINAL'],
    'SUCCESS',
    'TX-DIFFERENT'
);
assert_restaurant_payment_state(
    $mismatch['payment_status'] === 'unknown'
        && $mismatch['provider_txn_id'] === 'TX-ORIGINAL'
        && $mismatch['event_outcome'] === 'transaction_id_mismatch'
        && $mismatch['clear_reconciled'],
    'A different provider transaction ID must not replace the original transaction.'
);
$paidMismatch = maxone_restaurant_payment_transition(
    ['payment_status' => 'paid', 'provider_txn_id' => 'TX-ORIGINAL'],
    'SUCCESS',
    'TX-DIFFERENT'
);
assert_restaurant_payment_state(
    $paidMismatch['payment_status'] === 'paid'
        && $paidMismatch['provider_txn_id'] === 'TX-ORIGINAL'
        && $paidMismatch['order_fulfillment_status'] === 'manual_review'
        && $paidMismatch['event_outcome'] === 'transaction_id_mismatch',
    'A transaction mismatch after a prior payment must be held for manual reconciliation.'
);

$fingerprint = maxone_restaurant_payment_event_fingerprint('FOOD260101ABCDEF012345', 'SUCCESS', 'TX-1', 125000);
assert_restaurant_payment_state(
    $fingerprint === maxone_restaurant_payment_event_fingerprint('FOOD260101ABCDEF012345', 'SUCCESS', 'TX-1', 125000)
        && $fingerprint !== maxone_restaurant_payment_event_fingerprint('FOOD260101ABCDEF012345', 'FAILED', 'TX-1', 125000),
    'Payment event fingerprints must be stable and distinguish provider state changes.'
);

$payloadHash = maxone_restaurant_checkout_payload_hash(
    'Guest',
    'ASAP',
    '',
    [['id' => 4, 'quantity' => 2], ['id' => 1, 'quantity' => 1]],
    ''
);
assert_restaurant_payment_state(
    $payloadHash === maxone_restaurant_checkout_payload_hash(
        'Guest',
        'ASAP',
        '',
        [['id' => 1, 'quantity' => 1], ['id' => 4, 'quantity' => 2]],
        ''
    )
        && $payloadHash !== maxone_restaurant_checkout_payload_hash(
            'Guest',
            'ASAP',
            '',
            [['id' => 1, 'quantity' => 2], ['id' => 4, 'quantity' => 2]],
            ''
        ),
    'Checkout payload hashes must be stable for equivalent item order and reject changed payloads.'
);

$expectedInvoice = 'FOOD261207ABCDEF012345';
$validGatewayBody = '{"response":{"order":{"invoice_number":"FOOD261207ABCDEF012345","amount":"1000"},"payment":{"url":"https://pay.doku.com/checkout"}}}';
$timeoutOutcome = maxone_restaurant_checkout_gateway_outcome(false, 0, null, $expectedInvoice, 1000);
$serverErrorOutcome = maxone_restaurant_checkout_gateway_outcome(true, 503, '{"response":{"payment":{"url":"https://pay.doku.com"}}}', $expectedInvoice, 1000);
$invalidJsonOutcome = maxone_restaurant_checkout_gateway_outcome(true, 200, '{', $expectedInvoice, 1000);
$validGatewayOutcome = maxone_restaurant_checkout_gateway_outcome(
    true,
    200,
    $validGatewayBody,
    $expectedInvoice,
    1000
);
$mismatchedGatewayOutcome = maxone_restaurant_checkout_gateway_outcome(
    true,
    200,
    str_replace('"amount":"1000"', '"amount":"1001"', $validGatewayBody),
    $expectedInvoice,
    1000
);
assert_restaurant_payment_state(
    $timeoutOutcome['status'] === 'unknown'
        && $serverErrorOutcome['status'] === 'unknown'
        && $invalidJsonOutcome['status'] === 'unknown'
        && $mismatchedGatewayOutcome['status'] === 'unknown'
        && $validGatewayOutcome['status'] === 'pending'
        && $validGatewayOutcome['payment_url'] === 'https://pay.doku.com/checkout',
    'Transport errors, HTTP errors, malformed or mismatched order responses, and valid responses must map safely.'
);

$profileConfig = [
    'doku' => [
        'profiles' => [
            'sandbox' => ['profile_marker' => 'sandbox'],
            'production' => ['profile_marker' => 'production'],
        ],
    ],
];
assert_restaurant_payment_state(
    maxone_doku_profile_for_booking($profileConfig, 'doku_sandbox')['profile_marker'] === 'sandbox'
        && maxone_doku_profile_for_booking($profileConfig, 'doku_production')['profile_marker'] === 'production'
        && maxone_doku_profile_for_booking($profileConfig, 'doku_legacy_unknown') === null,
    'Payment profile selection must remain order-specific and fail closed for legacy unknown profiles.'
);
$signatureSecret = bin2hex(random_bytes(32));
$signatureBody = '{"order":{"invoice_number":"FIXTURE","amount":1000}}';
$signature = maxone_doku_checkout_signature(
    'sandbox-fixture-client',
    'fixture-request-id',
    '2026-12-07T00:00:00Z',
    '/api/restaurant-payment.php',
    $signatureBody,
    $signatureSecret
);
$tamperedSignature = maxone_doku_checkout_signature(
    'sandbox-fixture-client',
    'fixture-request-id',
    '2026-12-07T00:00:00Z',
    '/api/restaurant-payment.php',
    $signatureBody . ' ',
    $signatureSecret
);
assert_restaurant_payment_state(
    hash_equals($signature, maxone_doku_checkout_signature(
        'sandbox-fixture-client',
        'fixture-request-id',
        '2026-12-07T00:00:00Z',
        '/api/restaurant-payment.php',
        $signatureBody,
        $signatureSecret
    )) && !hash_equals($signature, $tamperedSignature),
    'Callback signatures must be stable for the signed body and change when the body is tampered.'
);
$fixtureProfile = ['client_id' => 'sandbox-fixture-client', 'secret_key' => $signatureSecret];
assert_restaurant_payment_state(
    maxone_restaurant_callback_signature_is_valid(
        $fixtureProfile,
        'sandbox-fixture-client',
        'fixture-request-id',
        '2026-12-07T00:00:00Z',
        '/api/restaurant-payment.php',
        $signatureBody,
        $signature
    )
        && !maxone_restaurant_callback_signature_is_valid(
            $fixtureProfile,
            'sandbox-fixture-client',
            'fixture-request-id',
            '2026-12-07T00:00:00Z',
            '/api/restaurant-payment.php',
            $signatureBody,
            $tamperedSignature
        ),
    'Callback validation must reject an invalid signature.'
);
assert_restaurant_payment_state(
    maxone_restaurant_callback_matches_order(
        ['invoice_number' => 'FOOD260101ABCDEF012345', 'amount' => 1000],
        'FOOD260101ABCDEF012345',
        1000
    )
        && !maxone_restaurant_callback_matches_order(
            ['invoice_number' => 'FOOD260101ABCDEF012345', 'amount' => 1000],
            'FOOD260101ABCDEF012345',
            1001
        ),
    'Callback validation must reject a mismatched amount.'
);
assert_restaurant_payment_state(
    maxone_restaurant_effective_provider_profile([
        'provider_profile' => 'sandbox',
        'receipt_session_hash' => null,
    ]) === 'legacy_unknown'
        && maxone_restaurant_effective_provider_profile([
            'provider_profile' => 'sandbox',
            'receipt_session_hash' => str_repeat('a', 64),
        ]) === 'sandbox',
    'Orders without receipt proof must not inherit trust from the database profile default.'
);
assert_restaurant_payment_state(
    maxone_restaurant_provider_payment_time(['date' => '2026-12-07T04:45:00+00:00']) === '2026-12-07 04:45:00'
        && maxone_restaurant_provider_payment_time([]) === null,
    'Provider payment timestamps must be preserved in UTC when supplied.'
);
assert_restaurant_payment_state(
    maxone_restaurant_order_can_cancel_pending_payment([
        'payment_status' => 'pending',
        'order_fulfillment_status' => 'pending',
        'payment_url' => 'https://checkout.doku.com/payment',
        'provider_reconciled_at' => null,
        'hold_active' => 1,
    ])
        && !maxone_restaurant_order_can_cancel_pending_payment([
            'payment_status' => 'unknown',
            'order_fulfillment_status' => 'pending',
            'payment_url' => 'https://checkout.doku.com/payment',
            'provider_reconciled_at' => null,
            'hold_active' => 1,
        ])
        && !maxone_restaurant_order_can_cancel_pending_payment([
            'payment_status' => 'pending',
            'order_fulfillment_status' => 'cancelled',
            'payment_url' => 'https://checkout.doku.com/payment',
            'provider_reconciled_at' => null,
            'hold_active' => 1,
        ])
        && !maxone_restaurant_order_can_cancel_pending_payment([
            'payment_status' => 'pending',
            'order_fulfillment_status' => 'pending',
            'payment_url' => 'https://checkout.doku.com/payment',
            'provider_reconciled_at' => null,
            'hold_active' => 0,
        ]),
    'Only an active, pending restaurant payment may be cancelled from the customer flow.'
);

$receiptOrder = [
    'guest_account_id' => null,
    'receipt_session_hash' => maxone_restaurant_receipt_session_hash('random-session-access-token'),
];
assert_restaurant_payment_state(
    !maxone_restaurant_receipt_can_access($receiptOrder, '', null)
        && !maxone_restaurant_receipt_can_access($receiptOrder, str_repeat('0', 64), null)
        && !maxone_restaurant_receipt_can_access(
            ['guest_account_id' => null, 'receipt_session_hash' => null],
            '',
            null
        )
        && maxone_restaurant_receipt_can_access(
            $receiptOrder,
            maxone_restaurant_receipt_session_hash('random-session-access-token'),
            null
        )
        && maxone_restaurant_receipt_can_access(
            ['guest_account_id' => 23, 'receipt_session_hash' => null],
            '',
            23
        ),
    'Receipt access must require a valid session token or the owning authenticated guest account.'
);

$guestScope = maxone_restaurant_checkout_scope_hash(15, 'guest-session-a');
assert_restaurant_payment_state(
    $guestScope === maxone_restaurant_checkout_scope_hash(15, 'guest-session-b')
        && maxone_restaurant_checkout_scope_hash(null, 'anonymous-a')
            !== maxone_restaurant_checkout_scope_hash(null, 'anonymous-b')
        && maxone_restaurant_receipt_session_hash('anonymous-a')
            !== maxone_restaurant_receipt_session_hash('anonymous-b'),
    'Guest idempotency is account-scoped while anonymous idempotency and receipt access are session-scoped.'
);

echo "Restaurant payment lifecycle tests passed.\n";
