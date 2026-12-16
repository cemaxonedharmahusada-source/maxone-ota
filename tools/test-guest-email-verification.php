<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/guest-auth.php';

function guest_email_verification_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    'CREATE TABLE guest_accounts (
        id INTEGER PRIMARY KEY,
        full_name TEXT NULL,
        email TEXT NULL,
        phone TEXT NULL,
        address TEXT NULL,
        avatar_path TEXT NULL,
        email_verified_at TEXT NULL,
        phone_verified_at TEXT NULL,
        email_verification_token_hash TEXT NULL,
        email_verification_expires_at TEXT NULL,
        email_verification_sent_at TEXT NULL,
        email_verification_code_hash TEXT NULL,
        email_verification_code_expires_at TEXT NULL,
        email_verification_attempts INTEGER NOT NULL DEFAULT 0,
        email_verification_code_sent_at TEXT NULL,
        email_verification_send_count INTEGER NOT NULL DEFAULT 0,
        email_verification_send_window_started_at TEXT NULL
    )'
);
$pdo->exec(
    "INSERT INTO guest_accounts (id,email,full_name,phone,email_verified_at,phone_verified_at) VALUES
        (1,'guest@example.com','Guest One','+62 81234567890',NULL,NULL),
        (2,'expired@example.com','Guest Two','+62 81234567891',NULL,NULL),
        (3,'attempts@example.com','Guest Three','+62 81234567892',NULL,NULL),
        (4,'legacy@example.com','Guest Four','+62 81234567893',NULL,NULL),
        (5,'verified@example.com','Guest Five','+62 81234567894','2026-01-01 00:00:00',NULL)"
);

$otpIssuedAt = time();
$code = guest_auth_create_email_otp($pdo, 1);
guest_email_verification_assert(is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1, 'A six-digit email OTP should be issued.');
$storedCode = $pdo->query('SELECT email_verification_code_hash FROM guest_accounts WHERE id=1')->fetchColumn();
guest_email_verification_assert(
    is_string($storedCode) && password_verify($code, $storedCode),
    'Only a password hash of the low-entropy OTP should be stored.'
);
$expiryValue = $pdo->query('SELECT email_verification_code_expires_at FROM guest_accounts WHERE id=1')->fetchColumn();
$expiryRemaining = strtotime((string)$expiryValue . ' UTC') - $otpIssuedAt;
guest_email_verification_assert(
    $expiryRemaining >= 179 && $expiryRemaining <= 180,
    'Email OTPs should expire three minutes after issuance.'
);
$resendWait = guest_auth_email_otp_resend_wait($pdo, 1);
guest_email_verification_assert($resendWait > 0 && $resendWait <= 180, 'The resend cooldown should expose its remaining time.');
guest_email_verification_assert(guest_auth_create_email_otp($pdo, 1) === null, 'Email OTP resends should be throttled during the cooldown.');
$_SESSION['site_lang'] = 'id';
$emailContent = guest_auth_email_otp_content('123456');
guest_email_verification_assert(
    str_contains($emailContent['html'], '123456')
        && str_contains($emailContent['html'], '3 menit')
        && str_contains($emailContent['html'], '<table role="presentation"')
        && str_contains($emailContent['plain'], '3 menit'),
    'OTP emails should provide a styled HTML message and a three-minute plain-text fallback.'
);
unset($_SESSION['site_lang']);
guest_email_verification_assert(
    guest_auth_verify_email_otp($pdo, 'guest@example.com', $code === '999999' ? '000000' : '999999') === 'invalid',
    'An incorrect email OTP should be rejected.'
);
guest_email_verification_assert(
    guest_auth_verify_email_otp($pdo, 'guest@example.com', $code) === 'verified',
    'A correct unexpired email OTP should verify the account.'
);
guest_email_verification_assert(
    guest_auth_verify_email_otp($pdo, 'guest@example.com', $code) === 'already_verified',
    'A consumed email OTP should not be reusable.'
);

