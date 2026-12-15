<?php
declare(strict_types=1);

require_once __DIR__ . '/integration-settings.php';

function maxone_whatsapp_otp_settings(PDO $pdo): array
{
    return maxone_whatsapp_otp_resolve_settings(maxone_load_integration_config($pdo, 'whatsapp'));
}

function maxone_whatsapp_otp_resolve_settings(array $storedConfig): array
{
    $keys = [
        'META_WHATSAPP_API_VERSION',
        'META_WHATSAPP_PHONE_NUMBER_ID',
        'META_WHATSAPP_ACCESS_TOKEN',
        'META_WHATSAPP_TEMPLATE_NAME',
        'META_WHATSAPP_TEMPLATE_LANGUAGE',
    ];
    $settings = [];
    foreach ($keys as $key) {
        $value = $storedConfig[$key] ?? '';
        $settings[$key] = is_string($value) ? trim($value) : '';
    }

    return $settings;
}

function maxone_whatsapp_otp_configuration(array $settings): array
{
    $apiVersion = (string)($settings['META_WHATSAPP_API_VERSION'] ?? '');
    $phoneNumberId = (string)($settings['META_WHATSAPP_PHONE_NUMBER_ID'] ?? '');
    $accessToken = (string)($settings['META_WHATSAPP_ACCESS_TOKEN'] ?? '');
    $templateName = (string)($settings['META_WHATSAPP_TEMPLATE_NAME'] ?? '');
    $templateLanguage = (string)($settings['META_WHATSAPP_TEMPLATE_LANGUAGE'] ?? '');

    if (preg_match('/^v[0-9]{1,2}\.[0-9]+$/D', $apiVersion) !== 1
        || preg_match('/^[0-9]{5,30}$/D', $phoneNumberId) !== 1
        || $accessToken === ''
        || strlen($accessToken) > 8192
        || preg_match('/^[a-z0-9_]{1,512}$/D', $templateName) !== 1
        || preg_match('/^[a-z]{2,3}(?:_[A-Z]{2})?$/D', $templateLanguage) !== 1) {
        throw new RuntimeException('Konfigurasi Meta WhatsApp OTP belum lengkap atau tidak valid.');
    }

    return [
        'api_version' => $apiVersion,
        'phone_number_id' => $phoneNumberId,
        'access_token' => $accessToken,
        'template_name' => $templateName,
        'template_language' => $templateLanguage,
    ];
}

function maxone_whatsapp_otp_payload(array $configuration, string $recipientPhone, string $code): array
{
    if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
        throw new InvalidArgumentException('WhatsApp verification code must contain six digits.');
    }
    $recipient = preg_replace('/[^0-9]/', '', $recipientPhone);
    if (!is_string($recipient) || preg_match('/^[1-9][0-9]{7,14}$/D', $recipient) !== 1) {
        throw new InvalidArgumentException('WhatsApp recipient must be a valid international phone number.');
    }

    return [
        'messaging_product' => 'whatsapp',
        'to' => $recipient,
        'type' => 'template',
        'template' => [
            'name' => $configuration['template_name'],
            'language' => ['code' => $configuration['template_language']],
            'components' => [
                [
                    'type' => 'body',
                    'parameters' => [
                        ['type' => 'text', 'text' => $code],
                    ],
                ],
                [
                    'type' => 'button',
                    'sub_type' => 'url',
                    'index' => '0',
                    'parameters' => [
                        ['type' => 'text', 'text' => $code],
                    ],
                ],
            ],
        ],
    ];
}

