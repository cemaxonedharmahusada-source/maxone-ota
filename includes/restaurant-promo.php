<?php
declare(strict_types=1);

require_once __DIR__ . '/room-booking.php';

class RestaurantPromoUnavailableException extends RuntimeException
{
    public string $reason;

    public function __construct(string $message, string $reason = 'invalid_promo_code')
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

function maxone_restaurant_normalize_requested_items(array $requestedItems): array
{
    if (count($requestedItems) < 1 || count($requestedItems) > 30) {
        throw new InvalidArgumentException('Pilih antara 1 dan 30 menu.');
    }

    $isList = array_keys($requestedItems) === range(0, count($requestedItems) - 1);
    $normalizedItems = [];
    $seen = [];
    if ($isList) {
        foreach ($requestedItems as $item) {
            if (!is_array($item) || count($item) !== 3
                || !array_key_exists('id', $item)
                || !array_key_exists('variant', $item)
                || !array_key_exists('quantity', $item)) {
                throw new InvalidArgumentException('Pilihan menu tidak valid.');
            }
            $itemId = $item['id'];
            $variant = $item['variant'];
            $quantity = $item['quantity'];
            if ((!is_int($itemId) && (!is_string($itemId) || !ctype_digit($itemId)))
                || (int)$itemId < 1
                || !is_string($variant)
                || !in_array($variant, ['primary', 'secondary'], true)
                || filter_var($quantity, FILTER_VALIDATE_INT) === false
                || (int)$quantity < 1 || (int)$quantity > 99) {
                throw new InvalidArgumentException('Pilihan menu tidak valid.');
            }
            $normalized = [
                'id' => (int)$itemId,
                'variant' => $variant,
                'quantity' => (int)$quantity,
            ];
            $key = $normalized['id'] . ':' . $variant;
            if (isset($seen[$key])) {
                throw new InvalidArgumentException('Pilihan menu duplikat.');
            }
            $seen[$key] = true;
            $normalizedItems[] = $normalized;
        }
    } else {
        foreach ($requestedItems as $itemId => $quantity) {
            if (!ctype_digit((string)$itemId) || (int)$itemId < 1
                || filter_var($quantity, FILTER_VALIDATE_INT) === false
                || (int)$quantity < 1 || (int)$quantity > 99) {
                throw new InvalidArgumentException('Pilihan menu tidak valid.');
            }
            $normalizedItems[] = [
                'id' => (int)$itemId,
                'variant' => 'primary',
                'quantity' => (int)$quantity,
            ];
        }
    }

    usort($normalizedItems, static function (array $left, array $right): int {
        $idOrder = $left['id'] <=> $right['id'];
        return $idOrder !== 0 ? $idOrder : strcmp($left['variant'], $right['variant']);
    });
    return $normalizedItems;
}

function maxone_restaurant_order_quote(PDO $pdo, array $requestedItems): array
{
    $normalizedItems = maxone_restaurant_normalize_requested_items($requestedItems);
    $menuIds = array_values(array_unique(array_column($normalizedItems, 'id')));
    $placeholders = implode(',', array_fill(0, count($menuIds), '?'));
    $menuQuery = $pdo->prepare(
        "SELECT id, name, price, price_label, price_2, price_2_label
         FROM restaurant_menu_items
         WHERE is_available=1 AND id IN ($placeholders)"
    );
    $menuQuery->execute($menuIds);
    $menuRows = $menuQuery->fetchAll(PDO::FETCH_ASSOC);
    if (count($menuRows) !== count($menuIds)) {
        throw new InvalidArgumentException('Salah satu menu sudah tidak tersedia.');
    }

    $menusById = [];
    foreach ($menuRows as $menuRow) {
        $menusById[(int)$menuRow['id']] = $menuRow;
    }
    $subtotal = 0;
    $lineItems = [];
    foreach ($normalizedItems as $requestedItem) {
        $item = $menusById[$requestedItem['id']];
        $isSecondary = $requestedItem['variant'] === 'secondary';
        $priceLabel = $isSecondary ? $item['price_2_label'] : $item['price_label'];
        $rawPrice = $isSecondary ? $item['price_2'] : $item['price'];
        if (!is_string($priceLabel) || trim($priceLabel) === ''
            || $rawPrice === null || filter_var($rawPrice, FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException('Varian harga yang dipilih sudah tidak tersedia.');
        }
        $quantity = $requestedItem['quantity'];
        $unitPrice = (int)$rawPrice;
        if ($unitPrice < 1 || $unitPrice > 999999999999 || $quantity > intdiv(PHP_INT_MAX, $unitPrice)) {
            throw new InvalidArgumentException('Harga menu tidak valid.');
        }
        $lineTotal = $unitPrice * $quantity;
        if ($subtotal > 999999999999 - $lineTotal) {
            throw new InvalidArgumentException('Total pesanan melebihi batas pembayaran.');
        }
        $subtotal += $lineTotal;
        $suffix = ' (' . $priceLabel . ')';
        $displayName = mb_substr((string)$item['name'], 0, max(0, 150 - mb_strlen($suffix))) . $suffix;
        $lineItems[] = [
            'id' => (string)$item['id'] . ($isSecondary ? '-2' : '-1'),
            'name' => $displayName,
            'price' => $unitPrice,
            'quantity' => $quantity,
        ];
    }

    return ['subtotal' => $subtotal, 'line_items' => $lineItems];
}

function maxone_restaurant_apply_promo(
    PDO $pdo,
    string $promoCode,
    int $subtotal,
    ?int $guestAccountId = null
): array {
    $promoCode = strtoupper(trim($promoCode));
    if ($subtotal < 1) {
        throw new RestaurantPromoUnavailableException('Total pesanan tidak valid.');
    }
    if ($promoCode === '') {
        return [
            'promo_code' => '',
            'promo_type' => null,
            'discount_amount' => 0,
            'total_amount' => $subtotal,
        ];
    }
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $promoCode)) {
        throw new RestaurantPromoUnavailableException('Kode promo tidak valid.');
    }

