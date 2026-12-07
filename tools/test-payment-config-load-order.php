<?php
declare(strict_types=1);

define('HB_APP', true);

$channelConfig = require dirname(__DIR__) . '/config/channel_manager.php';
$paymentConfig = require dirname(__DIR__) . '/config/payment.php';
if (array_key_exists('payment_method_types', $paymentConfig['doku'])) {
    throw new RuntimeException('DOKU payment methods must be controlled by Back Office settings.');
}

echo "Payment config load-order test passed." . PHP_EOL;
