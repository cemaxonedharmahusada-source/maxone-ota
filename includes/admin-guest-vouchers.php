<?php
declare(strict_types=1);

final class AdminGuestVoucherAssignmentException extends RuntimeException
{
    public string $reason;

    public function __construct(string $message, string $reason)
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

function maxone_admin_assign_guest_voucher(
    PDO $pdo,
    int $promoCodeId,
    int $guestAccountId,
    int $adminId
): string {
    if ($promoCodeId < 1 || $guestAccountId < 1 || $adminId < 1) {
        throw new AdminGuestVoucherAssignmentException('Akun atau voucher tidak valid.', 'invalid_request');
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if (!in_array($driver, ['mysql', 'sqlite'], true)) {
        throw new RuntimeException('Unsupported database driver for guest voucher assignment.');
    }

    $pdo->beginTransaction();
    try {
        $lockSuffix = $driver === 'mysql' ? ' FOR UPDATE' : '';
        $promoQuery = $pdo->prepare(
            'SELECT id, code, promo_type, audience, is_active, valid_until, total_quota
             FROM promo_codes WHERE id=?' . $lockSuffix
        );
        $promoQuery->execute([$promoCodeId]);
        $promo = $promoQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($promo)
            || !in_array($promo['promo_type'], ['voucher_claim', 'promo_code'], true)
            || $promo['audience'] !== 'assigned_users') {
            throw new AdminGuestVoucherAssignmentException(
                'Pilih voucher atau Redeem Code dengan target user tertentu.',
                'voucher_not_targeted'
            );
        }
        if ((int)$promo['is_active'] !== 1) {
            throw new AdminGuestVoucherAssignmentException('Voucher ini sedang nonaktif.', 'voucher_inactive');
        }

        $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        if ($promo['valid_until'] !== null && $today > (string)$promo['valid_until']) {
            throw new AdminGuestVoucherAssignmentException('Masa berlaku voucher ini sudah berakhir.', 'voucher_expired');
        }

        $guestQuery = $pdo->prepare('SELECT id FROM guest_accounts WHERE id=?');
        $guestQuery->execute([$guestAccountId]);
        if ($guestQuery->fetchColumn() === false) {
            throw new AdminGuestVoucherAssignmentException('Akun tamu tidak ditemukan.', 'guest_not_found');
        }

        $assignmentQuery = $pdo->prepare(
            'SELECT id FROM promo_voucher_assignments WHERE promo_code_id=? AND guest_account_id=?'
        );
        $assignmentQuery->execute([$promoCodeId, $guestAccountId]);
        if ($assignmentQuery->fetchColumn() !== false) {
            throw new AdminGuestVoucherAssignmentException(
                'Voucher ini sudah diberikan kepada akun tersebut.',
                'already_assigned'
            );
        }

        $hasClaim = false;
        if ($promo['promo_type'] === 'voucher_claim') {
            $claimQuery = $pdo->prepare(
                'SELECT id FROM promo_claims WHERE promo_code_id=? AND guest_account_id=?'
            );
            $claimQuery->execute([$promoCodeId, $guestAccountId]);
            $hasClaim = $claimQuery->fetchColumn() !== false;
        }
        if (($promo['promo_type'] === 'promo_code' || !$hasClaim) && $promo['total_quota'] !== null) {
            $quotaTable = $promo['promo_type'] === 'promo_code'
                ? 'promo_voucher_assignments'
                : 'promo_claims';
            $quotaQuery = $pdo->prepare("SELECT COUNT(*) FROM `$quotaTable` WHERE promo_code_id=?");
            $quotaQuery->execute([$promoCodeId]);
            if ((int)$quotaQuery->fetchColumn() >= (int)$promo['total_quota']) {
                throw new AdminGuestVoucherAssignmentException('Kuota voucher sudah habis.', 'quota_exceeded');
            }
        }

        $assignmentInsert = $pdo->prepare(
            'INSERT INTO promo_voucher_assignments (promo_code_id, guest_account_id, assigned_by_admin_id)
             VALUES (?, ?, ?)'
        );
        $assignmentInsert->execute([$promoCodeId, $guestAccountId, $adminId]);
        if ($promo['promo_type'] === 'voucher_claim' && !$hasClaim) {
            $claimInsert = $pdo->prepare(
                'INSERT INTO promo_claims (promo_code_id, guest_account_id) VALUES (?, ?)'
            );
            $claimInsert->execute([$promoCodeId, $guestAccountId]);
        }

        $pdo->commit();
        return (string)$promo['code'];
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
