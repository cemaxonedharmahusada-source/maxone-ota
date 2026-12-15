<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'guest_accounts.manage');
require_once __DIR__ . '/../includes/admin-guest-vouchers.php';
require_once __DIR__ . '/../includes/admin-guest-accounts.php';

$adminPageTitle = 'Akun Tamu';
$search = trim(is_string($_GET['q'] ?? null) ? $_GET['q'] : '');
$guestId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
$guestId = $guestId !== false && $guestId !== null && $guestId > 0 ? (int)$guestId : null;
$message = '';
$messageClass = 'info';

if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
    $flash = $_SESSION['admin_flash'];
    unset($_SESSION['admin_flash']);
    $message = is_string($flash['message'] ?? null) ? $flash['message'] : '';
    $messageClass = in_array($flash['class'] ?? '', ['success', 'warning', 'danger', 'info'], true)
        ? $flash['class']
        : 'info';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $postedGuestId = filter_var($_POST['guest_id'] ?? null, FILTER_VALIDATE_INT);
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
    if ($action === 'delete_guest_account') {
        if ($postedGuestId === false || $postedGuestId === null || $postedGuestId < 1) {
            $message = 'Pilih akun tamu yang valid.';
            $messageClass = 'danger';
        } else {
            $guestId = (int)$postedGuestId;
            try {
                maxone_admin_delete_guest_account($pdo, $guestId);
                $_SESSION['admin_flash'] = [
                    'message' => 'Akun tamu berhasil dihapus.',
                    'class' => 'success',
                ];
                header('Location: guest-accounts.php' . ($search !== '' ? '?q=' . rawurlencode($search) : ''));
                exit;
            } catch (AdminGuestAccountDeletionException $error) {
                if ($error->reason === 'linked_records') {
                    $recordLabels = [
                        'room_bookings' => 'reservasi kamar',
                        'restaurant_orders' => 'pesanan restoran',
                        'promo_claims' => 'klaim voucher',
                        'promo_voucher_assignments' => 'voucher pribadi',
                    ];
                    $linkedRecords = [];
                    foreach ($error->linkedRecordCounts as $table => $count) {
                        if ($count > 0 && isset($recordLabels[$table])) {
                            $linkedRecords[] = (int)$count . ' ' . $recordLabels[$table];
                        }
                    }
                    $message = 'Akun tidak dapat dihapus karena masih memiliki '
                        . implode(', ', $linkedRecords)
                        . '. Riwayat terkait harus tetap tersimpan.';
                    $messageClass = 'warning';
                } elseif ($error->reason === 'guest_not_found') {
                    $message = 'Akun tamu tidak ditemukan.';
                    $messageClass = 'warning';
                } else {
                    $message = 'Akun tamu yang dipilih tidak valid.';
                    $messageClass = 'danger';
                }
            } catch (Throwable $error) {
                error_log('Unable to delete guest account: ' . $error->getMessage());
                $message = 'Akun tidak dapat dihapus. Periksa log server dan coba lagi.';
                $messageClass = 'danger';
            }
        }
    } elseif ($action === 'assign_voucher') {
        $promoCodeId = filter_var($_POST['promo_code_id'] ?? null, FILTER_VALIDATE_INT);
        if ($postedGuestId === false || $postedGuestId === null || $postedGuestId < 1
            || $promoCodeId === false || $promoCodeId === null || $promoCodeId < 1) {
            $message = 'Pilih akun tamu dan voucher yang valid.';
            $messageClass = 'danger';
        } else {
            try {
                $code = maxone_admin_assign_guest_voucher(
                    $pdo,
                    (int)$promoCodeId,
                    (int)$postedGuestId,
                    (int)$_SESSION['admin_id']
                );
                $_SESSION['admin_flash'] = [
                    'message' => 'Voucher ' . $code . ' berhasil diberikan kepada akun tamu.',
                    'class' => 'success',
                ];
                header('Location: guest-accounts.php?id=' . (int)$postedGuestId);
                exit;
            } catch (AdminGuestVoucherAssignmentException $error) {
                $message = $error->getMessage();
                $messageClass = 'warning';
                $guestId = (int)$postedGuestId;
            } catch (Throwable $error) {
                error_log('Unable to assign guest voucher: ' . $error->getMessage());
                $message = 'Voucher tidak dapat diberikan. Periksa konfigurasi database dan coba lagi.';
                $messageClass = 'danger';
                $guestId = (int)$postedGuestId;
            }
        }
    } else {
        $message = 'Tindakan akun tidak valid.';
        $messageClass = 'danger';
    }
}

