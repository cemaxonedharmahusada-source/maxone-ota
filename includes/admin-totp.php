<?php
declare(strict_types=1);

function maxone_admin_totp_base32_encode(string $value): string
{
    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buffer = 0;
    $bits = 0;
    $encoded = '';

    foreach (unpack('C*', $value) as $byte) {
        $buffer = ($buffer << 8) | $byte;
        $bits += 8;
        while ($bits >= 5) {
            $bits -= 5;
            $encoded .= $alphabet[($buffer >> $bits) & 31];
            $buffer &= (1 << $bits) - 1;
        }
    }

    if ($bits > 0) {
        $encoded .= $alphabet[($buffer << (5 - $bits)) & 31];
    }

    return $encoded;
}

function maxone_admin_totp_base32_decode(string $value): string
{
    $value = strtoupper(rtrim(str_replace(' ', '', $value), '='));
    if ($value === '' || !preg_match('/^[A-Z2-7]+$/D', $value)) {
        throw new RuntimeException('Secret TOTP tidak valid.');
    }

    $alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    $buffer = 0;
    $bits = 0;
    $decoded = '';

    foreach (str_split($value) as $character) {
        $buffer = ($buffer << 5) | strpos($alphabet, $character);
        $bits += 5;
        if ($bits >= 8) {
            $bits -= 8;
            $decoded .= chr(($buffer >> $bits) & 255);
            $buffer &= (1 << $bits) - 1;
        }
    }

    return $decoded;
}

function maxone_admin_totp_generate_secret(): string
{
    return maxone_admin_totp_base32_encode(random_bytes(20));
}

function maxone_admin_totp_code(string $secret, ?int $timestamp = null): string
{
    $key = maxone_admin_totp_base32_decode($secret);
    $counter = intdiv($timestamp ?? time(), 30);
    $counterBytes = pack('N2', ($counter >> 32) & 0x7fffffff, $counter & 0xffffffff);
    $hash = hash_hmac('sha1', $counterBytes, $key, true);
    $offset = ord($hash[19]) & 0x0f;
    $binary = ((ord($hash[$offset]) & 0x7f) << 24)
        | ((ord($hash[$offset + 1]) & 0xff) << 16)
        | ((ord($hash[$offset + 2]) & 0xff) << 8)
        | (ord($hash[$offset + 3]) & 0xff);

    return str_pad((string)($binary % 1000000), 6, '0', STR_PAD_LEFT);
}

function maxone_admin_totp_verify(string $secret, string $code, ?int $timestamp = null): bool
{
    if (!preg_match('/^\d{6}$/D', $code)) {
        return false;
    }

    $timestamp = $timestamp ?? time();
    foreach ([-1, 0, 1] as $window) {
        if (hash_equals(maxone_admin_totp_code($secret, $timestamp + ($window * 30)), $code)) {
            return true;
        }
    }

    return false;
}

function maxone_admin_totp_encryption_key(): string
{
    $secret = getenv('ADMIN_TOTP_ENCRYPTION_KEY');
    if (!is_string($secret) || strlen($secret) < 32) {
        throw new RuntimeException('ADMIN_TOTP_ENCRYPTION_KEY harus diatur dengan nilai acak minimal 32 karakter.');
    }

    return hash('sha256', $secret, true);
}

function maxone_admin_totp_encrypt(string $secret): string
{
    $key = maxone_admin_totp_encryption_key();
    $iv = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt($secret, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
    if (!is_string($ciphertext)) {
        throw new RuntimeException('Secret TOTP tidak dapat dienkripsi.');
    }

    return 'v1:' . base64_encode($iv . $tag . $ciphertext);
}

function maxone_admin_totp_decrypt(string $encrypted): string
{
    $key = maxone_admin_totp_encryption_key();
    if (strpos($encrypted, 'v1:') !== 0) {
        throw new RuntimeException('Format secret TOTP tidak dikenal.');
    }

    $payload = base64_decode(substr($encrypted, 3), true);
    if (!is_string($payload) || strlen($payload) < 29) {
        throw new RuntimeException('Secret TOTP tersimpan tidak valid.');
    }

    $secret = openssl_decrypt(substr($payload, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA, substr($payload, 0, 12), substr($payload, 12, 16));
    if (!is_string($secret)) {
        throw new RuntimeException('Secret TOTP tidak dapat dibuka. Periksa ADMIN_TOTP_ENCRYPTION_KEY.');
    }

    return $secret;
}

function maxone_admin_totp_reset(PDO $pdo, int $adminId): void
{
    if ($adminId < 1) {
        throw new InvalidArgumentException('ID admin untuk reset TOTP tidak valid.');
    }

    $reset = $pdo->prepare(
        'UPDATE admins
         SET totp_secret_encrypted=NULL, totp_enabled_at=NULL,
             totp_failed_attempts=0, totp_locked_until=NULL
         WHERE id=?'
    );
    $reset->execute([$adminId]);
}

function maxone_admin_totp_provisioning_uri(string $username, string $secret): string
{
    $issuer = 'MAXONE';
    $label = rawurlencode($issuer . ':' . $username);
    $query = http_build_query([
        'secret' => $secret,
        'issuer' => $issuer,
        'algorithm' => 'SHA1',
        'digits' => 6,
        'period' => 30,
    ], '', '&', PHP_QUERY_RFC3986);

    return 'otpauth://totp/' . $label . '?' . $query;
}

