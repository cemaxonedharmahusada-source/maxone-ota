<?php
declare(strict_types=1);

require_once __DIR__ . '/integration-settings.php';

function maxone_email_settings(PDO $pdo): array
{
    return maxone_email_resolve_settings(maxone_load_integration_config($pdo, 'email'));
}

function maxone_email_resolve_settings(array $storedConfig): array
{
    $keys = [
        'SMTP_HOST',
        'SMTP_PORT',
        'SMTP_ENCRYPTION',
        'SMTP_USERNAME',
        'SMTP_PASSWORD',
        'SMTP_FROM_EMAIL',
        'SMTP_FROM_NAME',
        'HOTEL_BOOKING_NOTIFICATION_EMAIL',
        'MAXONE_BOOKING_LINK_KEY',
    ];
    $settings = [];

    foreach ($keys as $key) {
        $environmentValue = getenv($key);
        $storedValue = $storedConfig[$key] ?? '';
        $settings[$key] = is_string($environmentValue) && trim($environmentValue) !== ''
            ? trim($environmentValue)
            : (is_string($storedValue) ? trim($storedValue) : '');
    }

    return $settings;
}
