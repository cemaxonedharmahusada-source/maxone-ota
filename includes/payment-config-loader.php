<?php
declare(strict_types=1);

function maxone_payment_config_path(string $projectRoot): string
{
    $configDirectory = rtrim($projectRoot, '\\/') . DIRECTORY_SEPARATOR . 'config';
    $localConfig = $configDirectory . DIRECTORY_SEPARATOR . 'payment.php';
    $exampleConfig = $configDirectory . DIRECTORY_SEPARATOR . 'payment.example.php';
    $configPath = is_file($localConfig) ? $localConfig : $exampleConfig;

    if (!is_file($configPath) || !is_readable($configPath)) {
        throw new RuntimeException('File konfigurasi pembayaran tidak tersedia atau tidak dapat dibaca.');
    }

    return $configPath;
}

function maxone_load_payment_config(string $projectRoot): array
{
    global $pdo;

    $config = require maxone_payment_config_path($projectRoot);
    if (!is_array($config)) {
        throw new UnexpectedValueException('File konfigurasi pembayaran harus mengembalikan array.');
    }

    return $config;
}
