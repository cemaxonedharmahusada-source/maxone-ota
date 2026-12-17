<?php
require '../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'restaurant_orders.manage');
require_once __DIR__ . '/../includes/restaurant-payment-lifecycle.php';

$pdo->exec(
    "UPDATE restaurant_orders
     SET payment_status='unknown'
     WHERE payment_status='pending'
       AND payment_expires_at IS NOT NULL
       AND COALESCE(order_fulfillment_status,'')<>'cancelled'
       AND payment_expires_at<=UTC_TIMESTAMP()"
);
$orderStats = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(payment_status IN ('pending', 'unknown')), 0) AS pending,
            COALESCE(SUM(payment_status='paid'), 0) AS paid,
            COALESCE(SUM(payment_status IN ('failed', 'expired', 'voided', 'refunded')), 0) AS closed
     FROM restaurant_orders"
)->fetch(PDO::FETCH_ASSOC);

$statusLabels = [
    'pending' => 'Menunggu pembayaran',
    'unknown' => 'Perlu rekonsiliasi',
    'paid' => 'Lunas',
    'failed' => 'Gagal',
    'expired' => 'Kedaluwarsa',
    'voided' => 'Dibatalkan provider',
    'refunded' => 'Refund tercatat',
];
$selectedStatus = (string)($_GET['status'] ?? '');
if ($selectedStatus !== '' && !array_key_exists($selectedStatus, $statusLabels)) {
    $selectedStatus = '';
}

$feeColumns = maxone_restaurant_fee_schema_ready($pdo)
    ? 'service_charge_percent, service_charge_amount, tax_percent, tax_amount'
    : '0 AS service_charge_percent, 0 AS service_charge_amount, 0 AS tax_percent, 0 AS tax_amount';
