<?php
declare(strict_types=1);

require_once __DIR__ . '/room-booking-terms.php';
require_once __DIR__ . '/room-booking.php';

function maxone_room_booking_document_details(PDO $pdo, string $invoice): ?array
{
    $query = $pdo->prepare(
        'SELECT b.invoice_number, b.guest_account_id,
                COALESCE(NULLIF(b.guest_name_snapshot, \'\'), g.full_name) AS guest_name_snapshot,
                COALESCE(NULLIF(b.guest_email_snapshot, \'\'), g.email) AS guest_email_snapshot,
                COALESCE(NULLIF(b.guest_phone_snapshot, \'\'), g.phone) AS guest_phone_snapshot,
                COALESCE(NULLIF(b.room_name_snapshot, \'\'), p.title) AS room_name,
                b.checkin, b.checkout, b.room_count, b.guests, b.adults, b.children,
                b.bed_preference, b.extra_bed, b.extra_bed_rate, b.include_breakfast,
                b.breakfast_rate, b.breakfast_guest_count, b.special_requests, b.payment_url,
                b.transport_addon, b.transport_vehicle, b.transport_rate,
                b.transport_capacity, b.transport_pickup_name, b.transport_pickup_whatsapp,
                b.transport_pickup_address, b.transport_pickup_time, b.transport_maps_pin,
                b.special_greetings_json,
                b.promo_code_snapshot, b.promo_discount_amount, b.amount, b.price_per_night,
                b.payment_status, b.booking_status, b.payment_provider, b.payment_expires_at,
                b.provider_txn_id, b.paid_at, s.hotel_name,
                s.email AS hotel_email
         FROM room_bookings b
         LEFT JOIN promos p ON p.id=b.room_type_id
         LEFT JOIN guest_accounts g ON g.id=b.guest_account_id
         LEFT JOIN settings s ON s.id=1
         WHERE b.invoice_number=?'
    );
    $query->execute([$invoice]);
    $booking = $query->fetch(PDO::FETCH_ASSOC);
    return is_array($booking) ? $booking : null;
}

function maxone_room_booking_local_image_asset(string $storedPath): ?array
{
    $storedPath = trim($storedPath);
    if ($storedPath === ''
        || preg_match('~^(?:https?:)?//~i', $storedPath) === 1
        || preg_match('~^[A-Za-z]:[\\\\/]~', $storedPath) === 1) {
        return null;
    }

    $projectRoot = realpath(dirname(__DIR__));
    if ($projectRoot === false) {
        throw new RuntimeException('Project root could not be resolved for email and PDF images.');
    }
    $relativePath = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($storedPath, '/\\'));
    $imagePath = realpath($projectRoot . DIRECTORY_SEPARATOR . $relativePath);
    $rootPrefix = rtrim($projectRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if ($imagePath === false
        || !is_file($imagePath)
        || stripos($imagePath, $rootPrefix) !== 0) {
        return null;
    }

    $imageSize = filesize($imagePath);
    $imageInfo = @getimagesize($imagePath);
    $mimeTypes = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif'];
    $mimeType = is_array($imageInfo) ? (string)($imageInfo['mime'] ?? '') : '';
    if (!is_int($imageSize) || $imageSize < 8 || $imageSize > 5 * 1024 * 1024
        || !isset($mimeTypes[$mimeType])) {
        return null;
    }

    $content = file_get_contents($imagePath);
    if (!is_string($content)) {
        return null;
    }

    return [
        'path' => $imagePath,
        'content_type' => $mimeType,
        'extension' => $mimeTypes[$mimeType],
        'content' => $content,
    ];
}

function maxone_room_booking_document_logo_asset(): array
{
    $logo = maxone_room_booking_local_image_asset('assets/images/maxone-invoice-email-logo.png');
    if ($logo === null) {
        throw new RuntimeException('The reservation document logo asset is missing or invalid.');
    }

    return $logo;
}

function maxone_room_booking_pdf_escape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function maxone_room_booking_pdf_file_uri(string $path): string
{
    $path = str_replace('\\', '/', $path);
    return 'file://' . (preg_match('~^[A-Za-z]:/~', $path) === 1 ? '/' : '') . $path;
}

function maxone_room_booking_pdf_render(PDO $pdo, string $invoice, bool $requireConfirmed): string
{
    if (preg_match('/^ROOM[0-9]{6}[0-9A-F]{12}$/D', $invoice) !== 1) {
        throw new InvalidArgumentException('Room booking invoice number is invalid.');
    }

    $booking = maxone_room_booking_document_details($pdo, $invoice);
    if (!is_array($booking)) {
        throw new RuntimeException('Room booking details are unavailable for PDF rendering.');
    }

    $isConfirmed = $booking['payment_status'] === 'paid' && $booking['booking_status'] === 'confirmed';
    $isPending = $booking['payment_status'] === 'pending' && $booking['booking_status'] === 'pending';
    if (($requireConfirmed && !$isConfirmed) || (!$requireConfirmed && !$isConfirmed && !$isPending)) {
        throw new RuntimeException($requireConfirmed
            ? 'A voucher PDF is available only for a paid, confirmed booking.'
            : 'A reservation summary PDF is available only for a pending or confirmed booking.');
    }

    $projectRoot = realpath(dirname(__DIR__));
    $autoload = $projectRoot . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php';
    if (!is_file($autoload)) {
        throw new RuntimeException('PDF rendering dependencies are missing. Run composer install.');
    }
    require_once $autoload;

    $checkin = new DateTimeImmutable((string)$booking['checkin']);
    $checkout = new DateTimeImmutable((string)$booking['checkout']);
    $nights = (int)$checkin->diff($checkout)->days;
    if ($nights < 1) {
        throw new RuntimeException('Room booking dates are invalid for PDF rendering.');
    }

    $roomCount = max(1, (int)$booking['room_count']);
    $breakfastGuestCount = max(0, (int)$booking['breakfast_guest_count']);
    $roomAmount = (int)$booking['price_per_night'] * $nights * $roomCount;
    $breakfastAmount = (int)$booking['include_breakfast'] * (int)$booking['breakfast_rate'] * $nights * $breakfastGuestCount;
    $extraBedAmount = (int)$booking['extra_bed'] * (int)$booking['extra_bed_rate'] * $nights * $roomCount;
    $transportAmount = (int)$booking['transport_addon'] * (int)$booking['transport_rate'];
    $specialGreetings = maxone_room_booking_decode_special_greetings_snapshot(
        is_string($booking['special_greetings_json'] ?? null) ? $booking['special_greetings_json'] : null
    );
    $discountAmount = (int)$booking['promo_discount_amount'];
    $totalAmount = (int)$booking['amount'];

    $money = static fn(int $amount): string => 'Rp ' . number_format($amount, 0, ',', '.');
    $date = static fn(string $value): string => (new DateTimeImmutable($value))->format('d/m/Y');
    $details = [
        ['Tipe kamar', (string)$booking['room_name']],
        ['Durasi', $nights . ' malam · ' . $roomCount . ' kamar'],
        ['Jumlah tamu', (int)$booking['adults'] . ' dewasa · ' . (int)$booking['children'] . ' anak'],
        ['Paket', (int)$booking['include_breakfast'] === 1 ? 'Include Breakfast' : 'Room Only'],
    ];
    if ((int)$booking['extra_bed'] === 1) {
        $details[] = ['Extra bed', 'Ya'];
    }
    if ((int)$booking['transport_addon'] === 1) {
        $transportDescription = $booking['transport_vehicle'] !== null
            ? ucfirst((string)$booking['transport_vehicle'])
            : 'Layanan penjemputan';
        if (is_string($booking['transport_pickup_name']) && $booking['transport_pickup_name'] !== '') {
            $transportDescription .= ' · ' . $booking['transport_pickup_name'];
        }
        $details[] = ['Transportasi', $transportDescription];
    }
    if ($specialGreetings !== []) {
        $details[] = [
            'Special Greetings',
            implode(', ', array_map(
                static fn(array $option): string => $option['name']
                    . (trim((string)($option['note'] ?? '')) !== '' ? ' — Catatan: ' . trim($option['note']) : ''),
                $specialGreetings
            )),
        ];
    }

    $paymentRows = [];
    $paymentRows[] = [
        'Kamar · ' . (string)$booking['room_name'],
        $money((int)$booking['price_per_night']) . ' × ' . $nights . ' malam × ' . $roomCount . ' kamar',
        $roomAmount,
    ];
    if ($breakfastAmount > 0) {
        $paymentRows[] = [
            'Sarapan',
            $money((int)$booking['breakfast_rate']) . ' × ' . $breakfastGuestCount . ' porsi × ' . $nights . ' malam',
            $breakfastAmount,
        ];
    }
    if ($extraBedAmount > 0) {
        $paymentRows[] = [
            'Extra bed',
            $money((int)$booking['extra_bed_rate']) . ' × ' . $roomCount . ' kamar × ' . $nights . ' malam',
            $extraBedAmount,
        ];
    }
    if ($transportAmount > 0) {
        $paymentRows[] = ['Transportasi', 'Satu kali per reservasi', $transportAmount];
    }
    foreach ($specialGreetings as $option) {
        $paymentRows[] = [
            'Special Greetings · ' . $option['name'],
            $money($option['price']) . ' × ' . $option['quantity'] . ' kamar'
                . (trim((string)($option['note'] ?? '')) !== '' ? ' · Catatan: ' . trim($option['note']) : ''),
            $option['amount'],
        ];
    }
    if ($discountAmount > 0) {
        $promo = is_string($booking['promo_code_snapshot']) && $booking['promo_code_snapshot'] !== ''
            ? ' · ' . (string)$booking['promo_code_snapshot']
            : '';
        $paymentRows[] = ['Diskon' . $promo, 'Potongan promo', -$discountAmount];
    }

    $paymentProviderLabels = [
        'simulation' => 'Simulasi lokal',
        'doku_sandbox' => 'DOKU Sandbox',
        'doku_production' => 'DOKU',
        'legacy' => 'Metode pembayaran sebelumnya',
    ];
    $paymentStatus = $isConfirmed
        ? 'Lunas dan terkonfirmasi'
        : 'Menunggu pembayaran';
    $paymentInfo = [
        ['Nomor invoice', $invoice],
        ['Status pembayaran', $paymentStatus],
        ['Metode pembayaran', $paymentProviderLabels[$booking['payment_provider']] ?? 'Pembayaran'],
    ];
    if ($isConfirmed && is_string($booking['paid_at']) && $booking['paid_at'] !== '') {
        $paymentInfo[] = ['Tanggal pembayaran', (new DateTimeImmutable($booking['paid_at']))->format('d/m/Y H:i')];
    } elseif (is_string($booking['payment_expires_at']) && $booking['payment_expires_at'] !== '') {
        $paymentInfo[] = ['Batas pembayaran', (new DateTimeImmutable($booking['payment_expires_at']))->format('d/m/Y H:i')];
    }
    if (is_string($booking['provider_txn_id']) && $booking['provider_txn_id'] !== '') {
        $paymentInfo[] = ['ID transaksi', (string)$booking['provider_txn_id']];
    }

    $renderRows = static function (array $rows): string {
        $html = '';
        foreach ($rows as $row) {
            $html .= '<tr><th>' . maxone_room_booking_pdf_escape((string)$row[0]) . '</th><td>'
                . maxone_room_booking_pdf_escape((string)$row[1]) . '</td></tr>';
        }
        return $html;
    };
    $renderPaymentRows = static function (array $rows) use ($money): string {
        $html = '';
        foreach ($rows as $row) {
            $amount = (int)$row[2];
            $formattedAmount = $amount < 0 ? '−' . $money(abs($amount)) : $money($amount);
            $html .= '<tr><td>' . maxone_room_booking_pdf_escape((string)$row[0]) . '</td><td>'
                . maxone_room_booking_pdf_escape((string)$row[1]) . '</td><td class="amount">'
                . maxone_room_booking_pdf_escape($formattedAmount) . '</td></tr>';
        }
        return $html;
    };
    $terms = maxone_room_booking_terms();
    $termsColumns = ['', ''];
    foreach ($terms['sections'] as $index => $section) {
        $column = $index < 3 ? 0 : 1;
        $termsColumns[$column] .= '<div class="terms-group"><h3>'
            . maxone_room_booking_pdf_escape($section['title']) . '</h3><ul>';
        foreach ($section['items'] as $item) {
            $termsColumns[$column] .= '<li>';
            if ($item['lead'] !== '') {
                $termsColumns[$column] .= '<strong>'
                    . maxone_room_booking_pdf_escape($item['lead']) . '</strong> ';
            }
            $termsColumns[$column] .= maxone_room_booking_pdf_escape($item['text']) . '</li>';
        }
        $termsColumns[$column] .= '</ul></div>';
    }
    $termsHtml = '<section class="terms-page"><h2 class="section-title">Syarat &amp; Ketentuan Pemesanan Kamar</h2>'
        . '<p class="terms-hotel">MAXONE Hotel Dharmahusada Surabaya</p>'
        . '<p class="terms-intro">' . maxone_room_booking_pdf_escape($terms['intro']) . '</p>'
        . '<table class="terms-columns"><tr>'
        . '<td class="terms-column">' . $termsColumns[0] . '</td>'
        . '<td class="terms-column">' . $termsColumns[1] . '</td>'
        . '</tr></table></section>';

    $logoAsset = maxone_room_booking_document_logo_asset();
    $logoHtml = '<img class="brand-logo" width="170" src="data:' . maxone_room_booking_pdf_escape(
        $logoAsset['content_type']
    ) . ';base64,' . base64_encode($logoAsset['content']) . '" alt="MAXONE Hotel Dharmahusada">';
    $hotelName = maxone_room_booking_pdf_escape((string)($booking['hotel_name'] ?: 'MAXONE Hotel Dharmahusada'));
    $documentTitle = $isConfirmed ? 'Voucher Reservasi Kamar' : 'Ringkasan Reservasi Kamar';
    $statusClass = $isConfirmed ? 'confirmed' : 'pending';
    $totalLabel = $isConfirmed ? 'Total dibayar' : 'Total tagihan';
    $checkinDate = maxone_room_booking_pdf_escape($date((string)$booking['checkin']));
    $checkoutDate = maxone_room_booking_pdf_escape($date((string)$booking['checkout']));
    $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
        @page{margin:20px 24px}
        *{box-sizing:border-box}
        body{margin:0;color:#25282a;font-family:"DejaVu Sans",Arial,sans-serif;font-size:12px;line-height:1.5;background:#fff}
        .brand-header{width:100%;border-collapse:collapse;table-layout:fixed;background:#fff}
        .brand-header td{vertical-align:middle}
        .brand-cell{width:34%;padding:8px;background:#fff;text-align:center}
        .brand-logo{display:block;width:170px;max-width:100%;height:auto;margin:0 auto}
        .document-heading{width:66%;padding:10px 14px;text-align:left;background:#fff}
        .eyebrow{margin:0 0 3px;color:#2978ff;font-size:9px;font-weight:bold;letter-spacing:1.1px;text-transform:uppercase}
        h1{margin:0;color:#25282a;font-size:16px;line-height:1.2}
        .invoice-number{margin-top:5px;color:#1d5fcf;font-size:15px;font-weight:bold;letter-spacing:.25px}
        .status{display:inline-block;margin-top:6px;padding:5px 8px;border:1px solid #2978ff;border-radius:999px;background:#eaf2ff;color:#1d5fcf;font-size:9px;font-weight:bold;letter-spacing:.3px;text-transform:uppercase}
        .status.pending{border:1px solid #2978ff;background:transparent;color:#1d5fcf}
        .blue-rule{height:4px;margin:0 0 12px;background:#dfeaff;border-bottom:2px solid #2978ff}
        .section{margin-top:15px;padding:0}
        .section-title{margin:0 0 9px;padding:0 0 7px;border-bottom:2px solid #bcd3f8;color:#1d5fcf;font-size:13px;font-weight:bold;letter-spacing:.55px;text-transform:uppercase}
        table.details,table.payment{width:100%;border-collapse:separate;border-spacing:0}
        table.details th,table.details td{padding:9px 10px;border-bottom:1px solid #dfe7f2;background:#fff;text-align:left;vertical-align:top;font-size:12px}
        table.details th{width:31%;color:#607183;font-weight:normal}
        table.details td{color:#25282a;font-weight:bold}
        table.details tr:first-child th,table.details tr:first-child td{border-top:1px solid #dfe7f2}
        table.details tr:first-child th{border-top-left-radius:7px}
        table.details tr:first-child td{border-top-right-radius:7px}
        .dates{width:100%;margin:0 0 9px;border-collapse:separate;border-spacing:9px 0}
        .dates td{width:50%;padding:13px 13px;border:1px solid #cbdcf5;border-radius:8px;background:#edf4ff;vertical-align:top}
        .date-label{display:block;margin-bottom:5px;color:#52739f;font-size:10px;font-weight:bold;letter-spacing:.7px;text-transform:uppercase}
        .date-value{color:#25282a;font-size:15px;font-weight:bold}
        table.payment th{padding:9px 10px;border-bottom:1px solid #9dbef1;background:#2978ff;color:#fff;text-align:left;font-size:10px;letter-spacing:.35px;text-transform:uppercase}
        table.payment td{padding:9px 10px;border-bottom:1px solid #dfe7f2;background:#fff;vertical-align:top;font-size:12px}
        table.payment .amount{text-align:right;white-space:nowrap;font-weight:bold}
        table.payment tfoot td{padding:12px 10px;border:0;border-top:2px solid #2978ff;background:#1d5fcf;color:#fff;font-size:14px;font-weight:bold}
        table.payment tfoot td.amount{color:#fff}
        .payment-info table.details th{width:31%}
        .terms-page{page-break-before:always;color:#364250}
        .terms-page .section-title{margin:0 0 7px;padding-bottom:6px;font-size:14px;color:#1d5fcf}
        .terms-hotel{margin:-3px 0 8px;color:#607183;font-size:10px;font-weight:bold}
        .terms-intro{margin:0 0 10px;color:#596572;font-size:10px;line-height:1.45}
        .terms-columns{width:100%;border-collapse:separate;border-spacing:10px 0;table-layout:fixed}
        .terms-column{width:50%;padding:0;vertical-align:top}
        .terms-group{page-break-inside:avoid;margin:0 0 8px;padding:8px 9px;border:1px solid #cbdcf5;border-radius:6px;background:#fff}
        .terms-group h3{margin:0 0 5px;color:#1d5fcf;font-size:10px;line-height:1.35}
        .terms-group ul{margin:0;padding-left:13px}
        .terms-group li{margin:0 0 3px;padding-left:1px;font-size:9px;line-height:1.4}
    </style></head><body>
        <table class="brand-header"><tr>
          <td class="document-heading"><p class="eyebrow">BUKTI PEMESANAN MAXONE</p>
            <h1>' . $documentTitle . '</h1>
            <div class="invoice-number">' . maxone_room_booking_pdf_escape($invoice) . '</div>
            <span class="status ' . $statusClass . '">' . maxone_room_booking_pdf_escape(strtoupper($paymentStatus)) . '</span>
          </td>
          <td class="brand-cell">' . $logoHtml . '</td>
        </tr></table>
        <div class="blue-rule"></div>
        <section class="section"><h2 class="section-title">Informasi tamu</h2><table class="details"><tbody>'
            . $renderRows([
                ['Nama', (string)$booking['guest_name_snapshot']],
                ['Email', (string)$booking['guest_email_snapshot']],
                ['Telepon', (string)$booking['guest_phone_snapshot']],
            ]) . '</tbody></table></section>
        <section class="section"><h2 class="section-title">Detail reservasi</h2>
          <table class="dates"><tr>
            <td><span class="date-label">Check-in</span><span class="date-value">' . $checkinDate . '</span></td>
            <td><span class="date-label">Check-out</span><span class="date-value">' . $checkoutDate . '</span></td>
          </tr></table>
          <table class="details"><tbody>'
            . $renderRows($details) . '</tbody></table></section>
        <section class="section"><h2 class="section-title">Rincian pembayaran</h2>
          <table class="payment"><thead><tr><th>Komponen</th><th>Perhitungan</th><th class="amount">Jumlah</th></tr></thead>
          <tbody>' . $renderPaymentRows($paymentRows) . '</tbody>
          <tfoot><tr><td colspan="2">' . $totalLabel . '</td><td class="amount">' . $money($totalAmount) . '</td></tr></tfoot></table>
        </section>
        <section class="section payment-info"><h2 class="section-title">Informasi pembayaran</h2><table class="details"><tbody>'
            . $renderRows($paymentInfo) . '</tbody></table></section>'
            . $termsHtml . '
    </body></html>';

    $options = new \Dompdf\Options();
    $options->set('isRemoteEnabled', false);
    $options->set('defaultMediaType', 'print');
    $options->setChroot($projectRoot);

    $dompdf = new \Dompdf\Dompdf($options);
    $dompdf->setBasePath('file:///' . str_replace('\\', '/', $projectRoot) . '/');
    $dompdf->setPaper('A4', 'portrait');
    $dompdf->loadHtml($html, 'UTF-8');
    $dompdf->render();
    $pdf = $dompdf->output();
    if (!str_starts_with($pdf, '%PDF-')) {
        throw new RuntimeException('PDF renderer returned an invalid reservation document.');
    }

    return $pdf;
}

function maxone_room_booking_bill_pdf(PDO $pdo, string $invoice): string
{
    return maxone_room_booking_pdf_render($pdo, $invoice, true);
}

function maxone_room_booking_reservation_pdf(PDO $pdo, string $invoice): string
{
    return maxone_room_booking_pdf_render($pdo, $invoice, false);
}
