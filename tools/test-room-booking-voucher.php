<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/room-booking.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';

function room_booking_voucher_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$rows = maxone_room_booking_nightly_breakdown('2027-04-10', '2027-04-13', 2, 125000);
room_booking_voucher_assert(
    count($rows) === 3
        && $rows[0] === [
            'date' => '10/04/2027',
            'room_count' => 2,
            'price_per_room' => 125000,
            'subtotal' => 250000,
        ]
        && $rows[2]['date'] === '12/04/2027'
        && array_sum(array_column($rows, 'subtotal')) === 750000,
    'Nightly room breakdown should use the saved room rate and room count for each night.'
);

$invalidDatesRejected = false;
try {
    maxone_room_booking_nightly_breakdown('2027-04-13', '2027-04-10', 1, 125000);
} catch (InvalidArgumentException $error) {
    $invalidDatesRejected = true;
}
room_booking_voucher_assert($invalidDatesRejected, 'Invalid booking dates should not produce a nightly room breakdown.');
$dailyRates = ['2027-04-10' => 125000, '2027-04-11' => 175000];
$dailyBreakdown = maxone_room_booking_nightly_breakdown(
    '2027-04-10',
    '2027-04-12',
    2,
    150000,
    $dailyRates
);
room_booking_voucher_assert(
    $dailyBreakdown[0]['price_per_room'] === 125000
        && $dailyBreakdown[1]['price_per_room'] === 175000
        && array_sum(array_column($dailyBreakdown, 'subtotal')) === 600000
        && maxone_room_booking_decode_nightly_rates(json_encode($dailyRates, JSON_THROW_ON_ERROR)) === $dailyRates,
    'Daily rate snapshots should preserve the exact per-night voucher breakdown.'
);

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec('CREATE TABLE promos (id INTEGER PRIMARY KEY, title TEXT)');
$pdo->exec('CREATE TABLE guest_accounts (id INTEGER PRIMARY KEY, full_name TEXT, email TEXT, phone TEXT)');
$pdo->exec(
    'CREATE TABLE settings (
        id INTEGER PRIMARY KEY, hotel_name TEXT, city TEXT, address TEXT,
        phone TEXT, landline TEXT, email TEXT
    )'
);
$pdo->exec(
    'CREATE TABLE room_bookings (
        invoice_number TEXT, guest_account_id INTEGER, guest_name_snapshot TEXT, guest_email_snapshot TEXT,
        guest_phone_snapshot TEXT, room_type_id INTEGER, room_name_snapshot TEXT, checkin TEXT, checkout TEXT,
        room_count INTEGER, guests INTEGER, adults INTEGER, children INTEGER, room_preference TEXT,
        bed_preference TEXT, extra_bed INTEGER, extra_bed_rate INTEGER, include_breakfast INTEGER,
        breakfast_rate INTEGER, breakfast_guest_count INTEGER, special_requests TEXT, payment_url TEXT,
        transport_addon INTEGER, transport_vehicle TEXT, transport_rate INTEGER, transport_capacity INTEGER,
        transport_pickup_name TEXT, transport_pickup_whatsapp TEXT, transport_pickup_address TEXT,
        transport_pickup_time TEXT, transport_maps_pin TEXT, special_greetings_json TEXT, nightly_rates_json TEXT,
        promo_code_snapshot TEXT,
        promo_discount_amount INTEGER, amount INTEGER, price_per_night INTEGER, currency TEXT, created_at TEXT,
        payment_status TEXT, booking_status TEXT, payment_provider TEXT, payment_expires_at TEXT,
        provider_txn_id TEXT, paid_at TEXT
    )'
);
$pdo->exec("INSERT INTO promos VALUES (1, 'Deluxe Room')");
$pdo->exec(
    "INSERT INTO settings VALUES (
        1, 'MAXONE Hotel Dharmahusada', 'Surabaya, Indonesia', 'Jl. Dharmahusada 189',
        '+62 811-3309-958', '031 5957230', 'reservation@example.test'
    )"
);
$booking = [
    'invoice_number' => 'ROOM270410ABCDEF123456',
    'guest_account_id' => null,
    'guest_name_snapshot' => 'Guest Sample',
    'guest_email_snapshot' => 'guest@example.test',
    'guest_phone_snapshot' => '+628123456789',
    'room_type_id' => 1,
    'room_name_snapshot' => 'Deluxe Room',
    'checkin' => '2027-04-10',
    'checkout' => '2027-04-12',
    'room_count' => 2,
    'guests' => 3,
    'adults' => 2,
    'children' => 1,
    'room_preference' => 'non_smoking',
    'bed_preference' => 'twin',
    'extra_bed' => 0,
    'extra_bed_rate' => 0,
    'include_breakfast' => 0,
    'breakfast_rate' => 80000,
    'breakfast_guest_count' => 0,
    'special_requests' => null,
    'payment_url' => null,
    'transport_addon' => 0,
    'transport_vehicle' => null,
    'transport_rate' => 200000,
    'transport_capacity' => null,
    'transport_pickup_name' => null,
    'transport_pickup_whatsapp' => null,
    'transport_pickup_address' => null,
    'transport_pickup_time' => null,
    'transport_maps_pin' => null,
    'special_greetings_json' => null,
    'promo_code_snapshot' => null,
    'promo_discount_amount' => 0,
    'amount' => 400000,
    'price_per_night' => 100000,
    'currency' => 'IDR',
    'created_at' => '2027-01-01 10:00:00',
    'payment_status' => 'paid',
    'booking_status' => 'confirmed',
    'payment_provider' => 'doku_production',
    'payment_expires_at' => '2027-01-01 10:15:00',
    'provider_txn_id' => 'TXN-SAMPLE',
    'paid_at' => '2027-01-01 10:02:00',
];
$columns = array_keys($booking);
$insert = $pdo->prepare(
    'INSERT INTO room_bookings (' . implode(',', $columns) . ') VALUES ('
        . implode(',', array_fill(0, count($columns), '?')) . ')'
);
$insert->execute(array_values($booking));
$pdf = maxone_room_booking_bill_pdf($pdo, $booking['invoice_number']);
room_booking_voucher_assert(
    str_starts_with($pdf, '%PDF-') && strlen($pdf) > 3000,
    'A confirmed booking should render as a non-empty PDF voucher.'
);
$hotelAttachment = maxone_room_booking_hotel_confirmation_pdf_attachment($pdo, $booking['invoice_number']);
room_booking_voucher_assert(
    $hotelAttachment['filename'] === 'Voucher-Reservasi-' . $booking['invoice_number'] . '.pdf'
        && $hotelAttachment['content_type'] === 'application/pdf'
        && str_starts_with($hotelAttachment['content'], '%PDF-'),
    'Hotel confirmation emails should receive the confirmed booking voucher as a PDF attachment.'
);
$hotelEmailHtml = maxone_room_booking_hotel_email_html(
    array_merge($booking, [
        'hotel_name' => 'MAXONE Hotel Dharmahusada',
        'room_name' => 'Deluxe Room',
    ]),
    []
);
room_booking_voucher_assert(
    strpos($hotelEmailHtml, $hotelAttachment['filename']) !== false,
    'The hotel email should identify the attached voucher by filename.'
);
$pdo->exec("UPDATE room_bookings SET payment_status='pending', booking_status='pending' WHERE invoice_number='ROOM270410ABCDEF123456'");
$reservationPdf = maxone_room_booking_reservation_pdf($pdo, $booking['invoice_number']);
room_booking_voucher_assert(
    str_starts_with($reservationPdf, '%PDF-') && strlen($reservationPdf) > 3000,
    'A pending booking should continue to render as a non-empty reservation summary.'
);

echo "Room booking voucher tests passed." . PHP_EOL;
