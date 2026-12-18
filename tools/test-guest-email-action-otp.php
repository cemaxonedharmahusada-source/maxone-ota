<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/guest-auth.php';

function guest_email_action_otp_assert(bool $condition, string $message): void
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
        email TEXT NOT NULL,
        email_verified_at TEXT NULL,
        password_hash TEXT NOT NULL
    )'
);
$pdo->exec(
    'CREATE TABLE guest_email_action_otps (
        guest_account_id INTEGER NOT NULL,
        purpose TEXT NOT NULL,
        code_hash TEXT NULL,
        expires_at TEXT NULL,
        sent_at TEXT NULL,
        attempts INTEGER NOT NULL DEFAULT 0,
        send_count INTEGER NOT NULL DEFAULT 0,
        send_window_started_at TEXT NULL,
        PRIMARY KEY (guest_account_id, purpose)
    )'
);
$pdo->exec(
    "INSERT INTO guest_accounts (id,email,email_verified_at,password_hash) VALUES
        (1,'verified@example.com','2026-01-01 00:00:00','" . password_hash('oldpassword', PASSWORD_DEFAULT) . "'),
        (2,'unverified@example.com',NULL,'" . password_hash('oldpassword', PASSWORD_DEFAULT) . "'),
        (3,'attempts@example.com','2026-01-01 00:00:00','" . password_hash('oldpassword', PASSWORD_DEFAULT) . "'),
        (4,'expired@example.com','2026-01-01 00:00:00','" . password_hash('oldpassword', PASSWORD_DEFAULT) . "'),
        (5,'profile-password@example.com','2026-01-01 00:00:00','" . password_hash('oldpassword', PASSWORD_DEFAULT) . "'),
        (6,'expired-password@example.com','2026-01-01 00:00:00','" . password_hash('oldpassword', PASSWORD_DEFAULT) . "'),
        (7,'daily-limit@example.com','2026-01-01 00:00:00','" . password_hash('oldpassword', PASSWORD_DEFAULT) . "')"
);

$_SESSION['site_lang'] = 'id';
guest_email_action_otp_assert(
    strpos(guest_auth_translate('password_reset_intro'), 'email akun') !== false
        && strpos(guest_auth_translate('password_reset_code_intro'), 'kode 6 digit') !== false
        && strpos(guest_auth_translate('password_reset_new_password_intro'), 'buat kata sandi baru') !== false
        && strpos(guest_auth_translate('password_reset_success'), 'Silakan masuk') !== false
        && strpos(guest_auth_translate('password_reset_email_not_registered'), 'belum terdaftar') !== false
        && strpos(guest_auth_translate('password_reset_resend_limited'), '{time}') !== false
        && guest_auth_translate('password_reset_back') === 'Kembali',
    'Password reset instructions and success notice must match each flow step.'
);

