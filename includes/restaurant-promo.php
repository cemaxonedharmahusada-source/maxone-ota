<?php
declare(strict_types=1);

require_once __DIR__ . '/room-booking.php';
require_once __DIR__ . '/restaurant-menu.php';

class RestaurantPromoUnavailableException extends RuntimeException
{
    public string $reason;

    public function __construct(string $message, string $reason = 'invalid_promo_code')
    {
        parent::__construct($message);
        $this->reason = $reason;
    }
}

function maxone_restaurant_fee_percentages(PDO $pdo): array
{
    $query = $pdo->query(
        'SELECT service_charge_percent, tax_percent
         FROM restaurant_order_fee_settings
         WHERE id=1'
    );
    $settings = $query->fetch(PDO::FETCH_ASSOC);
    if (!is_array($settings)) {
        throw new RuntimeException('Pengaturan persentase tax dan service belum tersedia.');
    }

    $servicePercent = filter_var($settings['service_charge_percent'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 100],
    ]);
    $taxPercent = filter_var($settings['tax_percent'], FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 100],
    ]);
    if ($servicePercent === false || $taxPercent === false) {
        throw new RuntimeException('Pengaturan persentase tax dan service tidak valid.');
    }

    return [
        'service_charge_percent' => $servicePercent,
        'tax_percent' => $taxPercent,
    ];
}

function maxone_restaurant_calculate_totals(PDO $pdo, int $subtotal, int $discountAmount = 0): array
{
    if ($subtotal < 0 || $subtotal > 999999999999
        || $discountAmount < 0 || $discountAmount > $subtotal) {
        throw new InvalidArgumentException('Total pesanan tidak valid.');
    }

    $taxableAmount = $subtotal - $discountAmount;
    $feePercentages = maxone_restaurant_fee_percentages($pdo);
    $servicePercent = $feePercentages['service_charge_percent'];
    $serviceAmount = intdiv($taxableAmount * $servicePercent + 50, 100);
    $taxableWithService = $taxableAmount + $serviceAmount;
    $taxPercent = $feePercentages['tax_percent'];
    $taxAmount = intdiv($taxableWithService * $taxPercent + 50, 100);
    if ($taxableWithService > 999999999999 - $taxAmount) {
        throw new InvalidArgumentException('Total pesanan melebihi batas pembayaran.');
    }

    return [
        'service_charge_percent' => $servicePercent,
        'service_charge_amount' => $serviceAmount,
        'tax_percent' => $taxPercent,
        'tax_amount' => $taxAmount,
        'total_amount' => $taxableWithService + $taxAmount,
    ];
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
            $legacyVariant = is_string($variant) && in_array($variant, ['primary', 'secondary'], true);
            $variantId = is_string($variant) || is_int($variant)
                ? filter_var($variant, FILTER_VALIDATE_INT, [
                    'options' => ['min_range' => 1, 'max_range' => 4294967295],
                ])
                : false;
            if ((!is_int($itemId) && (!is_string($itemId) || !ctype_digit($itemId)))
                || (int)$itemId < 1
                || (!$legacyVariant && $variantId === false)
                || filter_var($quantity, FILTER_VALIDATE_INT) === false
                || (int)$quantity < 1 || (int)$quantity > 99) {
                throw new InvalidArgumentException('Pilihan menu tidak valid.');
            }
            $normalized = [
                'id' => (int)$itemId,
                'variant' => $legacyVariant ? $variant : (string)(int)$variantId,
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
        "SELECT id, name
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
    $variantQuery = $pdo->prepare(
        "SELECT id, menu_item_id, label, price
         FROM restaurant_menu_item_variants
         WHERE menu_item_id IN ($placeholders)
         ORDER BY menu_item_id, sort_order, id"
    );
    $variantQuery->execute($menuIds);
    $variantsByMenuId = [];
    foreach ($variantQuery->fetchAll(PDO::FETCH_ASSOC) as $variantRow) {
        $variantsByMenuId[(int)$variantRow['menu_item_id']][] = $variantRow;
    }
    $subtotal = 0;
    $lineItems = [];
    $seenVariants = [];
    foreach ($normalizedItems as $requestedItem) {
        $item = $menusById[$requestedItem['id']];
        $itemVariants = $variantsByMenuId[$requestedItem['id']] ?? [];
        if ($requestedItem['variant'] === 'primary') {
            $selectedVariant = $itemVariants[0] ?? null;
        } elseif ($requestedItem['variant'] === 'secondary') {
            $selectedVariant = $itemVariants[1] ?? null;
        } else {
            $selectedVariant = null;
            foreach ($itemVariants as $itemVariant) {
                if ((string)$itemVariant['id'] === $requestedItem['variant']) {
                    $selectedVariant = $itemVariant;
                    break;
                }
            }
        }
        if (!is_array($selectedVariant)
            || !is_string($selectedVariant['label'])
            || trim($selectedVariant['label']) === ''
            || filter_var($selectedVariant['price'], FILTER_VALIDATE_INT) === false) {
            throw new InvalidArgumentException('Varian harga yang dipilih sudah tidak tersedia.');
        }
        $variantKey = $requestedItem['id'] . ':' . $selectedVariant['id'];
        if (isset($seenVariants[$variantKey])) {
            throw new InvalidArgumentException('Pilihan menu duplikat.');
        }
        $seenVariants[$variantKey] = true;
        $quantity = $requestedItem['quantity'];
        $unitPrice = (int)$selectedVariant['price'];
        if ($unitPrice < 1 || $unitPrice > 999999999999 || $quantity > intdiv(PHP_INT_MAX, $unitPrice)) {
            throw new InvalidArgumentException('Harga menu tidak valid.');
        }
        $lineTotal = $unitPrice * $quantity;
        if ($subtotal > 999999999999 - $lineTotal) {
            throw new InvalidArgumentException('Total pesanan melebihi batas pembayaran.');
        }
        $subtotal += $lineTotal;
        $suffix = ' (' . $selectedVariant['label'] . ')';
        $displayName = mb_substr((string)$item['name'], 0, max(0, 150 - mb_strlen($suffix))) . $suffix;
        $lineItems[] = [
            'id' => (string)$item['id'] . '-' . (string)$selectedVariant['id'],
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
        return array_merge([
            'promo_code' => '',
            'promo_type' => null,
            'discount_amount' => 0,
        ], maxone_restaurant_calculate_totals($pdo, $subtotal));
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

    return array_merge([
        'promo_code' => (string)$promo['code'],
        'promo_type' => (string)$promo['promo_type'],
        'discount_amount' => $discountAmount,
    ], maxone_restaurant_calculate_totals($pdo, $subtotal, $discountAmount));
}
