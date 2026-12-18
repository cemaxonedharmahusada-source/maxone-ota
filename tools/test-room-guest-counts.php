<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/room-booking.php';

function room_guest_counts_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function room_guest_counts_rejects(array $request, string $message): void
{
    try {
        maxone_room_booking_parse_request($request);
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException($message);
}

$timezone = new DateTimeZone('Asia/Jakarta');
$checkin = (new DateTimeImmutable('tomorrow', $timezone))->format('Y-m-d');
$checkout = (new DateTimeImmutable('+2 days', $timezone))->format('Y-m-d');
$request = [
    'checkin' => $checkin,
    'checkout' => $checkout,
    'guests' => 11,
    'adults' => 6,
    'children' => 5,
    'rooms' => 102,
    'include_breakfast' => false,
    'transport_addon' => false,
    'extra_bed' => false,
    'transport_area_confirmed' => false,
    'room_preference' => 'non_smoking',
    'special_requests' => '',
    'promo_code' => '',
];

$parsed = maxone_room_booking_parse_request($request);
room_guest_counts_assert($parsed['adults'] === 6, 'The maximum adult count should be accepted.');
room_guest_counts_assert($parsed['children'] === 5, 'The maximum child count should be accepted.');
room_guest_counts_assert($parsed['rooms'] === 102, 'The maximum room count should be accepted.');

room_guest_counts_rejects(array_merge($request, ['adults' => 7, 'children' => 0, 'guests' => 7]), 'More than six adults should be rejected.');
room_guest_counts_rejects(array_merge($request, ['adults' => 1, 'children' => 6, 'guests' => 7]), 'More than five children should be rejected.');
room_guest_counts_rejects(array_merge($request, ['adults' => 2, 'children' => 1, 'guests' => 2]), 'A guest total that does not match the adult and child counts should be rejected.');
room_guest_counts_rejects(array_merge($request, ['rooms' => 103]), 'More than 102 rooms should be rejected.');

$legacyRequest = $request;
unset($legacyRequest['adults'], $legacyRequest['children']);
$legacyRequest['guests'] = 2;
$legacyParsed = maxone_room_booking_parse_request($legacyRequest);
room_guest_counts_assert($legacyParsed['adults'] === 2, 'Legacy requests should treat guests as adults.');
room_guest_counts_assert($legacyParsed['children'] === 0, 'Legacy requests should default to no children.');

$pickupRequest = array_merge($request, [
    'guests' => 4,
    'adults' => 4,
    'children' => 0,
    'transport_addon' => true,
    'transport_vehicle' => 'avanza',
    'transport_capacity' => 4,
    'transport_pickup_name' => 'Tamu',
    'transport_pickup_country_code' => '+62',
    'transport_pickup_whatsapp' => '0812-3456-7890',
    'transport_pickup_address' => 'Surabaya',
    'transport_time_period' => 'day',
    'transport_pickup_time' => '12:00',
    'transport_maps_pin' => 'https://maps.google.com/?q=-7.26,112.77',
    'transport_area_confirmed' => true,
]);
$avanzaPickup = maxone_room_booking_parse_request($pickupRequest);
room_guest_counts_assert(
    $avanzaPickup['transport_vehicle'] === 'avanza' && $avanzaPickup['transport_capacity'] === 4,
    'Legacy Avanza capacity values should remain accepted.'
);
room_guest_counts_assert(
    $avanzaPickup['transport_pickup_whatsapp'] === '+6281234567890',
    'The pickup WhatsApp number should be normalized with its country calling code.'
);
$avanzaWithoutCapacity = maxone_room_booking_parse_request(array_merge($pickupRequest, [
    'transport_capacity' => null,
]));
room_guest_counts_assert(
    $avanzaWithoutCapacity['transport_vehicle'] === 'avanza' && $avanzaWithoutCapacity['transport_capacity'] === null,
    'Avanza reservations should not require a separate capacity selection.'
);
$hiacePickup = maxone_room_booking_parse_request(array_merge($pickupRequest, [
    'guests' => 11,
    'adults' => 6,
    'children' => 5,
    'transport_vehicle' => 'hiace',
    'transport_capacity' => 13,
]));
room_guest_counts_assert(
    $hiacePickup['transport_vehicle'] === 'hiace' && $hiacePickup['transport_capacity'] === 13,
    'Legacy Hiace capacity values should remain accepted.'
);
$hiaceWithoutCapacity = maxone_room_booking_parse_request(array_merge($pickupRequest, [
    'guests' => 11,
    'adults' => 6,
    'children' => 5,
    'transport_vehicle' => 'hiace',
    'transport_capacity' => null,
]));
room_guest_counts_assert(
    $hiaceWithoutCapacity['transport_vehicle'] === 'hiace' && $hiaceWithoutCapacity['transport_capacity'] === null,
    'Hiace reservations should not require a guest-selected capacity.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_capacity' => 13]),
    'Avanza should reject a Hiace-only capacity.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_vehicle' => 'hiace', 'transport_capacity' => 6]),
    'Hiace should reject an Avanza-only capacity.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_vehicle' => 'hiace', 'transport_capacity' => 'invalid']),
    'Hiace should reject malformed capacity input.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_capacity' => 4, 'guests' => 5, 'adults' => 5]),
    'A capacity smaller than the guest count should be rejected.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_capacity' => null, 'guests' => 7, 'adults' => 6, 'children' => 1]),
    'Avanza without a capacity selection should not exceed its maximum passenger count.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_pickup_country_code' => '+999']),
    'Unsupported pickup WhatsApp country codes should be rejected.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_pickup_whatsapp' => 'not-a-phone']),
    'Malformed pickup WhatsApp numbers should be rejected.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_pickup_whatsapp' => '0812']),
    'Pickup WhatsApp numbers that are too short should be rejected.'
);
room_guest_counts_rejects(
    array_merge($pickupRequest, ['transport_pickup_whatsapp' => '0812345678901234567890']),
    'Pickup WhatsApp numbers longer than E.164 allows should be rejected.'
);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $quotePdo = new PDO('sqlite::memory:');
    $quotePdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $quotePdo->sqliteCreateFunction('UTC_TIMESTAMP', static fn(): string => gmdate('Y-m-d H:i:s'));
    $quotePdo->exec(
        'CREATE TABLE promos (
            id INTEGER PRIMARY KEY, tag TEXT, tag_en TEXT, tag_zh TEXT,
            title TEXT, title_en TEXT, title_zh TEXT, description TEXT,
            description_en TEXT, description_zh TEXT, image TEXT, amenities_json TEXT,
            price_per_night INTEGER, breakfast_rate INTEGER, breakfast_guests INTEGER,
            max_adults INTEGER,
            inventory_count INTEGER, is_available INTEGER
        );
        CREATE TABLE room_images (
            id INTEGER PRIMARY KEY, room_type_id INTEGER, image TEXT, sort_order INTEGER
        );
        CREATE TABLE room_inventory_overrides (
            room_type_id INTEGER, stay_date TEXT, units_total INTEGER, price INTEGER, stop_sell INTEGER,
            UNIQUE(room_type_id, stay_date)
        );
        CREATE TABLE settings (
            id INTEGER PRIMARY KEY, transport_rate INTEGER,
            transport_hiace_rate INTEGER, extra_bed_rate INTEGER,
            special_greetings_options_json TEXT
        );
        CREATE TABLE room_bookings (
            id INTEGER PRIMARY KEY, room_type_id INTEGER, checkin TEXT, checkout TEXT,
            room_count INTEGER, booking_status TEXT, payment_status TEXT,
            payment_expires_at TEXT, cancellation_status TEXT
        );
        INSERT INTO promos VALUES (
            1, "Standard", "Standard", "标准", "Room", "Room", "客房",
            "Room description", "Room description", "客房介绍", "", "[]",
            100000, 50000, 2, 2, 5, 1
        );
        INSERT INTO settings VALUES (1, 200000, 500000, 0, NULL);'
    );
    $quote = maxone_room_booking_quote(
        $quotePdo,
        1,
        new DateTimeImmutable($checkin, new DateTimeZone('UTC')),
        new DateTimeImmutable($checkout, new DateTimeZone('UTC')),
        false,
        2,
        3,
        true,
        false,
        false,
        'avanza',
        3
    );
    room_guest_counts_assert($quote['breakfast_rate'] === 50000, 'Breakfast should use the selected room type rate.');
    room_guest_counts_assert($quote['breakfast_guest_count'] === 4, 'Breakfast package count should use the configured guests per room.');
    room_guest_counts_assert($quote['breakfast_amount'] === 200000, 'Breakfast total should use the configured package count and nights.');
    room_guest_counts_assert($quote['adult_capacity'] === 4 && $quote['adult_capacity_ok'], 'Adult capacity should scale with room count.');
    $overCapacityQuote = maxone_room_booking_quote(
        $quotePdo,
        1,
        new DateTimeImmutable($checkin, new DateTimeZone('UTC')),
        new DateTimeImmutable($checkout, new DateTimeZone('UTC')),
        false,
        1,
        3,
        false,
        false,
        false,
        'avanza',
        3
    );
    room_guest_counts_assert(!$overCapacityQuote['adult_capacity_ok'], 'Adult counts above room capacity should be flagged.');
}

