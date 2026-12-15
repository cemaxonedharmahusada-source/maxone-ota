<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function availability_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    availability_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

require_once dirname(__DIR__) . '/config.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}

try {
    $request = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    availability_response(400, ['ok' => false, 'code' => 'invalid_json']);
}

if (!is_array($request)) {
    availability_response(400, ['ok' => false, 'code' => 'invalid_request']);
}

try {
    $booking = require dirname(__DIR__) . '/config/channel_manager.php';
    if ($booking['availability_source'] === 'dedge') {
        availability_response(503, [
            'ok' => false,
            'code' => 'channel_manager_adapter_missing',
            'message' => 'D-EDGE availability is unavailable until the hotel API adapter is configured.',
        ]);
    }

    require_once dirname(__DIR__) . '/includes/room-booking.php';
    $search = maxone_room_booking_parse_request($request);
    if ($search['room_type'] !== null) {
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
        $available = $quote['available_rooms'] >= $search['rooms'] && $quote['adult_capacity_ok'];
        availability_response(200, [
            'ok' => true,
            'available' => $available,
            'adults_allowed' => $quote['adult_capacity_ok'],
            'quote' => $quote,
            'results' => [$quote],
        ]);
    }

    $roomTypeQuery = $pdo->prepare(
        'SELECT id FROM promos
         WHERE is_available = 1 AND price_per_night > 0
         ORDER BY sort_order, id'
    );
    $roomTypeQuery->execute();
    $results = [];
    $hasBookableRoom = false;
    $hasAdultCapacity = false;
    foreach ($roomTypeQuery->fetchAll(PDO::FETCH_COLUMN) as $roomTypeId) {
        try {
            $quote = maxone_room_booking_quote(
                $pdo,
                (int)$roomTypeId,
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
        } catch (DomainException $e) {
            error_log('Availability search omitted unbookable room type ' . (int)$roomTypeId . ': ' . $e->getMessage());
            continue;
        }
        $results[] = $quote;
        if ($quote['adult_capacity_ok']) {
            $hasAdultCapacity = true;
        }
        if ($quote['available_rooms'] >= $search['rooms'] && $quote['adult_capacity_ok']) {
            $hasBookableRoom = true;
        }
    }
    availability_response(200, [
        'ok' => true,
        'available' => $hasBookableRoom,
        'adults_allowed' => $hasAdultCapacity,
        'results' => $results,
    ]);
} catch (InvalidArgumentException $e) {
    availability_response(400, ['ok' => false, 'code' => 'invalid_booking_search']);
} catch (DomainException $e) {
    availability_response(409, ['ok' => false, 'code' => 'room_not_bookable']);
} catch (Throwable $e) {
    error_log('Room availability search failed: ' . $e->getMessage());
    availability_response(500, ['ok' => false, 'code' => 'availability_search_failed']);
}
