<?php
declare(strict_types=1);

require_once __DIR__ . '/smtp-mailer.php';
require_once __DIR__ . '/room-booking-access.php';
require_once __DIR__ . '/room-booking.php';
require_once __DIR__ . '/room-booking-terms.php';
require_once __DIR__ . '/room-booking-bill-pdf.php';

function maxone_room_booking_email_claim(PDO $pdo, string $invoice, string $kind): bool
{
    $columns = maxone_room_booking_email_columns($kind);
    if ($columns === null) {
        throw new InvalidArgumentException('Unknown room booking email notification type.');
    }
    [$sentColumn, $claimedColumn] = $columns;
    $query = $pdo->prepare(
        "UPDATE room_bookings
         SET {$claimedColumn}=UTC_TIMESTAMP()
         WHERE invoice_number=? AND {$sentColumn} IS NULL
           AND ({$claimedColumn} IS NULL OR {$claimedColumn}<DATE_SUB(UTC_TIMESTAMP(), INTERVAL 5 MINUTE))"
    );
    $query->execute([$invoice]);
    return $query->rowCount() === 1;
}

function maxone_room_booking_email_record(PDO $pdo, string $invoice, string $kind, bool $sent): void
{
    $columns = maxone_room_booking_email_columns($kind);
    if ($columns === null) {
        throw new InvalidArgumentException('Unknown room booking email notification type.');
    }
    [$sentColumn, $claimedColumn] = $columns;
    $sentValue = $sent ? 'UTC_TIMESTAMP()' : 'NULL';
    $query = $pdo->prepare(
        "UPDATE room_bookings
         SET {$sentColumn}={$sentValue}, {$claimedColumn}=NULL
         WHERE invoice_number=?"
    );
    $query->execute([$invoice]);
}

function maxone_room_booking_email_columns(string $kind): ?array
{
    $columns = [
        'reservation' => ['reservation_email_sent_at', 'reservation_email_claimed_at'],
        'confirmation' => ['confirmation_email_sent_at', 'confirmation_email_claimed_at'],
        'hotel_confirmation' => ['hotel_confirmation_email_sent_at', 'hotel_confirmation_email_claimed_at'],
    ];
    return $columns[$kind] ?? null;
}

function maxone_room_booking_confirmation_email_state(array $booking): ?string
{
    if (($booking['payment_status'] ?? null) !== 'paid') {
        return null;
    }

    $bookingStatus = $booking['booking_status'] ?? null;
    return in_array($bookingStatus, ['confirmed', 'manual_review'], true)
        ? $bookingStatus
        : null;
}

function maxone_room_booking_email_details(PDO $pdo, string $invoice): ?array
{
    return maxone_room_booking_document_details($pdo, $invoice);
}

function maxone_room_booking_email_bill_url(array $booking, ?string $accessToken): string
{
    $invoice = (string) ($booking['invoice_number'] ?? '');
    $relativeUrl = ($booking['guest_account_id'] ?? null) !== null
        ? maxone_room_booking_bill_login_url($invoice)
        : maxone_room_booking_bill_url($invoice, $accessToken);

    return maxone_room_booking_absolute_url($relativeUrl);
}

function maxone_room_booking_email_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function maxone_room_booking_email_special_greetings_line(array $booking): ?string
{
    $options = maxone_room_booking_decode_special_greetings_snapshot(
        is_string($booking['special_greetings_json'] ?? null) ? $booking['special_greetings_json'] : null
    );
    if ($options === []) {
        return null;
    }

    return 'Special Greetings: ' . implode(', ', array_map(
        static fn(array $option): string => $option['name'] . ' × ' . $option['quantity']
            . ' kamar (Rp ' . number_format($option['amount'], 0, ',', '.') . ')'
            . (trim((string)($option['note'] ?? '')) !== ''
                ? ' — Catatan: ' . trim((string)$option['note'])
                : ''),
        $options
    ));
}

function maxone_room_booking_email_inline_images(): array
{
    $image = maxone_room_booking_document_logo_asset();
    return [[
        'content_id' => 'maxone-logo',
        'filename' => 'maxone-invoice-email-logo.' . $image['extension'],
        'content_type' => $image['content_type'],
        'content' => $image['content'],
    ]];
}

