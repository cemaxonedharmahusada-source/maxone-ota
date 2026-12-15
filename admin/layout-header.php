<?php
require_once dirname(__DIR__) . '/includes/admin-permissions.php';
$canReviewRoomBookings = !empty($_SESSION['admin_id'])
    && maxone_admin_has_permission($pdo, (int)$_SESSION['admin_id'], 'room_booking.manual_review');
$adminPageTitle = $adminPageTitle ?? 'MAXONE CMS';
$adminIsDashboard = basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) === 'index.php';
$adminUseCropper = $adminUseCropper ?? false;
$adminCurrentType = $_GET['type'] ?? '';
$adminBrand = $pdo->query('SELECT hotel_name, logo, city FROM settings LIMIT 1')->fetch() ?: [];
$adminLogoPath = (string)($adminBrand['logo'] ?? '');
$adminLogoSrc = $adminLogoPath === ''
  ? ''
  : (preg_match('~^https?://~i', $adminLogoPath) ? $adminLogoPath : '../' . ltrim($adminLogoPath, '/\\'));
$sneatAssets = 'https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/';
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?=h($adminPageTitle)?> | MAXONE CMS</title>
  <script src="admin-theme.js?v=<?=filemtime(__DIR__ . '/admin-theme.js')?>"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="<?=$sneatAssets?>vendor/fonts/iconify-icons.css">
  <link rel="stylesheet" href="<?=$sneatAssets?>vendor/css/core.css">
  <link rel="stylesheet" href="<?=$sneatAssets?>css/demo.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
  <?php if ($adminUseCropper): ?>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
  <?php endif; ?>
  <link rel="stylesheet" href="../assets/css/notifications.css?v=<?=filemtime(__DIR__ . '/../assets/css/notifications.css')?>">
  <link rel="stylesheet" href="admin-modern.css?v=<?=filemtime(__DIR__ . '/admin-modern.css')?>">
  <?php if (in_array($adminCurrentType, ['promos', 'promo_codes'], true)): ?>
    <link rel="stylesheet" href="admin-promos.css?v=<?=filemtime(__DIR__ . '/admin-promos.css')?>">
  <?php endif; ?>
  <link rel="stylesheet" href="../assets/css/loading.css?v=<?=filemtime(__DIR__ . '/../assets/css/loading.css')?>">
  <link rel="stylesheet" href="../assets/css/typography.css?v=<?=filemtime(__DIR__ . '/../assets/css/typography.css')?>">
</head>
<body>
<?php $pageLoaderVariant = 'admin-content'; include __DIR__ . '/../includes/page-loader.php'; ?>
<div class="admin-app-shell">
  <div class="admin-layout-page">
      <nav class="admin-topbar" aria-label="Navigasi utama admin">
        <a class="admin-topbar-brand" href="index.php" aria-label="MAXONE CMS — Menu utama">
          <?php if ($adminLogoSrc !== ''): ?>
            <img class="admin-brand-image" src="<?=h($adminLogoSrc)?>" alt="<?=h($adminBrand['hotel_name'] ?? 'Logo hotel')?>">
          <?php else: ?>
            <span class="admin-brand-mark"><i class="fas fa-hotel" aria-hidden="true"></i></span>
            <span class="admin-topbar-brand-label">MAXONE CMS</span>
          <?php endif; ?>
        </a>
        <div class="admin-topbar-title">
          <strong><?=h($adminBrand['hotel_name'] ?? 'MAXONE CMS')?></strong>
          <span><?=h($adminBrand['city'] ?? 'Surabaya')?></span>
        </div>
        <div class="admin-topbar-actions">
          <?php if (!$adminIsDashboard): ?>
            <button class="admin-topbar-link admin-topbar-back" type="button" data-admin-back aria-label="Kembali ke halaman admin sebelumnya" title="Kembali ke halaman sebelumnya">
              <i class="fas fa-arrow-left" aria-hidden="true"></i><span>Kembali</span>
            </button>
            <a class="admin-topbar-link admin-topbar-home" href="index.php" aria-label="Kembali ke beranda admin" title="Kembali ke menu utama">
              <i class="fas fa-home" aria-hidden="true"></i><span>Home</span>
            </a>
          <?php endif; ?>
          <button type="button" class="admin-topbar-icon" id="adminThemeToggle" aria-label="Ganti tema">
            <i class="icon-base bx bx-moon" aria-hidden="true"></i>
          </button>
          <a class="admin-topbar-link" href="../index.php" target="_blank" rel="noopener" aria-label="Lihat website">
            <i class="icon-base bx bx-link-external" aria-hidden="true"></i><span>Website</span>
          </a>
          <a class="admin-topbar-link" href="logout.php" aria-label="Keluar">
            <i class="icon-base bx bx-log-out" aria-hidden="true"></i><span>Keluar</span>
          </a>
        </div>
      </nav>
      <main class="content-wrapper">
        <div class="container-xxl flex-grow-1 container-p-y">