$code = guest_auth_create_email_action_otp($pdo, 1, 'password_reset');
guest_email_action_otp_assert(
    is_string($code) && preg_match('/^[0-9]{6}$/D', $code) === 1,
    'A password reset should issue a six-digit OTP for verified accounts.'
);
$storedHash = $pdo->query(
    "SELECT code_hash FROM guest_email_action_otps WHERE guest_account_id=1 AND purpose='password_reset'"
)->fetchColumn();
guest_email_action_otp_assert(
    is_string($storedHash) && password_verify($code, $storedHash),
    'The action OTP must be stored as a password hash.'
);
$waitSeconds = guest_auth_email_action_otp_resend_wait($pdo, 1, 'password_reset');
guest_email_action_otp_assert(
    guest_auth_email_action_otp_lifetime_seconds('password_reset') === 90
        && $waitSeconds > 0
        && $waitSeconds <= 90,
    'Password reset OTPs must have a 90-second lifetime and resend cooldown.'
);
$dailyLimitCode = guest_auth_create_email_action_otp($pdo, 7, 'password_reset');
$dailyLimitWindowStart = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
$pdo->prepare(
    "UPDATE guest_email_action_otps
     SET send_count=5, send_window_started_at=?
     WHERE guest_account_id=7 AND purpose='password_reset'"
)->execute([$dailyLimitWindowStart]);
$dailyLimitWait = guest_auth_email_action_otp_resend_wait($pdo, 7, 'password_reset');
guest_email_action_otp_assert(
    is_string($dailyLimitCode)
        && $dailyLimitWait > 86300
        && $dailyLimitWait <= 86400
        && guest_auth_create_email_action_otp($pdo, 7, 'password_reset') === null,
    'An account at its daily OTP limit must retain and report the remaining cooldown.'
);
$failedDeliveryCode = $code;
guest_email_action_otp_assert(
    guest_auth_clear_failed_email_action_otp($pdo, 1, 'password_reset', $failedDeliveryCode)
        && guest_auth_email_action_otp_resend_wait($pdo, 1, 'password_reset') === 0,
    'A failed OTP email delivery must clear the unusable code and its cooldown.'
);
$code = guest_auth_create_email_action_otp($pdo, 1, 'password_reset');
guest_email_action_otp_assert(
    is_string($code)
        && !guest_auth_clear_failed_email_action_otp($pdo, 1, 'password_reset', $failedDeliveryCode)
        && guest_auth_email_action_otp_resend_wait($pdo, 1, 'password_reset') > 0,
    'A delayed delivery failure must not invalidate a newer OTP.'
);
guest_email_action_otp_assert(
    strpos(guest_auth_email_otp_content($code, 'password_reset')['plain'], '90 detik') !== false,
    'Password reset email must state the 90-second OTP lifetime.'
);
guest_email_action_otp_assert(
    guest_auth_email_action_otp_lifetime_seconds('profile_email_change') === 180
        && strpos(guest_auth_email_otp_content($code, 'profile_email_change')['plain'], '3 menit') !== false,
    'Profile email-change OTPs must retain their three-minute lifetime.'
);
guest_email_action_otp_assert(
    guest_auth_create_email_action_otp($pdo, 1, 'password_reset') === null,
    'An action OTP must not be reissued during its cooldown.'
);
guest_email_action_otp_assert(
    guest_auth_create_email_action_otp($pdo, 2, 'password_reset') === null,
    'An action OTP must not be issued to an unverified account.'
);
guest_email_action_otp_assert(
    guest_auth_create_email_action_otp($pdo, 999, 'password_reset') === null
        && (int)$pdo->query(
            "SELECT COUNT(*) FROM guest_email_action_otps WHERE guest_account_id=999 AND purpose='password_reset'"
        )->fetchColumn() === 0,
    'An action OTP must not be stored for an unregistered account.'
);

$oldPasswordHash = $pdo->query('SELECT password_hash FROM guest_accounts WHERE id=1')->fetchColumn();
guest_email_action_otp_assert(
    guest_auth_complete_password_reset($pdo, 1, $code, 'short') === 'invalid_password',
    'A password reset must reject a password shorter than eight characters.'
);
guest_email_action_otp_assert(
    $pdo->query('SELECT password_hash FROM guest_accounts WHERE id=1')->fetchColumn() === $oldPasswordHash,
    'A rejected password must not change the stored password.'
);
$wrongCode = $code === '999999' ? '000000' : '999999';
guest_email_action_otp_assert(
    guest_auth_complete_password_reset($pdo, 1, $wrongCode, 'newpassword123') === 'invalid',
    'An incorrect action OTP should be rejected.'
);
guest_email_action_otp_assert(
    guest_auth_complete_password_reset($pdo, 1, $code, 'newpassword123') === 'verified',
    'A correct, unexpired action OTP should update the account password.'
);
guest_email_action_otp_assert(
    guest_auth_email_action_otp_resend_wait($pdo, 1, 'password_reset') === 0,
    'A successfully verified password-reset OTP should clear its resend cooldown.'
);
guest_email_action_otp_assert(
    password_verify(
        'newpassword123',
        (string)$pdo->query('SELECT password_hash FROM guest_accounts WHERE id=1')->fetchColumn()
    ),
    'A successful reset must save the new password hash.'
);
guest_email_action_otp_assert(
    guest_auth_complete_password_reset($pdo, 1, $code, 'anotherpassword') === 'expired',
    'A consumed action OTP should not be reusable.'
);
guest_email_action_otp_assert(
    is_string(guest_auth_create_email_action_otp($pdo, 1, 'password_reset')),
    'A guest returning to the email step after verification should be able to request a fresh OTP.'
);

