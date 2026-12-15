<?php
declare(strict_types=1);

function maxone_room_payment_event_fingerprint(
    string $invoice,
    string $status,
    ?string $transactionId,
    int $amount
): string {
    return hash('sha256', implode("\0", [
        $invoice,
        strtoupper($status),
        $transactionId ?? '',
        (string)$amount,
    ]));
}

function maxone_room_payment_retry_after_reconciliation(array $booking): bool
{
    $reconciledAt = $booking['provider_reconciled_at'] ?? null;
    return in_array($booking['payment_status'] ?? null, ['expired', 'failed'], true)
        && ($booking['booking_status'] ?? null) === 'cancelled'
        && is_string($reconciledAt)
        && trim($reconciledAt) !== '';
}

function maxone_room_payment_can_cancel(array $booking): bool
{
    $canCancel = ($booking['payment_status'] ?? null) === 'pending'
        && ($booking['booking_status'] ?? null) === 'pending'
        && ($booking['cancellation_status'] ?? null) === null;
    if (!$canCancel) {
        return false;
    }
    if (($booking['payment_provider'] ?? null) === 'simulation') {
        return true;
    }
    return in_array($booking['payment_provider'] ?? null, ['doku_sandbox', 'doku_production'], true)
        && is_string($booking['payment_url'] ?? null)
        && trim((string)$booking['payment_url']) !== '';
}

function maxone_room_payment_transition(
    array $booking,
    string $providerStatus,
    ?string $transactionId,
    bool $holdExpired
): array {
    $providerStatus = strtoupper($providerStatus);
    $paymentStatus = (string)($booking['payment_status'] ?? '');
    $bookingStatus = (string)($booking['booking_status'] ?? '');
    $existingTransactionId = isset($booking['provider_txn_id']) && $booking['provider_txn_id'] !== ''
        ? (string)$booking['provider_txn_id']
        : null;
    $result = [
        'payment_status' => $paymentStatus,
        'booking_status' => $bookingStatus,
        'provider_txn_id' => $existingTransactionId,
        'manual_review_reason' => $booking['manual_review_reason'] ?? null,
        'outcome' => 'no_change',
    ];

    if ($providerStatus === 'FAILED') {
        $result['outcome'] = 'checkout_failure_ignored';
        return $result;
    }

    $transactionMismatch = $existingTransactionId !== null
        && $transactionId !== null
        && !hash_equals($existingTransactionId, $transactionId);
    if ($transactionMismatch) {
        if ($providerStatus === 'SUCCESS' && !in_array($paymentStatus, ['paid', 'refunded'], true)) {
            $result['payment_status'] = 'paid';
        }
        $result['booking_status'] = 'manual_review';
        $result['manual_review_reason'] = 'transaction_id_mismatch';
        $result['outcome'] = 'transaction_id_mismatch';
        return $result;
    }

    if ($paymentStatus === 'refunded') {
        return $result;
    }

    $cancelled = ($booking['cancellation_status'] ?? null) === 'cancelled';
    if ($cancelled && $providerStatus === 'SUCCESS') {
        $result['payment_status'] = 'paid';
        $result['booking_status'] = 'cancelled';
        $result['manual_review_reason'] = 'cancellation_refund_manual';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        $result['outcome'] = 'cancelled_booking_paid_manual_refund';
        return $result;
    }

    if ($cancelled && $providerStatus === 'REFUNDED') {
        $result['payment_status'] = 'refunded';
        $result['booking_status'] = 'cancelled';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        $result['outcome'] = 'refund_recorded';
        return $result;
    }

    if ($cancelled && in_array($providerStatus, ['FAILED', 'EXPIRED', 'VOIDED'], true)
        && in_array($paymentStatus, ['pending', 'unknown'], true)) {
        $result['payment_status'] = $providerStatus === 'EXPIRED' ? 'expired' : 'failed';
        $result['booking_status'] = 'cancelled';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        $result['outcome'] = 'cancelled_booking_provider_terminal';
        return $result;
    }

    if ($providerStatus === 'SUCCESS') {
        if ($paymentStatus === 'paid') {
            if ($transactionId !== null && $existingTransactionId === null) {
                $result['provider_txn_id'] = $transactionId;
                $result['outcome'] = 'transaction_id_recorded';
            }
            return $result;
        }

        $canConfirm = !$holdExpired
            && in_array($paymentStatus, ['pending', 'unknown'], true)
            && $bookingStatus === 'pending';
        $result['payment_status'] = 'paid';
        $result['booking_status'] = $canConfirm ? 'confirmed' : 'manual_review';
        $result['manual_review_reason'] = $canConfirm ? null : 'payment_after_hold_expiry';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        $result['outcome'] = $canConfirm ? 'confirmed' : 'late_success_manual_review';
        return $result;
    }

    if ($providerStatus === 'REFUNDED') {
        $result['payment_status'] = 'refunded';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        if (!in_array($paymentStatus, ['paid', 'refunded'], true)) {
            $result['booking_status'] = 'manual_review';
            $result['manual_review_reason'] = 'provider_refund_status';
        }
        $result['outcome'] = 'refund_recorded';
        return $result;
    }

    if (in_array($providerStatus, ['FAILED', 'EXPIRED', 'VOIDED'], true)
        && in_array($paymentStatus, ['pending', 'unknown'], true)
        && $bookingStatus === 'pending') {
        $result['payment_status'] = $providerStatus === 'EXPIRED' ? 'expired' : 'failed';
        $result['booking_status'] = 'cancelled';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        $result['outcome'] = 'hold_released';
        return $result;
    }

    if ($providerStatus === 'TIMEOUT' && $paymentStatus === 'pending') {
        $result['payment_status'] = 'unknown';
        $result['provider_txn_id'] = $existingTransactionId ?? $transactionId;
        $result['outcome'] = 'provider_status_unknown';
    }

    return $result;
}
