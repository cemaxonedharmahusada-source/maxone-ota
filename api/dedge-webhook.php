<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function dedge_webhook_response(int $status, array $body): void
{
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    dedge_webhook_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

require_once dirname(__DIR__) . '/config.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once dirname(__DIR__) . '/includes/dedge-sync.php';

try {
    $channelConfig = require dirname(__DIR__) . '/config/channel_manager.php';
    $result = maxone_dedge_sync($channelConfig, 'inbound', 'webhook');
    if ($result['status'] === 'disabled') {
        dedge_webhook_response(503, ['ok' => false, 'code' => 'dedge_sync_disabled']);
    }
    dedge_webhook_response(501, ['ok' => false, 'code' => 'dedge_adapter_unavailable']);
} catch (DedgeSyncAdapterUnavailableException $e) {
    dedge_webhook_response(501, ['ok' => false, 'code' => 'dedge_adapter_unavailable']);
} catch (Throwable $e) {
    error_log('D-EDGE webhook scaffold failed: ' . $e->getMessage());
    dedge_webhook_response(500, ['ok' => false, 'code' => 'dedge_webhook_unavailable']);
}