$sql = 'SELECT id, invoice_number, guest, delivery_time, notes, amount, promo_code_snapshot,
               promo_discount_amount, ' . $feeColumns . ', payment_status, provider_profile, receipt_session_hash, '
        . (maxone_restaurant_fulfillment_schema_ready($pdo)
            ? 'order_fulfillment_status'
            : "'unavailable' AS order_fulfillment_status")
        . ', created_at, paid_at,
               (SELECT e.event_outcome FROM restaurant_payment_events e
                WHERE e.restaurant_order_id=restaurant_orders.id
                  AND e.event_outcome IN (\'transaction_id_mismatch\', \'late_success_manual_review\')
                ORDER BY e.id DESC LIMIT 1) AS provider_anomaly
        FROM restaurant_orders';
$params = [];
if ($selectedStatus !== '') {
    $sql .= ' WHERE payment_status=?';
    $params[] = $selectedStatus;
}
$sql .= ' ORDER BY created_at DESC, id DESC LIMIT 100';
$ordersQuery = $pdo->prepare($sql);
$ordersQuery->execute($params);
$orders = $ordersQuery->fetchAll(PDO::FETCH_ASSOC);
$deliveryLabels = [
    'ASAP' => 'Secepatnya',
    '15 minutes' => '15 menit lagi',
    '30 minutes' => '30 menit lagi',
    'pickup' => 'Ambil sendiri di restoran',
];

$itemsByOrder = [];
if ($orders !== []) {
    $orderIds = array_map(static fn(array $order): int => (int)$order['id'], $orders);
    $placeholders = implode(',', array_fill(0, count($orderIds), '?'));
    $itemsQuery = $pdo->prepare(
        "SELECT order_id, item_name, quantity, unit_price, line_total
         FROM restaurant_order_items WHERE order_id IN ($placeholders) ORDER BY id"
    );
    $itemsQuery->execute($orderIds);
    foreach ($itemsQuery->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $itemsByOrder[(int)$item['order_id']][] = $item;
    }
}

$adminPageTitle = 'Pesanan Restoran';
include __DIR__ . '/layout-header.php';
?>
<section class="content-header">
  <div class="restaurant-orders-heading">
    <div>
      <span class="restaurant-orders-eyebrow"><i class="fas fa-utensils" aria-hidden="true"></i> OPERASIONAL RESTORAN</span>
      <h1>Pesanan restoran</h1>
      <p class="text-muted mb-0">Kelola pembayaran, rincian menu, dan status pemenuhan pesanan.</p>
    </div>
    <a class="btn btn-outline-secondary restaurant-orders-refresh" href="restaurant-orders.php">
      <i class="fas fa-sync-alt" aria-hidden="true"></i><span>Perbarui data</span>
    </a>
  </div>
</section>
<section class="content restaurant-orders-page">
  <div class="row restaurant-orders-summary">
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-info restaurant-orders-stat is-total"><div class="inner"><h3><?=number_format((int)$orderStats['total'])?></h3><p>Total pesanan</p><small>Seluruh riwayat</small></div><div class="icon"><i class="fas fa-receipt" aria-hidden="true"></i></div></div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-warning restaurant-orders-stat is-pending"><div class="inner"><h3><?=number_format((int)$orderStats['pending'])?></h3><p>Belum terselesaikan</p><small>Menunggu atau perlu rekonsiliasi</small></div><div class="icon"><i class="fas fa-clock" aria-hidden="true"></i></div></div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-success restaurant-orders-stat is-paid"><div class="inner"><h3><?=number_format((int)$orderStats['paid'])?></h3><p>Pembayaran lunas</p><small>Pesanan terbayar</small></div><div class="icon"><i class="fas fa-check-circle" aria-hidden="true"></i></div></div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-secondary restaurant-orders-stat is-closed"><div class="inner"><h3><?=number_format((int)$orderStats['closed'])?></h3><p>Status akhir</p><small>Gagal, kedaluwarsa, void, atau refund</small></div><div class="icon"><i class="fas fa-archive" aria-hidden="true"></i></div></div>
    </div>
  </div>
  <div class="card restaurant-orders-history">
    <div class="card-header restaurant-orders-toolbar">
      <h2 class="h5 mb-2 mb-md-0">Riwayat pesanan</h2>
      <label class="sr-only" for="orderSearch">Cari invoice, tamu, atau menu</label>
      <input class="form-control restaurant-orders-search" type="search" id="orderSearch" placeholder="Cari invoice, tamu, atau menu..." autocomplete="off">
      <form method="get" class="restaurant-orders-filter" aria-label="Filter status pesanan">
        <label class="sr-only" for="orderStatus">Status pembayaran</label>
        <select class="form-control" id="orderStatus" name="status" onchange="this.form.submit()">
          <option value="">Semua status</option>
          <?php foreach ($statusLabels as $status => $label): ?>
            <option value="<?=h($status)?>" <?=$selectedStatus===$status?'selected':''?>><?=h($label)?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-primary" type="submit">Filter</button></noscript>
      </form>
    </div>
    <div class="card-body restaurant-orders-body">
      <?php if ($orders === []): ?>
        <div class="restaurant-orders-empty">
          <span><i class="fas fa-inbox" aria-hidden="true"></i></span>
          <strong>Belum ada pesanan</strong>
          <p>Pesanan yang sesuai dengan filter ini akan muncul di sini.</p>
          <?php if ($selectedStatus !== ''): ?><a href="restaurant-orders.php">Lihat semua status</a><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="restaurant-orders-results">
          <span id="restaurantOrdersResultCount" aria-live="polite">Menampilkan <?=count($orders)?> pesanan</span>
          <span>Maksimal 100 pesanan terbaru</span>
        </div>
        <div class="table-responsive">
          <table class="table table-hover align-middle restaurant-orders-table" id="restaurantOrdersTable">
            <thead>
              <tr><th scope="col">Invoice / tanggal</th><th scope="col">Tamu</th><th scope="col">Menu &amp; catatan</th><th scope="col">Pengantaran</th><th scope="col">Total</th><th scope="col">Status / rekonsiliasi</th></tr>
            </thead>
            <tbody>
              <?php foreach ($orders as $order): ?>
                <tr data-order-row>
                  <td data-label="Invoice / tanggal">
                    <a href="../api/restaurant-payment.php?invoice=<?=rawurlencode((string)$order['invoice_number'])?>" target="_blank" rel="noopener">
                      <strong><?=h($order['invoice_number'])?></strong>
                    </a>
                    <div class="restaurant-order-created-at"><i class="far fa-calendar-alt mr-1" aria-hidden="true"></i><?=h($order['created_at'])?></div>
                  </td>
                  <td data-label="Tamu"><?=h($order['guest'])?></td>
                  <td data-label="Menu & catatan">
                    <?php foreach ($itemsByOrder[(int)$order['id']] ?? [] as $item): ?>
                      <div class="restaurant-order-menu-item">
                        <?=h($item['item_name'])?> <b>× <?=number_format((int)$item['quantity'])?></b>
                        <span class="text-muted small">Rp <?=number_format((int)$item['line_total'], 0, ',', '.')?></span>
                      </div>
                    <?php endforeach; ?>
                    <?php if (trim((string)$order['notes']) !== ''): ?>
                      <small class="restaurant-order-note"><i class="far fa-sticky-note mr-1" aria-hidden="true"></i>Catatan: <?=h($order['notes'])?></small>
                    <?php endif; ?>
                  </td>
                  <td data-label="Pengantaran"><?=h($deliveryLabels[$order['delivery_time']] ?? $order['delivery_time'])?></td>
                  <td data-label="Total pembayaran" class="restaurant-order-total-cell">
                    <small class="restaurant-order-original">Subtotal menu: Rp <?=number_format(array_sum(array_map(static fn(array $item): int => (int)$item['line_total'], $itemsByOrder[(int)$order['id']] ?? [])), 0, ',', '.')?></small>
                    <?php if ((int)$order['promo_discount_amount'] > 0): ?>
                      <small class="restaurant-order-promo"><?=h($order['promo_code_snapshot'])?> · hemat Rp <?=number_format((int)$order['promo_discount_amount'], 0, ',', '.')?></small>
                    <?php endif; ?>
                    <?php if ((int)$order['service_charge_percent'] > 0): ?>
                      <small class="restaurant-order-original">Service charge (<?=(int)$order['service_charge_percent']?>%): Rp <?=number_format((int)$order['service_charge_amount'], 0, ',', '.')?></small>
                    <?php endif; ?>
                    <?php if ((int)$order['tax_percent'] > 0): ?>
                      <small class="restaurant-order-original">Tax (<?=(int)$order['tax_percent']?>%): Rp <?=number_format((int)$order['tax_amount'], 0, ',', '.')?></small>
                    <?php endif; ?>
                    <strong>Rp <?=number_format((int)$order['amount'], 0, ',', '.')?></strong>
                  </td>
                  <td data-label="Status / rekonsiliasi" class="restaurant-order-status-cell">
                    <?php
                    $displayPaymentStatus = (string)$order['payment_status'];
                    $legacyProfile = maxone_restaurant_effective_provider_profile($order) === 'legacy_unknown';
                    if ($legacyProfile
                        && !in_array($displayPaymentStatus, ['paid', 'refunded'], true)) {
                        $displayPaymentStatus = 'unknown';
                    }
                    $fulfillmentLabels = [
                        'pending' => 'Menunggu diproses',
                        'manual_review' => 'Menunggu tinjauan manual',
                        'processing' => 'Sedang diproses',
                        'completed' => 'Selesai',
                        'cancelled' => 'Dibatalkan',
                        'unavailable' => 'Belum tersedia',
                    ];
                    ?>
                    <span class="badge badge-<?=$displayPaymentStatus==='paid'?'success':(in_array($displayPaymentStatus, ['pending', 'unknown'], true)?'warning':'secondary')?> restaurant-order-payment-badge status-<?=h($displayPaymentStatus)?>">
                      <?=h($statusLabels[$displayPaymentStatus] ?? $displayPaymentStatus)?>
                    </span>
                    <small class="restaurant-order-fulfillment"><i class="fas fa-box mr-1" aria-hidden="true"></i><?=h($fulfillmentLabels[$order['order_fulfillment_status'] ?? 'unavailable'] ?? 'Perlu verifikasi')?></small>
                    <?php if ($legacyProfile): ?>
                      <small class="restaurant-order-warning"><i class="fas fa-exclamation-circle mr-1" aria-hidden="true"></i>Order lama: profil provider perlu diverifikasi.</small>
                    <?php endif; ?>
                    <?php if ($order['provider_anomaly'] !== null): ?>
                      <small class="restaurant-order-anomaly"><i class="fas fa-exclamation-triangle mr-1" aria-hidden="true"></i>Anomali provider: <?=h($order['provider_anomaly'])?> — perlu tinjauan manual.</small>
                    <?php endif; ?>
                    <?php if ($order['paid_at'] !== null): ?><small class="restaurant-order-paid-at">Dibayar <?=h($order['paid_at'])?></small><?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
              <tr id="restaurantOrdersNoSearchResults" hidden><td colspan="6" class="text-center text-muted">Tidak ada pesanan yang cocok.</td></tr>
            </tbody>
          </table>
        </div>
        <p class="text-muted small mb-0">Menampilkan maksimal 100 pesanan terbaru.</p>
        <script>
          (() => {
            const input = document.getElementById('orderSearch');
            const rows = [...document.querySelectorAll('#restaurantOrdersTable [data-order-row]')];
            const emptyRow = document.getElementById('restaurantOrdersNoSearchResults');
            const resultCount = document.getElementById('restaurantOrdersResultCount');
            const total = rows.length;
            input?.addEventListener('input', () => {
              const query = input.value.trim().toLocaleLowerCase();
              let visible = 0;
              rows.forEach(row => {
                row.hidden = !row.textContent.toLocaleLowerCase().includes(query);
                if (!row.hidden) visible += 1;
              });
              if (emptyRow) emptyRow.hidden = visible > 0;
              if (resultCount) {
                resultCount.textContent = query === ''
                  ? `Menampilkan ${total} pesanan`
                  : `Menampilkan ${visible} dari ${total} pesanan`;
              }
            });
          })();
        </script>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
