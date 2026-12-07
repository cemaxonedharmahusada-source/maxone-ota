<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';

$settings = $pdo->query(
    'SELECT hotel_name, logo, restaurant_logo, menu_pdf, phone FROM settings WHERE id=1'
)->fetch(PDO::FETCH_ASSOC);
if (!is_array($settings)) {
    throw new RuntimeException('Informasi restoran belum tersedia.');
}
$menuItems = $pdo->query(
    'SELECT id, category, name, description, image, price
     FROM restaurant_menu_items
     WHERE is_available=1
     ORDER BY category, sort_order, id'
)->fetchAll(PDO::FETCH_ASSOC);
$guest = guest_auth_current_user($pdo);
$guestIsNew = $guest !== null && maxone_room_booking_guest_is_new($pdo, (int)$guest['id']);
$paymentConfig = require __DIR__ . '/config/payment.php';
$restaurantPaymentReady = in_array($paymentConfig['doku']['mode'] ?? null, ['sandbox', 'production'], true)
    && trim((string)($paymentConfig['doku']['client_id'] ?? '')) !== ''
    && trim((string)($paymentConfig['doku']['secret_key'] ?? '')) !== ''
    && ($paymentConfig['doku']['client_id'] ?? '') !== 'BRN-0000-0000000000000'
    && ($paymentConfig['doku']['secret_key'] ?? '') !== 'SK-change-me'
    && extension_loaded('curl');
if ($restaurantPaymentReady && $paymentConfig['doku']['mode'] === 'production') {
    $publicBaseUrl = (string)($paymentConfig['public_base_url'] ?? '');
    $notificationUrl = (string)($paymentConfig['callback_url'] ?? '');
    $restaurantPaymentReady = strpos($publicBaseUrl, 'https://') === 0
        && ($notificationUrl === '' || strpos($notificationUrl, 'https://') === 0);
}
$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$voucherSql = 'SELECT p.id, p.code, p.audience, p.discount_type, p.discount_value,
                      p.maximum_discount_amount, p.minimum_transaction_amount, p.valid_until,
                      c.id AS claim_id
               FROM promo_codes p ';
$voucherParams = [];
if ($guest !== null) {
    $voucherSql .= 'LEFT JOIN promo_claims c ON c.promo_code_id=p.id AND c.guest_account_id=? ';
    $voucherParams[] = (int)$guest['id'];
} else {
    $voucherSql .= 'LEFT JOIN promo_claims c ON 1=0 ';
}
$voucherSql .= "WHERE p.applies_to='restaurant' AND p.promo_type='voucher_claim'
                AND p.is_active=1
                AND ((p.valid_from IS NULL OR p.valid_from<=?)
                  AND (p.valid_until IS NULL OR p.valid_until>=?)
                  AND (p.total_quota IS NULL OR
                       (SELECT COUNT(*) FROM promo_claims q WHERE q.promo_code_id=p.id)<p.total_quota)
                  OR c.id IS NOT NULL)";
$voucherParams[] = $today;
$voucherParams[] = $today;
if ($guest !== null) {
    $voucherSql .= " AND (p.audience='all_users' OR (p.audience='new_users' AND ?=1) OR c.id IS NOT NULL)";
    $voucherParams[] = $guestIsNew ? 1 : 0;
} else {
    $voucherSql .= " AND p.audience='all_users'";
}
$voucherSql .= ' ORDER BY p.id DESC LIMIT 12';
$voucherQuery = $pdo->prepare($voucherSql);
$voucherQuery->execute($voucherParams);
$restaurantVouchers = $voucherQuery->fetchAll(PDO::FETCH_ASSOC);
$restaurantLogo = trim((string)($settings['restaurant_logo'] ?? ''));
if ($restaurantLogo === '') {
    $restaurantLogo = trim((string)($settings['logo'] ?? ''));
}
$restaurantLogoUrl = $restaurantLogo;
$menuPdf = trim((string)($settings['menu_pdf'] ?? ''));
$menuPdfUrl = $menuPdf === ''
    ? ''
    : (preg_match('~^https?://~i', $menuPdf) ? $menuPdf : ltrim($menuPdf, '/\\'));
