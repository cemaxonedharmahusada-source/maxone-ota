<?php
declare(strict_types=1);

define('HB_APP', true);

require_once dirname(__DIR__) . '/includes/env.php';
require_once dirname(__DIR__) . '/includes/integration-settings.php';
require_once dirname(__DIR__) . '/includes/payment-config-loader.php';

$legacyPaymentConfig = [
    'DOKU_MODE' => 'sandbox',
    'DOKU_SANDBOX_URL' => 'https://api-sandbox.doku.com',
    'DOKU_SANDBOX_CLIENT_ID' => 'legacy-client-id-fixture',
    'DOKU_SANDBOX_SECRET_KEY' => 'legacy-secret-fixture',
    'DOKU_LIVE_CLIENT_ID' => 'legacy-live-client-id-fixture',
    'DOKU_LIVE_SECRET_KEY' => 'legacy-live-secret-fixture',
    'DOKU_PRODUCTION_CLIENT_ID' => 'legacy-production-client-id-fixture',
    'DOKU_PRODUCTION_SECRET_KEY' => 'legacy-production-secret-fixture',
];
$sanitizedPaymentConfig = maxone_sanitize_integration_config('payment', $legacyPaymentConfig);
foreach ([
    'DOKU_CLIENT_ID',
    'DOKU_SECRET_KEY',
    'DOKU_SANDBOX_CLIENT_ID',
    'DOKU_SANDBOX_SECRET_KEY',
    'DOKU_LIVE_CLIENT_ID',
    'DOKU_LIVE_SECRET_KEY',
    'DOKU_PRODUCTION_CLIENT_ID',
    'DOKU_PRODUCTION_SECRET_KEY',
] as $credentialKey) {
    if (($sanitizedPaymentConfig[$credentialKey] ?? null) !== ($legacyPaymentConfig[$credentialKey] ?? null)) {
        throw new RuntimeException('Encrypted DOKU credentials must remain available to payment settings.');
    }
}
if (($sanitizedPaymentConfig['DOKU_MODE'] ?? null) !== 'sandbox'
    || ($sanitizedPaymentConfig['DOKU_SANDBOX_URL'] ?? null) !== 'https://api-sandbox.doku.com') {
    throw new RuntimeException('Sanitizing legacy credentials must preserve non-secret Sandbox settings.');
}

$environmentFixture = tempnam(__DIR__, '.maxone-env-test-');
if ($environmentFixture === false) {
    throw new RuntimeException('Unable to create the temporary environment fixture.');
}
try {
    if (file_put_contents($environmentFixture, "DOKU_SANDBOX_SECRET_KEY=fixture-secret\n") === false) {
        throw new RuntimeException('Unable to write the temporary environment fixture.');
    }
    $secretFileRejected = false;
    try {
        maxone_load_env_file($environmentFixture);
    } catch (RuntimeException $e) {
        $secretFileRejected = $e->getMessage() === 'DOKU Secret Key harus disediakan melalui environment proses, bukan file .env.';
    }
    if (!$secretFileRejected) {
        throw new RuntimeException('DOKU Secret Keys must not be loaded from a .env file.');
    }
} finally {
    if (is_file($environmentFixture) && !unlink($environmentFixture)) {
        throw new RuntimeException('Unable to remove the temporary environment fixture.');
    }
}

$testCredentials = [
    'DOKU_SANDBOX_CLIENT_ID' => 'fixture-sandbox-client-id',
    'DOKU_SANDBOX_SECRET_KEY' => 'fixture-sandbox-secret-key',
    'DOKU_LIVE_CLIENT_ID' => 'fixture-live-client-id',
    'DOKU_LIVE_SECRET_KEY' => 'fixture-live-secret-key',
];
foreach ($testCredentials as $name => $value) {
    putenv($name . '=' . $value);
}
putenv('DOKU_PUBLIC_BASE_URL=https://hotel.example.com');
putenv('CALLBACK_URL=https://hotel.example.com/api/doku-payment-notification.php');
putenv('DOKU_MODE=');

