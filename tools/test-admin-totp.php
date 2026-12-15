<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/admin-totp.php';

function admin_totp_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
admin_totp_test_assert(
    maxone_admin_totp_base32_decode($secret) === '12345678901234567890',
    'Base32 decoding should match the RFC test secret.'
);
admin_totp_test_assert(
    maxone_admin_totp_base32_encode('12345678901234567890') === $secret,
    'Base32 encoding should round-trip the RFC test secret.'
);
admin_totp_test_assert(
    maxone_admin_totp_code($secret, 59) === '287082',
    'TOTP should match the RFC 6238 SHA-1 test vector.'
);
admin_totp_test_assert(
    maxone_admin_totp_verify($secret, '287082', 59),
    'A valid code in the current time step should verify.'
);
admin_totp_test_assert(
    !maxone_admin_totp_verify($secret, '287083', 59),
    'An incorrect code should not verify.'
);
admin_totp_test_assert(
    maxone_admin_totp_provisioning_uri('admin.test', $secret)
        === 'otpauth://totp/MAXONE%3Aadmin.test?secret=' . $secret . '&issuer=MAXONE&algorithm=SHA1&digits=6&period=30',
    'Authenticator provisioning URI should contain the standard TOTP settings.'
);

putenv('ADMIN_TOTP_ENCRYPTION_KEY=' . str_repeat('a', 64));
$encrypted = maxone_admin_totp_encrypt($secret);
admin_totp_test_assert(
    maxone_admin_totp_decrypt($encrypted) === $secret,
    'Encrypted TOTP secrets should decrypt with the configured key.'
);

$tampered = substr($encrypted, 0, -1) . (substr($encrypted, -1) === 'A' ? 'B' : 'A');
$tamperRejected = false;
try {
    maxone_admin_totp_decrypt($tampered);
} catch (RuntimeException $e) {
    $tamperRejected = true;
}
admin_totp_test_assert($tamperRejected, 'Tampered encrypted secrets must be rejected.');

echo "Admin TOTP tests passed.\n";
