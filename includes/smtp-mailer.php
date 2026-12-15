<?php
declare(strict_types=1);

require_once __DIR__ . '/email-settings.php';

function maxone_smtp_configuration(PDO $pdo): array
{
    return maxone_smtp_configuration_from_settings(maxone_email_settings($pdo));
}

function maxone_smtp_configuration_from_settings(array $settings): array
{
    $host = (string)($settings['SMTP_HOST'] ?? '');
    $port = (string)($settings['SMTP_PORT'] ?? '');
    $encryption = (string)($settings['SMTP_ENCRYPTION'] ?? '');
    $username = (string)($settings['SMTP_USERNAME'] ?? '');
    $password = (string)($settings['SMTP_PASSWORD'] ?? '');
    $fromEmail = (string)($settings['SMTP_FROM_EMAIL'] ?? '');
    $fromName = trim((string)($settings['SMTP_FROM_NAME'] ?? ''));
    $portNumber = ctype_digit($port) ? (int)$port : 0;

    if ($host === '' || preg_match('/^[a-z0-9.-]+$/iD', $host) !== 1
        || $portNumber < 1 || $portNumber > 65535
        || !in_array($encryption, ['tls', 'ssl'], true)
        || $username === ''
        || $password === ''
        || filter_var($fromEmail, FILTER_VALIDATE_EMAIL) === false
        || $fromName === ''
        || preg_match('/[\r\n]/', $fromName) === 1) {
        throw new RuntimeException('SMTP configuration is missing or invalid.');
    }

    return [
        'host' => $host,
        'port' => $portNumber,
        'encryption' => $encryption,
        'username' => $username,
        'password' => $password,
        'from_email' => $fromEmail,
        'from_name' => trim($fromName),
    ];
}

function maxone_smtp_read_response($socket): array
{
    $response = '';
    $code = null;
    do {
        $line = fgets($socket, 2048);
        if (!is_string($line)) {
            throw new RuntimeException('SMTP server closed the connection unexpectedly.');
        }
        $response .= $line;
        if (strlen($response) > 8192 || preg_match('/^([0-9]{3})([ -])/', $line, $matches) !== 1) {
            throw new RuntimeException('SMTP server returned an invalid response.');
        }
        $code = (int)$matches[1];
        $continued = $matches[2] === '-';
    } while ($continued);

    return [$code, $response];
}

function maxone_smtp_command($socket, string $command, array $acceptedCodes): string
{
    if (fwrite($socket, $command . "\r\n") === false) {
        throw new RuntimeException('Could not write to the SMTP server.');
    }
    [$code, $response] = maxone_smtp_read_response($socket);
    if (!in_array($code, $acceptedCodes, true)) {
        throw new RuntimeException('SMTP command was rejected with response ' . $code . '.');
    }
    return $response;
}

function maxone_smtp_base64_part(string $content): string
{
    return "Content-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($content), 76, "\r\n");
}

