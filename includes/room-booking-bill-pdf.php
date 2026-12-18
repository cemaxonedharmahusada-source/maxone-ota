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
                b.room_preference, b.bed_preference, b.extra_bed, b.extra_bed_rate, b.include_breakfast,
                b.breakfast_rate, b.breakfast_guest_count, b.special_requests, b.payment_url,
                b.transport_addon, b.transport_vehicle, b.transport_rate,
                b.transport_capacity, b.transport_pickup_name, b.transport_pickup_whatsapp,
                b.transport_pickup_address, b.transport_pickup_time, b.transport_maps_pin,
                b.special_greetings_json,
                b.promo_code_snapshot, b.promo_discount_amount, b.amount, b.price_per_night, b.nightly_rates_json,
                b.currency, b.created_at,
                b.payment_status, b.booking_status, b.payment_provider, b.payment_expires_at,
                b.provider_txn_id, b.paid_at, s.hotel_name, s.city, s.address, s.phone, s.landline,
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
    $nightlyBreakdown = maxone_room_booking_nightly_breakdown(
        (string)$booking['checkin'],
        (string)$booking['checkout'],
        $roomCount,
        (int)$booking['price_per_night'],
        maxone_room_booking_decode_nightly_rates(
            is_string($booking['nightly_rates_json'] ?? null) ? $booking['nightly_rates_json'] : null
        )
    );
    $roomAmount = array_sum(array_column($nightlyBreakdown, 'subtotal'));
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
    $packageName = (int)$booking['include_breakfast'] === 1 ? 'Include Breakfast' : 'Room Only';
    $details = [
        ['Tipe kamar', (string)$booking['room_name'] . ' · ' . $roomCount . ' kamar'],
        ['Durasi dan tamu', $nights . ' malam · ' . (int)$booking['adults'] . ' dewasa · '
            . (int)$booking['children'] . ' anak'],
        ['Paket harga', $packageName],
    ];
    if ($booking['bed_preference'] !== null) {
        $details[] = ['Pilihan bed', maxone_room_bed_preference_label((string)$booking['bed_preference'])];
    }
    if (in_array($booking['room_preference'], ['smoking', 'non_smoking'], true)) {
        $details[] = ['Preferensi kamar', $booking['room_preference'] === 'smoking' ? 'Smoking' : 'Non-Smoking'];
    }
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
        $nights . ' malam × ' . $roomCount . ' kamar · tarif per malam sesuai rincian di atas',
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
    $renderNightRows = static function (array $rows) use ($money): string {
        $html = '';
        foreach ($rows as $row) {
            $html .= '<tr><td>' . maxone_room_booking_pdf_escape((string)$row['date']) . '</td><td>'
                . maxone_room_booking_pdf_escape($money((int)$row['price_per_room'])) . '</td><td>'
                . (int)$row['room_count'] . ' kamar</td><td class="amount">'
                . maxone_room_booking_pdf_escape($money((int)$row['subtotal'])) . '</td></tr>';
        }
        return $html;
    };
    $terms = maxone_room_booking_terms();
    $cancellationItems = [];
    $termsColumns = ['', ''];
    foreach ($terms['sections'] as $index => $section) {
        if (strpos($section['title'], 'Kebijakan Pembatalan') !== false) {
            $cancellationItems = $section['items'];
        }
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
    $hotelContactParts = array_filter([
        trim((string)($booking['address'] ?? '')),
        trim((string)($booking['city'] ?? '')),
        trim((string)($booking['phone'] ?? '')),
        trim((string)($booking['landline'] ?? '')),
        trim((string)($booking['hotel_email'] ?? '')),
    ], static fn(string $part): bool => $part !== '');
    $hotelContact = maxone_room_booking_pdf_escape(implode(' · ', $hotelContactParts));
    $documentTitle = $isConfirmed ? 'Voucher Reservasi Kamar' : 'Ringkasan Reservasi Kamar';
    $statusClass = $isConfirmed ? 'confirmed' : 'pending';
    $totalLabel = $isConfirmed ? 'Total dibayar' : 'Total tagihan';
    $checkinDate = maxone_room_booking_pdf_escape($date((string)$booking['checkin']));
    $checkoutDate = maxone_room_booking_pdf_escape($date((string)$booking['checkout']));
    $nightTableRows = $renderNightRows($nightlyBreakdown);
    $cancellationHtml = '';
    foreach ($cancellationItems as $item) {
        $cancellationHtml .= '<li>'
            . ($item['lead'] !== '' ? '<strong>' . maxone_room_booking_pdf_escape($item['lead']) . '</strong> ' : '')
            . maxone_room_booking_pdf_escape($item['text']) . '</li>';
    }
    $html = '<!doctype html><html lang="id"><head><meta charset="utf-8"><style>
        @page{margin:18px 22px}
        *{box-sizing:border-box}
        body{margin:0;color:#172438;font-family:"DejaVu Sans",Arial,sans-serif;font-size:10px;line-height:1.45;background:#fff}
        table{width:100%;border-collapse:collapse}
        .brand-header{margin-bottom:10px;border-bottom:3px solid #10243d}
        .brand-header td{padding:8px 10px 12px;vertical-align:middle}
        .brand-cell{width:25%;text-align:left}
        .brand-logo{display:block;width:135px;max-width:100%;height:auto}
        .document-heading{width:75%;text-align:right}
        .eyebrow{margin:0 0 4px;color:#a86f25;font-size:8px;font-weight:bold;letter-spacing:1.2px;text-transform:uppercase}
        h1{margin:0;color:#10243d;font-size:21px;line-height:1.2}
        .hotel-name{margin:5px 0 2px;color:#10243d;font-size:11px;font-weight:bold}
        .hotel-contact{margin:0;color:#687486;font-size:8px}
        .status-line{margin:8px 0 11px;text-align:right}
        .status{display:inline-block;padding:5px 9px;border:1px solid #b9ddcd;border-radius:12px;background:#edf8f1;color:#286247;font-size:8px;font-weight:bold;letter-spacing:.45px;text-transform:uppercase}
        .status.pending{border-color:#edd5a5;background:#fff8e9;color:#765016}
        .reference{margin:0 0 12px;border:1px solid #dfe5ec;border-radius:5px;background:#f7f9fc}
        .reference td{width:50%;padding:8px 10px;vertical-align:top}
        .label{display:block;margin-bottom:3px;color:#687486;font-size:7px;font-weight:bold;letter-spacing:.65px;text-transform:uppercase}
        .value{color:#172438;font-size:10px;font-weight:bold;overflow-wrap:anywhere}
        .section{margin-top:12px}
        .section-title{margin:0 0 7px;padding:0 0 5px;border-bottom:1px solid #dfe5ec;color:#10243d;font-size:10px;font-weight:bold;letter-spacing:.55px;text-transform:uppercase;page-break-after:avoid}
        .guest-grid{border:1px solid #e2e7ed;border-radius:5px}
        .guest-grid td{width:33.33%;padding:7px 9px;vertical-align:top}
        .stay{margin:0 0 8px;border-spacing:8px 0}
        .stay td{width:50%;padding:9px 10px;border:1px solid #dfe5ec;border-radius:5px;background:#f7f9fc;vertical-align:top}
        .stay-time{display:block;margin-top:2px;color:#687486;font-size:8px}
        table.details{border:1px solid #e2e7ed;border-radius:5px}
        table.details th,table.details td{padding:6px 8px;border-bottom:1px solid #e8ecf1;text-align:left;vertical-align:top}
        table.details tr:last-child th,table.details tr:last-child td{border-bottom:0}
        table.details th{width:32%;color:#687486;font-weight:normal}
        table.details td{color:#172438;font-weight:bold}
        table.breakdown,table.payment{table-layout:fixed}
        table.breakdown th,table.payment th{padding:7px 8px;background:#10243d;color:#fff;text-align:left;font-size:7px;letter-spacing:.35px;text-transform:uppercase}
        table.breakdown td,table.payment td{padding:6px 8px;border-bottom:1px solid #e2e7ed;background:#fff;vertical-align:top;font-size:8px}
        table.breakdown thead{display:table-header-group}
        table.breakdown tr{page-break-inside:avoid}
        table.breakdown .amount,table.payment .amount{text-align:right;white-space:nowrap;font-weight:bold}
        table.breakdown tfoot td{border-top:1px solid #10243d;background:#f1f4f8;color:#10243d;font-weight:bold}
        table.payment tfoot td{padding:9px 8px;border:0;background:#10243d;color:#fff;font-size:11px;font-weight:bold}
        table.payment tfoot td.amount{color:#fff}
        .policy{padding:8px 10px;border:1px solid #e7d8bd;border-left:3px solid #a86f25;border-radius:4px;background:#fffaf2}
        .policy ul{margin:0;padding-left:14px}
        .policy li{margin:0 0 3px;color:#4f5661;font-size:8px}
        .terms-page{page-break-before:always;color:#10243d}
        .terms-page .section-title{margin:0 0 7px;padding-bottom:6px;font-size:14px;color:#10243d}
        .terms-hotel{margin:-3px 0 8px;color:#687486;font-size:9px;font-weight:bold}
        .terms-intro{margin:0 0 10px;color:#687486;font-size:9px;line-height:1.45}
        .terms-columns{border-spacing:10px 0;table-layout:fixed}
        .terms-column{width:50%;padding:0;vertical-align:top}
        .terms-group{page-break-inside:avoid;margin:0 0 8px;padding:8px 9px;border:1px solid #dfe5ec;border-radius:5px;background:#fff}
        .terms-group h3{margin:0 0 5px;color:#10243d;font-size:9px;line-height:1.35}
        .terms-group ul{margin:0;padding-left:13px}
        .terms-group li{margin:0 0 3px;padding-left:1px;color:#4f5661;font-size:8px;line-height:1.4}
    </style></head><body>
        <table class="brand-header"><tr>
          <td class="brand-cell">' . $logoHtml . '</td>
          <td class="document-heading"><p class="eyebrow">MAXONE HOTEL DHARMAHUSADA</p>
            <h1>' . $documentTitle . '</h1>
            <p class="hotel-name">' . $hotelName . '</p>
            <p class="hotel-contact">' . $hotelContact . '</p>
          </td>
        </tr></table>
        <div class="status-line"><span class="status ' . $statusClass . '">'
            . maxone_room_booking_pdf_escape(strtoupper($paymentStatus)) . '</span></div>
        <table class="reference"><tr>
          <td><span class="label">Nomor reservasi</span><span class="value">'
            . maxone_room_booking_pdf_escape($invoice) . '</span></td>
          <td><span class="label">Tanggal pemesanan</span><span class="value">'
            . maxone_room_booking_pdf_escape((new DateTimeImmutable((string)$booking['created_at']))->format('d/m/Y H:i'))
            . '</span></td>
        </tr></table>
        <section class="section"><h2 class="section-title">Informasi tamu utama</h2>
          <table class="guest-grid"><tr>
            <td><span class="label">Nama</span><span class="value">'
            . maxone_room_booking_pdf_escape((string)$booking['guest_name_snapshot']) . '</span></td>
            <td><span class="label">Email</span><span class="value">'
            . maxone_room_booking_pdf_escape((string)$booking['guest_email_snapshot']) . '</span></td>
            <td><span class="label">Telepon</span><span class="value">'
            . maxone_room_booking_pdf_escape((string)$booking['guest_phone_snapshot']) . '</span></td>
          </tr></table></section>
        <section class="section"><h2 class="section-title">Detail masa inap</h2>
          <table class="stay"><tr>
            <td><span class="label">Check-in</span><span class="value">' . $checkinDate . '</span><span class="stay-time">Mulai pukul 14.00 WIB</span></td>
            <td><span class="label">Check-out</span><span class="value">' . $checkoutDate . '</span><span class="stay-time">Maksimal pukul 12.00 WIB</span></td>
          </tr></table>
          <table class="details"><tbody>' . $renderRows($details) . '</tbody></table></section>
        <section class="section"><h2 class="section-title">Rincian kamar per malam</h2>
          <table class="breakdown"><thead><tr><th>Tanggal malam</th><th>Tarif per kamar</th><th>Jumlah kamar</th><th class="amount">Subtotal malam</th></tr></thead>
          <tbody>' . $nightTableRows . '</tbody>
          <tfoot><tr><td colspan="3">Subtotal kamar · ' . $nights . ' malam</td><td class="amount">'
            . maxone_room_booking_pdf_escape($money($roomAmount)) . '</td></tr></tfoot></table></section>
        <section class="section"><h2 class="section-title">Rincian pembayaran</h2>
          <table class="payment"><thead><tr><th>Komponen</th><th>Perhitungan</th><th class="amount">Jumlah</th></tr></thead>
          <tbody>' . $renderPaymentRows($paymentRows) . '</tbody>
          <tfoot><tr><td colspan="2">' . $totalLabel . '</td><td class="amount">'
            . maxone_room_booking_pdf_escape($money($totalAmount)) . '</td></tr></tfoot></table>
        </section>
        <section class="section"><h2 class="section-title">Informasi pembayaran</h2>
          <table class="details"><tbody>' . $renderRows($paymentInfo) . '</tbody></table></section>
        <section class="section"><h2 class="section-title">Kebijakan pembatalan dan no-show</h2>
          <div class="policy"><ul>' . $cancellationHtml . '</ul></div></section>'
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