$csrfToken = csrf();
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#e9f4f2">
  <meta name="csrf-token" content="<?=h($csrfToken)?>">
  <title>Restaurant &amp; Dining | <?=h($settings['hotel_name'])?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/restaurant.css?v=<?=filemtime(__DIR__ . '/assets/css/restaurant.css')?>">
</head>
<body data-payment-ready="<?=$restaurantPaymentReady ? 'true' : 'false'?>">
  <header class="restaurant-header">
    <a class="restaurant-brand" href="index.php#dining" aria-label="Kembali ke website hotel">
      <?php if ($restaurantLogoUrl !== ''): ?>
        <img src="<?=h($restaurantLogoUrl)?>" alt="<?=h($settings['hotel_name'])?> restaurant">
        <span class="restaurant-brand-mark" data-brand-fallback hidden>M</span>
      <?php else: ?>
        <span class="restaurant-brand-mark">M</span>
      <?php endif; ?>
      <span><strong><?=h($settings['hotel_name'])?></strong><small>RESTAURANT &amp; DINING</small></span>
    </a>
    <nav>
      <a class="restaurant-nav-menu" href="#menu">Menu</a>
      <?php if ($restaurantVouchers !== []): ?><a class="restaurant-nav-promo" href="#restaurant-vouchers">Promo</a><?php endif; ?>
      <a class="restaurant-header-cart" href="#order" aria-label="Buka keranjang pesanan">
        <span>Keranjang</span><strong id="restaurantHeaderCartCount" aria-live="polite">0</strong>
      </a>
      <?php if ($guest !== null): ?>
        <a href="guest-profile.php">Profil</a>
      <?php else: ?>
        <a href="guest-profile.php">Masuk</a>
      <?php endif; ?>
      <a class="restaurant-back-link" href="index.php">← Kembali ke hotel</a>
    </nav>
  </header>

  <main>
    <section class="restaurant-hero">
      <div class="restaurant-hero-copy">
        <span class="restaurant-eyebrow">MAXONE DINING · SURABAYA</span>
        <h1>Rasa yang pas,<br><em>di setiap momen.</em></h1>
        <p>Pilih hidangan dan minuman favorit, tambahkan catatan khusus, lalu pesan dengan mudah.</p>
        <a class="restaurant-primary-link" href="#menu">Jelajahi menu <span>↓</span></a>
      </div>
      <div class="restaurant-hero-glass" aria-hidden="true">
        <span class="restaurant-hero-orbit"></span>
        <span class="restaurant-hero-plate">✦</span>
        <small>FRESHLY PREPARED</small>
      </div>
    </section>

    <?php if ($restaurantVouchers !== []): ?>
    <section class="restaurant-vouchers section-shell" id="restaurant-vouchers">
      <div class="restaurant-section-heading">
        <div><span class="restaurant-eyebrow">SPECIAL TREATS</span><h2>Promo <em>restoran.</em></h2></div>
        <p>Gunakan kode promo atau klaim voucher ke akun Anda.</p>
      </div>
      <div class="restaurant-voucher-grid">
        <?php foreach ($restaurantVouchers as $voucher): ?>
          <article class="restaurant-voucher-card">
            <span class="restaurant-voucher-mark">%</span>
            <div>
              <strong><?=h($voucher['code'])?></strong>
              <span>
                <?php if ($voucher['discount_type'] === 'percent'): ?>
                  Diskon <?=h((int)$voucher['discount_value'])?>%<?= $voucher['maximum_discount_amount'] !== null ? ' · maks. Rp '.number_format((int)$voucher['maximum_discount_amount'],0,',','.') : '' ?>
                <?php else: ?>
                  Diskon Rp <?=number_format((int)$voucher['discount_value'],0,',','.')?>
                <?php endif; ?>
              </span>
            </div>
            <?php if ($voucher['claim_id'] !== null): ?>
              <button type="button" class="restaurant-voucher-action" disabled>Sudah diklaim</button>
            <?php elseif ($guest !== null): ?>
              <button type="button" class="restaurant-voucher-action" data-claim-voucher="<?=h($voucher['code'])?>">Klaim</button>
            <?php else: ?>
              <a class="restaurant-voucher-action" href="guest-profile.php">Masuk</a>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="restaurant-voucher-status" id="restaurantVoucherStatus" role="status" aria-live="polite"></p>
    </section>
    <?php endif; ?>

    <section class="restaurant-menu-section section-shell" id="menu">
      <div class="restaurant-section-heading">
        <div><span class="restaurant-eyebrow">OUR MENU</span><h2>Temukan <em>favoritmu.</em></h2></div>
        <p>Jelajahi makanan dan minuman pilihan dari restoran kami.</p>
      </div>
      <div class="restaurant-menu-toolbar">
        <label class="restaurant-search">
          <span aria-hidden="true">⌕</span>
          <input id="menuSearch" type="search" placeholder="Cari nama menu..." autocomplete="off">
        </label>
        <div class="restaurant-category-tabs" role="group" aria-label="Kategori menu">
          <button type="button" data-menu-category="all" aria-pressed="true">Semua</button>
          <button type="button" data-menu-category="food" aria-pressed="false">Makanan</button>
          <button type="button" data-menu-category="beverage" aria-pressed="false">Minuman</button>
        </div>
        <div class="restaurant-view-switch" role="group" aria-label="Tampilan menu">
          <button type="button" data-menu-view="grid" aria-pressed="true" aria-label="Tampilan kolom">▦</button>
          <button type="button" data-menu-view="list" aria-pressed="false" aria-label="Tampilan daftar">☷</button>
        </div>
      </div>
      <?php if ($menuPdfUrl !== ''): ?>
        <a class="restaurant-menu-pdf-link" href="<?=h($menuPdfUrl)?>" target="_blank" rel="noopener">Lihat menu lengkap (PDF) ↗</a>
      <?php endif; ?>
      <p class="restaurant-menu-result-count" id="menuResultCount" aria-live="polite"></p>
      <div class="restaurant-menu-grid" id="restaurantMenuGrid">
        <?php foreach ($menuItems as $item): ?>
          <article class="restaurant-menu-card" data-menu-card data-category="<?=h($item['category'])?>" data-menu-name="<?=h(mb_strtolower($item['name']))?>">
            <div class="restaurant-menu-photo">
              <?php if (trim((string)$item['image']) !== ''): ?>
                <?php $menuImage = preg_match('~^https?://~i', (string)$item['image']) ? $item['image'] : (string)$item['image']; ?>
                <img src="<?=h($menuImage)?>" alt="<?=h($item['name'])?>" loading="lazy" decoding="async">
                <span class="restaurant-menu-photo-fallback" hidden>Foto menu belum tersedia</span>
              <?php else: ?>
                <span class="restaurant-menu-photo-placeholder">
                  <strong aria-hidden="true"><?=$item['category'] === 'beverage' ? '◌' : '✦'?></strong>
                  <span>Foto menu belum tersedia</span>
                </span>
              <?php endif; ?>
              <span class="restaurant-menu-number">MENU #<?=h($item['id'])?></span>
            </div>
            <div class="restaurant-menu-card-body">
              <span class="restaurant-menu-category"><?= $item['category'] === 'beverage' ? 'MINUMAN' : 'MAKANAN' ?></span>
              <h3><?=h($item['name'])?></h3>
              <p><?=h($item['description'] ?: 'Hidangan pilihan dari MAXONE Restaurant.')?></p>
              <div class="restaurant-menu-card-footer">
                <strong>Rp <?=number_format((int)$item['price'],0,',','.')?></strong>
                <label class="restaurant-quantity-control">
                  <span class="sr-only">Jumlah <?=h($item['name'])?></span>
                  <button type="button" data-quantity-step="-1" aria-label="Kurangi <?=h($item['name'])?>">−</button>
                  <input type="number" min="0" max="99" value="0" inputmode="numeric"
                    data-food-item-id="<?=h($item['id'])?>"
                    data-food-item-price="<?=h($item['price'])?>"
                    data-food-item-name="<?=h($item['name'])?>">
                  <button type="button" data-quantity-step="1" aria-label="Tambah <?=h($item['name'])?>">+</button>
                </label>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="restaurant-menu-empty" id="restaurantMenuEmpty" <?=$menuItems === [] ? '' : 'hidden'?>>Menu belum tersedia. Silakan hubungi hotel.</p>
      <p class="restaurant-menu-empty" id="restaurantMenuNoResults" hidden>Tidak ada menu yang cocok dengan pencarian.</p>
    </section>

    <section class="restaurant-order-section section-shell" id="order">
      <div class="restaurant-section-heading">
        <div><span class="restaurant-eyebrow">YOUR ORDER</span><h2>Pesanan <em>kamu.</em></h2></div>
        <p>Periksa jumlah, catatan, dan total sebelum melanjutkan pembayaran.</p>
      </div>
      <form class="restaurant-order-card" id="foodForm">
        <div class="restaurant-order-fields">
          <label>Nama / nomor kamar
            <input name="guest" maxlength="120" required value="<?=h($guest['full_name'] ?? '')?>" placeholder="Nama atau nomor kamar">
          </label>
          <label>Waktu pengantaran
            <select name="delivery">
              <option value="ASAP">Secepatnya</option>
              <option value="15 minutes">15 menit lagi</option>
              <option value="30 minutes">30 menit lagi</option>
              <option value="pickup">Ambil sendiri di restoran</option>
            </select>
          </label>
        </div>
        <label>Catatan pesanan
          <textarea name="notes" maxlength="2000" rows="3" placeholder="Contoh: tingkat pedas, tanpa es, alergi bahan tertentu"></textarea>
        </label>
        <div class="restaurant-order-summary" id="restaurantOrderSummary" aria-live="polite">
          <div class="restaurant-order-summary-heading">
            <strong>Menu dipilih</strong>
            <button type="button" id="restaurantClearCart" hidden>Kosongkan keranjang</button>
          </div>
          <p>Belum ada menu yang dipilih.</p>
        </div>
        <div class="restaurant-promo-entry">
          <label for="restaurantPromoCode">Kode promo restoran</label>
          <div class="restaurant-promo-controls">
            <input id="restaurantPromoCode" type="text" maxlength="32" autocomplete="off" autocapitalize="characters" placeholder="Masukkan kode voucher">
            <button type="button" id="restaurantPromoApply">Terapkan</button>
            <button type="button" id="restaurantPromoRemove" hidden>Hapus</button>
          </div>
          <p id="restaurantPromoStatus" role="status" aria-live="polite"></p>
          <div class="restaurant-claimed-vouchers" id="restaurantClaimedVouchers" hidden></div>
        </div>
        <div class="restaurant-order-total">
          <span>Subtotal menu</span><strong id="foodOrderSubtotal">Rp 0</strong>
          <span class="restaurant-order-discount-label" id="foodOrderDiscountLabel" hidden>Diskon voucher</span>
          <strong class="restaurant-order-discount" id="foodOrderDiscount" hidden></strong>
          <del id="foodOrderOriginalTotal" hidden></del>
          <span>Total pembayaran</span><strong id="foodOrderTotal">Rp 0</strong>
        </div>
        <p class="restaurant-payment-notice <?=$restaurantPaymentReady ? 'is-ready' : 'is-unavailable'?>" id="restaurantPaymentNotice" role="status">
          <?=$restaurantPaymentReady
            ? 'Pembayaran online tersedia. Pesanan akan dikonfirmasi setelah pembayaran berhasil.'
            : 'Pembayaran online sedang tidak tersedia. Silakan hubungi hotel untuk memesan.'?>
        </p>
        <p class="restaurant-checkout-status" id="foodCheckoutStatus" role="status" aria-live="polite"></p>
        <button class="restaurant-checkout-button" type="submit" <?= $menuItems === [] || !$restaurantPaymentReady ? 'disabled' : '' ?>>Lanjutkan ke pembayaran <span>↗</span></button>
      </form>
    </section>
  </main>
  <a class="restaurant-cart-bar" id="restaurantCartBar" href="#order" hidden>
    <span><strong id="restaurantCartBarCount">0 item</strong><small>Lihat pesanan</small></span>
    <strong id="restaurantCartBarTotal">Rp 0</strong>
    <span class="restaurant-cart-bar-arrow" aria-hidden="true">→</span>
  </a>
  <footer class="restaurant-footer"><span><?=h($settings['hotel_name'])?> · Restaurant &amp; Dining</span><a href="index.php">Kembali ke website hotel</a></footer>
  <script src="assets/js/restaurant.js?v=<?=filemtime(__DIR__ . '/assets/js/restaurant.js')?>"></script>
</body>
</html>
