<?php
declare(strict_types=1);

final class AdminGuestAccountDeletionException extends RuntimeException
{
    public string $reason;
    public array $linkedRecordCounts;

    public function __construct(string $reason, array $linkedRecordCounts = [])
    {
        parent::__construct($reason);
        $this->reason = $reason;
        $this->linkedRecordCounts = $linkedRecordCounts;
    }
}

function maxone_admin_delete_guest_account(PDO $pdo, int $guestAccountId): void
{
    if ($guestAccountId < 1) {
        throw new AdminGuestAccountDeletionException('invalid_id');
    }

    $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if (!in_array($driver, ['mysql', 'sqlite'], true)) {
        throw new RuntimeException('Unsupported database driver for guest account deletion.');
    }

    $pdo->beginTransaction();
    try {
        $lockSuffix = $driver === 'mysql' ? ' FOR UPDATE' : '';
        $accountQuery = $pdo->prepare('SELECT id FROM guest_accounts WHERE id=?' . $lockSuffix);
        $accountQuery->execute([$guestAccountId]);
        if ($accountQuery->fetchColumn() === false) {
            throw new AdminGuestAccountDeletionException('guest_not_found');
        }

        $relatedRecordTables = [
            'room_bookings',
            'restaurant_orders',
            'promo_claims',
            'promo_voucher_assignments',
        ];
        $linkedRecordCounts = [];
        foreach ($relatedRecordTables as $table) {
            $countQuery = $pdo->prepare("SELECT COUNT(*) FROM `$table` WHERE guest_account_id=?");
            $countQuery->execute([$guestAccountId]);
            $linkedRecordCounts[$table] = (int)$countQuery->fetchColumn();
        }
        if (array_sum($linkedRecordCounts) > 0) {
            throw new AdminGuestAccountDeletionException('linked_records', $linkedRecordCounts);
        }

        $deleteQuery = $pdo->prepare('DELETE FROM guest_accounts WHERE id=?');
        $deleteQuery->execute([$guestAccountId]);
        if ($deleteQuery->rowCount() !== 1) {
            throw new RuntimeException('Guest account deletion did not affect exactly one row.');
        }

        $pdo->commit();
    } catch (Throwable $error) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $error;
    }
}
