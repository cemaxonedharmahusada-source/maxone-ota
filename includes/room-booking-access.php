<?php
declare(strict_types=1);

function maxone_room_booking_access_token(string $invoice, ?PDO $pdo = null): string
{
    $key = getenv('MAXONE_BOOKING_LINK_KEY');
    if ((!is_string($key) || $key === '') && $pdo instanceof PDO) {
        require_once __DIR__ . '/email-settings.php';
        $key = maxone_email_settings($pdo)['MAXONE_BOOKING_LINK_KEY'];
    }
    if (!is_string($key) || strlen($key) < 32) {
        throw new RuntimeException('MAXONE_BOOKING_LINK_KEY must contain at least 32 characters.');
    }

    return hash_hmac('sha256', 'room-booking-access:' . $invoice, $key);
}

function maxone_room_booking_access_matches(array $booking, string $token): bool
{
    $storedHash = $booking['guest_access_token_hash'] ?? null;
    return preg_match('/^[a-f0-9]{64}$/D', $token) === 1
        && is_string($storedHash)
        && preg_match('/^[a-f0-9]{64}$/D', $storedHash) === 1
        && hash_equals($storedHash, hash('sha256', $token));
}

function maxone_room_booking_status_url(string $invoice, ?string $token): string
{
    $url = 'room-payment-status.php?invoice=' . rawurlencode($invoice);
    return $token === null ? $url : $url . '&access=' . rawurlencode($token);
}

function maxone_room_booking_bill_url(string $invoice, ?string $token): string
{
    $url = 'room-booking-bill.php?invoice=' . rawurlencode($invoice);
    return $token === null ? $url : $url . '&access=' . rawurlencode($token);
}

function maxone_room_booking_bill_login_url(string $invoice): string
{
    if (preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/D', $invoice) !== 1) {
        throw new InvalidArgumentException('Room booking invoice number is invalid.');
    }

    return 'guest-login.php?return=' . rawurlencode(maxone_room_booking_bill_url($invoice, null));
}

function maxone_room_booking_login_return_path($returnPath): string
{
    if (!is_string($returnPath)
        || preg_match('~^room-booking-bill\.php\?invoice=ROOM[0-9]{6}[0-9A-F]{12}$~D', $returnPath) !== 1) {
        return 'index.php';
    }

    return $returnPath;
}

function maxone_public_site_base_url(string $baseUrl): string
{
    $baseUrl = rtrim(trim($baseUrl), '/');
    if (preg_match('~/index\.php$~i', $baseUrl) === 1) {
        $baseUrl = substr($baseUrl, 0, -strlen('/index.php'));
    }

    return rtrim($baseUrl, '/');
}

function maxone_room_booking_absolute_url(string $path): string
{
    $baseUrl = defined('DOKU_PUBLIC_BASE_URL') ? trim((string)DOKU_PUBLIC_BASE_URL) : '';
    if ($baseUrl === '') {
        $host = $_SERVER['HTTP_HOST'] ?? '';
        if (!is_string($host) || preg_match('/^(localhost|127\.0\.0\.1)(?::[0-9]{1,5})?$/iD', $host) !== 1) {
            throw new RuntimeException('DOKU_PUBLIC_BASE_URL must be configured for anonymous booking email links.');
        }
        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
        $scriptPath = str_replace('\\', '/', (string)($_SERVER['SCRIPT_NAME'] ?? ''));
        $appPath = dirname($scriptPath);
        if (preg_match('~/(api|admin)$~i', $appPath) === 1) {
            $appPath = dirname($appPath);
        }
        if ($appPath === '.' || $appPath === DIRECTORY_SEPARATOR) {
            $appPath = '';
        }
        $baseUrl = ($isHttps ? 'https://' : 'http://') . $host . rtrim($appPath, '/');
    }
    $baseUrl = maxone_public_site_base_url($baseUrl);

    $urlParts = parse_url($baseUrl);
    if (!is_array($urlParts)) {
        throw new RuntimeException('DOKU_PUBLIC_BASE_URL must be a valid HTTPS website URL.');
    }
    $scheme = strtolower((string)($urlParts['scheme'] ?? ''));
    $host = $urlParts['host'] ?? null;
    if (!in_array($scheme, ['http', 'https'], true) || !is_string($host)
        || isset($urlParts['user']) || isset($urlParts['pass'])
        || isset($urlParts['query']) || isset($urlParts['fragment'])
        || ($scheme !== 'https' && preg_match('/^(localhost|127\.0\.0\.1)$/iD', $host) !== 1)) {
        throw new RuntimeException('DOKU_PUBLIC_BASE_URL must be a valid HTTPS website URL.');
    }

    return rtrim($baseUrl, '/') . '/' . ltrim($path, '/');
}