    $query = $pdo->prepare(
        'SELECT id, code, promo_type, audience, discount_type, discount_value,
                valid_from, valid_until, minimum_transaction_amount, total_quota, per_account_limit
         FROM promo_codes
         WHERE code=? AND applies_to=\'restaurant\' AND is_active=1'
        . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
    );
    $query->execute([$promoCode]);
    $promo = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($promo)) {
        throw new RestaurantPromoUnavailableException('Kode promo restoran tidak ditemukan atau tidak aktif.');
    }

    $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
    if ($promo['valid_from'] !== null && $today < (string)$promo['valid_from']) {
        throw new RestaurantPromoUnavailableException('Masa berlaku promo belum dimulai.', 'promo_not_started');
    }
    if ($promo['valid_until'] !== null && $today > (string)$promo['valid_until']) {
        throw new RestaurantPromoUnavailableException('Masa berlaku promo telah berakhir.', 'promo_expired');
    }
    if ((int)$promo['minimum_transaction_amount'] > $subtotal) {
        throw new RestaurantPromoUnavailableException('Subtotal belum memenuhi minimum transaksi.', 'promo_minimum_not_met');
    }

    $totalQuota = $promo['total_quota'] === null ? null : (int)$promo['total_quota'];
    $perAccountLimit = $promo['per_account_limit'] === null ? null : (int)$promo['per_account_limit'];
    if ($perAccountLimit !== null && ($guestAccountId === null || $guestAccountId < 1)) {
        throw new RestaurantPromoUnavailableException('Masuk ke akun tamu untuk menggunakan promo ini.', 'account_required');
    }

    if ($promo['promo_type'] === 'voucher_claim') {
        if ($guestAccountId === null || $guestAccountId < 1) {
            throw new RestaurantPromoUnavailableException('Masuk ke akun tamu untuk menggunakan voucher ini.', 'account_required');
        }
        if ($promo['audience'] === 'assigned_users'
            && !maxone_guest_voucher_is_assigned($pdo, (int)$promo['id'], $guestAccountId)) {
            throw new RestaurantPromoUnavailableException(
                'Voucher ini tidak diberikan kepada akun Anda.',
                'voucher_not_assigned'
            );
        }
        $claimQuery = $pdo->prepare(
            'SELECT redeemed_restaurant_order_id FROM promo_claims WHERE promo_code_id=? AND guest_account_id=?'
            . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
        );
        $claimQuery->execute([(int)$promo['id'], $guestAccountId]);
        $claim = $claimQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($claim)) {
            if ($promo['audience'] === 'new_users' && !maxone_room_booking_guest_is_new($pdo, $guestAccountId)) {
                throw new RestaurantPromoUnavailableException(
                    'Voucher ini hanya tersedia untuk akun yang dibuat dalam 30 hari terakhir.',
                    'new_user_only'
                );
            }
            throw new RestaurantPromoUnavailableException('Klaim voucher ini dari profil tamu terlebih dahulu.', 'voucher_not_claimed');
        }
        if ($claim['redeemed_restaurant_order_id'] !== null) {
            $redeemedQuery = $pdo->prepare(
                'SELECT payment_status, payment_expires_at FROM restaurant_orders WHERE id=?'
                . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
            );
            $redeemedQuery->execute([(int)$claim['redeemed_restaurant_order_id']]);
            $redeemedOrder = $redeemedQuery->fetch(PDO::FETCH_ASSOC);
            if (is_array($redeemedOrder)
                && ($redeemedOrder['payment_status'] === 'paid'
                    || ($redeemedOrder['payment_status'] === 'pending'
                        && $redeemedOrder['payment_expires_at'] !== null
                        && strtotime((string)$redeemedOrder['payment_expires_at'] . ' UTC') > time()))) {
                throw new RestaurantPromoUnavailableException('Voucher ini sudah digunakan atau sedang dipesan.', 'voucher_already_redeemed');
            }
        }
    } elseif ($promo['promo_type'] === 'promo_code') {
        if ($promo['audience'] === 'assigned_users') {
            if ($guestAccountId === null || $guestAccountId < 1) {
                throw new RestaurantPromoUnavailableException('Masuk ke akun tamu untuk menggunakan kode promo ini.', 'account_required');
            }
            if (!maxone_guest_voucher_is_assigned($pdo, (int)$promo['id'], $guestAccountId)) {
                throw new RestaurantPromoUnavailableException(
                    'Kode promo ini tidak diberikan kepada akun Anda.',
                    'voucher_not_assigned'
                );
            }
        } elseif ($promo['audience'] === 'new_users') {
            if ($guestAccountId === null || $guestAccountId < 1) {
                throw new RestaurantPromoUnavailableException('Masuk ke akun tamu untuk menggunakan kode promo ini.', 'account_required');
            }
            if (!maxone_room_booking_guest_is_new($pdo, $guestAccountId)) {
                throw new RestaurantPromoUnavailableException(
                    'Kode promo ini hanya tersedia untuk akun yang dibuat dalam 30 hari terakhir.',
                    'new_user_only'
                );
            }
        }
    } else {
        throw new RestaurantPromoUnavailableException('Jenis promo tidak valid.');
    }

    if ($totalQuota !== null || $perAccountLimit !== null) {
        $usageQuery = $pdo->prepare(
            "SELECT guest_account_id FROM restaurant_orders
             WHERE promo_code_snapshot=?
               AND (payment_status='paid'
                 OR (payment_status='pending' AND payment_expires_at>UTC_TIMESTAMP()))"
            . ($pdo->inTransaction() ? ' FOR UPDATE' : '')
        );
        $usageQuery->execute([(string)$promo['code']]);
        $totalUses = 0;
        $accountUses = 0;
        while ($usage = $usageQuery->fetch(PDO::FETCH_ASSOC)) {
            $totalUses++;
            if ($guestAccountId !== null && (int)$usage['guest_account_id'] === $guestAccountId) {
                $accountUses++;
            }
        }
        if ($promo['promo_type'] === 'promo_code' && $totalQuota !== null && $totalUses >= $totalQuota) {
            throw new RestaurantPromoUnavailableException('Kuota promo telah habis.', 'promo_total_quota_exceeded');
        }
        if ($perAccountLimit !== null && $accountUses >= $perAccountLimit) {
            throw new RestaurantPromoUnavailableException('Batas pemakaian promo akun ini telah tercapai.', 'promo_account_limit_reached');
        }
    }

    $discountType = (string)$promo['discount_type'];
    $discountValue = (int)$promo['discount_value'];
    if ($discountType === 'percent' && $discountValue >= 1 && $discountValue <= 100) {
        $discountAmount = intdiv($subtotal * $discountValue, 100);
    } elseif ($discountType === 'fixed' && $discountValue > 0) {
        $discountAmount = min($subtotal, $discountValue);
    } else {
        throw new RestaurantPromoUnavailableException('Pengaturan diskon promo tidak valid.');
    }

    if ($discountAmount < 1 || $discountAmount >= $subtotal) {
        throw new RestaurantPromoUnavailableException('Kode promo tidak berlaku untuk subtotal ini.');
    }

    return [
        'promo_code' => (string)$promo['code'],
        'promo_type' => (string)$promo['promo_type'],
        'discount_amount' => $discountAmount,
        'total_amount' => $subtotal - $discountAmount,
    ];
}