function maxone_whatsapp_send_otp(PDO $pdo, string $recipientPhone, string $code): void
{
    if (!function_exists('curl_init')) {
        throw new RuntimeException('Ekstensi PHP cURL diperlukan untuk mengirim OTP WhatsApp.');
    }

    $configuration = maxone_whatsapp_otp_configuration(maxone_whatsapp_otp_settings($pdo));
    $payload = maxone_whatsapp_otp_payload($configuration, $recipientPhone, $code);
    $endpoint = 'https://graph.facebook.com/' . $configuration['api_version']
        . '/' . $configuration['phone_number_id'] . '/messages';
    $jsonPayload = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $handle = curl_init($endpoint);
    if ($handle === false) {
        throw new RuntimeException('Koneksi Meta WhatsApp tidak dapat disiapkan.');
    }

    try {
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $configuration['access_token'],
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_POSTFIELDS => $jsonPayload,
        ]);
        $response = curl_exec($handle);
        $httpStatus = (int)curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if (!is_string($response)) {
            error_log('Meta WhatsApp OTP request failed at the transport layer: ' . curl_error($handle));
            throw new RuntimeException('OTP WhatsApp tidak dapat dikirim. Coba lagi nanti.');
        }

        $responseBody = json_decode($response, true);
        $messageId = is_array($responseBody) && is_array($responseBody['messages'] ?? null)
            ? ($responseBody['messages'][0]['id'] ?? null)
            : null;
        if ($httpStatus < 200 || $httpStatus >= 300 || !is_string($messageId) || $messageId === '') {
            $providerCode = is_array($responseBody) && is_array($responseBody['error'] ?? null)
                ? (string)($responseBody['error']['code'] ?? 'unknown')
                : 'unknown';
            error_log('Meta WhatsApp OTP was rejected with HTTP ' . $httpStatus . ' and provider code ' . $providerCode . '.');
            throw new RuntimeException('OTP WhatsApp tidak dapat dikirim. Periksa konfigurasi dan template Meta.');
        }
    } finally {
        curl_close($handle);
    }
}

function maxone_guest_create_phone_otp(PDO $pdo, int $guestId): ?string
{
    $accountQuery = $pdo->prepare(
        'SELECT phone, phone_verified_at, phone_whatsapp_opted_in_at,
                phone_verification_sent_at, phone_verification_send_count,
                phone_verification_send_window_started_at
         FROM guest_accounts WHERE id=? LIMIT 1'
    );
    $accountQuery->execute([$guestId]);
    $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
    if (!is_array($account) || $account['phone_verified_at'] !== null || $account['phone_whatsapp_opted_in_at'] === null) {
        return null;
    }

    $now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
    $cutoff = $now->modify('-60 seconds');
    $windowStart = $account['phone_verification_send_window_started_at'] ?? null;
    $sendCount = (int)($account['phone_verification_send_count'] ?? 0);
    if (is_string($windowStart) && $windowStart !== '') {
        $windowDate = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $windowStart, new DateTimeZone('UTC'));
        if ($windowDate === false) {
            throw new RuntimeException('Waktu batas kirim OTP WhatsApp tersimpan tidak valid.');
        }
        if ($windowDate > $now->modify('-24 hours') && $sendCount >= 5) {
            return null;
        }
    }

    $lastSentAt = $account['phone_verification_sent_at'] ?? null;
    if (is_string($lastSentAt) && $lastSentAt !== '') {
        $lastSent = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $lastSentAt, new DateTimeZone('UTC'));
        if ($lastSent === false) {
            throw new RuntimeException('Waktu kirim OTP WhatsApp tersimpan tidak valid.');
        }
        if ($lastSent > $cutoff) {
            return null;
        }
    }

    $recipientDigits = preg_replace('/\D/', '', (string)$account['phone']);
    $recentPhoneQuery = $pdo->prepare(
        'SELECT phone FROM guest_accounts
         WHERE id<>? AND phone_verification_sent_at>=?'
    );
    $recentPhoneQuery->execute([
        $guestId,
        $now->modify('-24 hours')->format('Y-m-d H:i:s'),
    ]);
    $recentPhoneSends = 0;
    foreach ($recentPhoneQuery->fetchAll(PDO::FETCH_COLUMN) as $recentPhone) {
        $recentDigits = preg_replace('/\D/', '', (string)$recentPhone);
        if (is_string($recipientDigits) && $recipientDigits !== '' && $recentDigits === $recipientDigits) {
            $recentPhoneSends++;
            if ($recentPhoneSends >= 5) {
                return null;
            }
        }
    }

    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $codeHash = password_hash($code, PASSWORD_DEFAULT);
    $statement = $pdo->prepare(
        'UPDATE guest_accounts
         SET phone_verification_code_hash=?, phone_verification_expires_at=?,
             phone_verification_sent_at=?, phone_verification_attempts=0,
             phone_verification_send_count=CASE WHEN phone_verification_send_window_started_at IS NULL
                 OR phone_verification_send_window_started_at<=? THEN 1 ELSE phone_verification_send_count+1 END,
             phone_verification_send_window_started_at=CASE WHEN phone_verification_send_window_started_at IS NULL
                 OR phone_verification_send_window_started_at<=? THEN ? ELSE phone_verification_send_window_started_at END
         WHERE id=? AND phone_verified_at IS NULL
           AND phone_whatsapp_opted_in_at IS NOT NULL
           AND (phone_verification_send_window_started_at IS NULL
                OR phone_verification_send_window_started_at<=? OR phone_verification_send_count<5)
           AND (phone_verification_sent_at IS NULL OR phone_verification_sent_at<=?)'
    );
    $statement->execute([
        $codeHash,
        $now->modify('+10 minutes')->format('Y-m-d H:i:s'),
        $now->format('Y-m-d H:i:s'),
        $now->modify('-24 hours')->format('Y-m-d H:i:s'),
        $now->modify('-24 hours')->format('Y-m-d H:i:s'),
        $now->format('Y-m-d H:i:s'),
        $guestId,
        $now->modify('-24 hours')->format('Y-m-d H:i:s'),
        $cutoff->format('Y-m-d H:i:s'),
    ]);

    return $statement->rowCount() === 1 ? $code : null;
}

