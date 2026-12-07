<?php
/**
 * Konfigurasi Channel Manager — D-EDGE
 *
 * FILE INI BERISI RAHASIA. Jangan di-commit ke repository publik.
 * Folder config/ diproteksi oleh .htaccess (Require all denied).
 *
 * CM_SYNC_ENABLED defaults off. Sandbox/live is only the selected target mode;
 * no D-EDGE request is sent until the API adapter and webhook contract exist.
 *
 * Nilai dapat di-override lewat environment variable dengan nama yang sama.
 */
if (!defined('HB_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

if (isset($pdo) && $pdo instanceof PDO) {
    require_once __DIR__ . '/../includes/integration-settings.php';
    $storedChannelConfig = maxone_load_integration_config($pdo, 'channel');
} else {
    $storedChannelConfig = [];
}

if (!function_exists('hb_cfg_define')) {
    function hb_cfg_define(string $name, string $default, ?string $storedValue = null): void
    {
        if (defined($name)) {
            return;
        }
        $env = getenv($name);
        $value = ($env !== false && $env !== '')
            ? $env
            : ($storedValue !== null ? $storedValue : $default);
        define($name, $value);
    }
}

hb_cfg_define('CM_PROVIDER', 'dedge', (string)($storedChannelConfig['CM_PROVIDER'] ?? 'dedge'));
hb_cfg_define('CM_SYNC_ENABLED', '0', (string)($storedChannelConfig['CM_SYNC_ENABLED'] ?? '0'));
hb_cfg_define('CM_MODE', 'sandbox', (string)($storedChannelConfig['CM_MODE'] ?? 'sandbox'));
hb_cfg_define('CM_HOTEL_ID', '', (string)($storedChannelConfig['CM_HOTEL_ID'] ?? ''));
$apiUsernameDefault = (string)($storedChannelConfig['CM_API_USERNAME'] ?? $storedChannelConfig['CM_API_KEY'] ?? '');
$legacyApiKeyEnvironment = getenv('CM_API_KEY');
if ($legacyApiKeyEnvironment !== false && $legacyApiKeyEnvironment !== '') {
    $apiUsernameDefault = $legacyApiKeyEnvironment;
}
hb_cfg_define('CM_API_USERNAME', $apiUsernameDefault, $apiUsernameDefault);
$apiPasswordDefault = (string)($storedChannelConfig['CM_API_PASSWORD'] ?? $storedChannelConfig['CM_API_SECRET'] ?? '');
$legacyApiSecretEnvironment = getenv('CM_API_SECRET');
if ($legacyApiSecretEnvironment !== false && $legacyApiSecretEnvironment !== '') {
    $apiPasswordDefault = $legacyApiSecretEnvironment;
}
hb_cfg_define('CM_API_PASSWORD', $apiPasswordDefault, $apiPasswordDefault);
if (!defined('CM_API_KEY')) {
    define('CM_API_KEY', CM_API_USERNAME);
}
if (!defined('CM_API_SECRET')) {
    define('CM_API_SECRET', CM_API_PASSWORD);
}
hb_cfg_define('CM_ENDPOINT_URL', '', (string)($storedChannelConfig['CM_ENDPOINT_URL'] ?? ''));
hb_cfg_define('CM_WEBHOOK_SECRET', '', (string)($storedChannelConfig['CM_WEBHOOK_SECRET'] ?? ''));
hb_cfg_define('CM_TIMEOUT', '20', (string)($storedChannelConfig['CM_TIMEOUT'] ?? '20'));
hb_cfg_define('CM_ARI_PUSH_DAYS', '365', (string)($storedChannelConfig['CM_ARI_PUSH_DAYS'] ?? '365'));
hb_cfg_define('ROOM_AVAILABILITY_SOURCE', 'manual', (string)($storedChannelConfig['ROOM_AVAILABILITY_SOURCE'] ?? 'manual'));

if (CM_ENDPOINT_URL !== '' && (
    !filter_var(CM_ENDPOINT_URL, FILTER_VALIDATE_URL)
    || strtolower((string)parse_url(CM_ENDPOINT_URL, PHP_URL_SCHEME)) !== 'https'
)) {
    throw new RuntimeException('Endpoint D-EDGE harus berupa URL HTTPS yang valid.');
}
if (in_array(CM_MODE, ['simulation', 'sandbox'], true)) {
    $channelManagerMode = 'sandbox';
} elseif (in_array(CM_MODE, ['production', 'live'], true)) {
    $channelManagerMode = 'live';
} else {
    throw new RuntimeException('Mode D-EDGE harus Sandbox atau Live.');
}
$channelManagerSyncEnabled = filter_var(CM_SYNC_ENABLED, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
if ($channelManagerSyncEnabled === null) {
    throw new RuntimeException('CM_SYNC_ENABLED harus berupa nilai boolean.');
}
if (!in_array(ROOM_AVAILABILITY_SOURCE, ['manual', 'dedge'], true)) {
    throw new RuntimeException('Sumber ketersediaan kamar harus manual atau dedge.');
}

return [
    'provider'       => CM_PROVIDER,
    'sync_enabled'   => $channelManagerSyncEnabled,
    'mode'           => $channelManagerMode,
    'availability_source' => ROOM_AVAILABILITY_SOURCE,
    'hotel_id'       => CM_HOTEL_ID,
    'api_username'   => CM_API_USERNAME,
    'api_password'   => CM_API_PASSWORD,
    'api_key'        => CM_API_USERNAME,
    'api_secret'     => CM_API_PASSWORD,
    'endpoint_url'   => CM_ENDPOINT_URL,
    'webhook_secret' => CM_WEBHOOK_SECRET,
    'timeout'        => (int) CM_TIMEOUT,
    'ari_push_days'  => (int) CM_ARI_PUSH_DAYS,
];
