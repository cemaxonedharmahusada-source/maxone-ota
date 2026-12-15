<?php
declare(strict_types=1);

define('DOKU_PUBLIC_BASE_URL', 'https://booking.example.test');
putenv('MAXONE_BOOKING_LINK_KEY=' . str_repeat('k', 32));
require_once dirname(__DIR__) . '/includes/room-booking-access.php';

function room_booking_access_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$invoice = 'ROOM260101ABCDEF123456';
$token = maxone_room_booking_access_token($invoice);
$booking = ['guest_access_token_hash' => hash('sha256', $token)];
room_booking_access_test_assert(
    maxone_room_booking_access_matches($booking, $token),
    'Generated anonymous booking links should validate.'
);
room_booking_access_test_assert(
    !maxone_room_booking_access_matches($booking, str_repeat('0', 64)),
    'A different access token should not validate.'
);
room_booking_access_test_assert(
    maxone_room_booking_absolute_url(maxone_room_booking_status_url($invoice, $token))
        === 'https://booking.example.test/room-payment-status.php?invoice=' . $invoice . '&access=' . $token,
    'Email booking links should be absolute and retain the private access token.'
);
room_booking_access_test_assert(
    maxone_public_site_base_url('http://localhost/maxone-ota/index.php') === 'http://localhost/maxone-ota',
    'Public base URLs ending in index.php should resolve to the application directory.'
);
room_booking_access_test_assert(
    maxone_public_site_base_url('https://booking.example.test') === 'https://booking.example.test',
    'Valid public base URLs should remain unchanged.'
);

putenv('MAXONE_BOOKING_LINK_KEY=too-short');
try {
    maxone_room_booking_access_token($invoice);
    throw new RuntimeException('Weak booking-link keys should be rejected.');
} catch (RuntimeException $exception) {
    room_booking_access_test_assert(
        strpos($exception->getMessage(), 'at least 32 characters') !== false,
        'Weak booking-link keys should return an actionable error.'
    );
}

echo "Room booking access tests passed.\n";
