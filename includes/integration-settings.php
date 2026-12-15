<?php
declare(strict_types=1);

function maxone_integration_column(string $section): string
{
    $columns = [
        'payment' => 'payment_config_encrypted',
        'channel' => 'channel_config_encrypted',
        'email' => 'email_config_encrypted',
        'whatsapp' => 'whatsapp_config_encrypted',
    ];
    if (!isset($columns[$section])) {
        throw new InvalidArgumentException('Jenis konfigurasi integrasi tidak dikenal.');
    }

    return $columns[$section];
}

function maxone_integration_key(bool $create): ?string
{
    $environmentKey = getenv('MAXONE_CONFIG_KEY');
    if ($environmentKey !== false && $environmentKey !== '') {
        $decoded = base64_decode($environmentKey, true);
        if (!is_string($decoded) || strlen($decoded) !== 32) {
            throw new RuntimeException('MAXONE_CONFIG_KEY harus berisi kunci 32-byte dalam format Base64.');
        }
        return $decoded;
    }

    $keyPath = dirname(__DIR__) . '/config/.integration-key';
    if (is_file($keyPath)) {
        $encodedKey = file_get_contents($keyPath);
        $decoded = is_string($encodedKey) ? base64_decode(trim($encodedKey), true) : false;
        if (!is_string($decoded) || strlen($decoded) !== 32) {
            throw new RuntimeException('Kunci enkripsi konfigurasi tidak valid. Periksa file config/.integration-key.');
        }
        return $decoded;
    }

    if (!$create) {
        return null;
    }
    if (!is_dir(dirname($keyPath)) || !is_writable(dirname($keyPath))) {
        throw new RuntimeException('Folder config harus dapat ditulis untuk membuat kunci enkripsi konfigurasi.');
    }

    $key = random_bytes(32);
    $handle = @fopen($keyPath, 'x');
    if ($handle === false) {
        if (is_file($keyPath)) {
            return maxone_integration_key(false);
        }
        throw new RuntimeException('Kunci enkripsi konfigurasi tidak dapat dibuat. Periksa izin folder config.');
    }

    $written = fwrite($handle, base64_encode($key));
    fclose($handle);
    if ($written === false || $written !== 44) {
        unlink($keyPath);
        throw new RuntimeException('Kunci enkripsi konfigurasi gagal ditulis dengan lengkap.');
    }

    return $key;
}

function maxone_encrypt_integration_config(array $config): string
{
    $key = maxone_integration_key(true);
    if ($key === null) {
        throw new RuntimeException('Kunci enkripsi konfigurasi tidak tersedia.');
    }

    $nonce = random_bytes(12);
    $tag = '';
    $ciphertext = openssl_encrypt(
        json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
        'aes-256-gcm',
        $key,
        OPENSSL_RAW_DATA,
        $nonce,
        $tag,
        '',
        16
    );
    if (!is_string($ciphertext)) {
        throw new RuntimeException('Konfigurasi integrasi tidak dapat dienkripsi.');
    }

    return json_encode([
        'version' => 1,
        'nonce' => base64_encode($nonce),
        'tag' => base64_encode($tag),
        'ciphertext' => base64_encode($ciphertext),
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
}

function maxone_decrypt_integration_config(?string $payload): array
{
    if ($payload === null || $payload === '') {
        return [];
    }

    $envelope = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($envelope) || ($envelope['version'] ?? null) !== 1) {
        throw new RuntimeException('Format konfigurasi integrasi tersimpan tidak valid.');
    }

    $nonce = base64_decode((string)($envelope['nonce'] ?? ''), true);
    $tag = base64_decode((string)($envelope['tag'] ?? ''), true);
    $ciphertext = base64_decode((string)($envelope['ciphertext'] ?? ''), true);
    if (!is_string($nonce) || strlen($nonce) !== 12 || !is_string($tag) || strlen($tag) !== 16 || !is_string($ciphertext)) {
        throw new RuntimeException('Data terenkripsi konfigurasi integrasi rusak.');
    }

    $key = maxone_integration_key(false);
    if ($key === null) {
        throw new RuntimeException('Kunci enkripsi tidak ditemukan. Pulihkan config/.integration-key dari backup atau atur MAXONE_CONFIG_KEY.');
    }
    $plaintext = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag);
    if (!is_string($plaintext)) {
        throw new RuntimeException('Konfigurasi integrasi tidak dapat dibuka. Kunci enkripsi mungkin berubah.');
    }

    $config = json_decode($plaintext, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($config)) {
        throw new RuntimeException('Isi konfigurasi integrasi tersimpan tidak valid.');
    }
    return $config;
}

function maxone_sanitize_integration_config(string $section, array $config): array
{
    return $config;
}

function maxone_load_integration_config(PDO $pdo, string $section): array
{
    $column = maxone_integration_column($section);
    $statement = $pdo->query('SELECT `' . $column . '` FROM integration_settings WHERE id=1');
    $payload = $statement->fetchColumn();
    return maxone_sanitize_integration_config(
        $section,
        maxone_decrypt_integration_config(is_string($payload) ? $payload : null)
    );
}

function maxone_save_integration_config(PDO $pdo, string $section, array $config): void
{
    $column = maxone_integration_column($section);
    $payload = maxone_encrypt_integration_config($config);
    $statement = $pdo->prepare(
        'INSERT INTO integration_settings (id, `' . $column . '`) VALUES (1, ?) '
        . 'ON DUPLICATE KEY UPDATE `' . $column . '`=VALUES(`' . $column . '`)'
    );
    $statement->execute([$payload]);
}
