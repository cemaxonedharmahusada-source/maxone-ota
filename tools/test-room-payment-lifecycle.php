<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/room-payment-lifecycle.php';

function room_payment_lifecycle_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pending = [
    'payment_status' => 'pending',
    'booking_status' => 'pending',
    'payment_provider' => 'doku_sandbox',
    'cancellation_status' => null,
    'payment_url' => 'https://staging.doku.com/checkout',
    'provider_txn_id' => null,
    'manual_review_reason' => null,
];

room_payment_lifecycle_assert(
    maxone_room_payment_can_cancel($pending),
    'An active DOKU booking awaiting payment should be cancellable.'
);
room_payment_lifecycle_assert(
    !maxone_room_payment_can_cancel(array_merge($pending, ['payment_status' => 'paid']))
        && !maxone_room_payment_can_cancel(array_merge($pending, ['cancellation_status' => 'cancelled']))
        && !maxone_room_payment_can_cancel(array_merge($pending, ['payment_url' => null])),
    'Paid, already-cancelled, or DOKU bookings without a payment URL must not be cancellable.'
);
room_payment_lifecycle_assert(
    maxone_room_payment_can_cancel(array_merge($pending, ['payment_provider' => 'simulation', 'payment_url' => null])),
    'An active local simulation booking should be cancellable without a stored provider URL.'
);

$onTime = maxone_room_payment_transition($pending, 'SUCCESS', 'txn-on-time', false);
room_payment_lifecycle_assert(
    $onTime['payment_status'] === 'paid' && $onTime['booking_status'] === 'confirmed',
    'A successful payment before expiry should confirm the booking.'
);

$late = maxone_room_payment_transition($pending, 'SUCCESS', 'txn-late', true);
room_payment_lifecycle_assert(
    $late['payment_status'] === 'paid'
        && $late['booking_status'] === 'manual_review'
        && $late['manual_review_reason'] === 'payment_after_hold_expiry',
    'A successful payment after expiry should require manual review.'
);

$expired = maxone_room_payment_transition(array_merge($pending, [
    'payment_status' => 'expired',
    'booking_status' => 'cancelled',
]), 'SUCCESS', 'txn-late', true);
room_payment_lifecycle_assert(
    $expired['payment_status'] === 'paid' && $expired['booking_status'] === 'manual_review',
    'A late success after the expiry worker ran should become paid/manual_review.'
);

$failedAfterPaid = maxone_room_payment_transition([
    'payment_status' => 'paid',
    'booking_status' => 'confirmed',
    'provider_txn_id' => 'txn-paid',
], 'FAILED', 'txn-paid', true);
room_payment_lifecycle_assert(
    $failedAfterPaid['payment_status'] === 'paid'
        && $failedAfterPaid['booking_status'] === 'confirmed'
        && $failedAfterPaid['outcome'] === 'checkout_failure_ignored',
    'A Checkout FAILED notification must be ignored and must not downgrade a paid booking.'
);

$refunded = maxone_room_payment_transition([
    'payment_status' => 'paid',
    'booking_status' => 'confirmed',
    'provider_txn_id' => 'txn-paid',
], 'REFUNDED', 'txn-paid', false);
room_payment_lifecycle_assert(
    $refunded['payment_status'] === 'refunded' && $refunded['booking_status'] === 'confirmed',
    'A provider refund should be recorded without changing booking status.'
);

$unexpectedRefund = maxone_room_payment_transition($pending, 'REFUNDED', 'txn-refund', true);
room_payment_lifecycle_assert(
    $unexpectedRefund['payment_status'] === 'refunded'
        && $unexpectedRefund['booking_status'] === 'manual_review'
        && $unexpectedRefund['manual_review_reason'] === 'provider_refund_status',
    'A refund fact without a previously recorded payment must be surfaced for manual review.'
);

$mismatch = maxone_room_payment_transition([
    'payment_status' => 'pending',
    'booking_status' => 'pending',
    'provider_txn_id' => 'txn-original',
], 'SUCCESS', 'txn-different', false);
room_payment_lifecycle_assert(
    $mismatch['payment_status'] === 'paid'
        && $mismatch['booking_status'] === 'manual_review'
        && $mismatch['provider_txn_id'] === 'txn-original'
        && $mismatch['manual_review_reason'] === 'transaction_id_mismatch',
    'A different transaction ID must be preserved as an anomaly and never overwrite the original.'
);

$paidMismatch = maxone_room_payment_transition([
    'payment_status' => 'paid',
    'booking_status' => 'confirmed',
    'provider_txn_id' => 'txn-original',
], 'SUCCESS', 'txn-different', false);
room_payment_lifecycle_assert(
    $paidMismatch['payment_status'] === 'paid'
        && $paidMismatch['booking_status'] === 'manual_review'
        && $paidMismatch['provider_txn_id'] === 'txn-original'
        && $paidMismatch['manual_review_reason'] === 'transaction_id_mismatch',
    'A second successful transaction ID must move a confirmed booking to manual review without replacing the original ID.'
);

