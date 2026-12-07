<?php
$guestPageTitle = isset($guestPageTitle) && is_string($guestPageTitle) ? $guestPageTitle : 'Akun tamu';
$guestBodyClass = isset($guestBodyClass) && is_string($guestBodyClass) ? $guestBodyClass : '';
$guestProfileDrawer = !empty($guestProfileDrawer);
$guestProfilePage = !empty($guestProfilePage);
$guestUseAvatarCropper = !empty($guestUseAvatarCropper);
?>
<!doctype html>
<html lang="<?=h(guest_auth_language())?>">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#1494c6">
  <title><?=h($guestPageTitle)?> | MAXONE</title>
  <script>if(localStorage.getItem('maxone-theme')==='dark'){document.documentElement.dataset.theme='dark';}</script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/css/theme.css?v=<?=filemtime(__DIR__ . '/../assets/css/theme.css')?>">
  <link rel="stylesheet" href="assets/css/guest-account.css?v=<?=filemtime(__DIR__ . '/../assets/css/guest-account.css')?>">
  <link rel="stylesheet" href="assets/css/notifications.css?v=<?=filemtime(__DIR__ . '/../assets/css/notifications.css')?>">
  <?php if ($guestUseAvatarCropper): ?><link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css"><?php endif; ?>
</head>
<body class="guest-account-page<?= $guestBodyClass !== '' ? ' ' . h($guestBodyClass) : '' ?>">
  <?php if (!$guestProfileDrawer): ?>
    <header class="guest-account-topbar">
      <?php if ($guestProfilePage): ?>
        <a class="guest-account-back guest-account-back-top" href="index.php"><span aria-hidden="true">←</span> <?=h(guest_auth_translate('back_site'))?></a>
      <?php else: ?>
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
