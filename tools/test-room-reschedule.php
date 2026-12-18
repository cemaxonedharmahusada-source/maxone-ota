<?php
declare(strict_types=1);

if (!defined('DOKU_PUBLIC_BASE_URL')) {
    define('DOKU_PUBLIC_BASE_URL', 'https://booking.example.test');
}
require_once dirname(__DIR__) . '/includes/room-booking.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';

function room_reschedule_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function room_reschedule_rejects_dates(string $checkin, string $checkout, DateTimeImmutable $today): void
{
    try {
        maxone_room_booking_reschedule_dates($checkin, $checkout, $today);
    } catch (InvalidArgumentException $e) {
        return;
    }
    throw new RuntimeException('Invalid reschedule dates should be rejected.');
}

$recipientGroups = maxone_room_booking_reschedule_email_recipient_groups(
    'guest@example.test',
    'reservations@example.test'
);
room_reschedule_assert(
    count($recipientGroups) === 2
        && $recipientGroups[0] === ['email' => 'guest@example.test', 'roles' => ['guest']]
        && $recipientGroups[1] === ['email' => 'reservations@example.test', 'roles' => ['hotel']],
    'Reschedule notifications should be sent to both the guest and hotel reservations.'
);
$duplicateRecipientGroups = maxone_room_booking_reschedule_email_recipient_groups(
    'guest@example.test',
    'GUEST@example.test'
);
room_reschedule_assert(
    count($duplicateRecipientGroups) === 1
        && $duplicateRecipientGroups[0]['roles'] === ['guest', 'hotel'],
    'A shared guest and hotel address should receive one reschedule email.'
);

$timezone = new DateTimeZone('Asia/Jakarta');
$today = new DateTimeImmutable('2027-04-01', $timezone);
$invoice = 'ROOM270401AABBCCDDEEFF';
room_reschedule_assert(
    maxone_room_booking_email_bill_url([
        'invoice_number' => $invoice,
        'guest_account_id' => 42,
    ], null) === 'https://booking.example.test/guest-login.php?return=room-booking-bill.php%3Finvoice%3D' . $invoice,
    'Voucher links for account bookings should go through login and return to the voucher.'
);
room_reschedule_assert(
    maxone_room_booking_email_bill_url([
        'invoice_number' => $invoice,
        'guest_account_id' => null,
    ], str_repeat('a', 64)) === 'https://booking.example.test/room-booking-bill.php?invoice='
        . $invoice . '&access=' . str_repeat('a', 64),
    'Voucher links for guest bookings should retain their private access token.'
);
$dates = maxone_room_booking_reschedule_dates('2027-04-10', '2027-04-12', $today);
room_reschedule_assert(
    $dates['checkin']->format('Y-m-d') === '2027-04-10'
        && $dates['checkout']->format('Y-m-d') === '2027-04-12',
    'Valid future reschedule dates should be returned unchanged.'
);
$sameDayDates = maxone_room_booking_reschedule_dates('2027-04-01', '2027-04-02', $today);
room_reschedule_assert(
    $sameDayDates['checkin']->format('Y-m-d') === '2027-04-01',
    'Rescheduling to today should remain available through the current check-in date.'
);
room_reschedule_rejects_dates('2027-03-31', '2027-04-02', $today);
room_reschedule_rejects_dates('2027-04-10', '2027-04-10', $today);
room_reschedule_rejects_dates('2027-04-10', '2028-04-11', $today);
room_reschedule_rejects_dates('2027-02-30', '2027-03-02', $today);