$pickupWhatsappUrl = maxone_room_transport_whatsapp_url([
    'invoice_number' => 'ROOM261209AABBCCDDEEFF',
    'full_name' => 'Tamu',
    'phone' => '08123456789',
    'transport_pickup_name' => 'Tamu',
    'transport_pickup_whatsapp' => $avanzaPickup['transport_pickup_whatsapp'],
    'transport_vehicle' => 'avanza',
    'transport_capacity' => 4,
    'include_breakfast' => 0,
    'checkin' => $checkin,
    'transport_pickup_address' => 'Surabaya',
    'transport_pickup_time' => '12:00:00',
    'transport_maps_pin' => 'https://maps.google.com/?q=-7.26,112.77',
], [
    'phone' => '0315957230',
    'hotel_name' => 'MAXONE Hotel Dharmahusada',
    'address' => 'Surabaya',
]);
parse_str((string)parse_url((string)$pickupWhatsappUrl, PHP_URL_QUERY), $pickupWhatsappQuery);
room_guest_counts_assert(
    is_string($pickupWhatsappQuery['text'] ?? null)
        && strpos($pickupWhatsappQuery['text'], 'WhatsApp penjemputan: +6281234567890') !== false,
    'The hotel WhatsApp request should include the guest pickup contact number.'
);

echo "Room guest count tests passed." . PHP_EOL;