$whereSql = '';
$searchParameters = [];
if ($search !== '') {
    $like = '%' . $search . '%';
    $whereParts = ['g.full_name LIKE ?', 'g.email LIKE ?', 'g.phone LIKE ?'];
    $searchParameters = [$like, $like, $like];
    if (ctype_digit($search)) {
        array_unshift($whereParts, 'g.id=?');
        array_unshift($searchParameters, (int)$search);
    }
    $whereSql = ' WHERE ' . implode(' OR ', $whereParts);
}

$countQuery = $pdo->prepare('SELECT COUNT(*) FROM guest_accounts g' . $whereSql);
$countQuery->execute($searchParameters);
$matchingGuestCount = (int)$countQuery->fetchColumn();

$guestQuery = $pdo->prepare(
    'SELECT g.id, g.full_name, g.email, g.phone, g.email_verified_at, g.created_at,
            (SELECT COUNT(*) FROM room_bookings b WHERE b.guest_account_id=g.id) AS room_booking_count,
            (SELECT COUNT(*) FROM restaurant_orders o WHERE o.guest_account_id=g.id) AS restaurant_order_count
     FROM guest_accounts g' . $whereSql . '
     ORDER BY g.created_at DESC, g.id DESC
     LIMIT 100'
);
$guestQuery->execute($searchParameters);
$guests = $guestQuery->fetchAll(PDO::FETCH_ASSOC);

$assignedVoucherQuery = $pdo->prepare(
    "SELECT p.id, p.code, p.promo_type, p.applies_to, p.discount_type, p.discount_value, p.valid_until, p.total_quota,
            (SELECT COUNT(*) FROM promo_voucher_assignments a WHERE a.promo_code_id=p.id) AS assigned_count
     FROM promo_codes p
     WHERE p.promo_type IN ('voucher_claim','promo_code') AND p.audience='assigned_users' AND p.is_active=1
       AND (p.valid_until IS NULL OR p.valid_until>=?)
       AND (p.total_quota IS NULL OR
            (CASE WHEN p.promo_type='voucher_claim'
              THEN (SELECT COUNT(*) FROM promo_claims quota_claims WHERE quota_claims.promo_code_id=p.id)
              ELSE (SELECT COUNT(*) FROM promo_voucher_assignments quota_assignments WHERE quota_assignments.promo_code_id=p.id)
             END)<p.total_quota)
     ORDER BY p.valid_until IS NULL, p.valid_until, p.id DESC"
);
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$assignedVoucherQuery->execute([$today]);
$assignableVouchers = $assignedVoucherQuery->fetchAll(PDO::FETCH_ASSOC);

$selectedGuest = null;
$roomBookings = [];
$restaurantOrders = [];
$guestVouchers = [];
if ($guestId !== null) {
    $selectedGuestQuery = $pdo->prepare(
        'SELECT id, full_name, email, phone, address, email_verified_at, created_at, updated_at
         FROM guest_accounts WHERE id=? LIMIT 1'
    );
    $selectedGuestQuery->execute([$guestId]);
    $selectedGuest = $selectedGuestQuery->fetch(PDO::FETCH_ASSOC) ?: null;

    if ($selectedGuest !== null) {
        $roomBookingsQuery = $pdo->prepare(
            "SELECT b.invoice_number, COALESCE(NULLIF(b.room_name_snapshot,''), p.title) AS room_name,
                    b.checkin, b.checkout, b.amount, b.payment_status, b.booking_status,
                    b.promo_code_snapshot, b.created_at
             FROM room_bookings b
             LEFT JOIN promos p ON p.id=b.room_type_id
             WHERE b.guest_account_id=?
             ORDER BY b.created_at DESC
             LIMIT 10"
        );
        $roomBookingsQuery->execute([$guestId]);
        $roomBookings = $roomBookingsQuery->fetchAll(PDO::FETCH_ASSOC);

        $restaurantOrdersQuery = $pdo->prepare(
            "SELECT invoice_number, amount, payment_status, order_fulfillment_status,
                    promo_code_snapshot, created_at
             FROM restaurant_orders
             WHERE guest_account_id=?
             ORDER BY created_at DESC
             LIMIT 10"
        );
        $restaurantOrdersQuery->execute([$guestId]);
        $restaurantOrders = $restaurantOrdersQuery->fetchAll(PDO::FETCH_ASSOC);

        $guestVouchersQuery = $pdo->prepare(
            "SELECT p.code, p.applies_to, p.discount_type, p.discount_value, p.valid_until,
                    a.assigned_at, assigning_admin.username AS assigned_by,
                    c.redeemed_booking_id, c.redeemed_restaurant_order_id,
                    room.invoice_number AS room_invoice,
                    restaurant.invoice_number AS restaurant_invoice,
                    room.payment_status AS room_payment_status,
                    room.booking_status AS room_booking_status,
                    restaurant.payment_status AS restaurant_payment_status
             FROM promo_voucher_assignments a
             JOIN promo_codes p ON p.id=a.promo_code_id
             LEFT JOIN admins assigning_admin ON assigning_admin.id=a.assigned_by_admin_id
             LEFT JOIN promo_claims c ON c.promo_code_id=a.promo_code_id AND c.guest_account_id=a.guest_account_id
             LEFT JOIN room_bookings room ON room.id=c.redeemed_booking_id
             LEFT JOIN restaurant_orders restaurant ON restaurant.id=c.redeemed_restaurant_order_id
             WHERE a.guest_account_id=?
             ORDER BY a.assigned_at DESC, a.id DESC"
        );
        $guestVouchersQuery->execute([$guestId]);
        $guestVouchers = $guestVouchersQuery->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $message = 'Akun tamu tidak ditemukan.';
        $messageClass = 'warning';
    }
}