function maxone_room_booking_email_html(
    array $booking,
    string $title,
    string $intro,
    string $statusLabel,
    string $actionLabel,
    ?string $actionUrl,
    string $attachmentLabel,
    array $inlineImages
): string {
    $contentIds = [];
    foreach ($inlineImages as $image) {
        if (is_array($image) && is_string($image['content_id'] ?? null)) {
            $contentIds[$image['content_id']] = true;
        }
    }
    $logo = isset($contentIds['maxone-logo'])
        ? '<img src="cid:maxone-logo" width="170" alt="MAXONE Hotel Dharmahusada" style="display:block;width:170px;max-width:100%;height:auto;border:0;margin:0 auto">'
        : '<span style="color:#30343b;font-size:22px;font-weight:700;letter-spacing:2px">MAXONE</span>';
    $button = $actionUrl === null
        ? ''
        : '<a href="' . maxone_room_booking_email_escape($actionUrl) . '" style="display:inline-block;padding:12px 22px;border:1px solid #10243d;border-radius:8px;background:#10243d;color:#fff;font-size:14px;font-weight:700;text-decoration:none">'
            . maxone_room_booking_email_escape($actionLabel) . '</a>';
    $bookingName = maxone_room_booking_email_escape((string)$booking['guest_name_snapshot']);
    $hotelName = maxone_room_booking_email_escape((string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada'));
    $invoice = maxone_room_booking_email_escape((string)$booking['invoice_number']);
    $roomName = maxone_room_booking_email_escape((string)$booking['room_name']);
    $checkin = (new DateTimeImmutable((string)$booking['checkin']))->format('d/m/Y');
    $checkout = (new DateTimeImmutable((string)$booking['checkout']))->format('d/m/Y');
    $amount = 'Rp ' . number_format((int)$booking['amount'], 0, ',', '.');
    $specialGreetingsLine = maxone_room_booking_email_special_greetings_line($booking);
    $specialGreetingsRow = $specialGreetingsLine === null
        ? ''
        : '<tr><td style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#666666;font-size:11px">SPECIAL GREETINGS</td>'
            . '<td align="right" style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#25282a;font-size:13px;font-weight:700">'
            . maxone_room_booking_email_escape(substr($specialGreetingsLine, strlen('Special Greetings: '))) . '</td></tr>';
    $attachmentNote = $attachmentLabel === ''
        ? ''
        : '<p style="margin:16px 0 0;padding:12px 14px;border:1px solid #d6d6d6;border-radius:8px;background:#f5f5f5;color:#10243d;font-size:13px;line-height:1.55">Dokumen reservasi PDF terlampir: <strong>'
            . maxone_room_booking_email_escape($attachmentLabel) . '</strong>.</p>';
    $preheader = maxone_room_booking_email_escape($intro . ' · ' . $invoice);

    return '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>' . maxone_room_booking_email_escape($title) . '</title>'
        . '</head><body style="margin:0;padding:0;background:#f5f5f5;color:#25282a;font-family:Arial,Helvetica,sans-serif">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">' . $preheader . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f5f5f5">'
        . '<tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;border:1px solid #e0e0e0;border-radius:12px;overflow:hidden;background:#fff">'
        . '<tr><td width="66%" style="padding:14px 18px;background:#fff;vertical-align:middle">'
        . '<p style="margin:0 0 4px;color:#10243d;font-size:10px;font-weight:700;letter-spacing:1px">BUKTI PEMESANAN MAXONE</p>'
        . '<h1 style="margin:0;color:#25282a;font-size:20px;line-height:1.25">' . maxone_room_booking_email_escape($title) . '</h1>'
        . '<p style="margin:6px 0 0;color:#10243d;font-size:15px;font-weight:700">' . $invoice . '</p>'
        . '<span style="display:inline-block;margin-top:6px;padding:5px 8px;border:1px solid #10243d;border-radius:999px;background:#f5f5f5;color:#10243d;font-size:9px;font-weight:700;letter-spacing:.3px">' . maxone_room_booking_email_escape($statusLabel) . '</span>'
        . '</td><td width="34%" align="center" bgcolor="#fff" style="padding:12px;background:#fff;vertical-align:middle">' . $logo . '</td></tr>'
        . '<tr><td colspan="2" style="height:4px;background:#10243d;font-size:0;line-height:0">&nbsp;</td></tr>'
        . '<tr><td colspan="2" style="padding:22px 24px 24px">'
        . '<p style="margin:0 0 16px;color:#4f5964;font-size:14px;line-height:1.6">Yth. ' . $bookingName . ',<br>'
        . maxone_room_booking_email_escape($intro) . '</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 14px;border:1px solid #e0e0e0;border-collapse:collapse">'
        . '<tr><td style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#666666;font-size:11px">KAMAR</td>'
        . '<td align="right" style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#25282a;font-size:13px;font-weight:700">' . $roomName . '</td></tr>'
        . '<tr><td style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#666666;font-size:11px">CHECK-IN / CHECK-OUT</td>'
        . '<td align="right" style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#25282a;font-size:13px;font-weight:700">' . $checkin . ' – ' . $checkout . '</td></tr>'
        . '<tr><td style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#666666;font-size:11px">KAMAR / TAMU</td>'
        . '<td align="right" style="padding:9px 11px;border-bottom:1px solid #e0e0e0;color:#25282a;font-size:13px;font-weight:700">'
        . (int)$booking['room_count'] . ' kamar · ' . (int)$booking['guests'] . ' tamu</td></tr>'
        . $specialGreetingsRow
        . '<tr><td style="padding:9px 11px;color:#25282a;font-size:12px;font-weight:700">TOTAL DIBAYAR</td>'
        . '<td align="right" style="padding:9px 11px;background:#10243d;color:#fff;font-size:16px;font-weight:700">' . $amount . '</td></tr>'
        . '</table><div style="text-align:left">' . $button . '</div>' . $attachmentNote
        . '<p style="margin:16px 0 0;color:#687174;font-size:12px;line-height:1.5">Simpan email ini sebagai referensi reservasi Anda.</p>'
        . '</td></tr><tr><td colspan="2" style="padding:14px 18px;border-top:1px solid #e0e0e0;background:#f5f5f5;color:#6d7476;font-size:11px;line-height:1.5;text-align:center">'
        . $hotelName . ' · Email otomatis reservasi</td></tr></table>'
        . '</td></tr></table></body></html>';
}

function maxone_room_booking_reschedule_email_html(
    array $booking,
    string $previousCheckin,
    string $previousCheckout,
    string $actionUrl,
    array $inlineImages
): string {
    $formatDate = static fn(string $date): string => (new DateTimeImmutable($date))->format('d/m/Y');
    $previousStay = $formatDate($previousCheckin) . ' – ' . $formatDate($previousCheckout);
    $newStay = $formatDate((string)$booking['checkin']) . ' – ' . $formatDate((string)$booking['checkout']);
    $amount = 'Rp ' . number_format((int)$booking['amount'], 0, ',', '.');

    return maxone_room_booking_email_html(
        $booking,
        'Jadwal reservasi diperbarui',
        'Jadwal menginap Anda diubah dari ' . $previousStay . ' menjadi ' . $newStay
            . '. Nominal yang telah dibayar tetap ' . $amount
            . '. Selisih harga, jika ada, ditangani pihak hotel secara terpisah.',
        'JADWAL DIPERBARUI',
        'Lihat voucher reservasi',
        $actionUrl,
        '',
        $inlineImages
    );
}

function maxone_room_booking_reschedule_email_recipient_groups(
    ?string $guestEmail,
    ?string $hotelEmail
): array {
    $groups = [];
    foreach (['guest' => $guestEmail, 'hotel' => $hotelEmail] as $role => $address) {
        if (!is_string($address) || trim($address) === '') {
            continue;
        }
        $normalizedAddress = strtolower(trim($address));
        if (!isset($groups[$normalizedAddress])) {
            $groups[$normalizedAddress] = [
                'email' => trim($address),
                'roles' => [],
            ];
        }
        $groups[$normalizedAddress]['roles'][] = $role;
    }

    return array_values($groups);
}

function maxone_room_booking_hotel_email_html(array $booking, array $inlineImages): string
{
    $contentIds = [];
    foreach ($inlineImages as $image) {
        if (is_array($image) && is_string($image['content_id'] ?? null)) {
            $contentIds[$image['content_id']] = true;
        }
    }
    $logo = isset($contentIds['maxone-logo'])
        ? '<img src="cid:maxone-logo" width="170" alt="MAXONE Hotel Dharmahusada" style="display:block;width:170px;max-width:100%;height:auto;border:0;margin:0 auto">'
        : '<span style="color:#30343b;font-size:22px;font-weight:700;letter-spacing:2px">MAXONE</span>';
    $hotelName = maxone_room_booking_email_escape((string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada'));
    $rows = [
        ['Nama tamu', (string)$booking['guest_name_snapshot']],
        ['Email tamu', (string)$booking['guest_email_snapshot']],
        ['Telepon tamu', (string)$booking['guest_phone_snapshot']],
        ['Nomor reservasi', (string)$booking['invoice_number']],
        ['Kamar', (string)$booking['room_name']],
        ['Check-in', (new DateTimeImmutable((string)$booking['checkin']))->format('d/m/Y')],
        ['Check-out', (new DateTimeImmutable((string)$booking['checkout']))->format('d/m/Y')],
        ['Jumlah kamar', (string)$booking['room_count']],
        ['Jumlah tamu', (string)$booking['guests']],
        ['Paket', (int)$booking['include_breakfast'] === 1 ? 'With Breakfast' : 'Room Only'],
        ['Total dibayar', 'Rp ' . number_format((int)$booking['amount'], 0, ',', '.')],
    ];
    if (is_string($booking['promo_code_snapshot']) && $booking['promo_code_snapshot'] !== '') {
        $rows[] = ['Kode promo', (string)$booking['promo_code_snapshot']];
    }
    if (is_string($booking['special_requests']) && $booking['special_requests'] !== '') {
        $rows[] = ['Permintaan khusus', (string)$booking['special_requests']];
    }
    $specialGreetingsLine = maxone_room_booking_email_special_greetings_line($booking);
    if ($specialGreetingsLine !== null) {
        $rows[] = ['Special Greetings', substr($specialGreetingsLine, strlen('Special Greetings: '))];
    }
    if ((int)$booking['transport_addon'] === 1) {
        $rows[] = ['Transportasi', maxone_room_booking_email_pickup_line($booking)];
        foreach ([
            'Nama penjemputan' => 'transport_pickup_name',
            'Alamat penjemputan' => 'transport_pickup_address',
            'Waktu penjemputan' => 'transport_pickup_time',
            'Pin lokasi' => 'transport_maps_pin',
        ] as $label => $key) {
            if (is_string($booking[$key]) && $booking[$key] !== '') {
                $rows[] = [$label, (string)$booking[$key]];
            }
        }
    }
    $details = '';
    foreach ($rows as $index => $row) {
        $background = $index % 2 === 0 ? '#f5f5f5' : '#ffffff';
        $details .= '<tr><td style="width:34%;padding:10px 12px;border-bottom:1px solid #e0e0e0;background:'
            . $background . ';color:#68747f;font-size:12px">' . maxone_room_booking_email_escape($row[0])
            . '</td><td style="padding:10px 12px;border-bottom:1px solid #e0e0e0;background:'
            . $background . ';color:#25282a;font-size:13px;font-weight:600;line-height:1.55">'
            . maxone_room_booking_email_escape($row[1]) . '</td></tr>';
    }
    $attachmentFilename = 'Voucher-Reservasi-' . (string)$booking['invoice_number'] . '.pdf';

    return '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
        . '<title>Booking confirmed - ' . maxone_room_booking_email_escape((string)$booking['invoice_number']) . '</title>'
        . '</head><body style="margin:0;padding:0;background:#f5f5f5;color:#25282a;font-family:Arial,Helvetica,sans-serif">'
        . '<div style="display:none;max-height:0;overflow:hidden;opacity:0;color:transparent">Booking terkonfirmasi · '
        . maxone_room_booking_email_escape((string)$booking['invoice_number']) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#f5f5f5">'
        . '<tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="600" cellpadding="0" cellspacing="0" border="0" style="width:100%;max-width:600px;border:1px solid #e0e0e0;border-radius:12px;overflow:hidden;background:#fff">'
        . '<tr><td width="66%" style="padding:14px 18px;background:#fff;vertical-align:middle">'
        . '<p style="margin:0 0 4px;color:#10243d;font-size:10px;font-weight:700;letter-spacing:1px">BUKTI PEMESANAN MAXONE</p>'
        . '<h1 style="margin:0;color:#25282a;font-size:20px;line-height:1.25">Reservasi terkonfirmasi</h1>'
        . '<p style="margin:6px 0 0;color:#10243d;font-size:15px;font-weight:700">'
        . maxone_room_booking_email_escape((string)$booking['invoice_number']) . '</p>'
        . '</td><td width="34%" align="center" bgcolor="#fff" style="padding:12px;background:#fff;vertical-align:middle">' . $logo . '</td></tr>'
        . '<tr><td colspan="2" style="height:4px;background:#10243d;font-size:0;line-height:0">&nbsp;</td></tr>'
        . '<tr><td colspan="2" style="padding:22px 24px 24px">'
        . '<p style="margin:0 0 16px;color:#4f5964;font-size:14px;line-height:1.6">Berikut detail reservasi kamar yang telah terkonfirmasi.</p>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:1px solid #e0e0e0;border-collapse:collapse">'
        . $details . '</table>'
        . '<p style="margin:16px 0 0;padding:12px 14px;border:1px solid #d6d6d6;border-radius:8px;background:#f5f5f5;color:#10243d;font-size:13px;line-height:1.55">Voucher reservasi PDF terlampir: <strong>'
        . maxone_room_booking_email_escape($attachmentFilename) . '</strong>.</p>'
        . '</td></tr><tr><td colspan="2" style="padding:14px 18px;border-top:1px solid #e0e0e0;background:#f5f5f5;color:#6d7476;font-size:11px;line-height:1.5;text-align:center">'
        . $hotelName . ' · Notifikasi otomatis reservasi</td></tr></table>'
        . '</td></tr></table></body></html>';
}

function maxone_room_booking_email_pickup_line(array $booking): string
{
    $vehicle = in_array($booking['transport_vehicle'] ?? null, ['avanza', 'hiace'], true)
        ? ucfirst((string)$booking['transport_vehicle'])
        : 'kendaraan lama';
    $line = 'Penjemputan: ' . $vehicle;
    $capacity = (int)($booking['transport_capacity'] ?? 0);
    if ($capacity > 0) {
        $capacityNotes = [4 => ' dengan koper', 6 => ' tanpa koper', 13 => ' dengan koper', 16 => ' tanpa koper'];
        $line .= ' · maks. ' . $capacity . ' orang' . ($capacityNotes[$capacity] ?? '');
    }
    $whatsapp = $booking['transport_pickup_whatsapp'] ?? null;
    if (is_string($whatsapp) && preg_match('/^\+[1-9][0-9]{7,14}$/D', $whatsapp) === 1) {
        $line .= ' · WhatsApp: ' . $whatsapp;
    }
    return $line;
}

function maxone_room_booking_send_reservation_email(
    PDO $pdo,
    string $invoice,
    ?string $accessToken,
    ?string $paymentUrl
): bool {
    $bookingStatus = maxone_room_booking_email_details($pdo, $invoice);
    if (!is_array($bookingStatus)
        || $bookingStatus['payment_status'] !== 'paid'
        || $bookingStatus['booking_status'] !== 'confirmed') {
        return false;
    }
    if (!maxone_room_booking_email_claim($pdo, $invoice, 'reservation')) {
        return false;
    }
    try {
        $booking = maxone_room_booking_email_details($pdo, $invoice);
        if (!is_array($booking)
            || !is_string($booking['guest_email_snapshot'])
            || filter_var($booking['guest_email_snapshot'], FILTER_VALIDATE_EMAIL) === false) {
            throw new RuntimeException('Room booking email recipient is unavailable.');
        }
        $isConfirmed = $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed';
        $statusUrl = maxone_room_booking_absolute_url(
            maxone_room_booking_status_url($invoice, $accessToken)
        );
        $billUrl = $isConfirmed ? maxone_room_booking_email_bill_url($booking, $accessToken) : null;
        $actionUrl = $billUrl ?? (($paymentUrl !== null && $paymentUrl !== '') ? $paymentUrl : $statusUrl);
        $actionLabel = $isConfirmed
            ? 'Buka voucher reservasi'
            : (($paymentUrl !== null && $paymentUrl !== '') ? 'Lanjutkan pembayaran' : 'Lihat status reservasi');
        $attachmentFilename = ($isConfirmed ? 'Voucher-Reservasi-' : 'Ringkasan-Reservasi-') . $invoice . '.pdf';
        $attachmentLabel = $isConfirmed ? 'Voucher reservasi' : 'Ringkasan reservasi · menunggu pembayaran';
        $attachment = [[
            'filename' => $attachmentFilename,
            'content_type' => 'application/pdf',
            'content' => maxone_room_booking_reservation_pdf($pdo, $invoice),
        ]];
        $inlineImages = maxone_room_booking_email_inline_images();
        $bodyLines = [
            'Halo ' . (string)$booking['guest_name_snapshot'] . ',',
            '',
            $isConfirmed
                ? 'Pembayaran Anda telah diterima dan reservasi kamar telah dikonfirmasi.'
                : 'Reservasi kamar Anda telah diterima dan menunggu pembayaran.',
            'Nomor reservasi: ' . $invoice,
            'Kamar: ' . (string)$booking['room_name'],
            'Check-in: ' . (string)$booking['checkin'],
            'Check-out: ' . (string)$booking['checkout'],
            'Jumlah kamar: ' . (string)$booking['room_count'],
            'Jumlah tamu: ' . (string)$booking['guests'],
            'Total: Rp ' . number_format((int)$booking['amount'], 0, ',', '.'),
        ];
        if ((int)$booking['transport_addon'] === 1) {
            $bodyLines[] = maxone_room_booking_email_pickup_line($booking);
        }
        $specialGreetingsLine = maxone_room_booking_email_special_greetings_line($booking);
        if ($specialGreetingsLine !== null) {
            $bodyLines[] = $specialGreetingsLine;
        }
        if (!$isConfirmed && $paymentUrl !== null && $paymentUrl !== '') {
            $bodyLines[] = '';
            $bodyLines[] = 'Lanjutkan pembayaran: ' . $paymentUrl;
        } elseif (!$isConfirmed) {
            $bodyLines[] = 'Status pembayaran akan diperbarui pada tautan status di bawah.';
        }
        $bodyLines[] = $isConfirmed
            ? 'Buka voucher reservasi: ' . $billUrl
            : 'Lihat status reservasi: ' . $statusUrl;
        $bodyLines[] = '';
        $bodyLines[] = $isConfirmed
            ? 'Terlampir voucher reservasi dalam format PDF.'
            : 'Terlampir ringkasan reservasi PDF. Dokumen ini bukan voucher final dan reservasi belum terkonfirmasi.';
        $bodyLines[] = '';
        $bodyLines[] = (string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada');
        $body = implode("\r\n", $bodyLines);
        $html = maxone_room_booking_email_html(
            $booking,
            $isConfirmed ? 'Voucher Reservasi Kamar' : 'Reservasi Anda diterima',
            $isConfirmed
                ? 'Pembayaran telah diterima dan reservasi Anda sudah terkonfirmasi.'
                : 'Reservasi kamar Anda telah dibuat. Selesaikan pembayaran untuk mengonfirmasi pesanan.',
            $isConfirmed ? 'LUNAS · TERKONFIRMASI' : 'MENUNGGU PEMBAYARAN',
            $actionLabel,
            $actionUrl,
            $attachmentLabel,
            $inlineImages
        );
        maxone_smtp_send(
            $pdo,
            (string)$booking['guest_email_snapshot'],
            'MAXONE | Voucher Reservasi Kamar | ' . $invoice,
            $body,
            $attachment,
            $html,
            $inlineImages
        );
        maxone_room_booking_email_record($pdo, $invoice, 'reservation', true);
        return true;
    } catch (Throwable $e) {
        maxone_room_booking_email_record($pdo, $invoice, 'reservation', false);
        throw $e;
    }
}

function maxone_room_booking_send_confirmation_email(PDO $pdo, string $invoice): bool
{
    $currentBooking = maxone_room_booking_email_details($pdo, $invoice);
    if (!is_array($currentBooking)
        || maxone_room_booking_confirmation_email_state($currentBooking) === null) {
        return false;
    }
    if (!maxone_room_booking_email_claim($pdo, $invoice, 'confirmation')) {
        return false;
    }
    try {
        $booking = maxone_room_booking_email_details($pdo, $invoice);
        if (!is_array($booking)
            || !is_string($booking['guest_email_snapshot'])
            || filter_var($booking['guest_email_snapshot'], FILTER_VALIDATE_EMAIL) === false
            || maxone_room_booking_confirmation_email_state($booking) === null) {
            throw new RuntimeException('Paid room booking details are unavailable.');
        }
        $isConfirmed = maxone_room_booking_confirmation_email_state($booking) === 'confirmed';
        $bookingStatus = $isConfirmed
            ? 'Reservasi telah dikonfirmasi.'
            : 'Pembayaran telah diterima dan reservasi menunggu pemeriksaan manual hotel.';
        $accessToken = $booking['guest_account_id'] === null
            ? maxone_room_booking_access_token($invoice, $pdo)
            : null;
        $statusUrl = maxone_room_booking_absolute_url(
            maxone_room_booking_status_url($invoice, $accessToken)
        );
        $billUrl = $isConfirmed ? maxone_room_booking_email_bill_url($booking, $accessToken) : null;
        $attachmentFilename = 'Voucher-Reservasi-' . $invoice . '.pdf';
        $attachments = $isConfirmed
            ? [[
                'filename' => $attachmentFilename,
                'content_type' => 'application/pdf',
                'content' => maxone_room_booking_bill_pdf($pdo, $invoice),
            ]]
            : [];
        $inlineImages = maxone_room_booking_email_inline_images();
        $bodyLines = [
            'Yth. ' . (string)$booking['guest_name_snapshot'] . ',',
            '',
            'Terima kasih telah memilih ' . (string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada') . '.',
            'Pembayaran reservasi Anda telah diterima.',
            $bookingStatus,
            'Nomor reservasi: ' . $invoice,
            'Kamar: ' . (string)$booking['room_name'],
            'Check-in: ' . (string)$booking['checkin'],
            'Check-out: ' . (string)$booking['checkout'],
            'Jumlah kamar: ' . (string)$booking['room_count'],
            'Jumlah tamu: ' . (string)$booking['guests'],
            'Total: Rp ' . number_format((int)$booking['amount'], 0, ',', '.'),
        ];
        if ((int)$booking['transport_addon'] === 1) {
            $bodyLines[] = maxone_room_booking_email_pickup_line($booking);
        }
        $specialGreetingsLine = maxone_room_booking_email_special_greetings_line($booking);
        if ($specialGreetingsLine !== null) {
            $bodyLines[] = $specialGreetingsLine;
        }
        $bodyLines[] = '';
        if ($isConfirmed) {
            $bodyLines[] = 'Terlampir voucher reservasi dalam format PDF. Mohon simpan dokumen tersebut sebagai bukti reservasi.';
        } else {
            $bodyLines[] = 'Reservasi akan dikonfirmasi oleh pihak hotel. Voucher final akan dikirim setelah konfirmasi.';
        }
        $bodyLines[] = 'Lihat status reservasi: ' . $statusUrl;
        if ($billUrl !== null) {
            $bodyLines[] = 'Buka bill reservasi: ' . $billUrl;
        }
        $bodyLines[] = '';
        $bodyLines[] = 'Jika memerlukan bantuan, silakan hubungi hotel melalui kontak resmi.';
        $bodyLines[] = '';
        $bodyLines[] = 'Hormat kami,';
        $bodyLines[] = (string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada');
        $body = implode("\r\n", $bodyLines);
        $html = maxone_room_booking_email_html(
            $booking,
            $isConfirmed ? 'Voucher Reservasi Kamar' : 'Pembayaran diterima',
            $isConfirmed
                ? 'Pembayaran telah diterima dan reservasi Anda sudah terkonfirmasi.'
                : 'Pembayaran telah diterima. Reservasi menunggu pemeriksaan manual hotel.',
            $isConfirmed ? 'LUNAS · TERKONFIRMASI' : 'MENUNGGU KONFIRMASI HOTEL',
            $isConfirmed ? 'Buka voucher reservasi' : 'Lihat status reservasi',
            $billUrl ?? $statusUrl,
            $isConfirmed ? 'Voucher reservasi' : '',
            $inlineImages
        );
        maxone_smtp_send(
            $pdo,
            (string)$booking['guest_email_snapshot'],
            $isConfirmed
                ? 'MAXONE | Voucher Reservasi Kamar | ' . $invoice
                : 'MAXONE | Pembayaran Reservasi Diterima | ' . $invoice,
            $body,
            $attachments,
            $html,
            $inlineImages
        );
        maxone_room_booking_email_record($pdo, $invoice, 'confirmation', true);
        return true;
    } catch (Throwable $e) {
        maxone_room_booking_email_record($pdo, $invoice, 'confirmation', false);
        throw $e;
    }
}

function maxone_room_booking_send_reschedule_email(
    PDO $pdo,
    string $invoice,
    string $previousCheckin,
    string $previousCheckout
): array {
    if (preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/D', $invoice) !== 1) {
        throw new InvalidArgumentException('Room booking invoice number is invalid.');
    }

    $booking = maxone_room_booking_email_details($pdo, $invoice);
    if (!is_array($booking)
        || $booking['payment_status'] !== 'paid'
        || $booking['booking_status'] !== 'confirmed') {
        throw new RuntimeException('A paid and confirmed room booking is required for a reschedule email.');
    }
    if (!is_string($booking['guest_email_snapshot'])
        || filter_var($booking['guest_email_snapshot'], FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('Room booking email recipient is unavailable.');
    }

    $hotelEmail = null;
    try {
        $hotelEmail = maxone_room_booking_hotel_notification_email($pdo, $booking);
    } catch (Throwable $e) {
        error_log('Room booking reschedule hotel recipient is unavailable for ' . $invoice . ': ' . $e->getMessage());
    }

    $accessToken = $booking['guest_account_id'] === null
        ? maxone_room_booking_access_token($invoice, $pdo)
        : null;
    $billUrl = maxone_room_booking_email_bill_url($booking, $accessToken);
    $inlineImages = maxone_room_booking_email_inline_images();
    $previousCheckinDisplay = (new DateTimeImmutable($previousCheckin))->format('d/m/Y');
    $previousCheckoutDisplay = (new DateTimeImmutable($previousCheckout))->format('d/m/Y');
    $newCheckinDisplay = (new DateTimeImmutable((string)$booking['checkin']))->format('d/m/Y');
    $newCheckoutDisplay = (new DateTimeImmutable((string)$booking['checkout']))->format('d/m/Y');
    $body = implode("\r\n", [
        'Yth. ' . (string)$booking['guest_name_snapshot'] . ',',
        '',
        'Jadwal reservasi kamar Anda telah diperbarui oleh pihak hotel.',
        'Nomor reservasi: ' . $invoice,
        'Kamar: ' . (string)$booking['room_name'],
        'Jadwal sebelumnya: ' . $previousCheckinDisplay . ' – ' . $previousCheckoutDisplay,
        'Jadwal baru: ' . $newCheckinDisplay . ' – ' . $newCheckoutDisplay,
        'Nominal yang telah dibayar tetap Rp ' . number_format((int)$booking['amount'], 0, ',', '.') . '.',
        'Selisih harga, jika ada, ditangani pihak hotel secara terpisah.',
        'Lihat voucher reservasi: ' . $billUrl,
        '',
        (string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada'),
    ]);
    $html = maxone_room_booking_reschedule_email_html(
        $booking,
        $previousCheckin,
        $previousCheckout,
        $billUrl,
        $inlineImages
    );

    $sent = ['guest' => false, 'hotel' => false];
    foreach (maxone_room_booking_reschedule_email_recipient_groups(
        (string)$booking['guest_email_snapshot'],
        $hotelEmail
    ) as $recipientGroup) {
        try {
            maxone_smtp_send(
                $pdo,
                $recipientGroup['email'],
                'MAXONE | Perubahan Jadwal Reservasi | ' . $invoice,
                $body,
                [],
                $html,
                $inlineImages
            );
            foreach ($recipientGroup['roles'] as $role) {
                $sent[$role] = true;
            }
        } catch (Throwable $e) {
            foreach ($recipientGroup['roles'] as $role) {
                error_log(
                    'Room booking reschedule ' . $role . ' email failed for '
                    . $invoice . ': ' . $e->getMessage()
                );
            }
        }
    }

    return $sent;
}

function maxone_room_booking_hotel_notification_email(PDO $pdo, ?array $booking = null): string
{
    $settings = maxone_email_settings($pdo);
    $recipient = $settings['HOTEL_BOOKING_NOTIFICATION_EMAIL'];
    if ($recipient === '') {
        if ($booking === null) {
            $recipient = (string)($pdo->query('SELECT email FROM settings WHERE id=1')->fetchColumn() ?: '');
        } else {
            $recipient = (string)($booking['hotel_email'] ?? '');
        }
    }
    if (filter_var($recipient, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('Hotel booking notification email is not configured.');
    }
    return $recipient;
}

function maxone_room_booking_hotel_confirmation_pdf_attachment(PDO $pdo, string $invoice): array
{
    return [
        'filename' => 'Voucher-Reservasi-' . $invoice . '.pdf',
        'content_type' => 'application/pdf',
        'content' => maxone_room_booking_bill_pdf($pdo, $invoice),
    ];
}

function maxone_room_booking_send_hotel_confirmation_email(PDO $pdo, string $invoice): bool
{
    $booking = maxone_room_booking_email_details($pdo, $invoice);
    if (!is_array($booking)
        || $booking['payment_status'] !== 'paid'
        || $booking['booking_status'] !== 'confirmed') {
        return false;
    }
    if (!maxone_room_booking_email_claim($pdo, $invoice, 'hotel_confirmation')) {
        return false;
    }
    try {
        $recipient = maxone_room_booking_hotel_notification_email($pdo, $booking);
        $bodyLines = [
            'Reservasi kamar telah dikonfirmasi.',
            '',
            'Nomor reservasi: ' . $invoice,
            'Nama tamu: ' . (string)$booking['guest_name_snapshot'],
            'Email tamu: ' . (string)$booking['guest_email_snapshot'],
            'Telepon tamu: ' . (string)$booking['guest_phone_snapshot'],
            'Kamar: ' . (string)$booking['room_name'],
            'Check-in: ' . (string)$booking['checkin'],
            'Check-out: ' . (string)$booking['checkout'],
            'Jumlah kamar: ' . (string)$booking['room_count'],
            'Jumlah tamu: ' . (string)$booking['guests'],
            'Paket: ' . ((int)$booking['include_breakfast'] === 1 ? 'With Breakfast' : 'Room Only'),
            'Total dibayar: Rp ' . number_format((int)$booking['amount'], 0, ',', '.'),
        ];
        if (is_string($booking['promo_code_snapshot']) && $booking['promo_code_snapshot'] !== '') {
            $bodyLines[] = 'Kode promo: ' . $booking['promo_code_snapshot'];
        }
        if (is_string($booking['special_requests']) && $booking['special_requests'] !== '') {
            $bodyLines[] = 'Permintaan khusus: ' . $booking['special_requests'];
        }
        if ((int)$booking['transport_addon'] === 1) {
            $bodyLines[] = maxone_room_booking_email_pickup_line($booking);
            foreach ([
                'Nama penjemputan' => 'transport_pickup_name',
                'Alamat penjemputan' => 'transport_pickup_address',
                'Waktu penjemputan' => 'transport_pickup_time',
                'Pin lokasi' => 'transport_maps_pin',
            ] as $label => $key) {
                if (is_string($booking[$key]) && $booking[$key] !== '') {
                    $bodyLines[] = $label . ': ' . $booking[$key];
                }
            }
            $specialGreetingsLine = maxone_room_booking_email_special_greetings_line($booking);
            if ($specialGreetingsLine !== null) {
                $bodyLines[] = $specialGreetingsLine;
            }
        }
        $bodyLines[] = '';
        $bodyLines[] = 'Voucher reservasi terlampir dalam format PDF.';
        $bodyLines[] = '';
        $bodyLines[] = (string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada');
        $attachment = maxone_room_booking_hotel_confirmation_pdf_attachment($pdo, $invoice);
        $inlineImages = maxone_room_booking_email_inline_images();
        $html = maxone_room_booking_hotel_email_html($booking, $inlineImages);
        maxone_smtp_send(
            $pdo,
            $recipient,
            'Booking confirmed - ' . $invoice,
            implode("\r\n", $bodyLines),
            [$attachment],
            $html,
            $inlineImages
        );
        maxone_room_booking_email_record($pdo, $invoice, 'hotel_confirmation', true);
        return true;
    } catch (Throwable $e) {
        maxone_room_booking_email_record($pdo, $invoice, 'hotel_confirmation', false);
        throw $e;
    }
}

function maxone_room_booking_send_confirmation_notifications(PDO $pdo, string $invoice): array
{
    $sent = ['guest' => false, 'hotel' => false];
    $failures = [];
    foreach ([
        'guest' => 'maxone_room_booking_send_confirmation_email',
        'hotel' => 'maxone_room_booking_send_hotel_confirmation_email',
    ] as $recipient => $sender) {
        try {
            $sent[$recipient] = $sender($pdo, $invoice);
        } catch (Throwable $e) {
            error_log('Room booking ' . $recipient . ' confirmation email failed for ' . $invoice . ': ' . $e->getMessage());
            $failures[] = $e;
        }
    }
    if ($failures !== []) {
        throw new RuntimeException(
            'One or more room booking confirmation emails could not be sent.',
            0,
            $failures[0]
        );
    }
    return $sent;
}
