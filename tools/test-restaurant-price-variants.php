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

    $quote = maxone_restaurant_order_quote($pdo, [
        ['id' => 1, 'variant' => 'primary', 'quantity' => 2],
        ['id' => 1, 'variant' => 'secondary', 'quantity' => 1],
    ]);
    restaurant_price_variant_assert($quote['subtotal'] === 85000, 'Primary and secondary menu prices must both contribute to subtotal.');
    restaurant_price_variant_assert(count($quote['line_items']) === 2, 'Each selected menu variant must create a separate order line.');
    restaurant_price_variant_assert(
        $quote['line_items'][0]['name'] === 'Nasi Goreng (Reguler)'
            && $quote['line_items'][0]['price'] === 25000
            && $quote['line_items'][0]['quantity'] === 2
            && $quote['line_items'][1]['name'] === 'Nasi Goreng (Jumbo)'
            && $quote['line_items'][1]['price'] === 35000,
        'Order lines must include each selected variant label and its database price.'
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

    echo "Restaurant price variant checks passed.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Restaurant price variant checks failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
