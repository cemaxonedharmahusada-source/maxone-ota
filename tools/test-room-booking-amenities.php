<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/room-booking.php';

function room_amenity_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

room_amenity_test_assert(
    maxone_room_booking_decode_amenities(null) === [],
    'Missing amenities should produce an empty list.'
);
room_amenity_test_assert(
    maxone_room_booking_decode_amenities('["city_view","free_wifi","city_view"]') === ['city_view', 'free_wifi'],
    'Valid amenity keys should be returned once in the saved order.'
);

foreach (['not-json', '{"city_view":"yes"}', '["invalid key"]'] as $invalidJson) {
    $rejected = false;
    try {
        maxone_room_booking_decode_amenities($invalidJson);
    } catch (RuntimeException $e) {
        $rejected = true;
    }
    room_amenity_test_assert($rejected, 'Invalid room amenities should be rejected.');
}

echo "Room booking amenity tests passed." . PHP_EOL;
