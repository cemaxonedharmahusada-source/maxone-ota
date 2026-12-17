<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once dirname(__DIR__) . '/config.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';
require_once dirname(__DIR__) . '/includes/restaurant-promo.php';
require_once dirname(__DIR__) . '/includes/restaurant-payment-lifecycle.php';

function restaurant_promo_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    restaurant_promo_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$sessionCsrfToken = $_SESSION['csrf'] ?? null;
$requestCsrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
if (!is_string($sessionCsrfToken) || !is_string($requestCsrfToken)
    || !hash_equals($sessionCsrfToken, $requestCsrfToken)) {
    restaurant_promo_response(403, ['ok' => false, 'code' => 'invalid_request_token']);
}

if (!maxone_restaurant_fee_schema_ready($pdo)) {
    restaurant_promo_response(503, ['ok' => false, 'code' => 'payment_schema_update_required']);
}

try {
    $request = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($request) || !is_array($request['items'] ?? null)
        || !is_string($request['promo_code'] ?? null)) {
        throw new InvalidArgumentException('Invalid promo request.');
    }

    $menuQuote = maxone_restaurant_order_quote($pdo, $request['items']);
    $guest = guest_auth_current_user($pdo);
    $promo = maxone_restaurant_apply_promo(
        $pdo,
        $request['promo_code'],
        (int)$menuQuote['subtotal'],
        $guest === null ? null : (int)$guest['id']
    );
    restaurant_promo_response(200, [
        'ok' => true,
        'promo' => [
            'code' => $promo['promo_code'],
            'subtotal' => $menuQuote['subtotal'],
            'discount_amount' => $promo['discount_amount'],
            'service_charge_amount' => $promo['service_charge_amount'],
            'tax_amount' => $promo['tax_amount'],
            'total_amount' => $promo['total_amount'],
        ],
    ]);
} catch (JsonException $e) {
    restaurant_promo_response(400, ['ok' => false, 'code' => 'invalid_json']);
} catch (InvalidArgumentException $e) {
    restaurant_promo_response(400, ['ok' => false, 'code' => 'invalid_promo_request']);
} catch (RestaurantPromoUnavailableException $e) {
    $status = $e->reason === 'account_required' ? 401 : 422;
    restaurant_promo_response($status, ['ok' => false, 'code' => $e->reason]);
} catch (Throwable $e) {
    error_log('Restaurant promo validation failed: ' . $e->getMessage());
    restaurant_promo_response(500, ['ok' => false, 'code' => 'promo_validation_failed']);
}