function maxone_guest_verify_phone_otp(PDO $pdo, string $email, string $code): string
{
    if (preg_match('/^[0-9]{6}$/D', $code) !== 1) {
        return 'invalid';
    }

    $accountQuery = $pdo->prepare(
        'SELECT id, phone_verified_at, phone_verification_code_hash,
                phone_verification_expires_at, phone_verification_attempts
         FROM guest_accounts WHERE email=? LIMIT 1'
    );
    $accountQuery->execute([$email]);
    $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
    if (!is_array($account)) {
        return 'invalid';
    }
    if ($account['phone_verified_at'] !== null) {
        return 'already_verified';
    }
    if (!is_string($account['phone_verification_code_hash'] ?? null)
        || !is_string($account['phone_verification_expires_at'] ?? null)) {
        return 'expired';
    }

    $now = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    if ($account['phone_verification_expires_at'] <= $now) {
        return 'expired';
    }
    if ((int)$account['phone_verification_attempts'] >= 5) {
        return 'attempt_limit';
    }

    $incrementQuery = $pdo->prepare(
        'UPDATE guest_accounts SET phone_verification_attempts=phone_verification_attempts+1
         WHERE id=? AND phone_verified_at IS NULL AND phone_verification_expires_at>?
           AND phone_verification_attempts<5'
    );
    $incrementQuery->execute([(int)$account['id'], $now]);
    if ($incrementQuery->rowCount() !== 1) {
        return 'attempt_limit';
    }

    if (!password_verify($code, $account['phone_verification_code_hash'])) {
        $attemptQuery = $pdo->prepare('SELECT phone_verification_attempts FROM guest_accounts WHERE id=?');
        $attemptQuery->execute([(int)$account['id']]);
        return (int)$attemptQuery->fetchColumn() >= 5 ? 'attempt_limit' : 'invalid';
    }

    $verifiedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    $consumeQuery = $pdo->prepare(
        'UPDATE guest_accounts
         SET phone_verified_at=?, phone_verification_code_hash=NULL,
             phone_verification_expires_at=NULL, phone_verification_sent_at=NULL,
             phone_verification_attempts=0, phone_verification_send_count=0,
             phone_verification_send_window_started_at=NULL
         WHERE id=? AND phone_verified_at IS NULL AND phone_verification_expires_at>?
           AND phone_verification_code_hash=?'
    );
    $consumeQuery->execute([
        $verifiedAt,
        (int)$account['id'],
        $verifiedAt,
        $account['phone_verification_code_hash'],
    ]);
    return $consumeQuery->rowCount() === 1 ? 'verified' : 'expired';
}
