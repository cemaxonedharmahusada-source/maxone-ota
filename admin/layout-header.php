<?php
$adminPageTitle = $adminPageTitle ?? 'MAXONE CMS';
$adminUseCropper = $adminUseCropper ?? false;
$adminCurrentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
$adminCurrentType = $_GET['type'] ?? '';
$adminBrand = $pdo->query('SELECT hotel_name, logo FROM settings LIMIT 1')->fetch() ?: [];
$adminLogoPath = (string)($adminBrand['logo'] ?? '');
$adminLogoSrc = $adminLogoPath === ''
  ? ''
  : (preg_match('~^https?://~i', $adminLogoPath) ? $adminLogoPath : '../' . ltrim($adminLogoPath, '/\\'));
$sneatAssets = 'https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/';
?>
<!doctype html>
<html lang="id" class="layout-menu-fixed layout-wide" data-bs-theme="light" data-assets-path="<?=h($sneatAssets)?>" data-template="vertical-menu-template-free">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?=h($adminPageTitle)?> | MAXONE CMS</title>
  <script src="admin-theme.js?v=<?=filemtime(__DIR__ . '/admin-theme.js')?>"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?=$sneatAssets?>vendor/fonts/iconify-icons.css">
  <link rel="stylesheet" href="<?=$sneatAssets?>vendor/css/core.css">
  <link rel="stylesheet" href="<?=$sneatAssets?>css/demo.css">
  <link rel="stylesheet" href="<?=$sneatAssets?>vendor/libs/perfect-scrollbar/perfect-scrollbar.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
  <?php if ($adminUseCropper): ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
  <?php endif; ?>
  <link rel="stylesheet" href="../assets/css/notifications.css?v=<?=filemtime(__DIR__ . '/../assets/css/notifications.css')?>">
  <link rel="stylesheet" href="admin-modern.css?v=<?=filemtime(__DIR__ . '/admin-modern.css')?>">
  <link rel="stylesheet" href="../assets/css/loading.css?v=<?=filemtime(__DIR__ . '/../assets/css/loading.css')?>">
  <script src="<?=$sneatAssets?>vendor/js/helpers.js"></script>
  <script src="<?=$sneatAssets?>js/config.js"></script>
