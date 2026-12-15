<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/whatsapp-otp.php';
require_once dirname(__DIR__) . '/includes/guest-auth.php';

function guest_whatsapp_otp_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$configuration = maxone_whatsapp_otp_configuration([
    'META_WHATSAPP_API_VERSION' => 'v27.0',
    'META_WHATSAPP_PHONE_NUMBER_ID' => '123456789012345',
    'META_WHATSAPP_ACCESS_TOKEN' => 'test-token',
    'META_WHATSAPP_TEMPLATE_NAME' => 'maxone_guest_whatsapp_otp',
    'META_WHATSAPP_TEMPLATE_LANGUAGE' => 'id',
]);
$payload = maxone_whatsapp_otp_payload($configuration, '+62 (812) 3456-7890', '004219');
guest_whatsapp_otp_assert($payload['to'] === '6281234567890', 'Phone numbers should be sent to Meta in international digits-only format.');
guest_whatsapp_otp_assert(
    $payload['template']['components'][0]['parameters'][0]['text'] === '004219'
        && $payload['template']['components'][1]['parameters'][0]['text'] === '004219',
    'Authentication template body and copy-code button should receive the same OTP.'
);

$invalidConfigurationRejected = false;
try {
    maxone_whatsapp_otp_configuration(['META_WHATSAPP_API_VERSION' => 'not-a-version']);
} catch (RuntimeException $exception) {
    $invalidConfigurationRejected = true;
}
guest_whatsapp_otp_assert($invalidConfigurationRejected, 'Incomplete Meta credentials should not be considered configured.');

$invalidPhoneRejected = false;
try {
    maxone_whatsapp_otp_payload($configuration, '123', '004219');
} catch (InvalidArgumentException $exception) {
    $invalidPhoneRejected = true;
}
guest_whatsapp_otp_assert($invalidPhoneRejected, 'A short recipient phone number should be rejected.');
guest_whatsapp_otp_assert(
    guest_auth_compose_phone('+62', '0812-3456-7890') === '+62 81234567890',
    'Local trunk prefixes should be removed when composing the international phone number.'
);
guest_whatsapp_otp_assert(
    guest_auth_compose_phone('+62', '123') === null,
    'Phone numbers that are too short for international delivery should be rejected.'
);

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    'CREATE TABLE guest_accounts (
        id INTEGER PRIMARY KEY,
        email TEXT NOT NULL UNIQUE,
        phone TEXT NOT NULL,
        phone_whatsapp_opted_in_at TEXT NULL,
        phone_verified_at TEXT NULL,
        phone_verification_code_hash TEXT NULL,
        phone_verification_expires_at TEXT NULL,
        phone_verification_sent_at TEXT NULL,
        phone_verification_attempts INTEGER NOT NULL DEFAULT 0,
        phone_verification_send_count INTEGER NOT NULL DEFAULT 0,
        phone_verification_send_window_started_at TEXT NULL
    )'
);
$pdo->exec(
    "INSERT INTO guest_accounts (id, email, phone, phone_whatsapp_opted_in_at)
     VALUES (1, 'guest@example.com', '+62 81234567890', '2026-01-01 00:00:00'),
            (2, 'no-consent@example.com', '+62 81234567891', NULL),
            (3, 'attempts@example.com', '+62 81234567892', '2026-01-01 00:00:00')"
);

$otp = maxone_guest_create_phone_otp($pdo, 1);
guest_whatsapp_otp_assert(is_string($otp) && preg_match('/^[0-9]{6}$/D', $otp) === 1, 'A six-digit OTP should be issued.');
$stored = $pdo->query('SELECT phone_verification_code_hash, phone_verification_expires_at FROM guest_accounts WHERE id=1')->fetch(PDO::FETCH_ASSOC);
guest_whatsapp_otp_assert(
    is_array($stored)
        && is_string($stored['phone_verification_code_hash'])
        && password_verify($otp, $stored['phone_verification_code_hash']),
    'Only a password hash of the issued OTP should be stored.'
);
guest_whatsapp_otp_assert(maxone_guest_create_phone_otp($pdo, 1) === null, 'A resend should be throttled during the cooldown.');
guest_whatsapp_otp_assert(
    maxone_guest_verify_phone_otp($pdo, 'guest@example.com', $otp) === 'verified',
    'A correct unexpired OTP should verify the phone.'
);
guest_whatsapp_otp_assert(
    maxone_guest_verify_phone_otp($pdo, 'guest@example.com', $otp) === 'already_verified',
    'A consumed OTP should not be reusable.'
);
guest_whatsapp_otp_assert(maxone_guest_create_phone_otp($pdo, 2) === null, 'An OTP must not be issued without recorded WhatsApp consent.');

$limitedOtp = maxone_guest_create_phone_otp($pdo, 3);
guest_whatsapp_otp_assert(is_string($limitedOtp), 'The attempts-limit account should receive a test code.');
for ($attempt = 0; $attempt < 5; $attempt++) {
    $result = maxone_guest_verify_phone_otp($pdo, 'attempts@example.com', '999999');
}
guest_whatsapp_otp_assert($result === 'attempt_limit', 'Five wrong OTP attempts should be capped.');

$pdo->exec(
    "UPDATE guest_accounts SET phone_verification_expires_at='2000-01-01 00:00:00' WHERE id=3"
);
guest_whatsapp_otp_assert(
    maxone_guest_verify_phone_otp($pdo, 'attempts@example.com', $limitedOtp) === 'expired',
    'Expired OTPs should be rejected.'
);

$pdo->exec(
    "INSERT INTO guest_accounts (id, email, phone, phone_whatsapp_opted_in_at)
     VALUES (4, 'daily-limit@example.com', '+62 81234567893', '2026-01-01 00:00:00')"
);
for ($send = 0; $send < 5; $send++) {
    guest_whatsapp_otp_assert(
        is_string(maxone_guest_create_phone_otp($pdo, 4)),
        'An account should be able to request up to five codes in a rolling day.'
    );
    $pdo->exec("UPDATE guest_accounts SET phone_verification_sent_at='2000-01-01 00:00:00' WHERE id=4");
}
guest_whatsapp_otp_assert(
    maxone_guest_create_phone_otp($pdo, 4) === null,
    'An account should not be able to request more than five codes in a rolling day.'
);

$recentSend = gmdate('Y-m-d H:i:s');
$phoneInsert = $pdo->prepare(
    'INSERT INTO guest_accounts
        (id, email, phone, phone_whatsapp_opted_in_at, phone_verification_sent_at)
     VALUES (?, ?, ?, ?, ?)'
);
for ($accountId = 5; $accountId < 10; $accountId++) {
    $phoneInsert->execute([
        $accountId,
        'shared-phone-' . $accountId . '@example.com',
        $accountId % 2 === 0 ? '+62 812-9999-0000' : '+6281299990000',
        '2026-01-01 00:00:00',
        $recentSend,
    ]);
}
$phoneInsert->execute([10, 'shared-phone-target@example.com', '+62 812 9999 0000', '2026-01-01 00:00:00', null]);
guest_whatsapp_otp_assert(
    maxone_guest_create_phone_otp($pdo, 10) === null,
    'A phone number should be capped across multiple guest accounts.'
);

echo "Guest WhatsApp OTP tests passed.\n";
