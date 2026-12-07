<?php
/**
 * Konfigurasi DOKU Checkout dan profil payment provider tambahan
 *
 * FILE INI BERISI RAHASIA. Jangan di-commit ke repository publik.
 * Folder config/ diproteksi oleh .htaccess (Require all denied).
 *
 * Nilai dapat di-override lewat environment variable dengan nama yang sama
 * (mis. dari Apache SetEnv / .env server) sehingga rahasia produksi tidak
 * perlu ditulis di file ini.
 *
 * Mode:
 *   simulation : simulasi lokal untuk menguji alur reservasi kamar tanpa transaksi uang
 *   sandbox    : membuat DOKU Checkout Sandbox
 *   production : membuat DOKU Checkout Live
 */
if (!defined('HB_APP')) {
    http_response_code(403);
    exit('Forbidden');
}

require_once __DIR__ . '/../includes/env.php';
maxone_load_env_file(dirname(__DIR__) . '/.env');

if (isset($pdo) && $pdo instanceof PDO) {
    require_once __DIR__ . '/../includes/integration-settings.php';
    $storedPaymentConfig = maxone_load_integration_config($pdo, 'payment');
} else {
    $storedPaymentConfig = [];
}

if (!function_exists('hb_cfg_define')) {
    /** Environment variable wins over the admin panel value and code default. */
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

if (!function_exists('hb_cfg_value')) {
    function hb_cfg_value(string $name, string $default, ?string $storedValue = null): string
    {
        $env = getenv($name);
        if ($env !== false && $env !== '') {
            return $env;
        }
        return $storedValue !== null && $storedValue !== '' ? $storedValue : $default;
    }
}

// ---- DOKU -----------------------------------------------------------
hb_cfg_define('DOKU_MODE', 'sandbox', (string)($storedPaymentConfig['DOKU_MODE'] ?? 'sandbox'));
$legacyClientId = hb_cfg_value(
    'DOKU_CLIENT_ID',
    'BRN-0000-0000000000000',
    (string)($storedPaymentConfig['DOKU_CLIENT_ID'] ?? '')
);
$legacySecretKey = hb_cfg_value(
    'DOKU_SECRET_KEY',
    'SK-change-me',
    (string)($storedPaymentConfig['DOKU_SECRET_KEY'] ?? '')
);
$sandboxClientId = hb_cfg_value(
    'DOKU_SANDBOX_CLIENT_ID',
    $legacyClientId,
    (string)($storedPaymentConfig['DOKU_SANDBOX_CLIENT_ID'] ?? $legacyClientId)
);
$sandboxSecretKey = hb_cfg_value(
    'DOKU_SANDBOX_SECRET_KEY',
    $legacySecretKey,
    (string)($storedPaymentConfig['DOKU_SANDBOX_SECRET_KEY'] ?? $legacySecretKey)
);
$liveClientId = hb_cfg_value(
    'DOKU_LIVE_CLIENT_ID',
    'BRN-0000-0000000000000',
    (string)($storedPaymentConfig['DOKU_LIVE_CLIENT_ID'] ?? '')
);
$liveSecretKey = hb_cfg_value(
    'DOKU_LIVE_SECRET_KEY',
    'SK-change-me',
    (string)($storedPaymentConfig['DOKU_LIVE_SECRET_KEY'] ?? '')
);
$legacyBaseUrl = hb_cfg_value(
    'DOKU_BASE_URL',
    '',
    (string)($storedPaymentConfig['DOKU_BASE_URL'] ?? '')
);
$sandboxUrl = hb_cfg_value(
    'DOKU_SANDBOX_URL',
    $legacyBaseUrl !== '' ? $legacyBaseUrl : 'https://api-sandbox.doku.com',
    (string)($storedPaymentConfig['DOKU_SANDBOX_URL'] ?? '')
);
$liveUrl = hb_cfg_value(
    'DOKU_LIVE_URL',
    hb_cfg_value(
        'DOKU_PRODUCTION_URL',
        (string)($storedPaymentConfig['DOKU_PRODUCTION_URL'] ?? 'https://api.doku.com'),
        (string)($storedPaymentConfig['DOKU_PRODUCTION_URL'] ?? '')
    ),
    (string)($storedPaymentConfig['DOKU_LIVE_URL'] ?? '')
);
foreach (['sandbox' => $sandboxUrl, 'live' => $liveUrl] as $label => $url) {
    if (!filter_var($url, FILTER_VALIDATE_URL) || strtolower((string)parse_url($url, PHP_URL_SCHEME)) !== 'https') {
        throw new RuntimeException('URL API DOKU ' . $label . ' harus berupa URL HTTPS yang valid.');
    }
}

// ---- Kartu Kredit / CC ---------------------------------------------
// Nomor kartu TIDAK PERNAH disimpan. Di mode nyata, tokenisasi dilakukan oleh
// gateway (CC_PUBLIC_KEY dipakai di browser, CC_SECRET_KEY hanya di server).
hb_cfg_define('CC_MODE', 'simulation', (string)($storedPaymentConfig['CC_MODE'] ?? 'simulation'));
hb_cfg_define('CC_MERCHANT_ID', 'MID-0000000', (string)($storedPaymentConfig['CC_MERCHANT_ID'] ?? 'MID-0000000'));
hb_cfg_define('CC_PUBLIC_KEY', 'pk_test_change_me', (string)($storedPaymentConfig['CC_PUBLIC_KEY'] ?? 'pk_test_change_me'));
hb_cfg_define('CC_SECRET_KEY', 'sk_test_change_me', (string)($storedPaymentConfig['CC_SECRET_KEY'] ?? 'sk_test_change_me'));

// ---- Callback / Webhook --------------------------------------------
// URL publik endpoint notifikasi DOKU. Kosongkan untuk membentuk otomatis dari host.
hb_cfg_define('CALLBACK_URL', '', (string)($storedPaymentConfig['CALLBACK_URL'] ?? ''));
// URL publik instalasi (contoh https://hotel.example.com). Atur bila di belakang proxy.
hb_cfg_define('DOKU_PUBLIC_BASE_URL', '', (string)($storedPaymentConfig['DOKU_PUBLIC_BASE_URL'] ?? ''));

// Rahasia untuk menandatangani callback SIMULASI (HMAC-SHA256). Ubah di server Anda.
hb_cfg_define('PAYMENT_SIM_SECRET', 'simulation-callback-secret-change-me', (string)($storedPaymentConfig['PAYMENT_SIM_SECRET'] ?? 'simulation-callback-secret-change-me'));

$paymentExpiryMinutes = 30;
$requestTimeoutSeconds = filter_var(
    $storedPaymentConfig['DOKU_REQUEST_TIMEOUT_SECONDS'] ?? 20,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 5, 'max_range' => 120]]
);
if ($requestTimeoutSeconds === false) {
    throw new RuntimeException('Timeout request DOKU pada pengaturan admin tidak valid.');
}
$providerProfiles = $storedPaymentConfig['PAYMENT_PROVIDER_PROFILES'] ?? [];
if (!is_array($providerProfiles)) {
    throw new RuntimeException('Profil provider pembayaran pada pengaturan admin tidak valid.');
}

