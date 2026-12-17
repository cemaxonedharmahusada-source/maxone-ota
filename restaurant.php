<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
if (!defined('HB_APP')) {
    define('HB_APP', true);
}
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';
require_once __DIR__ . '/includes/restaurant-promo.php';
require_once __DIR__ . '/includes/restaurant-payment-lifecycle.php';
$restaurantFeeSchemaReady = maxone_restaurant_fee_schema_ready($pdo);
$restaurantFeeSettingsValid = $restaurantFeeSchemaReady;
$restaurantFeeSettings = ['service_charge_percent' => 10, 'tax_percent' => 10];
if ($restaurantFeeSettingsValid) {
    try {
        $restaurantFeeSettings = maxone_restaurant_fee_percentages($pdo);
    } catch (RuntimeException $e) {
        error_log('Restaurant fee settings are invalid: ' . $e->getMessage());
        $restaurantFeeSettingsValid = false;
    }
}
$restaurantServicePercent = $restaurantFeeSettings['service_charge_percent'];
$restaurantTaxPercent = $restaurantFeeSettings['tax_percent'];

$settings = $pdo->query(
    'SELECT hotel_name, logo, restaurant_logo, menu_pdf, phone FROM settings WHERE id=1'
)->fetch(PDO::FETCH_ASSOC);
if (!is_array($settings)) {
    throw new RuntimeException('Informasi restoran belum tersedia.');
}
$menuItems = $pdo->query(
    'SELECT menu.id, menu.category, menu.subgroup_id, subgroup.name AS subgroup_name,
            menu.name, menu.description, menu.image, menu.is_special
     FROM restaurant_menu_items menu
     JOIN restaurant_menu_subgroups subgroup ON subgroup.id=menu.subgroup_id
     WHERE menu.is_available=1
     ORDER BY menu.category, subgroup.sort_order, subgroup.id, menu.sort_order, menu.id'
)->fetchAll(PDO::FETCH_ASSOC);
$menuVariantsByItemId = [];
$menuSubgroupsById = [];
foreach ($menuItems as $menuItem) {
    $menuSubgroupsById[(int)$menuItem['subgroup_id']] = [
        'id' => (int)$menuItem['subgroup_id'],
        'category' => (string)$menuItem['category'],
        'name' => (string)$menuItem['subgroup_name'],
    ];
}
$menuVariantQuery = $pdo->query(
    'SELECT variant.id, variant.menu_item_id, variant.label, variant.price
     FROM restaurant_menu_item_variants variant
     JOIN restaurant_menu_items menu ON menu.id=variant.menu_item_id
     WHERE menu.is_available=1
     ORDER BY variant.menu_item_id, variant.sort_order, variant.id'
);
foreach ($menuVariantQuery->fetchAll(PDO::FETCH_ASSOC) as $menuVariant) {
    $menuVariantsByItemId[(int)$menuVariant['menu_item_id']][] = $menuVariant;
}
foreach ($menuItems as &$menuItem) {
    $menuItem['variants'] = $menuVariantsByItemId[(int)$menuItem['id']] ?? [];
}
unset($menuItem);
$menuSubgroups = array_values($menuSubgroupsById);
$specialMenuItems = array_values(array_filter(
    $menuItems,
    static fn(array $item): bool => (int)$item['is_special'] === 1
));
$guest = guest_auth_current_user($pdo);
$guestIsNew = $guest !== null && maxone_room_booking_guest_is_new($pdo, (int)$guest['id']);
require_once __DIR__ . '/includes/payment-config-loader.php';
$paymentConfig = maxone_load_payment_config(__DIR__);
$restaurantPaymentReady = in_array($paymentConfig['doku']['mode'] ?? null, ['sandbox', 'production'], true)
    && trim((string)($paymentConfig['doku']['client_id'] ?? '')) !== ''
    && trim((string)($paymentConfig['doku']['secret_key'] ?? '')) !== ''
    && ($paymentConfig['doku']['client_id'] ?? '') !== 'BRN-0000-0000000000000'
    && ($paymentConfig['doku']['secret_key'] ?? '') !== 'SK-change-me'
    && extension_loaded('curl')
    && $restaurantFeeSchemaReady
    && $restaurantFeeSettingsValid;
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
    $voucherSql .= " AND (p.audience<>'assigned_users' OR EXISTS (
                       SELECT 1 FROM promo_voucher_assignments assignment
                       WHERE assignment.promo_code_id=p.id AND assignment.guest_account_id=c.guest_account_id
                     ))";
    $voucherSql .= " AND (p.audience='all_users' OR (p.audience='new_users' AND ?=1) OR c.id IS NOT NULL)";
    $voucherParams[] = $guestIsNew ? 1 : 0;
} else {
    $voucherSql .= " AND p.audience='all_users'";
}
$voucherSql .= ' ORDER BY p.id DESC LIMIT 12';
$voucherQuery = $pdo->prepare($voucherSql);
$voucherQuery->execute($voucherParams);
$restaurantVouchers = $voucherQuery->fetchAll(PDO::FETCH_ASSOC);
$hotelLogoUrl = trim((string)($settings['logo'] ?? ''));
$restaurantLogo = trim((string)($settings['restaurant_logo'] ?? ''));
if ($restaurantLogo === '') {
    $restaurantLogo = $hotelLogoUrl;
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
  <meta name="theme-color" content="#10243d">
  <meta name="csrf-token" content="<?=h($csrfToken)?>">
  <title>Restaurant &amp; Dining | <?=h($settings['hotel_name'])?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/restaurant.css?v=<?=filemtime(__DIR__ . '/assets/css/restaurant.css')?>">
  <link rel="stylesheet" href="assets/css/restaurant-pending-payment.css?v=<?=filemtime(__DIR__ . '/assets/css/restaurant-pending-payment.css')?>">
  <link rel="stylesheet" href="assets/css/typography.css?v=<?=filemtime(__DIR__ . '/assets/css/typography.css')?>">
  <link rel="stylesheet" href="assets/css/mobile-ux.css?v=<?=filemtime(__DIR__ . '/assets/css/mobile-ux.css')?>">
</head>
<body class="restaurant-page" data-payment-ready="<?=$restaurantPaymentReady ? 'true' : 'false'?>" data-service-percent="<?=$restaurantServicePercent?>" data-tax-percent="<?=$restaurantTaxPercent?>">
  <header class="restaurant-header restaurant-page-header">
    <a class="restaurant-brand" href="index.php#dining" aria-label="Kembali ke website hotel">
      <img class="restaurant-brand-logo-light" src="assets/images/maxone-restaurant-logo-light.png" alt="<?=h($settings['hotel_name'])?>">
      <?php if ($hotelLogoUrl !== ''): ?>
        <img class="restaurant-brand-logo-dark" src="<?=h($hotelLogoUrl)?>" alt="<?=h($settings['hotel_name'])?>">
      <?php endif; ?>
    </a>
    <nav aria-label="Navigasi restoran">
      <label class="restaurant-search restaurant-header-search">
        <span aria-hidden="true">⌕</span>
        <input id="menuSearch" type="search" placeholder="Cari hidangan favoritmu..." autocomplete="off">
      </label>
      <?php if ($menuPdfUrl !== ''): ?>
        <a class="restaurant-header-pdf" href="<?=h($menuPdfUrl)?>" target="_blank" rel="noopener">Unduh PDF Menu</a>
      <?php endif; ?>
      <?php if ($guest === null): ?>
        <div class="restaurant-language-picker" aria-label="Pilih bahasa" translate="no">
          <div>
            <button type="button" data-google-language="id" aria-label="Bahasa Indonesia">ID</button>
            <button type="button" data-google-language="th" aria-label="ภาษาไทย">TH</button>
            <button type="button" data-google-language="ja" aria-label="日本語">JP</button>
          </div>
        </div>
      <?php endif; ?>
      <button class="restaurant-header-cart" type="button" data-open-restaurant-order aria-label="Buka keranjang pesanan">
        <span>KERANJANG</span><strong id="restaurantHeaderCartCount" aria-live="polite">0</strong>
      </button>
      <?php if ($guest !== null): ?>
        <a href="guest-profile.php">PROFIL</a>
      <?php else: ?>
        <a href="guest-profile.php">MASUK</a>
      <?php endif; ?>
      <a class="restaurant-back-link" href="index.php">KEMBALI KE HOTEL</a>
      <button class="restaurant-theme-toggle" type="button" data-theme-toggle aria-label="Aktifkan tema gelap" title="Aktifkan tema gelap" aria-pressed="false">
        <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M20.2 15.6A8.3 8.3 0 0 1 8.4 3.8 8.5 8.5 0 1 0 20.2 15.6Z"/></svg>
        <span data-theme-toggle-label>GELAP</span>
      </button>
    </nav>
  </header>

  <main class="restaurant-main">
    <section class="restaurant-logo-showcase" aria-label="Restoran <?=h($settings['hotel_name'])?>">
      <?php if ($restaurantLogoUrl !== ''): ?>
        <h1>
          <img class="restaurant-logo-light" src="<?=h($restaurantLogoUrl)?>" alt="Logo restoran <?=h($settings['hotel_name'])?>">
          <img class="restaurant-logo-dark" src="assets/images/restaurant-logo-dark.png" alt="Logo Caridadamon Bistro">
        </h1>
      <?php else: ?>
        <h1>
          <span class="restaurant-logo-light">Restaurant &amp; Dining</span>
          <img class="restaurant-logo-dark" src="assets/images/restaurant-logo-dark.png" alt="Logo Caridadamon Bistro">
        </h1>
      <?php endif; ?>
      <p>Jelajahi menu khas Nusantara, India, Jepang &amp; Timur Tengah pilihan di MaxOne Hotel Dharmahusada.</p>
    </section>

    <section class="restaurant-best-menu" aria-label="Menu spesial">
      <h2 class="sr-only">Pilihan menu spesial</h2>
      <?php if ($specialMenuItems !== []): ?>
        <div class="restaurant-best-menu-track">
          <?php foreach ($specialMenuItems as $item): ?>
            <?php $specialImage = trim((string)$item['image']); ?>
            <article class="restaurant-feature-card<?=$specialImage !== '' ? ' has-image' : ''?>">
              <div class="restaurant-feature-image">
                <?php if ($specialImage !== ''): ?>
                  <img src="<?=h($specialImage)?>" alt="" loading="lazy" decoding="async">
                  <span class="restaurant-feature-image-placeholder" hidden aria-hidden="true"></span>
                <?php else: ?>
                  <span class="restaurant-feature-image-placeholder" aria-hidden="true"></span>
                <?php endif; ?>
              </div>
              <div class="restaurant-feature-details">
                <span><?=$item['category'] === 'beverage' ? 'BEVERAGE' : 'FOOD'?></span>
                <h3><?=h($item['name'])?></h3>
                <?php if (count($item['variants']) > 1): ?>
                  <label class="restaurant-feature-variant">
                    <span class="sr-only">Pilih varian <?=h($item['name'])?></span>
                    <select data-special-variant aria-label="Pilih varian <?=h($item['name'])?>">
                      <?php foreach($item['variants'] as $variant):?>
                        <option value="<?=h($variant['id'])?>"><?=h($variant['label'])?> · Rp <?=number_format((int)$variant['price'],0,',','.')?></option>
                      <?php endforeach;?>
                    </select>
                  </label>
                <?php else: ?>
                  <?php $specialVariant=$item['variants'][0]??['label'=>'','price'=>0];?>
                  <strong><?=h($specialVariant['label'])?> · Rp <?=number_format((int)$specialVariant['price'],0,',','.')?></strong>
                <?php endif; ?>
                <button type="button" data-special-add="<?=h($item['id'])?>" aria-label="Tambah <?=h($item['name'])?> ke keranjang">Tambah ke keranjang</button>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <p class="restaurant-best-menu-empty">Menu spesial segera hadir.</p>
      <?php endif; ?>
    </section>

    <section class="restaurant-menu-section" id="menu">
      <h2 class="sr-only">Daftar menu restoran</h2>
      <?php if($menuSubgroups!==[]):?>
      <div class="restaurant-menu-subgroups" role="group" aria-label="Kategori menu">
        <button type="button" data-menu-subgroup="all" aria-pressed="true">SEMUA MENU</button>
        <?php foreach($menuSubgroups as $subgroup):?>
          <button type="button" data-menu-subgroup="<?=(int)$subgroup['id']?>" data-menu-subgroup-category="<?=h($subgroup['category'])?>" aria-pressed="false"><?=h($subgroup['name'])?></button>
        <?php endforeach;?>
      </div>
      <?php endif;?>
      <div class="restaurant-menu-toolbar">
        <p class="restaurant-menu-result-count" id="menuResultCount" aria-live="polite"></p>
        <div class="restaurant-view-switch" role="group" aria-label="Tampilan menu">
          <button type="button" data-menu-view="grid" aria-label="Tampilan grid" title="Tampilan grid" aria-pressed="true">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><rect x="3.5" y="3.5" width="7" height="7" rx="1"/><rect x="13.5" y="3.5" width="7" height="7" rx="1"/><rect x="3.5" y="13.5" width="7" height="7" rx="1"/><rect x="13.5" y="13.5" width="7" height="7" rx="1"/></svg>
          </button>
          <button type="button" data-menu-view="list" aria-label="Tampilan daftar" title="Tampilan daftar" aria-pressed="false">
            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M9 5h11M9 12h11M9 19h11"/><circle cx="4.5" cy="5" r=".8"/><circle cx="4.5" cy="12" r=".8"/><circle cx="4.5" cy="19" r=".8"/></svg>
          </button>
        </div>
      </div>
      <div class="restaurant-menu-grid" id="restaurantMenuGrid">
        <?php foreach ($menuItems as $item): ?>
          <article class="restaurant-menu-card" data-menu-card data-category="<?=h($item['category'])?>" data-menu-subgroup="<?=(int)$item['subgroup_id']?>" data-menu-name="<?=h(mb_strtolower($item['name']))?>">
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
              <?php if ((int)$item['is_special'] === 1): ?><span class="restaurant-menu-special-badge">MENU SPESIAL</span><?php endif; ?>
            </div>
            <div class="restaurant-menu-card-body">
              <span class="restaurant-menu-category"><?=h($item['subgroup_name'])?></span>
              <h3><?=h($item['name'])?></h3>
              <p><?=h($item['description'] ?: 'Hidangan pilihan dari MAXONE Restaurant.')?></p>
              <div class="restaurant-menu-prices">
                <?php foreach($item['variants'] as $variant):?>
                <div class="restaurant-menu-price-option">
                  <div class="restaurant-menu-price-copy">
                    <span><?=h($variant['label'])?></span>
                    <strong>Rp <?=number_format((int)$variant['price'],0,',','.')?></strong>
                  </div>
                  <label class="restaurant-quantity-control">
                    <span class="sr-only">Jumlah <?=h($item['name'])?> (<?=h($variant['label'])?>)</span>
                    <button type="button" data-quantity-step="-1" aria-label="Kurangi <?=h($item['name'])?> (<?=h($variant['label'])?>)">−</button>
                    <input type="number" min="0" max="99" value="0" inputmode="numeric"
                      data-food-item-id="<?=h($item['id'])?>"
                      data-food-item-variant="<?=h($variant['id'])?>"
                      data-food-item-price="<?=h($variant['price'])?>"
                      data-food-item-price-label="<?=h($variant['label'])?>"
                      data-food-item-name="<?=h($item['name'])?>">
                    <button type="button" data-quantity-step="1" aria-label="Tambah <?=h($item['name'])?> (<?=h($variant['label'])?>)">+</button>
                  </label>
                </div>
                <?php endforeach;?>
              </div>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
      <p class="restaurant-menu-empty" id="restaurantMenuEmpty" <?=$menuItems === [] ? '' : 'hidden'?>>Menu belum tersedia. Silakan hubungi hotel.</p>
      <p class="restaurant-menu-empty" id="restaurantMenuNoResults" hidden>Tidak ada menu yang cocok dengan pencarian.</p>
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

  </main>
  <dialog class="restaurant-order-dialog" id="restaurantOrderDialog" aria-labelledby="restaurantOrderTitle">
    <button class="restaurant-order-dialog-close" type="button" data-close-restaurant-order aria-label="Tutup pesanan">×</button>
    <section class="restaurant-order-section section-shell" id="order">
      <div class="restaurant-section-heading">
        <div><span class="restaurant-eyebrow">YOUR ORDER</span><h2 id="restaurantOrderTitle">Pesanan <em>kamu.</em></h2></div>
        <p>Periksa jumlah, catatan, dan total sebelum melanjutkan pembayaran.</p>
      </div>
      <form class="restaurant-order-card" id="foodForm" translate="no">
        <div class="restaurant-order-layout">
          <div class="restaurant-order-details">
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
            <div class="restaurant-promo-entry">
              <label for="restaurantPromoCode">Kode promo restoran</label>
              <div class="restaurant-promo-controls">
                <input id="restaurantPromoCode" type="text" maxlength="32" autocomplete="off" autocapitalize="characters" placeholder="Masukkan kode voucher">
                <button type="button" id="restaurantPromoApply">Terapkan</button>
                <button type="button" id="restaurantPromoRemove" hidden>Hapus</button>
              </div>
              <p id="restaurantPromoStatus" role="status" aria-live="polite"></p>
              <?php if ($guest !== null): ?>
              <div class="restaurant-claimed-vouchers" id="restaurantClaimedVouchers" hidden></div>
              <?php endif; ?>
            </div>
          </div>
          <div class="restaurant-order-payment" aria-label="Ringkasan dan pembayaran">
            <div class="restaurant-order-summary" id="restaurantOrderSummary" aria-live="polite">
              <div class="restaurant-order-summary-heading">
                <strong tabindex="-1">Menu dipilih</strong>
                <button type="button" id="restaurantClearCart" hidden>Kosongkan keranjang</button>
              </div>
              <p>Belum ada menu yang dipilih.</p>
            </div>
            <div class="restaurant-order-total">
              <span>Subtotal menu</span><strong id="foodOrderSubtotal">Rp 0</strong>
              <span class="restaurant-order-discount-label" id="foodOrderDiscountLabel" hidden>Diskon voucher</span>
              <strong class="restaurant-order-discount" id="foodOrderDiscount" hidden></strong>
              <span>Service charge (<?=$restaurantServicePercent?>%)</span><strong id="foodOrderServiceAmount">Rp 0</strong>
              <span>Tax (<?=$restaurantTaxPercent?>%)</span><strong id="foodOrderTaxAmount">Rp 0</strong>
              <span id="foodOrderOriginalLabel" hidden>Total sebelum voucher</span>
              <del id="foodOrderOriginalTotal" hidden></del>
              <span>Total pembayaran</span><strong id="foodOrderTotal">Rp 0</strong>
            </div>
            <p class="restaurant-payment-notice <?=$restaurantPaymentReady ? 'is-ready' : 'is-unavailable'?>" id="restaurantPaymentNotice" role="status">
              <?=$restaurantPaymentReady
                ? 'Pembayaran online tersedia. Pesanan akan dikonfirmasi setelah pembayaran berhasil.'
                : (!$restaurantFeeSchemaReady
                  ? 'Pembaruan database pesanan diperlukan sebelum pembayaran restoran tersedia.'
                  : (!$restaurantFeeSettingsValid
                    ? 'Pengaturan tax dan service restoran perlu diperbaiki oleh admin.'
                    : 'Pembayaran online sedang tidak tersedia. Silakan hubungi hotel untuk memesan.'))?>
            </p>
            <p class="restaurant-checkout-status" id="foodCheckoutStatus" role="status" aria-live="polite"></p>
            <button class="restaurant-checkout-button" type="submit" <?= $menuItems === [] || !$restaurantPaymentReady ? 'disabled' : '' ?>>Lanjutkan ke pembayaran <span>↗</span></button>
          </div>
        </div>
      </form>
    </section>
  </dialog>
  <?php include __DIR__ . '/includes/restaurant-pending-payment-panel.php'; ?>
  <button class="restaurant-cart-bar" id="restaurantCartBar" type="button" data-open-restaurant-order hidden translate="no">
    <span><strong id="restaurantCartBarCount">0 item</strong><small>Lihat pesanan</small></span>
    <strong id="restaurantCartBarTotal">Rp 0</strong>
    <span class="restaurant-cart-bar-arrow" aria-hidden="true">→</span>
  </button>
  <footer class="restaurant-footer"><span><?=h($settings['hotel_name'])?> · Restaurant &amp; Dining</span><a href="index.php">Kembali ke website hotel</a></footer>
  <?php if ($guest === null): ?>
    <div id="google_translate_element" class="google-translate-widget" aria-hidden="true"></div>
    <script src="assets/js/google-translate-widget.js?v=<?=filemtime(__DIR__ . '/assets/js/google-translate-widget.js')?>"></script>
  <?php endif; ?>
  <script src="assets/js/restaurant-pending-payment.js?v=<?=filemtime(__DIR__ . '/assets/js/restaurant-pending-payment.js')?>" defer></script>
  <script src="assets/js/restaurant.js?v=<?=filemtime(__DIR__ . '/assets/js/restaurant.js')?>"></script>
</body>
</html>
