<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/smtp-mailer.php';
require_once dirname(__DIR__) . '/includes/room-booking-email.php';

function email_config_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$originalHost = getenv('SMTP_HOST');
$originalLinkKey = getenv('MAXONE_BOOKING_LINK_KEY');
putenv('SMTP_HOST=environment.smtp.example');
putenv('MAXONE_BOOKING_LINK_KEY=' . str_repeat('e', 32));
try {
    $resolved = maxone_email_resolve_settings([
        'SMTP_HOST' => 'stored.smtp.example',
        'SMTP_PORT' => '587',
        'SMTP_ENCRYPTION' => 'tls',
        'SMTP_USERNAME' => 'mailer@example.test',
        'SMTP_PASSWORD' => 'stored-password',
        'SMTP_FROM_EMAIL' => 'mailer@example.test',
        'SMTP_FROM_NAME' => 'MAXONE',
        'MAXONE_BOOKING_LINK_KEY' => str_repeat('s', 32),
    ]);
    email_config_test_assert(
        $resolved['SMTP_HOST'] === 'environment.smtp.example',
        'Non-empty process environment values should override encrypted panel values.'
    );
    email_config_test_assert(
        $resolved['MAXONE_BOOKING_LINK_KEY'] === str_repeat('e', 32),
        'The booking-link key should support an environment override.'
    );
    putenv('SMTP_HOST=');
    $storedFallback = maxone_email_resolve_settings(['SMTP_HOST' => 'stored.smtp.example']);
    email_config_test_assert(
        $storedFallback['SMTP_HOST'] === 'stored.smtp.example',
        'Empty environment values should fall back to encrypted panel settings.'
    );
    putenv('SMTP_HOST=environment.smtp.example');

    $smtp = maxone_smtp_configuration_from_settings($resolved);
    email_config_test_assert($smtp['port'] === 587 && $smtp['encryption'] === 'tls', 'SMTP transport settings should be normalized.');
    $samplePdf = "%PDF-1.4\nMAXONE TEST PDF\n%%EOF";
    $mime = maxone_smtp_build_mime_message(
        $smtp,
        'guest@example.test',
        'Voucher Reservasi Kamar',
        'Terlampir voucher reservasi dalam format PDF.',
        [[
            'filename' => 'Voucher-Reservasi-ROOM26121010848B69F9C0.pdf',
            'content_type' => 'application/pdf',
            'content' => $samplePdf,
        ]]
    );
    email_config_test_assert(
        str_contains($mime, 'Content-Type: multipart/mixed; boundary="=_MAXONE_'),
        'Messages with PDF attachments should use multipart/mixed MIME.'
    );
    email_config_test_assert(
        str_contains($mime, 'Content-Disposition: attachment; filename="Voucher-Reservasi-ROOM26121010848B69F9C0.pdf"')
            && str_contains($mime, base64_encode($samplePdf)),
        'PDF attachments should include a safe filename and base64-encoded content.'
    );
    $sampleHtml = '<html><body><img src="cid:maxone-logo"></body></html>';
    $samplePng = "\x89PNG\r\n\x1a\n" . str_repeat('x', 16);
    $brandedMime = maxone_smtp_build_mime_message(
        $smtp,
        'guest@example.test',
        'Reservasi MAXONE',
        'Plain-text fallback.',
        [[
            'filename' => 'Voucher-Reservasi-ROOM26121010848B69F9C0.pdf',
            'content_type' => 'application/pdf',
            'content' => $samplePdf,
        ]],
        $sampleHtml,
        [[
            'filename' => 'maxone-hotel-logo.png',
            'content_type' => 'image/png',
            'content_id' => 'maxone-logo',
            'content' => $samplePng,
        ]]
    );
    email_config_test_assert(
        str_contains($brandedMime, 'Content-Type: multipart/related; boundary="=_MAXONE_RELATED_')
            && str_contains($brandedMime, 'Content-Type: multipart/alternative; boundary="=_MAXONE_ALT_'),
        'Branded HTML emails should nest related images and plain-text/HTML alternatives.'
    );
    email_config_test_assert(
        str_contains($brandedMime, 'Content-ID: <maxone-logo>')
            && str_contains($brandedMime, base64_encode($sampleHtml))
            && str_contains($brandedMime, 'Content-Disposition: attachment; filename="Voucher-Reservasi-ROOM26121010848B69F9C0.pdf"'),
        'Branded emails should embed inline images and preserve PDF attachments.'
    );
    $documentLogo = maxone_room_booking_email_inline_images();
    email_config_test_assert(
        count($documentLogo) === 1
            && $documentLogo[0]['content_id'] === 'maxone-logo'
            && $documentLogo[0]['filename'] === 'maxone-invoice-email-logo.png'
            && $documentLogo[0]['content_type'] === 'image/png',
        'Reservation emails should use the dedicated invoice and email logo asset.'
    );
    $reservationHtml = maxone_room_booking_email_html(
        [
            'guest_name_snapshot' => 'Guest Example',
            'hotel_name' => 'MAXONE Hotel Dharmahusada',
            'invoice_number' => 'ROOM26121010848B69F9C0',
            'room_name' => 'Deluxe Room',
            'checkin' => '2026-12-11',
            'checkout' => '2026-12-13',
            'room_count' => 1,
            'guests' => 2,
            'amount' => 540000,
        ],
        'Reservasi <MAXONE>',
        'Reservasi Anda telah diterima.',
        'MENUNGGU PEMBAYARAN',
        'Lanjutkan pembayaran',
        'https://example.test/pay',
        'Ringkasan reservasi',
        [['content_id' => 'maxone-logo'], ['content_id' => 'maxone-banner']]
    );
    email_config_test_assert(
        str_contains($reservationHtml, 'background:#10243d')
            && !str_contains($reservationHtml, 'bgcolor="#10243d"')
            && str_contains($reservationHtml, 'BUKTI PEMESANAN MAXONE')
            && str_contains($reservationHtml, 'maxone-logo'),
        'Guest emails should retain the blue accent without a blue background behind the logo.'
    );
    email_config_test_assert(
        str_contains($reservationHtml, 'Reservasi &lt;MAXONE&gt;')
            && str_contains($reservationHtml, 'cid:maxone-logo')
            && str_contains($reservationHtml, 'Lanjutkan pembayaran')
            && !str_contains($reservationHtml, 'maxone-banner')
            && !str_contains($reservationHtml, 'Syarat &amp; Ketentuan Pemesanan Kamar')
            && !str_contains($reservationHtml, '14.00 WIB'),
        'Guest emails should keep branding and CTAs without a banner or booking terms.'
    );
    $plainTerms = maxone_room_booking_terms_plain_text();
    email_config_test_assert(
        count(maxone_room_booking_terms()['sections']) === 7
            && in_array('- Tarif Non-Refundable: Pemesanan bersifat tidak dapat dibatalkan, tidak dapat diuangkan kembali (non-refundable), tetapi dapat diubah tanggal menginapnya (reschedulable). Perubahan jadwal dapat dilakukan maksimal 24 jam (1x24 jam) sebelum jadwal check-in tanpa dikenakan biaya.', $plainTerms, true)
            && !in_array('- Tarif Fleksibel (Reguler): Pembatalan atau perubahan jadwal dapat dilakukan maksimal 24 jam (1x24 jam) sebelum jadwal check-in tanpa dikenakan biaya. Pembatalan yang dilakukan kurang dari 24 jam sebelum waktu check-in akan dikenakan biaya penalti sebesar 1 (satu) malam menginap.', $plainTerms, true),
        'Booking documents should use the current non-refundable and reschedulable cancellation policy.'
    );
    $hotelHtml = maxone_room_booking_hotel_email_html(
        [
            'guest_name_snapshot' => 'Guest <Example>',
            'guest_email_snapshot' => 'guest@example.test',
            'guest_phone_snapshot' => '+62 812-0000-0000',
            'hotel_name' => 'MAXONE Hotel Dharmahusada',
            'invoice_number' => 'ROOM26121010848B69F9C0',
            'room_name' => 'Deluxe Room',
            'checkin' => '2026-12-11',
            'checkout' => '2026-12-13',
            'room_count' => 1,
            'guests' => 2,
            'include_breakfast' => 1,
            'amount' => 540000,
            'promo_code_snapshot' => '',
            'special_requests' => '',
            'transport_addon' => 0,
        ],
        [['content_id' => 'maxone-logo'], ['content_id' => 'maxone-banner']]
    );
    email_config_test_assert(
        str_contains($hotelHtml, 'BUKTI PEMESANAN MAXONE')
            && str_contains($hotelHtml, 'background:#10243d')
            && !str_contains($hotelHtml, 'bgcolor="#10243d"')
            && str_contains($hotelHtml, 'Nama tamu')
            && str_contains($hotelHtml, 'Guest &lt;Example&gt;')
            && str_contains($hotelHtml, 'cid:maxone-logo')
            && !str_contains($hotelHtml, 'maxone-banner'),
        'Hotel booking notifications should retain the blue accent without a blue logo background or banner.'
    );
    email_config_test_assert(
        str_contains(maxone_smtp_build_mime_message($smtp, 'guest@example.test', 'Status', 'Plain message'), 'Content-Type: text/plain; charset=UTF-8'),
        'Messages without attachments should remain plain-text emails.'
    );
    try {
        maxone_smtp_build_mime_message(
            $smtp,
            'guest@example.test',
            'Voucher',
            'Invalid filename test.',
            [[
                'filename' => '../invoice.pdf',
                'content_type' => 'application/pdf',
                'content' => $samplePdf,
            ]]
        );
        throw new RuntimeException('Unsafe PDF attachment filenames should be rejected.');
    } catch (InvalidArgumentException $exception) {
        email_config_test_assert(
            $exception->getMessage() === 'SMTP attachments must be valid PDF files with safe filenames.',
            'Invalid PDF attachments should produce the expected validation error.'
        );
    }
    email_config_test_assert(
        maxone_room_booking_email_columns('hotel_confirmation')
            === ['hotel_confirmation_email_sent_at', 'hotel_confirmation_email_claimed_at'],
        'Hotel notification sends should use independent retry and deduplication markers.'
    );
    email_config_test_assert(
        maxone_room_booking_confirmation_email_state([
            'payment_status' => 'paid',
            'booking_status' => 'manual_review',
        ]) === 'manual_review'
            && maxone_room_booking_confirmation_email_state([
                'payment_status' => 'paid',
                'booking_status' => 'confirmed',
            ]) === 'confirmed',
        'Paid confirmed and manual-review bookings should receive the correct guest email.'
    );
    email_config_test_assert(
        maxone_room_booking_confirmation_email_state([
            'payment_status' => 'pending',
            'booking_status' => 'confirmed',
        ]) === null
            && maxone_room_booking_confirmation_email_state([
                'payment_status' => 'paid',
                'booking_status' => 'cancelled',
            ]) === null,
        'Unpaid or cancelled bookings should not receive a paid confirmation email.'
    );

    try {
        maxone_smtp_configuration_from_settings([]);
        throw new RuntimeException('Incomplete SMTP settings should be rejected.');
    } catch (RuntimeException $exception) {
        email_config_test_assert(
            $exception->getMessage() === 'SMTP configuration is missing or invalid.',
            'Incomplete SMTP configuration should produce the expected validation error.'
        );
    }
} finally {
    putenv($originalHost === false ? 'SMTP_HOST' : 'SMTP_HOST=' . $originalHost);
    putenv($originalLinkKey === false ? 'MAXONE_BOOKING_LINK_KEY' : 'MAXONE_BOOKING_LINK_KEY=' . $originalLinkKey);
}

echo "Email configuration tests passed.\n";
