<?php
require '../config.php';
if(!empty($_SESSION['admin_id'])){
  header('Location: index.php');
  exit;
}

$err='';
if($_SERVER['REQUEST_METHOD']==='POST'){
  check_csrf();
  $statement=$pdo->prepare('SELECT * FROM admins WHERE username=?');
  $statement->execute([trim($_POST['username']??'')]);
  $admin=$statement->fetch();
  if($admin&&password_verify($_POST['password']??'',$admin['password_hash'])){
    session_regenerate_id(true);
    $_SESSION['admin_id']=$admin['id'];
    $_SESSION['admin_name']=$admin['username'];
    header('Location: index.php');
    exit;
  }
  $err='Username atau password salah.';
}
$adminBrand = $pdo->query('SELECT hotel_name, logo FROM settings LIMIT 1')->fetch() ?: [];
$adminLogoPath = (string)($adminBrand['logo'] ?? '');
$adminLogoSrc = $adminLogoPath === ''
  ? ''
  : (preg_match('~^https?://~i', $adminLogoPath) ? $adminLogoPath : '../' . ltrim($adminLogoPath, '/\\'));
?>
<!doctype html>
<html lang="id" data-bs-theme="light">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Masuk | MAXONE CMS</title>
  <script>document.documentElement.classList.add('has-page-loader');</script>
  <script src="admin-theme.js?v=<?=filemtime(__DIR__ . '/admin-theme.js')?>"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Public+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/vendor/fonts/iconify-icons.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/vendor/css/core.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/vendor/css/pages/page-auth.css">
  <link rel="stylesheet" href="admin-modern.css?v=<?=filemtime(__DIR__ . '/admin-modern.css')?>">
  <link rel="stylesheet" href="../assets/css/loading.css?v=<?=filemtime(__DIR__ . '/../assets/css/loading.css')?>">
</head>
<body class="login-page">
  <?php $pageLoaderVariant = 'admin-login'; include __DIR__ . '/../includes/page-loader.php'; ?>
  <div class="admin-auth-toolbar">
    <button type="button" class="btn btn-icon btn-outline-secondary rounded-pill" id="adminThemeToggle" aria-label="Ganti tema">
      <i class="icon-base bx bx-moon" aria-hidden="true"></i>
    </button>
  </div>
  <main class="authentication-wrapper authentication-basic container-p-y">
    <div class="authentication-inner py-6">
      <section class="card admin-login-card" aria-labelledby="loginTitle">
        <div class="card-body">
          <a href="../index.php" class="admin-login-brand text-decoration-none" aria-label="MAXONE CMS">
            <?php if ($adminLogoSrc !== ''): ?>
              <img class="admin-brand-image" src="<?=h($adminLogoSrc)?>" alt="<?=h($adminBrand['hotel_name'] ?? 'Logo hotel')?>">
            <?php else: ?>
              <span class="admin-brand-mark"><i class="bx bx-building-house"></i></span>
            <?php endif; ?>
          </a>
          <h1 id="loginTitle">Selamat datang</h1>
          <p class="mb-4 text-body-secondary">Masuk untuk mengelola konten website hotel.</p>
          <?php if($err):?><div class="alert alert-danger" role="alert"><?=h($err)?></div><?php endif;?>
          <form method="post">
            <input type="hidden" name="csrf" value="<?=h(csrf())?>">
            <div class="form-group">
              <label class="form-label" for="adminUsername">Username</label>
              <input class="form-control" id="adminUsername" name="username" autocomplete="username" required autofocus>
            </div>
            <div class="form-group">
              <label class="form-label" for="adminPassword">Password</label>
              <div class="admin-password-control">
                <input class="form-control" id="adminPassword" type="password" name="password" autocomplete="current-password" required>
                <button class="admin-password-toggle" type="button" data-password-toggle aria-controls="adminPassword" aria-pressed="false" data-show-label="Tampilkan" data-hide-label="Sembunyikan" aria-label="Tampilkan">Tampilkan</button>
              </div>
            </div>
            <button class="btn btn-primary d-grid w-100" type="submit"><i class="icon-base bx bx-log-in-circle me-2"></i>Masuk ke panel</button>
          </form>
          <a class="admin-login-back" href="../index.php"><i class="icon-base bx bx-arrow-back me-2"></i>Kembali ke website</a>
        </div>
      </section>
    </div>
  </main>
  <script src="../assets/js/password-toggle.js" defer></script>
</body>
</html>