$channelConfig = require dirname(__DIR__) . '/config/channel_manager.php';
$fixtureRoot = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'maxone-payment-config-' . bin2hex(random_bytes(8));
$fixtureConfigDirectory = $fixtureRoot . DIRECTORY_SEPARATOR . 'config';
$fixtureIncludesDirectory = $fixtureRoot . DIRECTORY_SEPARATOR . 'includes';
if (!mkdir($fixtureConfigDirectory, 0700, true)) {
    throw new RuntimeException('Unable to create the temporary payment config fixture.');
}
try {
    if (!mkdir($fixtureIncludesDirectory, 0700)) {
        throw new RuntimeException('Unable to create the temporary payment config include fixture.');
    }
    foreach (['env.php', 'integration-settings.php'] as $dependency) {
        if (file_put_contents($fixtureIncludesDirectory . DIRECTORY_SEPARATOR . $dependency, "<?php\n") === false) {
            throw new RuntimeException('Unable to create a temporary payment config include fixture.');
        }
    }

    $exampleFixture = $fixtureConfigDirectory . DIRECTORY_SEPARATOR . 'payment.example.php';
    if (!copy(dirname(__DIR__) . '/config/payment.example.php', $exampleFixture)) {
        throw new RuntimeException('Unable to copy the example payment config fixture.');
    }
    if (maxone_payment_config_path($fixtureRoot) !== $exampleFixture) {
        throw new RuntimeException('The example payment config must be used when the local config is absent.');
    }
    $fallbackPaymentConfig = maxone_load_payment_config($fixtureRoot);
    if (($fallbackPaymentConfig['public_base_url'] ?? null) !== 'https://hotel.example.com'
        || !defined('DOKU_PUBLIC_BASE_URL')
        || DOKU_PUBLIC_BASE_URL !== 'https://hotel.example.com') {
        throw new RuntimeException('The fallback payment config must expose the public booking URL to booking links.');
    }

    $localFixture = $fixtureConfigDirectory . DIRECTORY_SEPARATOR . 'payment.php';
    if (file_put_contents($localFixture, '<?php return ["source" => "local"];') === false
        || maxone_payment_config_path($fixtureRoot) !== $localFixture) {
        throw new RuntimeException('The local payment config must take precedence when present.');
    }

    $previousPdo = $GLOBALS['pdo'] ?? null;
    $hadPdo = array_key_exists('pdo', $GLOBALS);
    $GLOBALS['pdo'] = new stdClass();
    try {
        $pdoScopeFixture = '<?php return ["pdo_available" => isset($pdo) && $pdo === $GLOBALS["pdo"]];';
        if (file_put_contents($localFixture, $pdoScopeFixture) === false) {
            throw new RuntimeException('Unable to write the payment config scope fixture.');
        }
        $scopeConfig = maxone_load_payment_config($fixtureRoot);
        if (($scopeConfig['pdo_available'] ?? false) !== true) {
            throw new RuntimeException('The payment config must receive the global PDO connection.');
        }
    } finally {
        if ($hadPdo) {
            $GLOBALS['pdo'] = $previousPdo;
        } else {
            unset($GLOBALS['pdo']);
        }
    }
} finally {
    foreach ([$fixtureConfigDirectory, $fixtureIncludesDirectory] as $fixtureDirectory) {
        foreach (glob($fixtureDirectory . DIRECTORY_SEPARATOR . '*') ?: [] as $fixtureFile) {
            if (is_file($fixtureFile) && !unlink($fixtureFile)) {
                throw new RuntimeException('Unable to remove a temporary payment config fixture.');
            }
        }
        if (is_dir($fixtureDirectory) && !rmdir($fixtureDirectory)) {
            throw new RuntimeException('Unable to remove a temporary payment config fixture directory.');
        }
    }
    if (!rmdir($fixtureRoot)) {
        throw new RuntimeException('Unable to remove the temporary payment config directories.');
    }
}

$paymentConfig = maxone_load_payment_config(dirname(__DIR__));
if ($paymentConfig['doku']['mode'] !== 'sandbox') {
    throw new RuntimeException('Development payment configuration must default to Sandbox.');
}
if ($paymentConfig['public_base_url'] !== 'https://hotel.example.com'
    || $paymentConfig['callback_url'] !== 'https://hotel.example.com/api/doku-payment-notification.php') {
    throw new RuntimeException('The fallback payment config must use the public URL and callback environment values.');
}
if (array_key_exists('payment_method_types', $paymentConfig['doku'])) {
    throw new RuntimeException('DOKU payment methods must be controlled by Back Office settings.');
}
foreach ([
    'sandbox' => ['DOKU_SANDBOX_CLIENT_ID', 'DOKU_SANDBOX_SECRET_KEY'],
    'production' => ['DOKU_LIVE_CLIENT_ID', 'DOKU_LIVE_SECRET_KEY'],
] as $profile => [$clientIdKey, $secretKeyKey]) {
    if ($paymentConfig['doku']['profiles'][$profile]['client_id'] !== $testCredentials[$clientIdKey]
        || $paymentConfig['doku']['profiles'][$profile]['secret_key'] !== $testCredentials[$secretKeyKey]) {
        throw new RuntimeException('Process environment credentials must override encrypted panel values.');
    }
}

echo "Payment config load-order test passed." . PHP_EOL;