$timeout = maxone_room_payment_transition($pending, 'TIMEOUT', null, false);
room_payment_lifecycle_assert(
    $timeout['payment_status'] === 'unknown' && $timeout['booking_status'] === 'pending',
    'A provider timeout must remain unknown and keep the active hold.'
);

$unknownSuccess = maxone_room_payment_transition(array_merge($pending, [
    'payment_status' => 'unknown',
]), 'SUCCESS', 'txn-unknown', false);
room_payment_lifecycle_assert(
    $unknownSuccess['payment_status'] === 'paid'
        && $unknownSuccess['booking_status'] === 'confirmed',
    'A reconciled success within an active hold should confirm the booking.'
);

$unknownFailure = maxone_room_payment_transition(array_merge($pending, [
    'payment_status' => 'unknown',
]), 'FAILED', 'txn-failed', false);
room_payment_lifecycle_assert(
    $unknownFailure['payment_status'] === 'unknown'
        && $unknownFailure['booking_status'] === 'pending'
        && $unknownFailure['provider_txn_id'] === null
        && $unknownFailure['outcome'] === 'checkout_failure_ignored',
    'A Checkout FAILED notification must not release an unresolved booking hold.'
);

$cancelledUnknown = maxone_room_payment_transition(array_merge($pending, [
    'payment_status' => 'unknown',
    'cancellation_status' => 'cancelled',
]), 'SUCCESS', 'txn-cancelled-success', true);
room_payment_lifecycle_assert(
    $cancelledUnknown['payment_status'] === 'paid'
        && $cancelledUnknown['booking_status'] === 'cancelled'
        && $cancelledUnknown['manual_review_reason'] === 'cancellation_refund_manual',
    'A valid SUCCESS after cancellation must preserve cancellation and flag manual refund handling.'
);

$cancelledUnknownFailure = maxone_room_payment_transition(array_merge($pending, [
    'payment_status' => 'unknown',
    'booking_status' => 'cancelled',
    'cancellation_status' => 'cancelled',
]), 'FAILED', 'txn-cancelled-failed', true);
room_payment_lifecycle_assert(
    $cancelledUnknownFailure['payment_status'] === 'unknown'
        && $cancelledUnknownFailure['booking_status'] === 'cancelled'
        && $cancelledUnknownFailure['provider_txn_id'] === null,
    'A Checkout FAILED notification after cancellation must not be treated as final.'
);

$released = maxone_room_payment_transition($pending, 'EXPIRED', null, false);
$releasedAgain = maxone_room_payment_transition($released, 'EXPIRED', null, true);
room_payment_lifecycle_assert(
    $released['payment_status'] === 'expired'
        && $released['booking_status'] === 'cancelled'
        && $releasedAgain['payment_status'] === 'expired'
        && $releasedAgain['booking_status'] === 'cancelled',
    'Expiry callbacks must release an unpaid booking only once.'
);

$fingerprint = maxone_room_payment_event_fingerprint('ROOM123456ABCDEF123456', 'SUCCESS', 'txn-1', 5000);
room_payment_lifecycle_assert(
    hash_equals($fingerprint, maxone_room_payment_event_fingerprint('ROOM123456ABCDEF123456', 'SUCCESS', 'txn-1', 5000))
        && !hash_equals($fingerprint, maxone_room_payment_event_fingerprint('ROOM123456ABCDEF123456', 'SUCCESS', 'txn-2', 5000)),
    'Callback fingerprints should identify repeats without conflating different provider transactions.'
);

room_payment_lifecycle_assert(
    maxone_room_payment_retry_after_reconciliation([
        'payment_status' => 'expired',
        'booking_status' => 'cancelled',
        'provider_reconciled_at' => '2026-12-08 06:36:29',
    ]),
    'A reconciled expired booking should allow a new checkout attempt.'
);
room_payment_lifecycle_assert(
    maxone_room_payment_retry_after_reconciliation([
        'payment_status' => 'failed',
        'booking_status' => 'cancelled',
        'provider_reconciled_at' => '2026-12-08 06:36:29',
    ]),
    'A reconciled failed booking should allow a new checkout attempt.'
);
room_payment_lifecycle_assert(
    !maxone_room_payment_retry_after_reconciliation([
        'payment_status' => 'expired',
        'booking_status' => 'cancelled',
        'provider_reconciled_at' => null,
    ]),
    'An expired booking without provider reconciliation must not be retried.'
);
room_payment_lifecycle_assert(
    !maxone_room_payment_retry_after_reconciliation([
        'payment_status' => 'paid',
        'booking_status' => 'confirmed',
        'provider_reconciled_at' => '2026-12-08 06:36:29',
    ]),
    'A paid booking must not be treated as retryable.'
);

echo "Room payment lifecycle tests passed." . PHP_EOL;