$expiredCode = guest_auth_create_email_otp($pdo, 2);
guest_email_verification_assert(is_string($expiredCode), 'An email OTP should be issued for the expiry test.');
$expiredAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 minute')->format('Y-m-d H:i:s');
$pdo->prepare(
    'UPDATE guest_accounts SET email_verification_code_expires_at=? WHERE id=2'
)->execute([$expiredAt]);
guest_email_verification_assert(
    guest_auth_verify_email_otp($pdo, 'expired@example.com', $expiredCode) === 'expired',
    'Expired email OTPs should be rejected.'
);
$legacySentAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-4 minutes')->format('Y-m-d H:i:s');
$legacyExpiry = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+6 minutes')->format('Y-m-d H:i:s');
$pdo->prepare(
    'UPDATE guest_accounts SET email_verification_code_hash=?, email_verification_code_sent_at=?,
        email_verification_code_expires_at=? WHERE id=2'
)->execute([password_hash($expiredCode, PASSWORD_DEFAULT), $legacySentAt, $legacyExpiry]);
guest_email_verification_assert(
    guest_auth_verify_email_otp($pdo, 'expired@example.com', $expiredCode) === 'expired',
    'Previously issued ten-minute OTPs should not remain valid beyond the new three-minute limit.'
);
$oldSentAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-181 seconds')->format('Y-m-d H:i:s');
$pdo->prepare('UPDATE guest_accounts SET email_verification_code_sent_at=? WHERE id=2')->execute([$oldSentAt]);
guest_email_verification_assert(
    guest_auth_email_otp_resend_wait($pdo, 2) === 0,
    'The resend cooldown should end after three minutes.'
);
guest_email_verification_assert(
    is_string(guest_auth_create_email_otp($pdo, 2)),
    'A new email OTP should be allowed after the three-minute resend cooldown.'
);

$attemptCode = guest_auth_create_email_otp($pdo, 3);
guest_email_verification_assert(is_string($attemptCode), 'An email OTP should be issued for the attempt limit test.');
for ($attempt = 0; $attempt < 5; $attempt++) {
    $wrongCode = $attemptCode === '999999' ? '000000' : '999999';
    $attemptResult = guest_auth_verify_email_otp($pdo, 'attempts@example.com', $wrongCode);
}
guest_email_verification_assert($attemptResult === 'attempt_limit', 'Email OTP attempts should be capped.');
guest_email_verification_assert(
    guest_auth_verify_email_otp($pdo, 'attempts@example.com', $attemptCode) === 'expired',
    'The email OTP should be invalidated after the attempt limit.'
);

$token = guest_auth_create_email_verification($pdo, 4);
guest_email_verification_assert(is_string($token) && preg_match('/^[a-f0-9]{64}$/D', $token) === 1, 'A strong verification token should be issued.');
$storedHash = $pdo->query('SELECT email_verification_token_hash FROM guest_accounts WHERE id = 4')->fetchColumn();
guest_email_verification_assert(is_string($storedHash) && hash_equals($storedHash, hash('sha256', $token)), 'Only the token hash should be stored.');
guest_email_verification_assert(guest_auth_email_verification_is_valid($pdo, $token), 'A newly issued token should be valid.');
guest_email_verification_assert(guest_auth_consume_email_verification($pdo, $token), 'A valid token should verify the account.');
guest_email_verification_assert(!guest_auth_email_verification_is_valid($pdo, $token), 'A consumed token should no longer be valid.');
guest_email_verification_assert(!guest_auth_consume_email_verification($pdo, $token), 'A consumed token should not be reusable.');

$expiredToken = bin2hex(random_bytes(32));
$expiredHash = hash('sha256', $expiredToken);
$expiredAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-1 minute')->format('Y-m-d H:i:s');
$pdo->prepare(
    'UPDATE guest_accounts SET email_verification_token_hash = ?, email_verification_expires_at = ? WHERE id = 2'
)->execute([$expiredHash, $expiredAt]);
guest_email_verification_assert(!guest_auth_email_verification_is_valid($pdo, $expiredToken), 'An expired token should not be valid.');
guest_email_verification_assert(!guest_auth_consume_email_verification($pdo, $expiredToken), 'An expired token should not verify the account.');

$_SESSION['guest_id'] = 5;
guest_email_verification_assert(
    is_array(guest_auth_current_user($pdo)),
    'A guest with a verified email should not need WhatsApp verification to use the account.'
);
unset($_SESSION['guest_id']);

$originalPublicUrl = getenv('MAXONE_PUBLIC_URL');
putenv('MAXONE_PUBLIC_URL=https://example.com/maxone');
guest_email_verification_assert(
    guest_auth_email_verification_url($token) === 'https://example.com/maxone/verify-email.php?token=' . $token,
    'Verification links should preserve the configured application path.'
);
putenv('MAXONE_PUBLIC_URL=http://example.com');
$rejectedInsecureUrl = false;
try {
    guest_auth_verification_base_url();
} catch (RuntimeException $exception) {
    $rejectedInsecureUrl = true;
}
guest_email_verification_assert($rejectedInsecureUrl, 'Public verification links must use HTTPS outside localhost.');
putenv($originalPublicUrl === false ? 'MAXONE_PUBLIC_URL' : 'MAXONE_PUBLIC_URL=' . $originalPublicUrl);

echo "Guest email verification tests passed.\n";
