<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/doku-checkout.php';

function doku_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function doku_test_line_total(array $items): int
{
    $total = 0;
    foreach ($items as $item) {
        $total += $item['price'] * $item['quantity'];
    }
    return $total;
}

try {
    $clientId = 'MCH-TEST';
    $requestId = 'request-1';
    $timestamp = '2026-12-03T10:00:00Z';
    $target = '/orders/v1/status/ROOM261203ABCDEF123456';
    $secret = 'local-test-secret';
    $getComponents = "Client-Id:$clientId\nRequest-Id:$requestId\nRequest-Timestamp:$timestamp\nRequest-Target:$target";
    $expectedGetSignature = 'HMACSHA256=' . base64_encode(hash_hmac('sha256', $getComponents, $secret, true));
    doku_test_assert(
        maxone_doku_checkout_signature($clientId, $requestId, $timestamp, $target, '', $secret, false) === $expectedGetSignature,
        'GET signatures must omit the Digest component.'
    );
    $postBody = '{"order":{"amount":1}}';
    $postComponents = "Client-Id:$clientId\nRequest-Id:$requestId\nRequest-Timestamp:$timestamp\nRequest-Target:/checkout/v1/payment\nDigest:"
        . base64_encode(hash('sha256', $postBody, true));
    $expectedPostSignature = 'HMACSHA256=' . base64_encode(hash_hmac('sha256', $postComponents, $secret, true));
    doku_test_assert(
        maxone_doku_checkout_signature($clientId, $requestId, $timestamp, '/checkout/v1/payment', $postBody, $secret) === $expectedPostSignature,
        'POST signatures must include the request body Digest.'
    );
    $providerError = maxone_doku_checkout_error_details('{"error":{"code":"BAD_REQUEST","message":"Invalid payload"}}');
    doku_test_assert($providerError['code'] === 'BAD_REQUEST', 'DOKU error codes should be extracted for checkout diagnostics.');
    doku_test_assert($providerError['message'] === 'Invalid payload', 'DOKU error messages should be extracted for server logs.');
    doku_test_assert(
        maxone_doku_checkout_error_details('not json') === ['code' => '', 'message' => ''],
        'Unstructured DOKU errors should not create diagnostics.'
    );
    doku_test_assert(
        maxone_doku_checkout_customer_phone('+62 812-3456-7890') === '6281234567890',
        'Customer phone numbers should be normalized to DOKU digits-only format.'
    );
    doku_test_assert(
        maxone_doku_checkout_customer_phone('+62 812-3456-7890 ext 123456789') === null,
        'Phone numbers exceeding the DOKU length limit should be omitted.'
    );

    doku_test_assert(maxone_doku_amount(120000) === 120000, 'Integer amounts should be accepted.');
    doku_test_assert(maxone_doku_amount('120000') === 120000, 'Integer string amounts should be accepted.');
    doku_test_assert(maxone_doku_amount(120000.0) === 120000, 'Whole-number float amounts should be accepted.');
    doku_test_assert(maxone_doku_amount(120000.5) === null, 'Fractional amounts should be rejected.');
    $profiles = [
        'doku' => [
            'profiles' => [
                'sandbox' => ['client_id' => 'sandbox-client', 'secret_key' => 'sandbox-secret', 'base_url' => 'https://api-sandbox.doku.com'],
                'production' => ['client_id' => 'live-client', 'secret_key' => 'live-secret', 'base_url' => 'https://api.doku.com'],
            ],
        ],
    ];
    doku_test_assert(
        maxone_doku_profile_for_booking($profiles, 'doku_sandbox')['client_id'] === 'sandbox-client',
        'Sandbox bookings must use the Sandbox credentials.'
    );
    doku_test_assert(
        maxone_doku_profile_for_booking($profiles, 'doku_production')['client_id'] === 'live-client',
        'Production bookings must use the Production credentials.'
    );

    $baseQuote = [
        'room_id' => 4,
        'room_name' => 'Happiness Room',
        'nights' => 14,
        'room_count' => 1,
        'guest_count' => 2,
        'price_per_night' => 10000,
        'room_amount' => 140000,
        'promo_discount_amount' => 0,
        'total_amount' => 140000,
        'include_breakfast' => false,
        'breakfast_rate' => 80000,
        'breakfast_amount' => 0,
        'transport_addon' => false,
        'transport_rate' => 100000,
        'transport_amount' => 0,
    ];
    $items = maxone_doku_room_checkout_line_items($baseQuote, 1, 2);
    doku_test_assert(doku_test_line_total($items) === 140000, 'Room items must include all nights in their total.');
    doku_test_assert($items[0]['price'] === 140000 && $items[0]['quantity'] === 1, 'Room line item pricing should match the booked nights.');
    doku_test_assert(
        preg_match('/^[A-Za-z0-9 ]+$/D', $items[0]['name']) === 1,
        'DOKU line item names should contain only plain letters, numbers, and spaces.'
    );

    $multiRoomQuote = array_merge($baseQuote, [
        'nights' => 3,
        'price_per_night' => 10000,
        'room_amount' => 60000,
        'promo_discount_amount' => 10000,
        'promo_code' => 'SAVE',
        'total_amount' => 630000,
        'include_breakfast' => true,
        'breakfast_rate' => 80000,
        'breakfast_amount' => 480000,
        'transport_addon' => true,
        'transport_rate' => 100000,
        'transport_amount' => 100000,
    ]);
    $items = maxone_doku_room_checkout_line_items($multiRoomQuote, 2, 2);
    doku_test_assert(doku_test_line_total($items) === 630000, 'Discount, breakfast, transport, room count, and nights must reconcile.');

    $invalidQuote = array_merge($baseQuote, ['total_amount' => 140001]);
    try {
        maxone_doku_room_checkout_line_items($invalidQuote, 1, 2);
    } catch (LogicException $e) {
        echo "DOKU room payment helper tests passed." . PHP_EOL;
        exit(0);
    }
    throw new RuntimeException('Mismatched DOKU line item totals must be rejected.');
} catch (Throwable $e) {
    fwrite(STDERR, 'DOKU room payment helper tests failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