</head>
<body>
<?php $pageLoaderVariant = 'admin-content'; include __DIR__ . '/../includes/page-loader.php'; ?>
<div class="layout-wrapper layout-content-navbar">
  <div class="layout-container">
    <aside id="layout-menu" class="layout-menu menu-vertical menu bg-menu-theme">
      <div class="app-brand demo">
        <a href="index.php" class="app-brand-link gap-2" aria-label="MAXONE">
          <?php if ($adminLogoSrc !== ''): ?>
            <img class="admin-brand-image" src="<?=h($adminLogoSrc)?>" alt="<?=h($adminBrand['hotel_name'] ?? 'Logo hotel')?>">
          <?php else: ?>
            <span class="app-brand-logo"><span class="admin-brand-mark"><i class="bx bx-building-house"></i></span></span>
          <?php endif; ?>
        </a>
        <a href="javascript:void(0);" class="layout-menu-toggle menu-link text-large ms-auto" aria-label="Tutup navigasi">
          <i class="bx bx-chevron-left d-block d-xl-none align-middle"></i>
        </a>
      </div>
      <div class="menu-divider mt-0"></div>
      <div class="menu-inner-shadow"></div>
      <ul class="menu-inner py-1">
        <li class="menu-header small text-uppercase"><span class="menu-header-text">Menu utama</span></li>
        <li class="menu-item <?=$adminCurrentPage === 'index.php' ? 'active' : ''?>">
          <a href="index.php" class="menu-link">
            <i class="menu-icon icon-base bx bx-home-smile"></i><div>Dashboard</div>
          </a>
        </li>
        <li class="menu-item <?=$adminCurrentPage === 'manage.php' && $adminCurrentType === 'promos' ? 'active' : ''?>">
          <a href="manage.php?type=promos" class="menu-link">
            <i class="menu-icon icon-base bx bx-bed"></i><div>Tipe Kamar</div>
          </a>
        </li>
        <li class="menu-item <?=$adminCurrentPage === 'manage.php' && $adminCurrentType === 'facilities' ? 'active' : ''?>">
          <a href="manage.php?type=facilities" class="menu-link">
            <i class="menu-icon icon-base bx bx-list-check"></i><div>Fasilitas</div>
          </a>
        </li>
        <li class="menu-item <?=$adminCurrentPage === 'manage.php' && $adminCurrentType === 'gallery' ? 'active' : ''?>">
          <a href="manage.php?type=gallery" class="menu-link">
            <i class="menu-icon icon-base bx bx-images"></i><div>Galeri</div>
          </a>
        </li>
        <li class="menu-item <?=$adminCurrentPage === 'manage.php' && $adminCurrentType === 'restaurant_menu_items' ? 'active' : ''?>">
          <a href="manage.php?type=restaurant_menu_items" class="menu-link">
            <i class="menu-icon icon-base bx bx-restaurant"></i><div>Menu Restoran</div>
          </a>
        </li>
        <li class="menu-item <?=$adminCurrentPage === 'restaurant-orders.php' ? 'active' : ''?>">
          <a href="restaurant-orders.php" class="menu-link">
            <i class="menu-icon icon-base bx bx-receipt"></i><div>Pesanan Restoran</div>
          </a>
        </li>
        <li class="menu-item <?=$adminCurrentPage === 'manage.php' && $adminCurrentType === 'promo_codes' ? 'active' : ''?>">
          <a href="manage.php?type=promo_codes" class="menu-link">
            <i class="menu-icon icon-base bx bx-purchase-tag"></i><div>Voucher &amp; Kode Promo</div>
          </a>
        </li>
        <li class="menu-item <?=$adminCurrentPage === 'manage.php' && $adminCurrentType === 'promo_banners' ? 'active' : ''?>">
          <a href="manage.php?type=promo_banners" class="menu-link">
            <i class="menu-icon icon-base bx bx-images"></i><div>Banner Promo</div>
          </a>
        </li>
        <li class="menu-header small text-uppercase"><span class="menu-header-text">Pengaturan</span></li>
        <?php include __DIR__ . '/settings-menu.php'; ?>
      </ul>
    </aside>
    <div class="layout-page">
      <nav class="layout-navbar container-xxl navbar navbar-expand-xl navbar-detached align-items-center bg-navbar-theme" aria-label="Navigasi utama admin">
        <div class="layout-menu-toggle navbar-nav align-items-xl-center me-3 me-xl-0 d-xl-none">
          <a class="nav-item nav-link px-0 me-xl-4" href="javascript:void(0);" aria-label="Buka navigasi">
            <i class="bx bx-menu bx-md"></i>
          </a>
        </div>
        <div class="navbar-nav-right d-flex align-items-center" id="navbar-collapse">
          <ul class="navbar-nav flex-row align-items-center ms-auto">
            <li class="nav-item me-2">
              <button type="button" class="btn btn-icon btn-outline-secondary rounded-pill" id="adminThemeToggle" aria-label="Ganti tema">
                <i class="icon-base bx bx-moon" aria-hidden="true"></i>
              </button>
            </li>
            <li class="nav-item me-2">
              <a class="nav-link" href="../index.php" target="_blank" rel="noopener" aria-label="Lihat website">
                <i class="icon-base bx bx-link-external"></i><span class="d-none d-sm-inline ms-1">Website</span>
              </a>
            </li>
            <li class="nav-item">
              <a class="nav-link" href="logout.php" aria-label="Keluar">
                <i class="icon-base bx bx-log-out"></i><span class="d-none d-sm-inline ms-1">Keluar</span>
              </a>
            </li>
          </ul>
        </div>
      </nav>
      <main class="content-wrapper">
        <div class="container-xxl flex-grow-1 container-p-y">
