<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/doku-checkout.php';

function doku_payment_notification_response(int $status, string $code): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode(['ok' => false, 'code' => $code], JSON_UNESCAPED_SLASHES);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    doku_payment_notification_response(405, 'method_not_allowed');
}

$rawBody = file_get_contents('php://input');
if (!is_string($rawBody) || strlen($rawBody) > 32768) {
    doku_payment_notification_response(400, 'invalid_notification_body');
}

try {
    $notification = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    doku_payment_notification_response(400, 'invalid_notification_body');
}

$invoice = is_array($notification) && is_array($notification['order'] ?? null)
    ? ($notification['order']['invoice_number'] ?? '')
    : '';
$handler = is_string($invoice) ? maxone_doku_notification_handler_for_invoice($invoice) : null;
if ($handler === null) {
    doku_payment_notification_response(400, 'invalid_invoice');
}

$GLOBALS['MAXONE_DOKU_NOTIFICATION_BODY'] = $rawBody;
require __DIR__ . '/' . $handler;
