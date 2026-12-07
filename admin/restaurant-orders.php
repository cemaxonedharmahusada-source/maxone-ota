<?php
require '../config.php';
admin_only();

$pdo->exec(
    "UPDATE restaurant_orders
     SET payment_status='expired'
     WHERE payment_status='pending'
       AND payment_expires_at IS NOT NULL
       AND payment_expires_at<=UTC_TIMESTAMP()"
);
$orderStats = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(payment_status='pending'), 0) AS pending,
            COALESCE(SUM(payment_status='paid'), 0) AS paid,
            COALESCE(SUM(payment_status IN ('failed', 'expired')), 0) AS closed
     FROM restaurant_orders"
)->fetch(PDO::FETCH_ASSOC);

$statusLabels = [
    'pending' => 'Menunggu pembayaran',
    'paid' => 'Lunas',
    'failed' => 'Gagal',
    'expired' => 'Kedaluwarsa',
];
$selectedStatus = (string)($_GET['status'] ?? '');
if ($selectedStatus !== '' && !array_key_exists($selectedStatus, $statusLabels)) {
    $selectedStatus = '';
}

$sql = 'SELECT id, invoice_number, guest, delivery_time, notes, amount, promo_code_snapshot,
               promo_discount_amount, payment_status, created_at, paid_at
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
  <div class="dashboard-heading">
    <div>
      <h1>Pesanan restoran</h1>
      <p class="text-muted mb-0">Pesanan terbaru, item, dan status pembayaran.</p>
    </div>
  </div>
</section>
<section class="content">
  <div class="row">
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-info"><div class="inner"><h3><?=number_format((int)$orderStats['total'])?></h3><p>Total pesanan</p></div><div class="icon"><i class="fas fa-utensils"></i></div></div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-warning"><div class="inner"><h3><?=number_format((int)$orderStats['pending'])?></h3><p>Menunggu pembayaran</p></div><div class="icon"><i class="fas fa-clock"></i></div></div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-success"><div class="inner"><h3><?=number_format((int)$orderStats['paid'])?></h3><p>Lunas</p></div><div class="icon"><i class="fas fa-check-circle"></i></div></div>
    </div>
    <div class="col-xl-3 col-sm-6">
      <div class="small-box bg-secondary"><div class="inner"><h3><?=number_format((int)$orderStats['closed'])?></h3><p>Gagal / kedaluwarsa</p></div><div class="icon"><i class="fas fa-ban"></i></div></div>
    </div>
  </div>
  <div class="card">
    <div class="card-header d-flex flex-wrap justify-content-between align-items-center">
      <h2 class="h5 mb-2 mb-md-0">Riwayat pesanan</h2>
      <label class="sr-only" for="orderSearch">Cari invoice, tamu, atau menu</label>
      <input class="form-control mb-2 mb-md-0" style="max-width:280px" type="search" id="orderSearch" placeholder="Cari invoice, tamu, menu...">
      <form method="get" class="d-flex align-items-center" aria-label="Filter status pesanan">
        <label class="sr-only" for="orderStatus">Status pembayaran</label>
        <select class="form-control mr-2" id="orderStatus" name="status" onchange="this.form.submit()">
          <option value="">Semua status</option>
          <?php foreach ($statusLabels as $status => $label): ?>
            <option value="<?=h($status)?>" <?=$selectedStatus===$status?'selected':''?>><?=h($label)?></option>
          <?php endforeach; ?>
        </select>
        <noscript><button class="btn btn-primary" type="submit">Filter</button></noscript>
      </form>
    </div>
    <div class="card-body">
      <?php if ($orders === []): ?>
        <p class="text-muted mb-0">Belum ada pesanan untuk filter ini.</p>
      <?php else: ?>
        <div class="table-responsive">
          <table class="table table-hover align-middle" id="restaurantOrdersTable">
            <thead>
              <tr><th>Invoice / Tanggal</th><th>Tamu</th><th>Menu</th><th>Pengantaran</th><th>Total</th><th>Status</th></tr>
            </thead>
            <tbody>
              <?php foreach ($orders as $order): ?>
                <tr data-order-row>
                  <td>
                    <a href="../api/restaurant-payment.php?invoice=<?=rawurlencode((string)$order['invoice_number'])?>" target="_blank" rel="noopener">
                      <strong><?=h($order['invoice_number'])?></strong>
                    </a>
                    <div class="text-muted small"><?=h($order['created_at'])?></div>
                  </td>
                  <td><?=h($order['guest'])?></td>
                  <td>
                    <?php foreach ($itemsByOrder[(int)$order['id']] ?? [] as $item): ?>
                      <div><?=h($item['item_name'])?> × <?=number_format((int)$item['quantity'])?>
                        <span class="text-muted small">(Rp <?=number_format((int)$item['line_total'], 0, ',', '.')?>)</span>
                      </div>
                    <?php endforeach; ?>
                    <?php if (trim((string)$order['notes']) !== ''): ?>
                      <small class="d-block text-muted mt-1">Catatan: <?=h($order['notes'])?></small>
                    <?php endif; ?>
                  </td>
                  <td><?=h($deliveryLabels[$order['delivery_time']] ?? $order['delivery_time'])?></td>
                  <td>
                    <?php if ((int)$order['promo_discount_amount'] > 0): ?>
                      <small class="d-block text-muted"><s>Rp <?=number_format((int)$order['amount'] + (int)$order['promo_discount_amount'], 0, ',', '.')?></s></small>
                      <small class="d-block text-muted"><?=h($order['promo_code_snapshot'])?> · −Rp <?=number_format((int)$order['promo_discount_amount'], 0, ',', '.')?></small>
                    <?php endif; ?>
                    <strong>Rp <?=number_format((int)$order['amount'], 0, ',', '.')?></strong>
                  </td>
                  <td>
                    <span class="badge badge-<?= $order['payment_status']==='paid'?'success':($order['payment_status']==='pending'?'warning':'secondary') ?>">
                      <?=h($statusLabels[$order['payment_status']] ?? $order['payment_status'])?>
                    </span>
                    <?php if ($order['paid_at'] !== null): ?><small class="d-block text-muted mt-1"><?=h($order['paid_at'])?></small><?php endif; ?>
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
            input?.addEventListener('input', () => {
              const query = input.value.trim().toLocaleLowerCase();
              let visible = 0;
              rows.forEach(row => {
                row.hidden = !row.textContent.toLocaleLowerCase().includes(query);
                if (!row.hidden) visible += 1;
              });
              if (emptyRow) emptyRow.hidden = visible > 0;
            });
          })();
        </script>
      <?php endif; ?>
    </div>
  </div>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