function maxone_smtp_build_mime_message(
    array $config,
    string $recipient,
    string $subject,
    string $message,
    array $attachments = [],
    ?string $htmlMessage = null,
    array $inlineAttachments = []
): string {
    $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encodedFromName = '=?UTF-8?B?' . base64_encode($config['from_name']) . '?=';
    $headers = 'From: ' . $encodedFromName . ' <' . $config['from_email'] . ">\r\n"
        . 'To: <' . $recipient . ">\r\n"
        . 'Subject: ' . $encodedSubject . "\r\n"
        . 'Date: ' . date(DATE_RFC2822) . "\r\n"
        . "MIME-Version: 1.0\r\n";

    if ($htmlMessage !== null && (trim($htmlMessage) === '' || strlen($htmlMessage) > 2 * 1024 * 1024)) {
        throw new InvalidArgumentException('HTML email content must be non-empty and no larger than 2 MB.');
    }
    if ($inlineAttachments !== [] && $htmlMessage === null) {
        throw new InvalidArgumentException('Inline images require an HTML email body.');
    }

    $hasHtml = $htmlMessage !== null;
    $alternativeBoundary = '=_MAXONE_ALT_' . bin2hex(random_bytes(18));
    if ($hasHtml) {
        $bodyContentType = 'multipart/alternative; boundary="' . $alternativeBoundary . '"';
        $bodyContent = '--' . $alternativeBoundary . "\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n"
            . maxone_smtp_base64_part($message)
            . '--' . $alternativeBoundary . "\r\n"
            . "Content-Type: text/html; charset=UTF-8\r\n"
            . maxone_smtp_base64_part($htmlMessage)
            . '--' . $alternativeBoundary . "--\r\n";
    } else {
        $bodyContentType = 'text/plain; charset=UTF-8';
        $bodyContent = maxone_smtp_base64_part($message);
    }

    if ($inlineAttachments !== []) {
        $relatedBoundary = '=_MAXONE_RELATED_' . bin2hex(random_bytes(18));
        $bodyContentType = 'multipart/related; boundary="' . $relatedBoundary . '"';
        $relatedContent = '--' . $relatedBoundary . "\r\n"
            . 'Content-Type: ' . ($hasHtml
                ? 'multipart/alternative; boundary="' . $alternativeBoundary . '"'
                : 'text/plain; charset=UTF-8') . "\r\n\r\n"
            . $bodyContent;
        $seenContentIds = [];
        foreach ($inlineAttachments as $attachment) {
            $contentId = is_array($attachment) ? (string)($attachment['content_id'] ?? '') : '';
            $filename = is_array($attachment) ? ($attachment['filename'] ?? null) : null;
            $contentType = is_array($attachment) ? ($attachment['content_type'] ?? null) : null;
            $content = is_array($attachment) ? ($attachment['content'] ?? null) : null;
            $imageExtensions = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif'];
            $expectedExtension = is_string($contentType) ? ($imageExtensions[$contentType] ?? null) : null;
            $fileExtension = is_string($filename) ? strtolower((string)pathinfo($filename, PATHINFO_EXTENSION)) : '';
            $validSignature = is_string($content) && (
                ($contentType === 'image/png' && str_starts_with($content, "\x89PNG\r\n\x1a\n"))
                || ($contentType === 'image/jpeg' && str_starts_with($content, "\xFF\xD8\xFF"))
                || ($contentType === 'image/gif' && str_starts_with($content, 'GIF8'))
            );
            if (!is_string($filename)
                || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,115}\.(?:png|jpg|gif)$/D', $filename) !== 1
                || $expectedExtension === null
                || $fileExtension !== $expectedExtension
                || !is_string($content)
                || strlen($content) < 8
                || strlen($content) > 5 * 1024 * 1024
                || !$validSignature
                || preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $contentId) !== 1
                || isset($seenContentIds[$contentId])) {
                throw new InvalidArgumentException('Inline email images must be valid PNG, JPEG, or GIF files with unique content IDs.');
            }

            $seenContentIds[$contentId] = true;
            $relatedContent .= '--' . $relatedBoundary . "\r\n"
                . 'Content-Type: ' . $contentType . '; name="' . $filename . '"' . "\r\n"
                . "Content-Transfer-Encoding: base64\r\n"
                . 'Content-ID: <' . $contentId . ">\r\n"
                . 'Content-Disposition: inline; filename="' . $filename . '"' . "\r\n\r\n"
                . chunk_split(base64_encode($content), 76, "\r\n");
        }
        $bodyContent = $relatedContent . '--' . $relatedBoundary . "--\r\n";
    }

    if ($attachments === []) {
        return $headers . 'Content-Type: ' . $bodyContentType . "\r\n\r\n" . $bodyContent;
    }

    $boundary = '=_MAXONE_' . bin2hex(random_bytes(18));
    $mime = $headers . 'Content-Type: multipart/mixed; boundary="' . $boundary . "\"\r\n\r\n"
        . '--' . $boundary . "\r\n"
        . 'Content-Type: ' . $bodyContentType . "\r\n\r\n"
        . $bodyContent;

    foreach ($attachments as $attachment) {
        if (!is_array($attachment)
            || !is_string($attachment['filename'] ?? null)
            || preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,115}\.pdf$/D', $attachment['filename']) !== 1
            || ($attachment['content_type'] ?? null) !== 'application/pdf'
            || !is_string($attachment['content'] ?? null)
            || strlen($attachment['content']) < 5
            || strlen($attachment['content']) > 10 * 1024 * 1024
            || !str_starts_with($attachment['content'], '%PDF-')) {
            throw new InvalidArgumentException('SMTP attachments must be valid PDF files with safe filenames.');
        }

        $filename = $attachment['filename'];
        $mime .= '--' . $boundary . "\r\n"
            . 'Content-Type: application/pdf; name="' . $filename . '"' . "\r\n"
            . "Content-Transfer-Encoding: base64\r\n"
            . 'Content-Disposition: attachment; filename="' . $filename . '"' . "\r\n\r\n"
            . chunk_split(base64_encode($attachment['content']), 76, "\r\n");
    }

    return $mime . '--' . $boundary . "--\r\n";
}