$dokuMode = DOKU_MODE === 'live' ? 'production' : DOKU_MODE;
$dokuProfiles = [
    'sandbox' => [
        'client_id' => $sandboxClientId,
        'secret_key' => $sandboxSecretKey,
        'base_url' => $sandboxUrl,
    ],
    'production' => [
        'client_id' => $liveClientId,
        'secret_key' => $liveSecretKey,
        'base_url' => $liveUrl,
    ],
];
$activeDokuProfile = $dokuProfiles[$dokuMode] ?? $dokuProfiles['sandbox'];

return [
    'doku' => [
        'mode'       => $dokuMode,
        'client_id'  => $activeDokuProfile['client_id'],
        'secret_key' => $activeDokuProfile['secret_key'],
        'base_url'   => $activeDokuProfile['base_url'],
        'profiles'   => $dokuProfiles,
        'payment_expiry_minutes' => $paymentExpiryMinutes,
        'request_timeout_seconds' => $requestTimeoutSeconds,
    ],
    'cc' => [
        'mode'        => CC_MODE,
        'merchant_id' => CC_MERCHANT_ID,
        'public_key'  => CC_PUBLIC_KEY,
        'secret_key'  => CC_SECRET_KEY,
    ],
    'callback_url'   => CALLBACK_URL,
    'public_base_url' => DOKU_PUBLIC_BASE_URL,
    'sim_secret'     => PAYMENT_SIM_SECRET,
    'provider_profiles' => $providerProfiles,
];