$profilePasswordCode = guest_auth_create_email_action_otp($pdo, 5, 'password_reset');
guest_email_action_otp_assert(is_string($profilePasswordCode), 'A profile password-change OTP should be issued.');
guest_email_action_otp_assert(
    guest_auth_verify_email_action_otp($pdo, 5, 'password_reset', $profilePasswordCode) === 'verified',
    'A profile password-change OTP should verify before showing new password fields.'
);
guest_email_action_otp_assert(
    guest_auth_update_password($pdo, 5, 'profilepassword123'),
    'A verified profile password change should save the new password.'
);
guest_email_action_otp_assert(
    password_verify(
        'profilepassword123',
        (string)$pdo->query('SELECT password_hash FROM guest_accounts WHERE id=5')->fetchColumn()
    ),
    'A profile password change should store the new password hash after OTP verification.'
);

$attemptCode = guest_auth_create_email_action_otp($pdo, 3, 'password_reset');
guest_email_action_otp_assert(is_string($attemptCode), 'A test OTP should be issued for attempt limiting.');
$wrongAttemptCode = $attemptCode === '999999' ? '000000' : '999999';
for ($attempt = 0; $attempt < 5; $attempt++) {
    guest_auth_verify_email_action_otp($pdo, 3, 'password_reset', $wrongAttemptCode);
}
guest_email_action_otp_assert(
    guest_auth_verify_email_action_otp($pdo, 3, 'password_reset', $attemptCode) === 'expired',
    'An OTP must be invalidated after five unsuccessful attempts.'
);

$expiredCode = guest_auth_create_email_action_otp($pdo, 4, 'profile_email_change');
guest_email_action_otp_assert(is_string($expiredCode), 'A profile email-change OTP should be issued.');
$sentAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-181 seconds')->format('Y-m-d H:i:s');
$expiry = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+3 minutes')->format('Y-m-d H:i:s');
$pdo->prepare(
    "UPDATE guest_email_action_otps SET sent_at=?, expires_at=? WHERE guest_account_id=4 AND purpose='profile_email_change'"
)->execute([$sentAt, $expiry]);
guest_email_action_otp_assert(
    guest_auth_verify_email_action_otp($pdo, 4, 'profile_email_change', $expiredCode) === 'expired',
    'An OTP should never remain valid beyond three minutes from send time.'
);

$expiredPasswordCode = guest_auth_create_email_action_otp($pdo, 6, 'password_reset');
guest_email_action_otp_assert(is_string($expiredPasswordCode), 'A password reset OTP should be issued for expiry testing.');
$sentAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('-91 seconds')->format('Y-m-d H:i:s');
$expiry = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->modify('+3 minutes')->format('Y-m-d H:i:s');
$pdo->prepare(
    "UPDATE guest_email_action_otps SET sent_at=?, expires_at=? WHERE guest_account_id=6 AND purpose='password_reset'"
)->execute([$sentAt, $expiry]);
guest_email_action_otp_assert(
    guest_auth_verify_email_action_otp($pdo, 6, 'password_reset', $expiredPasswordCode) === 'expired',
    'A password reset OTP must expire after 90 seconds even if its stored expiry is later.'
);

echo "Guest email action OTP tests passed.\n";
