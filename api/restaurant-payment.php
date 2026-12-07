<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
$paymentConfig = require __DIR__ . '/../config/payment.php';

function restaurant_payment_response(int $status, array $body): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $invoice = trim((string)($_GET['invoice'] ?? ''));
    if (!preg_match('/^FOOD[0-9A-F]{18}$/', $invoice)) {
        http_response_code(400);
        exit('Nomor pesanan tidak valid.');
    }

    $query = $pdo->prepare(
        'SELECT id, invoice_number, guest, delivery_time, notes, amount, promo_code_snapshot,
                promo_discount_amount, payment_status, payment_expires_at, paid_at, created_at
         FROM restaurant_orders WHERE invoice_number=?'
    );
    $query->execute([$invoice]);
    $order = $query->fetch();
    if (!$order) {
        http_response_code(404);
        exit('Pesanan tidak ditemukan.');
    }
    if ($order['payment_status'] === 'pending' && $order['payment_expires_at'] !== null
        && strtotime((string)$order['payment_expires_at'] . ' UTC') <= time()) {
        $pdo->prepare("UPDATE restaurant_orders SET payment_status='expired' WHERE id=? AND payment_status='pending'")
            ->execute([(int)$order['id']]);
        $order['payment_status'] = 'expired';
    }
    if (isset($_GET['status_check'])) {
        restaurant_payment_response(200, [
            'ok' => true,
            'status' => (string)$order['payment_status'],
        ]);
    }

    $statusText = [
        'paid' => 'Pembayaran berhasil. Berikut struk pesanan Anda.',
        'pending' => 'Pembayaran sedang menunggu konfirmasi. Silakan periksa kembali beberapa saat lagi.',
        'failed' => 'Pembayaran gagal. Silakan mulai pesanan baru atau hubungi hotel.',
        'expired' => 'Batas waktu pembayaran telah berakhir. Silakan mulai pesanan baru.',
    ];
    $message = $statusText[$order['payment_status']] ?? 'Status pembayaran belum tersedia.';
    $itemsQuery = $pdo->prepare(
        'SELECT item_name, quantity, unit_price, line_total FROM restaurant_order_items WHERE order_id=? ORDER BY id'
    );
    $itemsQuery->execute([(int)$order['id']]);
    $items = $itemsQuery->fetchAll(PDO::FETCH_ASSOC);
    $settings = $pdo->query('SELECT hotel_name, restaurant_logo, logo FROM settings WHERE id=1')->fetch(PDO::FETCH_ASSOC);
    $logo = trim((string)($settings['restaurant_logo'] ?? ''));
    if ($logo === '') {
        $logo = trim((string)($settings['logo'] ?? ''));
    }
    $logoUrl = $logo === '' ? '' : (preg_match('~^https?://~i', $logo) ? $logo : '../' . ltrim($logo, '/\\'));
    $subtotal = array_sum(array_map(static fn(array $item): int => (int)$item['line_total'], $items));
    $discountAmount = (int)$order['promo_discount_amount'];
    $isPaid = $order['payment_status'] === 'paid';
    $deliveryLabels = [
        'ASAP' => 'Secepatnya',
        '15 minutes' => '15 menit lagi',
        '30 minutes' => '30 menit lagi',
        'pickup' => 'Ambil sendiri di restoran',
    ];
    $deliveryLabel = $deliveryLabels[$order['delivery_time']] ?? (string)$order['delivery_time'];
    $orderDate = strtotime((string)($order['paid_at'] ?: $order['created_at']));
    $formattedDate = $orderDate === false ? (string)($order['paid_at'] ?: $order['created_at']) : date('d/m/Y H:i', $orderDate);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">';
    echo '<title>' . ($isPaid ? 'Struk pesanan' : 'Status pesanan') . ' | ' . htmlspecialchars((string)($settings['hotel_name'] ?? 'MAXONE'), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</title>';
    echo '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>';
    echo '<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="../assets/css/restaurant.css"></head><body class="restaurant-receipt-page">';
    echo '<main class="restaurant-receipt-wrap"><article class="restaurant-receipt">';
    if ($logoUrl !== '') {
        echo '<img class="restaurant-receipt-logo" src="' . htmlspecialchars($logoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="Logo restoran">';
    }
    echo '<span class="restaurant-eyebrow">MAXONE RESTAURANT</span><h1>' . ($isPaid ? 'Struk Pesanan' : 'Status Pesanan') . '</h1>';
    echo '<p class="restaurant-receipt-status ' . htmlspecialchars((string)$order['payment_status'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
    echo '<div class="restaurant-receipt-meta"><span>Invoice</span><strong>' . htmlspecialchars((string)$order['invoice_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>';
    echo '<span>Nama</span><strong>' . htmlspecialchars((string)$order['guest'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>';
    echo '<span>Pengantaran</span><strong>' . htmlspecialchars($deliveryLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>';
    echo '<span>Tanggal</span><strong>' . htmlspecialchars($formattedDate, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong></div>';
    echo '<section class="restaurant-receipt-items"><h2>Rincian pesanan</h2>';
    echo '<table class="restaurant-receipt-table"><thead><tr><th>Menu</th><th>Qty</th><th>Total</th></tr></thead><tbody>';
    foreach ($items as $item) {
        echo '<tr><td>' . htmlspecialchars((string)$item['item_name'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
            . '<small>Rp ' . number_format((int)$item['unit_price'], 0, ',', '.') . ' / item</small></td>';
        echo '<td>' . (int)$item['quantity'] . '</td><td>Rp ' . number_format((int)$item['line_total'], 0, ',', '.') . '</td></tr>';
    }
    echo '</tbody></table></section>';
    if (trim((string)$order['notes']) !== '') {
        echo '<p class="restaurant-receipt-notes"><strong>Catatan</strong><br>' . nl2br(htmlspecialchars((string)$order['notes'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')) . '</p>';
    }
    echo '<div class="restaurant-receipt-totals"><span>Subtotal</span><strong>Rp ' . number_format($subtotal, 0, ',', '.') . '</strong>';
    if ($discountAmount > 0) {
        echo '<span>Voucher ' . htmlspecialchars((string)$order['promo_code_snapshot'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</span><strong>−Rp ' . number_format($discountAmount, 0, ',', '.') . '</strong>';
    }
    echo '<span class="restaurant-receipt-grand-label">' . ($isPaid ? 'Total dibayar' : 'Total pesanan') . '</span><strong class="restaurant-receipt-grand-total">Rp ' . number_format((int)$order['amount'], 0, ',', '.') . '</strong></div>';
    if ($isPaid) {
        echo '<div class="restaurant-receipt-actions"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button><a href="../restaurant.php">Pesan lagi</a></div>';
    } else {
        if ($order['payment_status'] === 'pending') {
            echo '<p class="restaurant-receipt-poll-hint" id="restaurantPaymentPollHint" role="status" aria-live="polite">Status diperiksa otomatis. Anda juga dapat memeriksanya kembali.</p>';
        }
        echo '<div class="restaurant-receipt-actions"><button type="button" onclick="window.location.reload()">Periksa status lagi</button><a href="../restaurant.php">Kembali ke menu</a></div>';
    }
    echo '</article></main>';
    if ($order['payment_status'] === 'pending') {
        $statusUrl = '?invoice=' . rawurlencode((string)$order['invoice_number']) . '&status_check=1';
        echo '<script>(()=>{const endpoint=' . json_encode($statusUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';let checks=0;const poll=async()=>{if(checks>=24)return;checks++;try{const response=await fetch(endpoint,{cache:"no-store",headers:{"Accept":"application/json"}});const result=await response.json();if(response.ok&&result.ok&&result.status!=="pending"){window.location.reload();return;}}catch(error){console.error("Unable to refresh restaurant payment status.",error);}if(checks<24)window.setTimeout(poll,5000);};window.setTimeout(poll,5000);})();</script>';
    }
    echo '</body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    restaurant_payment_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

$rawBody = file_get_contents('php://input');
$clientId = $_SERVER['HTTP_CLIENT_ID'] ?? '';
$requestId = $_SERVER['HTTP_REQUEST_ID'] ?? '';
$timestamp = $_SERVER['HTTP_REQUEST_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_SIGNATURE'] ?? '';
$requestTarget = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!is_string($requestTarget) || $clientId !== $paymentConfig['doku']['client_id']
    || $requestId === '' || $timestamp === '' || $signature === '') {
    restaurant_payment_response(401, ['ok' => false, 'code' => 'invalid_notification']);
}

$digest = base64_encode(hash('sha256', $rawBody, true));
$components = "Client-Id:$clientId\nRequest-Id:$requestId\nRequest-Timestamp:$timestamp\nRequest-Target:$requestTarget\nDigest:$digest";
$expectedSignature = 'HMACSHA256=' . base64_encode(hash_hmac(
    'sha256',
    $components,
    $paymentConfig['doku']['secret_key'],
    true
));
if (!hash_equals($expectedSignature, $signature)) {
    restaurant_payment_response(401, ['ok' => false, 'code' => 'invalid_notification_signature']);
}

try {
    $notification = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    restaurant_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}

$invoice = $notification['order']['invoice_number'] ?? '';
$amount = filter_var($notification['order']['amount'] ?? null, FILTER_VALIDATE_INT);
$transactionStatus = strtoupper((string)($notification['transaction']['status'] ?? ''));
if (!is_string($invoice) || !preg_match('/^FOOD[0-9A-F]{18}$/', $invoice)
    || $amount === false || !in_array($transactionStatus, ['SUCCESS', 'FAILED', 'EXPIRED'], true)) {
    restaurant_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}

$orderQuery = $pdo->prepare('SELECT id, amount, payment_status FROM restaurant_orders WHERE invoice_number=?');
$orderQuery->execute([$invoice]);
$order = $orderQuery->fetch();
if (!$order || (int)$order['amount'] !== $amount) {
    restaurant_payment_response(404, ['ok' => false, 'code' => 'order_not_found_or_amount_mismatch']);
}

if ($transactionStatus === 'SUCCESS') {
    $update = $pdo->prepare(
        "UPDATE restaurant_orders SET payment_status='paid', paid_at=COALESCE(paid_at, UTC_TIMESTAMP())
         WHERE id=? AND payment_status<>'paid'"
    );
    $update->execute([$order['id']]);
} elseif ($order['payment_status'] === 'pending') {
    $newStatus = strtolower($transactionStatus);
    $pdo->prepare('UPDATE restaurant_orders SET payment_status=? WHERE id=? AND payment_status=?')
        ->execute([$newStatus, $order['id'], 'pending']);
}

restaurant_payment_response(200, ['ok' => true]);