if (in_array('sqlite', PDO::getAvailableDrivers(), true)) {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->sqliteCreateFunction('UTC_TIMESTAMP', static fn(): string => gmdate('Y-m-d H:i:s'));
    $pdo->exec(
        'CREATE TABLE promos (
            id INTEGER PRIMARY KEY, tag TEXT, tag_en TEXT, tag_zh TEXT,
            title TEXT, title_en TEXT, title_zh TEXT, description TEXT,
            description_en TEXT, description_zh TEXT, image TEXT, amenities_json TEXT,
            price_per_night INTEGER, breakfast_rate INTEGER, breakfast_guests INTEGER,
            max_adults INTEGER, inventory_count INTEGER, is_available INTEGER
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
            100000, 50000, 2, 2, 3, 1
        );
        INSERT INTO settings VALUES (1, 200000, 500000, 0, NULL);
        INSERT INTO room_bookings VALUES (
            42, 1, "2027-04-10", "2027-04-12", 1,
            "confirmed", "paid", "2027-04-02 00:00:00", NULL
        );
        INSERT INTO room_inventory_overrides
            (room_type_id, stay_date, units_total, price, stop_sell)
        VALUES
            (1, "2027-04-10", 3, 150000, 0),
            (1, "2027-04-12", NULL, NULL, 1);'
    );
    $greetingOptions = [
        'cake' => ['name' => 'Cake', 'description' => 'Celebration cake', 'price' => 30000, 'active' => true, 'sort_order' => 30],
        'art_towel' => ['name' => 'Art Towel', 'description' => 'Towel art', 'price' => 10000, 'active' => true, 'sort_order' => 20],
        'sg_anniversary' => ['name' => 'Anniversary', 'description' => 'A custom greeting', 'price' => 5000, 'active' => true, 'sort_order' => 10],
    ];
    $pdo->prepare('UPDATE settings SET special_greetings_options_json=? WHERE id=1')
        ->execute([json_encode($greetingOptions, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);

    $availableWithSelfExcluded = maxone_room_booking_quote(
        $pdo,
        1,
        $dates['checkin'],
        $dates['checkout'],
        false,
        2,
        2,
        false,
        false,
        false,
        'avanza',
        2,
        42
    );
    $availableWithoutExclusion = maxone_room_booking_quote(
        $pdo,
        1,
        $dates['checkin'],
        $dates['checkout'],
        false,
        2,
        2,
        false,
        false,
        false,
        'avanza',
        2
    );
    room_reschedule_assert(
        $availableWithSelfExcluded['available_rooms'] === 3,
        'A rescheduled booking should not count itself against room inventory.'
    );
    room_reschedule_assert(
        $availableWithoutExclusion['available_rooms'] === 2,
        'Other active bookings should continue to reduce room inventory.'
    );
    $greetingsQuote = maxone_room_booking_quote(
        $pdo,
        1,
        $dates['checkin'],
        $dates['checkout'],
        false,
        2,
        2,
        false,
        false,
        false,
        'avanza',
        2,
        42,
        ['sg_anniversary', 'cake', 'art_towel'],
        ['sg_anniversary' => 'Tulis ucapan ulang tahun di kaca']
    );
    room_reschedule_assert(
        $greetingsQuote['special_greetings_amount'] === 90000
            && $greetingsQuote['special_greetings'][0]['amount'] === 10000
            && $greetingsQuote['special_greetings'][0]['note'] === 'Tulis ucapan ulang tahun di kaca'
            && $greetingsQuote['special_greetings_options'][0]['id'] === 'sg_anniversary'
            && $greetingsQuote['room_amount'] === 500000
            && $greetingsQuote['nightly_rates'] === ['2027-04-10' => 150000, '2027-04-11' => 100000]
            && $greetingsQuote['total_amount'] === 590000,
        'Special Greetings notes should be snapshotted without changing per-room pricing.'
    );
    $stopSellQuote = maxone_room_booking_quote(
        $pdo,
        1,
        new DateTimeImmutable('2027-04-12', $timezone),
        new DateTimeImmutable('2027-04-13', $timezone)
    );
    room_reschedule_assert(
        $stopSellQuote['available_rooms'] === 0,
        'A daily Stop Sell override should close the room type for that date.'
    );
    $legacyGreetingSnapshot = maxone_room_booking_decode_special_greetings_snapshot(
        '[{"id":"cake","name":"Cake","description":"Cake in room","price":30000,"quantity":1,"amount":30000}]'
    );
    room_reschedule_assert(
        $legacyGreetingSnapshot[0]['note'] === '',
        'Older Special Greetings snapshots without notes should remain readable.'
    );
    $tomorrow = new DateTimeImmutable('tomorrow', $timezone);
    $parsedRequest = maxone_room_booking_parse_request([
        'checkin' => $tomorrow->format('Y-m-d'),
        'checkout' => $tomorrow->modify('+1 day')->format('Y-m-d'),
        'guests' => 2,
        'adults' => 2,
        'children' => 0,
        'rooms' => 1,
        'room_type' => 1,
        'include_breakfast' => false,
        'transport_addon' => false,
        'extra_bed' => false,
        'special_greetings' => ['sg_anniversary'],
        'special_greetings_notes' => ['sg_anniversary' => 'Tulis ucapan ulang tahun di kaca'],
    ]);
    room_reschedule_assert(
        $parsedRequest['special_greetings'] === ['sg_anniversary']
            && $parsedRequest['special_greetings_notes']['sg_anniversary'] === 'Tulis ucapan ulang tahun di kaca',
        'Checkout requests should accept notes for selected dynamic greetings.'
    );
    try {
        maxone_room_booking_parse_special_greetings_notes(
            ['sg_anniversary' => str_repeat('x', 251)],
            ['sg_anniversary']
        );
        throw new RuntimeException('Overlong Special Greetings notes should be rejected.');
    } catch (InvalidArgumentException $e) {
    }
    try {
        maxone_room_booking_parse_special_greetings_notes(
            ['cake' => 'Not selected'],
            ['sg_anniversary']
        );
        throw new RuntimeException('Notes for unselected greetings should be rejected.');
    } catch (InvalidArgumentException $e) {
    }
}

$emailHtml = maxone_room_booking_reschedule_email_html([
    'guest_name_snapshot' => 'Tamu',
    'hotel_name' => 'MAXONE Hotel Dharmahusada',
    'invoice_number' => 'ROOM270401AABBCCDDEEFF',
    'room_name' => 'Standard Room',
    'checkin' => '2027-04-15',
    'checkout' => '2027-04-17',
    'amount' => 150000,
    'room_count' => 1,
    'guests' => 2,
    'special_greetings_json' => '[{"id":"cake","name":"Anniversary Cake","description":"Cake in room","price":50000,"quantity":1,"amount":50000,"note":"Write a birthday greeting on the glass"}]',
], '2027-04-10', '2027-04-12', 'https://example.test/voucher', []);
room_reschedule_assert(
    strpos($emailHtml, '10/04/2027 – 12/04/2027') !== false
        && strpos($emailHtml, '15/04/2027 – 17/04/2027') !== false,
    'The reschedule email should include both the old and new stay dates.'
);
room_reschedule_assert(
    strpos($emailHtml, 'Rp 150.000') !== false,
    'The reschedule email should state that the paid amount is retained.'
);
room_reschedule_assert(
    strpos($emailHtml, 'Anniversary Cake') !== false
        && strpos($emailHtml, 'Write a birthday greeting on the glass') !== false,
    'The reschedule email should retain the selected Special Greetings and guest note.'
);
room_reschedule_assert(
    strpos($emailHtml, 'Selisih harga, jika ada, ditangani pihak hotel secara terpisah.') !== false,
    'The reschedule email should explain that any price difference is handled separately.'
);

echo "Room reschedule tests passed." . PHP_EOL;
