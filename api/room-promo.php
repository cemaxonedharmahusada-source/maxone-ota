<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}

function room_promo_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    room_promo_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

try {
    $request = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    room_promo_response(400, ['ok' => false, 'code' => 'invalid_json']);
}
if (!is_array($request)) {
    room_promo_response(400, ['ok' => false, 'code' => 'invalid_request']);
}

try {
    $channelConfig = require dirname(__DIR__) . '/config/channel_manager.php';
    if ($channelConfig['availability_source'] === 'dedge') {
        room_promo_response(503, ['ok' => false, 'code' => 'channel_manager_adapter_missing']);
    }

    require_once dirname(__DIR__) . '/includes/room-booking.php';
    $search = maxone_room_booking_parse_request($request);
    if ($search['room_type'] === null || $search['promo_code'] === '') {
        throw new InvalidArgumentException('Pilih kamar dan masukkan kode promo.');
    }
    $quote = maxone_room_booking_quote(
        $pdo,
        $search['room_type'],
        $search['checkin'],
        $search['checkout'],
        false,
        $search['rooms'],
        $search['guests'],
        $search['include_breakfast'],
        $search['transport_addon'],
        $search['extra_bed'],
        $search['transport_vehicle'] ?? 'avanza',
        $search['adults'],
        null,
        $search['special_greetings'],
        $search['special_greetings_notes']
    );
    if (!$quote['adult_capacity_ok']) {
        room_promo_response(409, ['ok' => false, 'code' => 'adult_capacity_exceeded']);
    }
    if ($quote['available_rooms'] < $search['rooms']) {
        room_promo_response(409, ['ok' => false, 'code' => 'room_no_longer_available']);
    }
    $guest = guest_auth_current_user($pdo);
    $quote = maxone_room_booking_apply_promo(
        $pdo,
        $search['promo_code'],
        $quote,
        $guest === null ? null : (int)$guest['id']
    );
    room_promo_response(200, [
        'ok' => true,
        'quote' => [
            'price_per_night' => $quote['price_per_night'],
            'nightly_rates' => $quote['nightly_rates'],
            'room_amount' => $quote['room_amount'],
            'breakfast_rate' => $quote['breakfast_rate'],
            'breakfast_guest_count' => $quote['breakfast_guest_count'],
            'transport_rate' => $quote['transport_rate'],
            'transport_rates' => $quote['transport_rates'],
            'transport_vehicle' => $quote['transport_vehicle'],
            'total_amount' => $quote['total_amount'],
            'available_rooms' => $quote['available_rooms'],
        ],
        'promo' => [
            'code' => $quote['promo_code'],
            'promo_type' => $quote['promo_type'],
            'discount_type' => $quote['promo_discount_type'],
            'discount_value' => $quote['promo_discount_value'],
            'discount_amount' => $quote['promo_discount_amount'],
        ],
    ]);
} catch (RoomPromoUnavailableException $e) {
    if ($e->reason === 'account_required') {
        room_promo_response(401, ['ok' => false, 'code' => 'authentication_required']);
    }
    room_promo_response(422, ['ok' => false, 'code' => $e->reason]);
} catch (InvalidArgumentException $e) {
    room_promo_response(400, ['ok' => false, 'code' => 'invalid_promo_request']);
} catch (DomainException $e) {
    room_promo_response(409, ['ok' => false, 'code' => 'room_not_bookable']);
} catch (Throwable $e) {
    error_log('Room promo validation failed: ' . $e->getMessage());
    room_promo_response(500, ['ok' => false, 'code' => 'promo_validation_failed']);
}
