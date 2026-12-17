<?php
declare(strict_types=1);

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/doku-checkout.php';
require_once __DIR__ . '/../includes/guest-auth.php';
require_once __DIR__ . '/../includes/restaurant-payment-lifecycle.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once __DIR__ . '/../includes/payment-config-loader.php';
$paymentConfig = maxone_load_payment_config(dirname(__DIR__));
header('Cache-Control: no-store');
header('Pragma: no-cache');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
header('X-Content-Type-Options: nosniff');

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

    $guestAccount = guest_auth_current_user($pdo);
    $guestAccountId = $guestAccount === null ? null : (int)$guestAccount['id'];
    $receiptAccessKey = $_SESSION['restaurant_receipt_access_key'] ?? '';
    $sessionHash = is_string($receiptAccessKey) && preg_match('/^[a-f0-9]{64}$/D', $receiptAccessKey)
        ? maxone_restaurant_receipt_session_hash($receiptAccessKey)
        : '';
    $hasFulfillmentSchema = maxone_restaurant_fulfillment_schema_ready($pdo);
    $fulfillmentColumn = $hasFulfillmentSchema
        ? 'order_fulfillment_status'
        : "'unavailable' AS order_fulfillment_status";
    $feeColumns = maxone_restaurant_fee_schema_ready($pdo)
        ? 'service_charge_percent, service_charge_amount, tax_percent, tax_amount'
        : '0 AS service_charge_percent, 0 AS service_charge_amount, 0 AS tax_percent, 0 AS tax_amount';
    $query = $pdo->prepare(
        'SELECT id, invoice_number, guest, guest_account_id, receipt_session_hash, provider_profile,
                delivery_time, notes, amount, promo_code_snapshot, promo_discount_amount,
                ' . $feeColumns . ',
                payment_status, payment_expires_at, provider_reconciled_at, paid_at, created_at, '
            . $fulfillmentColumn . '
         FROM restaurant_orders WHERE invoice_number=?'
    );
    $query->execute([$invoice]);
    $order = $query->fetch();
    if (!$order || !maxone_restaurant_receipt_can_access($order, $sessionHash, $guestAccountId)) {
        http_response_code(404);
        exit('Pesanan tidak ditemukan. Jika Anda pemilik pesanan lama dan kehilangan akses, hubungi hotel melalui kanal resmi dengan nomor invoice.');
    }
    if (maxone_restaurant_effective_provider_profile($order) === 'legacy_unknown') {
        if (!in_array($order['payment_status'], ['paid', 'refunded'], true)) {
            $order['payment_status'] = 'unknown';
        }
    }
    if ($order['payment_status'] === 'pending' && $order['payment_expires_at'] !== null) {
        $pdo->prepare(
            "UPDATE restaurant_orders SET payment_status='unknown'
             WHERE id=? AND payment_status='pending' AND payment_expires_at<=UTC_TIMESTAMP()
               AND COALESCE(order_fulfillment_status,'')<>'cancelled'"
        )
            ->execute([(int)$order['id']]);
        $statusQuery = $pdo->prepare('SELECT payment_status, provider_reconciled_at FROM restaurant_orders WHERE id=?');
        $statusQuery->execute([(int)$order['id']]);
        $currentOrderState = $statusQuery->fetch(PDO::FETCH_ASSOC);
        if (is_array($currentOrderState)) {
            $order['payment_status'] = (string)$currentOrderState['payment_status'];
            $order['provider_reconciled_at'] = $currentOrderState['provider_reconciled_at'];
        }
    }
    if (in_array($order['payment_status'], ['failed', 'expired', 'voided', 'refunded'], true)
        && $order['provider_reconciled_at'] === null) {
        $order['payment_status'] = 'unknown';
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
        'unknown' => 'Status pembayaran belum dapat dipastikan. Pesanan sedang menunggu rekonsiliasi.',
        'failed' => 'Pembayaran gagal. Silakan mulai pesanan baru atau hubungi hotel.',
        'expired' => 'Batas waktu pembayaran telah berakhir. Silakan mulai pesanan baru.',
        'voided' => 'Transaksi dibatalkan oleh penyedia pembayaran.',
        'refunded' => 'Penyedia pembayaran mencatat transaksi ini sebagai refund.',
    ];
    $message = $statusText[$order['payment_status']] ?? 'Status pembayaran belum tersedia.';
    if ($order['payment_status'] === 'paid' && $order['order_fulfillment_status'] === 'manual_review') {
        $message = 'Pembayaran berhasil. Pesanan menunggu tinjauan manual sebelum diproses.';
    }
    $fulfillmentLabels = [
        'pending' => 'Menunggu diproses',
        'manual_review' => 'Menunggu tinjauan manual',
        'processing' => 'Sedang diproses',
        'completed' => 'Selesai',
        'cancelled' => 'Dibatalkan',
        'unavailable' => 'Belum tersedia',
    ];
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
    $isUnresolved = in_array($order['payment_status'], ['pending', 'unknown'], true);
    $canCheckProviderStatus = $isUnresolved
        && maxone_restaurant_sandbox_status_inquiry_allowed(
            (string)($paymentConfig['doku']['mode'] ?? ''),
            maxone_restaurant_effective_provider_profile($order)
        );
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
    echo '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">';
    echo '<link rel="stylesheet" href="../assets/css/restaurant.css">';
    echo '<link rel="stylesheet" href="../assets/css/typography.css?v=' . filemtime(__DIR__ . '/../assets/css/typography.css') . '"></head><body class="restaurant-receipt-page">';
    echo '<main class="restaurant-receipt-wrap"><article class="restaurant-receipt">';
    if ($logoUrl !== '') {
        echo '<img class="restaurant-receipt-logo" src="' . htmlspecialchars($logoUrl, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '" alt="Logo restoran">';
    }
    echo '<span class="restaurant-eyebrow">MAXONE RESTAURANT</span><h1>' . ($isPaid ? 'Struk Pesanan' : 'Status Pesanan') . '</h1>';
    echo '<p class="restaurant-receipt-status ' . htmlspecialchars((string)$order['payment_status'], ENT_QUOTES, 'UTF-8') . '">' . htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</p>';
    echo '<div class="restaurant-receipt-meta"><span>Invoice</span><strong>' . htmlspecialchars((string)$order['invoice_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>';
    echo '<span>Nama</span><strong>' . htmlspecialchars((string)$order['guest'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>';
    echo '<span>Pengantaran</span><strong>' . htmlspecialchars($deliveryLabel, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</strong>';
    echo '<span>Status pemenuhan</span><strong>' . htmlspecialchars(
        $fulfillmentLabels[(string)($order['order_fulfillment_status'] ?? 'unavailable')] ?? 'Perlu verifikasi',
        ENT_QUOTES | ENT_SUBSTITUTE,
        'UTF-8'
    ) . '</strong>';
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
    if ((int)$order['service_charge_percent'] > 0) {
        echo '<span>Service charge (' . (int)$order['service_charge_percent'] . '%)</span><strong>Rp '
            . number_format((int)$order['service_charge_amount'], 0, ',', '.') . '</strong>';
    }
    if ((int)$order['tax_percent'] > 0) {
        echo '<span>Tax (' . (int)$order['tax_percent'] . '%)</span><strong>Rp '
            . number_format((int)$order['tax_amount'], 0, ',', '.') . '</strong>';
    }
    echo '<span class="restaurant-receipt-grand-label">' . ($isPaid ? 'Total dibayar' : 'Total pesanan') . '</span><strong class="restaurant-receipt-grand-total">Rp ' . number_format((int)$order['amount'], 0, ',', '.') . '</strong></div>';
    if ($isPaid) {
        echo '<div class="restaurant-receipt-actions"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button><a href="../restaurant.php">Pesan lagi</a></div>';
    } else {
        if ($isUnresolved) {
            echo '<p class="restaurant-receipt-poll-hint" id="restaurantPaymentPollHint" role="status" aria-live="polite">Status diperiksa otomatis. Anda juga dapat memeriksanya kembali.</p>';
        }
        echo '<div class="restaurant-receipt-actions">';
        if ($canCheckProviderStatus) {
            echo '<button type="button" id="restaurantCheckDokuStatus" data-invoice="'
                . htmlspecialchars((string)$order['invoice_number'], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '" data-csrf="' . htmlspecialchars(csrf(), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')
                . '">Periksa status ke DOKU</button>';
        }
        echo '<button type="button" onclick="window.location.reload()">Periksa halaman lagi</button><a href="../restaurant.php">Kembali ke menu</a></div>';
    }
    echo '</article></main>';
    if ($canCheckProviderStatus) {
        echo '<script>(()=>{const button=document.getElementById("restaurantCheckDokuStatus");const hint=document.getElementById("restaurantPaymentPollHint");if(!button)return;button.addEventListener("click",async()=>{button.disabled=true;if(hint)hint.textContent="Memeriksa status terbaru ke DOKU...";try{const response=await fetch("restaurant-payment-status.php",{method:"POST",credentials:"same-origin",headers:{"Content-Type":"application/json","Accept":"application/json","X-CSRF-Token":button.dataset.csrf},body:JSON.stringify({invoice:button.dataset.invoice})});const result=await response.json();if(!response.ok||result.ok!==true)throw new Error(result.code==="payment_gateway_not_configured"?"Kredensial DOKU untuk pesanan ini belum tersedia.":"Status belum dapat diperiksa. Coba lagi beberapa saat.");window.location.reload();}catch(error){if(hint)hint.textContent=error instanceof Error?error.message:"Status belum dapat diperiksa.";button.disabled=false;}});})();</script>';
    }
    if ($isUnresolved) {
        $statusUrl = '?invoice=' . rawurlencode((string)$order['invoice_number']) . '&status_check=1';
        echo '<script>(()=>{const endpoint=' . json_encode($statusUrl, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) . ';let checks=0;const poll=async()=>{if(checks>=24)return;checks++;try{const response=await fetch(endpoint,{cache:"no-store",headers:{"Accept":"application/json"}});const result=await response.json();if(response.ok&&result.ok&&!["pending","unknown"].includes(result.status)){window.location.reload();return;}}catch(error){console.error("Unable to refresh restaurant payment status.",error);}if(checks<24)window.setTimeout(poll,5000);};window.setTimeout(poll,5000);})();</script>';
    }
    echo '</body></html>';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST');
    restaurant_payment_response(405, ['ok' => false, 'code' => 'method_not_allowed']);
}

if (!maxone_restaurant_fulfillment_schema_ready($pdo)) {
    restaurant_payment_response(503, ['ok' => false, 'code' => 'payment_schema_update_required']);
}

$rawBody = $GLOBALS['MAXONE_DOKU_NOTIFICATION_BODY'] ?? file_get_contents('php://input');
if (!is_string($rawBody) || strlen($rawBody) > 32768) {
    restaurant_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}
$invoice = '';
$amount = false;
$transactionStatus = '';
$transactionId = null;
try {
    $notification = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    restaurant_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}
if (!is_array($notification)) {
    restaurant_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}
$orderData = is_array($notification['order'] ?? null) ? $notification['order'] : [];
$transactionData = is_array($notification['transaction'] ?? null) ? $notification['transaction'] : [];
$invoice = $orderData['invoice_number'] ?? '';
$amount = filter_var($orderData['amount'] ?? null, FILTER_VALIDATE_INT);
$transactionStatus = strtoupper((string)($transactionData['status'] ?? ''));
$transactionId = $transactionData['id'] ?? null;
$transactionId = is_int($transactionId) ? (string)$transactionId : $transactionId;
if (!is_string($invoice) || !preg_match('/^FOOD[0-9A-F]{18}$/', $invoice)
    || $amount === false
    || !in_array($transactionStatus, ['SUCCESS', 'FAILED', 'EXPIRED', 'VOIDED', 'REFUNDED', 'PENDING', 'TIMEOUT', 'REDIRECT'], true)
    || ($transactionId !== null && (!is_string($transactionId) || strlen($transactionId) > 100))) {
    restaurant_payment_response(400, ['ok' => false, 'code' => 'invalid_notification_body']);
}

$orderQuery = $pdo->prepare(
    'SELECT id, invoice_number, amount, payment_status, provider_txn_id, provider_profile, receipt_session_hash
     FROM restaurant_orders WHERE invoice_number=?'
);
$orderQuery->execute([$invoice]);
$order = $orderQuery->fetch(PDO::FETCH_ASSOC);
if (!is_array($order) || !maxone_restaurant_callback_matches_order($order, $invoice, (int)$amount)) {
    restaurant_payment_response(404, ['ok' => false, 'code' => 'order_not_found_or_amount_mismatch']);
}
$effectiveProfile = maxone_restaurant_effective_provider_profile($order);
if ($effectiveProfile === 'legacy_unknown') {
    restaurant_payment_response(409, ['ok' => false, 'code' => 'legacy_order_requires_reconciliation']);
}
$profile = maxone_doku_profile_for_booking($paymentConfig, 'doku_' . $effectiveProfile);
if (!is_array($profile) || !maxone_doku_profile_is_configured($profile)) {
    restaurant_payment_response(503, ['ok' => false, 'code' => 'payment_gateway_not_configured']);
}

$clientId = $_SERVER['HTTP_CLIENT_ID'] ?? '';
$requestId = $_SERVER['HTTP_REQUEST_ID'] ?? '';
$timestamp = $_SERVER['HTTP_REQUEST_TIMESTAMP'] ?? '';
$signature = $_SERVER['HTTP_SIGNATURE'] ?? '';
$requestTarget = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH);
if (!is_string($requestTarget) || !is_string($clientId) || !is_string($requestId)
    || !is_string($timestamp) || !is_string($signature)) {
    restaurant_payment_response(401, ['ok' => false, 'code' => 'invalid_notification']);
}
if (!maxone_restaurant_callback_signature_is_valid(
    $profile,
    $clientId,
    $requestId,
    $timestamp,
    $requestTarget,
    $rawBody,
    $signature
)) {
    restaurant_payment_response(401, ['ok' => false, 'code' => 'invalid_notification_signature']);
}

$providerPaymentTime = maxone_restaurant_provider_payment_time($transactionData);

try {
    $pdo->beginTransaction();
    $lock = $pdo->prepare(
        'SELECT id, invoice_number, amount, payment_status, provider_txn_id, provider_profile,
                receipt_session_hash, order_fulfillment_status,
                (payment_expires_at IS NOT NULL AND payment_expires_at<=UTC_TIMESTAMP()) AS hold_expired
         FROM restaurant_orders WHERE invoice_number=? FOR UPDATE'
    );
    $lock->execute([$invoice]);
    $lockedOrder = $lock->fetch(PDO::FETCH_ASSOC);
    if (!is_array($lockedOrder)
        || !maxone_restaurant_callback_matches_order($lockedOrder, $invoice, (int)$amount)
        || maxone_restaurant_effective_provider_profile($lockedOrder) !== $effectiveProfile) {
        $pdo->rollBack();
        restaurant_payment_response(404, ['ok' => false, 'code' => 'order_not_found_or_amount_mismatch']);
    }

    $result = maxone_restaurant_apply_provider_event(
        $pdo,
        $lockedOrder,
        $invoice,
        $transactionStatus,
        $transactionId,
        (int)$amount,
        $providerPaymentTime
    );
    if ($result['duplicate']) {
        $pdo->commit();
        restaurant_payment_response(200, ['ok' => true, 'duplicate' => true]);
    }
    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('DOKU restaurant payment notification processing failed for ' . $invoice . '.');
    restaurant_payment_response(500, ['ok' => false, 'code' => 'notification_processing_failed']);
}

restaurant_payment_response(200, ['ok' => true]);