include __DIR__ . '/layout-header.php';
?>
<section class="content-header">
  <div class="admin-page-heading">
    <div>
      <span class="admin-kicker">PENGELOLAAN TAMU</span>
      <h1>Akun tamu</h1>
      <p>Cari akun terdaftar, lihat riwayat layanan, dan berikan voucher khusus.</p>
    </div>
  </div>
</section>
<section class="content guest-admin-page">
  <?php if ($message !== ''): ?>
    <div class="alert alert-<?=h($messageClass)?>" role="<?=$messageClass === 'danger' ? 'alert' : 'status'?>" aria-live="<?=$messageClass === 'danger' ? 'assertive' : 'polite'?>"><?=h($message)?></div>
  <?php endif; ?>

  <?php if ($selectedGuest !== null): ?>
    <div class="guest-admin-detail-grid">
      <section class="card guest-admin-profile" aria-labelledby="guestAdminProfileTitle">
        <div class="card-body">
          <div class="guest-admin-section-heading">
            <div>
              <span class="guest-admin-label">PROFIL TAMU #<?=(int)$selectedGuest['id']?></span>
              <h2 id="guestAdminProfileTitle"><?=h($selectedGuest['full_name'])?></h2>
            </div>
            <a class="btn btn-outline-secondary btn-sm" href="guest-accounts.php<?= $search !== '' ? '?q=' . rawurlencode($search) : '' ?>">Tutup detail</a>
          </div>
          <dl class="guest-admin-contact">
            <div><dt>Email</dt><dd><?=h($selectedGuest['email'])?></dd></div>
            <div>
              <dt>Verifikasi email</dt>
              <dd><span class="guest-admin-verification-status<?=$selectedGuest['email_verified_at'] !== null ? ' is-verified' : ' is-unverified'?>"><?=$selectedGuest['email_verified_at'] !== null ? 'Terverifikasi' : 'Belum terverifikasi'?></span></dd>
            </div>
            <div><dt>WhatsApp / telepon</dt><dd><?=h($selectedGuest['phone'])?></dd></div>
            <div><dt>Alamat</dt><dd><?=h($selectedGuest['address'] ?: 'Belum diisi')?></dd></div>
            <div><dt>Terdaftar</dt><dd><?=h($selectedGuest['created_at'])?></dd></div>
          </dl>
        </div>
      </section>

      <section class="card guest-admin-assign" aria-labelledby="guestAdminAssignTitle">
        <div class="card-body">
          <span class="guest-admin-label">VOUCHER PERSONAL</span>
          <h2 id="guestAdminAssignTitle">Berikan voucher</h2>
          <p>Voucher Klaim tersimpan di Voucher Saya. Redeem Code khusus tampil di akun ini dan dimasukkan saat pemesanan.</p>
          <?php if ($assignableVouchers !== []): ?>
            <form method="post" class="guest-admin-assign-form">
              <input type="hidden" name="csrf" value="<?=h(csrf())?>">
              <input type="hidden" name="guest_id" value="<?=(int)$selectedGuest['id']?>">
              <input type="hidden" name="action" value="assign_voucher">
              <label for="guestVoucher">Kode atau voucher khusus aktif</label>
              <select class="form-control" id="guestVoucher" name="promo_code_id" required>
                <option value="">Pilih voucher</option>
                <?php foreach ($assignableVouchers as $voucher):
                  $discount = $voucher['discount_type'] === 'percent'
                    ? (int)$voucher['discount_value'] . '%'
                    : 'Rp ' . number_format((int)$voucher['discount_value'], 0, ',', '.');
                  $quotaLabel = $voucher['total_quota'] === null
                    ? ''
                    : ' · sisa ' . max(0, (int)$voucher['total_quota'] - (int)$voucher['assigned_count']);
                ?>
                  <option value="<?=(int)$voucher['id']?>">
                    <?= $voucher['promo_type'] === 'promo_code' ? 'Redeem Code' : 'Voucher Klaim' ?> · <?=h($voucher['code'])?> · <?=h($discount)?> · <?= $voucher['applies_to'] === 'restaurant' ? 'Restoran' : 'Kamar' ?><?=h($quotaLabel)?>
                  </option>
                <?php endforeach; ?>
              </select>
              <button class="btn btn-primary" type="submit"><i class="fas fa-gift mr-1" aria-hidden="true"></i>Berikan voucher</button>
            </form>
          <?php else: ?>
            <div class="guest-admin-no-voucher">
              <span>Belum ada kode atau voucher khusus yang aktif.</span>
              <a href="manage.php?type=promo_codes">Buat kode atau voucher dengan target “User tertentu”</a>
            </div>
          <?php endif; ?>
        </div>
      </section>
    </div>

    <section class="card guest-admin-vouchers" aria-labelledby="guestAdminVouchersTitle">
      <div class="card-header"><h2 id="guestAdminVouchersTitle">Voucher yang diberikan</h2></div>
      <div class="card-body table-responsive">
        <?php if ($guestVouchers === []): ?>
          <p class="text-muted mb-0">Belum ada voucher khusus untuk akun ini.</p>
        <?php else: ?>
          <table class="table table-hover guest-admin-table">
            <thead><tr><th scope="col">Kode</th><th scope="col">Layanan</th><th scope="col">Diskon</th><th scope="col">Masa berlaku</th><th scope="col">Diberikan</th><th scope="col">Status</th></tr></thead>
            <tbody>
              <?php foreach ($guestVouchers as $voucher):
                $discount = $voucher['discount_type'] === 'percent'
                  ? (int)$voucher['discount_value'] . '%'
                  : 'Rp ' . number_format((int)$voucher['discount_value'], 0, ',', '.');
                $redeemedInvoice = $voucher['applies_to'] === 'restaurant'
                  ? $voucher['restaurant_invoice']
                  : $voucher['room_invoice'];
                $voucherStatus = $redeemedInvoice !== null
                  ? 'Terkait invoice ' . $redeemedInvoice
                  : 'Belum digunakan';
              ?>
                <tr>
                  <td><strong><?=h($voucher['code'])?></strong></td>
                  <td><?= $voucher['applies_to'] === 'restaurant' ? 'Restoran' : 'Kamar' ?></td>
                  <td><?=h($discount)?></td>
                  <td><?=h($voucher['valid_until'] ?? 'Tanpa batas')?></td>
                  <td><?=h($voucher['assigned_at'])?><?= $voucher['assigned_by'] !== null ? ' · ' . h($voucher['assigned_by']) : '' ?></td>
                  <td><?=h($voucherStatus)?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        <?php endif; ?>
      </div>
    </section>

    <div class="guest-admin-history-grid">
      <section class="card" aria-labelledby="guestAdminRoomsTitle">
        <div class="card-header"><h2 id="guestAdminRoomsTitle">Riwayat reservasi kamar</h2><span><?=count($roomBookings)?> terbaru</span></div>
        <div class="card-body table-responsive">
          <?php if ($roomBookings === []): ?>
            <p class="text-muted mb-0">Belum ada reservasi kamar pada akun ini.</p>
          <?php else: ?>
            <table class="table table-hover guest-admin-table">
              <thead><tr><th scope="col">Invoice</th><th scope="col">Kamar / tanggal</th><th scope="col">Pembayaran</th><th scope="col">Total</th></tr></thead>
              <tbody>
                <?php foreach ($roomBookings as $booking): ?>
                  <tr>
                    <td><strong><?=h($booking['invoice_number'])?></strong><small><?=h($booking['created_at'])?></small></td>
                    <td><?=h($booking['room_name'] ?? 'Kamar')?><small><?=h($booking['checkin'])?> – <?=h($booking['checkout'])?></small></td>
                    <td><?=h($booking['payment_status'])?> / <?=h($booking['booking_status'])?></td>
                    <td>Rp <?=number_format((int)$booking['amount'], 0, ',', '.')?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </section>

      <section class="card" aria-labelledby="guestAdminRestaurantTitle">
        <div class="card-header"><h2 id="guestAdminRestaurantTitle">Riwayat pesanan restoran</h2><span><?=count($restaurantOrders)?> terbaru</span></div>
        <div class="card-body table-responsive">
          <?php if ($restaurantOrders === []): ?>
            <p class="text-muted mb-0">Belum ada pesanan restoran pada akun ini.</p>
          <?php else: ?>
            <table class="table table-hover guest-admin-table">
              <thead><tr><th scope="col">Invoice</th><th scope="col">Pembayaran / pemenuhan</th><th scope="col">Total</th><th scope="col">Tanggal</th></tr></thead>
              <tbody>
                <?php foreach ($restaurantOrders as $order): ?>
                  <tr>
                    <td><strong><?=h($order['invoice_number'])?></strong></td>
                    <td><?=h($order['payment_status'])?> / <?=h($order['order_fulfillment_status'])?></td>
                    <td>Rp <?=number_format((int)$order['amount'], 0, ',', '.')?></td>
                    <td><?=h($order['created_at'])?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
            </table>
          <?php endif; ?>
        </div>
      </section>
    </div>
  <?php endif; ?>

  <section class="card guest-admin-list" aria-labelledby="guestAdminListTitle">
    <div class="card-header guest-admin-list-heading">
      <div>
        <h2 id="guestAdminListTitle">Akun terdaftar</h2>
        <span><?=number_format($matchingGuestCount)?> akun<?=$search !== '' ? ' cocok' : ''?> · menampilkan maksimal 100</span>
      </div>
      <form method="get" class="guest-admin-search">
        <label class="sr-only" for="guestSearch">Cari nama, email, nomor telepon, atau ID</label>
        <input class="form-control" id="guestSearch" name="q" type="search" value="<?=h($search)?>" placeholder="Cari nama, email, nomor telepon, ID..." autocomplete="off">
        <button class="btn btn-primary" type="submit"><i class="fas fa-search" aria-hidden="true"></i><span>Cari</span></button>
        <?php if ($search !== ''): ?><a class="btn btn-outline-secondary" href="guest-accounts.php">Reset</a><?php endif; ?>
      </form>
    </div>
    <div class="card-body table-responsive">
      <?php if ($guests === []): ?>
        <div class="guest-admin-empty">
          <i class="fas fa-user-friends" aria-hidden="true"></i>
          <strong><?= $search !== '' ? 'Tidak ada akun yang cocok' : 'Belum ada akun tamu terdaftar' ?></strong>
          <span>Reservasi tanpa akun tidak ditampilkan dalam daftar ini.</span>
        </div>
      <?php else: ?>
        <table class="table table-hover guest-admin-table">
          <thead><tr><th scope="col">Tamu</th><th scope="col">Kontak</th><th scope="col">Verifikasi</th><th scope="col">Aktivitas</th><th scope="col">Terdaftar</th><th scope="col">Detail</th></tr></thead>
          <tbody>
            <?php foreach ($guests as $guest): ?>
              <tr>
                <td><strong><?=h($guest['full_name'])?></strong><small>#<?=(int)$guest['id']?></small></td>
                <td><?=h($guest['email'])?><small><?=h($guest['phone'])?></small></td>
                <td>Email <span class="guest-admin-verification-status<?=$guest['email_verified_at'] !== null ? ' is-verified' : ' is-unverified'?>"><?=$guest['email_verified_at'] !== null ? 'Terverifikasi' : 'Belum terverifikasi'?></span></td>
                <td><?= (int)$guest['room_booking_count']?> reservasi · <?= (int)$guest['restaurant_order_count']?> pesanan resto</td>
                <td><?=h($guest['created_at'])?></td>
                <td><div class="guest-admin-row-actions">
                  <a class="btn btn-outline-primary btn-sm" href="guest-accounts.php?id=<?=(int)$guest['id']?><?=$search !== '' ? '&amp;q=' . rawurlencode($search) : ''?>">Lihat akun</a>
                  <form method="post" onsubmit="return confirm('Hapus akun ini secara permanen? Akun dengan riwayat reservasi, pesanan, atau voucher tidak dapat dihapus.')">
                    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                    <input type="hidden" name="guest_id" value="<?=(int)$guest['id']?>">
                    <input type="hidden" name="action" value="delete_guest_account">
                    <?php if ($search !== ''): ?><input type="hidden" name="q" value="<?=h($search)?>"><?php endif; ?>
                    <button class="btn btn-outline-danger btn-sm" type="submit"><i class="fas fa-trash-alt mr-1" aria-hidden="true"></i>Hapus</button>
                  </form>
                </div></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </section>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
