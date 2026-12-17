<?php
$guestPageTitle = isset($guestPageTitle) && is_string($guestPageTitle) ? $guestPageTitle : 'Akun tamu';
$guestBodyClass = isset($guestBodyClass) && is_string($guestBodyClass) ? $guestBodyClass : '';
$guestProfileDrawer = !empty($guestProfileDrawer);
$guestProfilePage = !empty($guestProfilePage);
$guestUseAvatarCropper = !empty($guestUseAvatarCropper);
$guestHideBrand = !empty($guestHideBrand);
?>
<!doctype html>
<html lang="<?=h(guest_auth_language())?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#10243d">
  <title><?=h($guestPageTitle)?> | MAXONE</title>
  <script>if(localStorage.getItem('maxone-theme')==='dark'){document.documentElement.dataset.theme='dark';}</script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/css/theme.css?v=<?=filemtime(__DIR__ . '/../assets/css/theme.css')?>">
  <link rel="stylesheet" href="assets/css/guest-account.css?v=<?=filemtime(__DIR__ . '/../assets/css/guest-account.css')?>">
  <link rel="stylesheet" href="assets/css/room-pending-payment.css?v=<?=filemtime(__DIR__ . '/../assets/css/room-pending-payment.css')?>">
  <link rel="stylesheet" href="assets/css/notifications.css?v=<?=filemtime(__DIR__ . '/../assets/css/notifications.css')?>">
  <?php if ($guestUseAvatarCropper): ?><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css"><?php endif; ?>
  <link rel="stylesheet" href="assets/css/typography.css?v=<?=filemtime(__DIR__ . '/../assets/css/typography.css')?>">
  <link rel="stylesheet" href="assets/css/mobile-ux.css?v=<?=filemtime(__DIR__ . '/../assets/css/mobile-ux.css')?>">
</head>
<body class="guest-account-page<?= $guestBodyClass !== '' ? ' ' . h($guestBodyClass) : '' ?>">
  <?php if (!$guestProfileDrawer): ?>
    <header class="guest-account-topbar">
      <?php if ($guestProfilePage): ?>
        <a class="guest-account-back guest-account-back-top" href="index.php"><span aria-hidden="true">←</span> <?=h(guest_auth_translate('back_site'))?></a>
      <?php elseif (!$guestHideBrand): ?>
        <a class="guest-account-brand" href="index.php">MAXONE <span>Hotel Dharmahusada</span></a>
      <?php endif; ?>
      <div class="guest-account-topbar-actions">
        <button class="theme-toggle guest-account-theme" id="guestThemeToggle" type="button" aria-label="Ubah tema">
          <span aria-hidden="true">◐</span><span><?=h(guest_auth_translate('theme'))?></span>
        </button>
        <?php if (!$guestProfilePage): ?><a class="guest-account-back" href="index.php"><?=h(guest_auth_translate('back_site'))?></a><?php endif; ?>
      </div>
    </header>
  <?php endif; ?>
  <main class="guest-account-main">
    <div class="guest-account-shell">