function maxone_smtp_send(
    PDO $pdo,
    string $recipient,
    string $subject,
    string $message,
    array $attachments = [],
    ?string $htmlMessage = null,
    array $inlineAttachments = []
): void {
    $config = maxone_smtp_configuration($pdo);
    if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false
        || preg_match('/[\r\n]/', $subject) === 1) {
        throw new InvalidArgumentException('SMTP recipient or subject is invalid.');
    }

    $transport = $config['encryption'] === 'ssl' ? 'ssl://' : 'tcp://';
    $errorNumber = 0;
    $errorMessage = '';
    $socket = stream_socket_client(
        $transport . $config['host'] . ':' . $config['port'],
        $errorNumber,
        $errorMessage,
        10,
        STREAM_CLIENT_CONNECT
    );
    if (!is_resource($socket)) {
        throw new RuntimeException('SMTP connection failed (' . $errorNumber . ').');
    }

    stream_set_timeout($socket, 10);
    try {
        [$greetingCode] = maxone_smtp_read_response($socket);
        if ($greetingCode !== 220) {
            throw new RuntimeException('SMTP server did not accept the connection.');
        }
        maxone_smtp_command($socket, 'EHLO maxone.local', [250]);
        if ($config['encryption'] === 'tls') {
            maxone_smtp_command($socket, 'STARTTLS', [220]);
            $cryptoEnabled = stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if ($cryptoEnabled !== true) {
                throw new RuntimeException('SMTP TLS negotiation failed.');
            }
            maxone_smtp_command($socket, 'EHLO maxone.local', [250]);
        }
        maxone_smtp_command($socket, 'AUTH LOGIN', [334]);
        maxone_smtp_command($socket, base64_encode($config['username']), [334]);
        maxone_smtp_command($socket, base64_encode($config['password']), [235]);
        maxone_smtp_command($socket, 'MAIL FROM:<' . $config['from_email'] . '>', [250]);
        maxone_smtp_command($socket, 'RCPT TO:<' . $recipient . '>', [250, 251]);
        maxone_smtp_command($socket, 'DATA', [354]);

        $mail = maxone_smtp_build_mime_message(
            $config,
            $recipient,
            $subject,
            $message,
            $attachments,
            $htmlMessage,
            $inlineAttachments
        );
        $mail = preg_replace('/(^|\r\n)\./', '$1..', $mail);
        if (!is_string($mail)) {
            throw new RuntimeException('Could not prepare the SMTP message.');
        }
        if (fwrite($socket, $mail) === false) {
            throw new RuntimeException('Could not send the email message to SMTP.');
        }
        if (fwrite($socket, ".\r\n") === false) {
            throw new RuntimeException('Could not finish the SMTP message.');
        }
        [$deliveryCode] = maxone_smtp_read_response($socket);
        if ($deliveryCode !== 250) {
            throw new RuntimeException('SMTP server rejected the email message with response ' . $deliveryCode . '.');
        }
        maxone_smtp_command($socket, 'QUIT', [221]);
    } finally {
        fclose($socket);
    }
}
