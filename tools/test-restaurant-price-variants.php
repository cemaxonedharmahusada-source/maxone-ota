<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/restaurant-promo.php';
require_once dirname(__DIR__) . '/includes/restaurant-payment-lifecycle.php';

function restaurant_price_variant_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function restaurant_price_variant_assert_invalid(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException($message);
}

try {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec(
        'CREATE TABLE restaurant_order_fee_settings (
            id INTEGER PRIMARY KEY,
            service_charge_percent INTEGER NOT NULL,
            tax_percent INTEGER NOT NULL
        )'
    );
    $pdo->exec('INSERT INTO restaurant_order_fee_settings(id,service_charge_percent,tax_percent) VALUES (1,10,10)');
    $pdo->exec(
        'CREATE TABLE restaurant_menu_items (
            id INTEGER PRIMARY KEY,
            name TEXT NOT NULL,
            price INTEGER NOT NULL,
            price_label TEXT NOT NULL,
            price_2 INTEGER NULL,
            price_2_label TEXT NULL,
            is_available INTEGER NOT NULL
        )'
    );
    $insert = $pdo->prepare(
        'INSERT INTO restaurant_menu_items
         (id, name, price, price_label, price_2, price_2_label, is_available)
         VALUES (?, ?, ?, ?, ?, ?, 1)'
    );
    $insert->execute([1, 'Nasi Goreng', 25000, 'Reguler', 35000, 'Jumbo']);
    $insert->execute([2, 'Es Teh', 12000, 'Gelas', null, null]);
    $insert->execute([3, str_repeat('N', 150), 20000, str_repeat('X', 50), null, null]);
    $pdo->exec(
        'CREATE TABLE restaurant_menu_item_variants (
            id INTEGER PRIMARY KEY,
            menu_item_id INTEGER NOT NULL,
            label TEXT NOT NULL,
            price INTEGER NOT NULL,
            sort_order INTEGER NOT NULL
        )'
    );
    $insertVariant = $pdo->prepare(
        'INSERT INTO restaurant_menu_item_variants (id,menu_item_id,label,price,sort_order) VALUES (?,?,?,?,?)'
    );
    $insertVariant->execute([11, 1, 'Reguler', 25000, 0]);
    $insertVariant->execute([12, 1, 'Jumbo', 35000, 1]);
    $insertVariant->execute([13, 1, 'Porsi Besar', 45000, 2]);
    $insertVariant->execute([21, 2, 'Gelas', 12000, 0]);
    $insertVariant->execute([31, 3, str_repeat('X', 50), 20000, 0]);

    $quote = maxone_restaurant_order_quote($pdo, [
        ['id' => 1, 'variant' => 'primary', 'quantity' => 2],
        ['id' => 1, 'variant' => 'secondary', 'quantity' => 1],
    ]);
    restaurant_price_variant_assert($quote['subtotal'] === 85000, 'Primary and secondary menu prices must both contribute to subtotal.');
    restaurant_price_variant_assert(count($quote['line_items']) === 2, 'Each selected menu variant must create a separate order line.');
    restaurant_price_variant_assert(
        $quote['line_items'][0]['id'] === '1-11'
            && $quote['line_items'][0]['name'] === 'Nasi Goreng (Reguler)'
            && $quote['line_items'][0]['price'] === 25000
            && $quote['line_items'][0]['quantity'] === 2
            && $quote['line_items'][1]['id'] === '1-12'
            && $quote['line_items'][1]['name'] === 'Nasi Goreng (Jumbo)'
            && $quote['line_items'][1]['price'] === 35000,
        'Order lines must include each selected variant label and its database price.'
    );
    $standardTotals = maxone_restaurant_calculate_totals($pdo, 10000);
    $discountedTotals = maxone_restaurant_calculate_totals($pdo, 10000, 2000);
    restaurant_price_variant_assert(
        $standardTotals['service_charge_percent'] === 10
            && $standardTotals['service_charge_amount'] === 1000
            && $standardTotals['tax_percent'] === 10
            && $standardTotals['tax_amount'] === 1100
            && $standardTotals['total_amount'] === 12100,
        'Restaurant service charge and tax must be added to the menu subtotal.'
    );
    restaurant_price_variant_assert(
        $discountedTotals['service_charge_amount'] === 800
            && $discountedTotals['tax_amount'] === 880
            && $discountedTotals['total_amount'] === 9680,
        'Restaurant fees must be calculated after applying the promo discount.'
    );
    $pdo->exec('UPDATE restaurant_order_fee_settings SET service_charge_percent=5,tax_percent=11 WHERE id=1');
    $customTotals = maxone_restaurant_calculate_totals($pdo, 10000);
    restaurant_price_variant_assert(
        $customTotals['service_charge_percent'] === 5
            && $customTotals['service_charge_amount'] === 500
            && $customTotals['tax_percent'] === 11
            && $customTotals['tax_amount'] === 1155
            && $customTotals['total_amount'] === 11655,
        'Restaurant order totals must use the percentages saved in admin settings.'
    );
    $pdo->exec('UPDATE restaurant_order_fee_settings SET service_charge_percent=10,tax_percent=10 WHERE id=1');
    $noPromoTotals = maxone_restaurant_apply_promo($pdo, '', 10000);
    restaurant_price_variant_assert(
        $noPromoTotals['service_charge_amount'] === 1000
            && $noPromoTotals['tax_amount'] === 1100
            && $noPromoTotals['total_amount'] === 12100,
        'Orders without a promo must include service charge and tax in the amount due.'
    );

    $unlimitedVariantQuote = maxone_restaurant_order_quote($pdo, [
        ['id' => 1, 'variant' => '11', 'quantity' => 1],
        ['id' => 1, 'variant' => '12', 'quantity' => 1],
        ['id' => 1, 'variant' => '13', 'quantity' => 1],
    ]);
    restaurant_price_variant_assert(
        $unlimitedVariantQuote['subtotal'] === 105000
            && count($unlimitedVariantQuote['line_items']) === 3
            && $unlimitedVariantQuote['line_items'][2]['name'] === 'Nasi Goreng (Porsi Besar)',
        'Three or more configured variants must all be selectable and priced from the database.'
    );
    $regularVariantHash = maxone_restaurant_checkout_payload_hash(
        'guest',
        'room',
        '',
        [['id' => 1, 'variant' => '11', 'quantity' => 1]],
        ''
    );
    $largeVariantHash = maxone_restaurant_checkout_payload_hash(
        'guest',
        'room',
        '',
        [['id' => 1, 'variant' => '13', 'quantity' => 1]],
        ''
    );
    restaurant_price_variant_assert(
        $regularVariantHash !== $largeVariantHash,
        'Checkout idempotency must distinguish different explicitly selected variants.'
    );

    $legacyQuote = maxone_restaurant_order_quote($pdo, [2 => 3]);
    restaurant_price_variant_assert(
        $legacyQuote['subtotal'] === 36000 && $legacyQuote['line_items'][0]['name'] === 'Es Teh (Gelas)',
        'Legacy single-price menu requests must continue to quote their primary price.'
    );
    $legacyPayloadHash = maxone_restaurant_checkout_payload_hash(
        'Guest',
        'ASAP',
        '',
        [['id' => 2, 'quantity' => 3]],
        ''
    );
    $newPrimaryPayloadHash = maxone_restaurant_checkout_payload_hash(
        'Guest',
        'ASAP',
        '',
        [['id' => 2, 'variant' => 'primary', 'quantity' => 3]],
        ''
    );
    restaurant_price_variant_assert(
        $legacyPayloadHash === $newPrimaryPayloadHash,
        'Primary-only retries must retain the existing checkout idempotency hash.'
    );
    $longNameQuote = maxone_restaurant_order_quote($pdo, [
        ['id' => 3, 'variant' => 'primary', 'quantity' => 1],
    ]);
    restaurant_price_variant_assert(
        mb_strlen($longNameQuote['line_items'][0]['name']) === 150
            && substr($longNameQuote['line_items'][0]['name'], -53) === ' (' . str_repeat('X', 50) . ')',
        'Long menu names must be truncated without losing their selected price label.'
    );

    restaurant_price_variant_assert_invalid(
        static fn() => maxone_restaurant_order_quote($pdo, [
            ['id' => 2, 'variant' => 'secondary', 'quantity' => 1],
        ]),
        'A secondary variant without a configured price must be rejected.'
    );
    restaurant_price_variant_assert_invalid(
        static fn() => maxone_restaurant_order_quote($pdo, [
            ['id' => 1, 'variant' => 'primary', 'quantity' => 1],
            ['id' => 1, 'variant' => 'primary', 'quantity' => 2],
        ]),
        'Duplicate variant selections must be rejected.'
    );
    restaurant_price_variant_assert_invalid(
        static fn() => maxone_restaurant_order_quote($pdo, [
            ['id' => 1, 'variant' => 'primary', 'quantity' => 1, 'price' => 1],
        ]),
        'Client-supplied prices must be rejected.'
    );
    restaurant_price_variant_assert_invalid(
        static fn() => maxone_restaurant_order_quote($pdo, [
            ['id' => 1, 'variant' => '999', 'quantity' => 1],
        ]),
        'A variant ID that does not belong to the menu must be rejected.'
    );
    restaurant_price_variant_assert_invalid(
        static fn() => maxone_restaurant_normalize_menu_variants(['Reguler', 'reguler'], ['10000', '12000']),
        'Duplicate variant labels must be rejected.'
    );
    $normalizedVariants = maxone_restaurant_normalize_menu_variants(
        ['Reguler', 'Jumbo', 'Porsi Besar'],
        ['25000', '35000', '45000']
    );
    restaurant_price_variant_assert(
        count($normalizedVariants) === 3 && $normalizedVariants[2]['sort_order'] === 2,
        'The admin variant validator must accept an arbitrary list of valid variants.'
    );
    $pdo->exec(
        'CREATE TABLE restaurant_menu_subgroups (
            id INTEGER PRIMARY KEY,
            category TEXT NOT NULL
        )'
    );
    $pdo->exec("INSERT INTO restaurant_menu_subgroups(id,category) VALUES (1,'food'),(2,'beverage')");
    maxone_restaurant_validate_menu_subgroup($pdo, 1, 'food');
    restaurant_price_variant_assert_invalid(
        static fn() => maxone_restaurant_validate_menu_subgroup($pdo, 2, 'food'),
        'Menu must not be assigned to a subgroup from the other top-level category.'
    );

    echo "Restaurant price variant checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Restaurant price variant checks failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
