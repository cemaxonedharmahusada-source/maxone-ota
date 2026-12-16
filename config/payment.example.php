<?php

require_once __DIR__ . '/../includes/env.php';
$projectRoot = dirname(__DIR__);
maxone_load_env_file($projectRoot . '/.env');
$storedPaymentConfig = [];
if (isset($pdo) && $pdo instanceof PDO) {
    require_once __DIR__ . '/../includes/integration-settings.php';
    $storedPaymentConfig = maxone_load_integration_config($pdo, 'payment');
}

$environmentValue = static function (string $name): string {
    $value = getenv($name);
    return $value === false ? '' : trim($value);
};

$configuredValue = static function (string $name, string $legacyName = '') use ($environmentValue, $storedPaymentConfig): string {
    $environmentValueForKey = $environmentValue($name);
    if ($environmentValueForKey !== '') {
        return $environmentValueForKey;
    }
    $storedValue = $storedPaymentConfig[$name] ?? null;
    if (is_string($storedValue) && trim($storedValue) !== '') {
        return trim($storedValue);
    }
    if ($legacyName !== '') {
        $legacyEnvironmentValue = $environmentValue($legacyName);
        return $legacyEnvironmentValue !== ''
            ? $legacyEnvironmentValue
            : (is_string($storedPaymentConfig[$legacyName] ?? null) ? trim($storedPaymentConfig[$legacyName]) : '');
    }
    return '';
};

$sandboxClientId = $configuredValue('DOKU_SANDBOX_CLIENT_ID', 'DOKU_CLIENT_ID');
$sandboxSecretKey = $configuredValue('DOKU_SANDBOX_SECRET_KEY', 'DOKU_SECRET_KEY');
if ($sandboxClientId === '') {
    $sandboxClientId = $environmentValue('DOKU_CLIENT_ID');
}
if ($sandboxSecretKey === '') {
    $sandboxSecretKey = $environmentValue('DOKU_SECRET_KEY');
}
$liveClientId = $configuredValue('DOKU_LIVE_CLIENT_ID');
$liveSecretKey = $configuredValue('DOKU_LIVE_SECRET_KEY');
$sandboxBaseUrl = $environmentValue('DOKU_SANDBOX_URL')
    ?: (string)($storedPaymentConfig['DOKU_SANDBOX_URL'] ?? 'https://api-sandbox.doku.com');
$liveBaseUrl = $environmentValue('DOKU_LIVE_URL')
    ?: (string)($storedPaymentConfig['DOKU_LIVE_URL'] ?? $storedPaymentConfig['DOKU_PRODUCTION_URL'] ?? 'https://api.doku.com');
if ($liveBaseUrl === '') {
    $liveBaseUrl = $environmentValue('DOKU_PRODUCTION_URL');
}
$dokuMode = $environmentValue('DOKU_MODE') ?: (string)($storedPaymentConfig['DOKU_MODE'] ?? 'sandbox');
if ($dokuMode === 'live') {
    $dokuMode = 'production';
}
$activeDokuProfile = $dokuMode === 'production' ? 'production' : 'sandbox';
$callbackUrl = $configuredValue('CALLBACK_URL');
$publicBaseUrl = $configuredValue('DOKU_PUBLIC_BASE_URL');
if (!defined('DOKU_PUBLIC_BASE_URL')) {
    define('DOKU_PUBLIC_BASE_URL', $publicBaseUrl);
}

return [
    'sandbox' => [
        'client_id' => $sandboxClientId,
        'secret_key' => $sandboxSecretKey,
        'base_url' => $sandboxBaseUrl,
    ],
    'production' => [
        'client_id' => $liveClientId,
        'secret_key' => $liveSecretKey,
        'base_url' => $liveBaseUrl,
    ],
    'doku' => [
        'mode' => $dokuMode,
        'client_id' => $activeDokuProfile === 'production' ? $liveClientId : $sandboxClientId,
        'secret_key' => $activeDokuProfile === 'production' ? $liveSecretKey : $sandboxSecretKey,
        'base_url' => $activeDokuProfile === 'production' ? $liveBaseUrl : $sandboxBaseUrl,
        'profiles' => [
            'sandbox' => ['client_id' => $sandboxClientId, 'secret_key' => $sandboxSecretKey, 'base_url' => $sandboxBaseUrl],
            'production' => ['client_id' => $liveClientId, 'secret_key' => $liveSecretKey, 'base_url' => $liveBaseUrl],
        ],
        'payment_expiry_minutes' => (int)($storedPaymentConfig['DOKU_PAYMENT_EXPIRY_MINUTES'] ?? 30),
        'request_timeout_seconds' => (int)($storedPaymentConfig['DOKU_REQUEST_TIMEOUT_SECONDS'] ?? 20),
    ],
    'cc' => [
        'mode' => 'sandbox',
        'merchant_id' => '',
        'public_key' => '',
        'secret_key' => '',
        'options' => [],
        'min_range' => 0,
        'max_range' => 0,
    ],
    'callback_url' => $callbackUrl,
    'public_base_url' => $publicBaseUrl,
    'sim_secret' => '',
    'provider_profiles' => [],
];
