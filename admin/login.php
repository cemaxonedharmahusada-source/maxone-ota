<?php
require '../config.php';
require_once __DIR__ . '/../includes/admin-totp.php';
if(!empty($_SESSION['admin_id'])){
  header('Location: index.php');
  exit;
}

function maxone_admin_login_complete(array $admin): void
{
  session_regenerate_id(true);
  unset($_SESSION['admin_login_pending']);
  $_SESSION['admin_id'] = (int)$admin['id'];
  $_SESSION['admin_name'] = $admin['username'];
  header('Location: index.php');
  exit;
}

$err = '';
$pending = $_SESSION['admin_login_pending'] ?? null;
if (!is_array($pending)
    || !in_array($pending['mode'] ?? null, ['enroll', 'verify'], true)
    || (int)($pending['admin_id'] ?? 0) < 1
    || (int)($pending['expires_at'] ?? 0) < time()
    || ($pending['mode'] === 'enroll' && !is_string($pending['secret'] ?? null))) {
  if (isset($_SESSION['admin_login_pending'])) {
    unset($_SESSION['admin_login_pending']);
    $err = 'Sesi login kedaluwarsa. Silakan masuk kembali.';
  }
  $pending = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $action = (string)($_POST['action'] ?? 'credentials');

  if ($action === 'cancel_login') {
    unset($_SESSION['admin_login_pending']);
    header('Location: login.php');
    exit;
  }

  if ($action === 'credentials') {
    unset($_SESSION['admin_login_pending']);
    $pending = null;
    $statement = $pdo->prepare(
      'SELECT id, username, password_hash, is_active, totp_secret_encrypted, totp_enabled_at,
              totp_failed_attempts, totp_locked_until,
              CASE WHEN totp_locked_until > NOW() THEN 1 ELSE 0 END AS totp_locked
       FROM admins WHERE username=?'
    );
    $statement->execute([trim((string)($_POST['username'] ?? ''))]);
    $admin = $statement->fetch();

    if ($admin && (int)$admin['is_active'] === 1 && password_verify((string)($_POST['password'] ?? ''), $admin['password_hash'])) {
      if (!empty($admin['totp_enabled_at']) || !empty($admin['totp_secret_encrypted'])) {
        if (empty($admin['totp_enabled_at']) || empty($admin['totp_secret_encrypted'])) {
          error_log('Admin TOTP login blocked: inconsistent two-factor state for admin ' . (int)$admin['id']);
          $err = 'Autentikasi dua langkah belum dapat digunakan. Hubungi administrator sistem.';
        } elseif ((int)$admin['totp_locked'] === 1) {
          $err = 'Terlalu banyak kode yang salah. Coba masuk kembali setelah 15 menit.';
        } else {
          $pending = [
            'admin_id' => (int)$admin['id'],
            'username' => $admin['username'],
            'mode' => 'verify',
            'expires_at' => time() + 600,
          ];
        }
      } else {
        try {
          maxone_admin_totp_encryption_key();
          $pending = [
            'admin_id' => (int)$admin['id'],
            'username' => $admin['username'],
            'mode' => 'enroll',
            'secret' => maxone_admin_totp_generate_secret(),
            'expires_at' => time() + 600,
            'failed_attempts' => 0,
          ];
        } catch (RuntimeException $e) {
          error_log('Admin TOTP enrollment could not start: ' . $e->getMessage());
          $err = 'Pengaturan kunci enkripsi belum siap. Hubungi administrator sistem.';
        }
      }

      if ($pending !== null) {
        session_regenerate_id(true);
        $_SESSION['admin_login_pending'] = $pending;
        header('Location: login.php');
        exit;
      }
    } elseif ($err === '') {
      $err = 'Username atau password salah.';
    }
  } elseif (in_array($action, ['verify_totp', 'enroll_totp'], true)) {
    $pending = $_SESSION['admin_login_pending'] ?? null;
    $expectedMode = $action === 'enroll_totp' ? 'enroll' : 'verify';
    if (!is_array($pending)
        || ($pending['mode'] ?? null) !== $expectedMode
        || (int)($pending['expires_at'] ?? 0) < time()) {
      unset($_SESSION['admin_login_pending']);
      $pending = null;
      $err = 'Sesi autentikasi kedaluwarsa. Silakan masuk kembali.';
    } else {
      $statement = $pdo->prepare(
        'SELECT id, username, is_active, totp_secret_encrypted, totp_enabled_at, totp_failed_attempts,
                CASE WHEN totp_locked_until > NOW() THEN 1 ELSE 0 END AS totp_locked
         FROM admins WHERE id=? LIMIT 1'
      );
      $statement->execute([(int)$pending['admin_id']]);
      $admin = $statement->fetch();

      if (!$admin || (int)$admin['is_active'] !== 1 || $admin['username'] !== $pending['username']) {
        unset($_SESSION['admin_login_pending']);
        $pending = null;
        $err = 'Akun tidak dapat diverifikasi. Silakan masuk kembali.';
      } elseif ($expectedMode === 'verify'
          && (empty($admin['totp_enabled_at']) || empty($admin['totp_secret_encrypted']))) {
        unset($_SESSION['admin_login_pending']);
        $pending = null;
        $err = 'Status autentikasi akun berubah. Silakan masuk kembali.';
      } elseif ($expectedMode === 'enroll'
          && (!empty($admin['totp_enabled_at']) || !empty($admin['totp_secret_encrypted']))) {
        unset($_SESSION['admin_login_pending']);
        $pending = null;
        $err = 'Akun sudah tertaut ke authenticator. Silakan masuk kembali.';
      } elseif ($expectedMode === 'verify' && (int)$admin['totp_locked'] === 1) {
        unset($_SESSION['admin_login_pending']);
        $pending = null;
        $err = 'Terlalu banyak kode yang salah. Coba masuk kembali setelah 15 menit.';
      } else {
        $code = trim((string)($_POST['totp_code'] ?? ''));
        try {
          $secret = $expectedMode === 'enroll'
            ? $pending['secret']
            : maxone_admin_totp_decrypt($admin['totp_secret_encrypted']);

          if (!maxone_admin_totp_verify($secret, $code)) {
            if ($expectedMode === 'enroll') {
              $pending['failed_attempts'] = (int)($pending['failed_attempts'] ?? 0) + 1;
              if ($pending['failed_attempts'] >= 5) {
                unset($_SESSION['admin_login_pending']);
                $pending = null;
                $err = 'Terlalu banyak kode yang salah. Mulai login kembali.';
              } else {
                $_SESSION['admin_login_pending'] = $pending;
                $err = 'Kode Google Authenticator salah atau sudah kedaluwarsa.';
              }
            } else {
              $failedAttempts = min((int)$admin['totp_failed_attempts'] + 1, 5);
              $recordFailure = $pdo->prepare(
                'UPDATE admins
                 SET totp_failed_attempts=LEAST(totp_failed_attempts+1, 5),
                     totp_locked_until=CASE WHEN totp_failed_attempts+1>=5 THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE) ELSE totp_locked_until END
                 WHERE id=?'
              );
              $recordFailure->execute([(int)$admin['id']]);
              if ($failedAttempts >= 5) {
                unset($_SESSION['admin_login_pending']);
                $pending = null;
                $err = 'Terlalu banyak kode yang salah. Coba masuk kembali setelah 15 menit.';
              } else {
                $err = 'Kode Google Authenticator salah atau sudah kedaluwarsa.';
              }
            }
          } elseif ($expectedMode === 'enroll') {
            $saveTotp = $pdo->prepare(
              'UPDATE admins
               SET totp_secret_encrypted=?, totp_enabled_at=NOW(), totp_failed_attempts=0, totp_locked_until=NULL
               WHERE id=? AND totp_secret_encrypted IS NULL AND totp_enabled_at IS NULL'
            );
            $saveTotp->execute([maxone_admin_totp_encrypt($secret), (int)$admin['id']]);
            if ($saveTotp->rowCount() !== 1) {
              unset($_SESSION['admin_login_pending']);
              $pending = null;
              $err = 'Authenticator tidak dapat ditautkan. Silakan masuk kembali.';
            } else {
              maxone_admin_login_complete($admin);
            }
          } else {
            $resetFailures = $pdo->prepare('UPDATE admins SET totp_failed_attempts=0, totp_locked_until=NULL WHERE id=?');
            $resetFailures->execute([(int)$admin['id']]);
            maxone_admin_login_complete($admin);
          }
        } catch (RuntimeException $e) {
          error_log('Admin TOTP verification failed: ' . $e->getMessage());
          $err = 'Autentikasi dua langkah belum dapat digunakan. Hubungi administrator sistem.';
        } catch (PDOException $e) {
          error_log('Admin TOTP login state update failed: ' . $e->getMessage());
          $err = 'Login sementara tidak dapat diproses. Silakan coba kembali.';
        }
      }
    }
  } else {
    $err = 'Permintaan login tidak valid.';
  }
}

if ($pending !== null) {
  header('Cache-Control: no-store, private');
  header('Pragma: no-cache');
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
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Poppins:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/vendor/fonts/iconify-icons.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/vendor/css/core.css">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/gh/themeselection/sneat-html-admin-template-free@de094c2bf89e602054b7c14f46c9a3a5b9f6cac9/assets/vendor/css/pages/page-auth.css">
  <link rel="stylesheet" href="admin-modern.css?v=<?=filemtime(__DIR__ . '/admin-modern.css')?>">
  <link rel="stylesheet" href="../assets/css/loading.css?v=<?=filemtime(__DIR__ . '/../assets/css/loading.css')?>">
  <link rel="stylesheet" href="../assets/css/typography.css?v=<?=filemtime(__DIR__ . '/../assets/css/typography.css')?>">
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
          <?php if ($pending === null): ?>
            <h1 id="loginTitle">Selamat datang</h1>
            <p class="mb-4 text-body-secondary">Masuk untuk mengelola konten website hotel.</p>
          <?php elseif ($pending['mode'] === 'enroll'): ?>
            <h1 id="loginTitle">Tautkan Google Authenticator</h1>
            <p class="mb-4 text-body-secondary">Pindai QR dengan Google Authenticator. Setelah itu, masukkan kode enam digit untuk menyelesaikan login.</p>
          <?php else: ?>
            <h1 id="loginTitle">Verifikasi login</h1>
            <p class="mb-4 text-body-secondary">Masukkan kode enam digit dari Google Authenticator untuk akun <?=h($pending['username'])?>.</p>
          <?php endif; ?>
          <?php if($err):?><div class="alert alert-danger" role="alert"><?=h($err)?></div><?php endif;?>
          <?php if ($pending === null): ?>
            <form method="post">
              <input type="hidden" name="csrf" value="<?=h(csrf())?>">
              <input type="hidden" name="action" value="credentials">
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
              <button class="btn btn-primary d-grid w-100" type="submit"><i class="icon-base bx bx-log-in-circle me-2"></i>Lanjutkan</button>
            </form>
          <?php else: ?>
            <?php if ($pending['mode'] === 'enroll'): ?>
              <div
                id="adminTotpQr"
                class="border rounded bg-white p-2 d-inline-block mb-3"
                data-otpauth-uri="<?=h(maxone_admin_totp_provisioning_uri($pending['username'], $pending['secret']))?>"
                role="img"
                aria-label="Kode QR untuk menautkan akun ke Google Authenticator"
              ></div>
              <p><strong>Kunci manual:</strong> <code><?=h($pending['secret'])?></code></p>
              <p class="text-body-secondary">Penautan kedaluwarsa dalam 10 menit. Kode Google Authenticator berganti setiap 30 detik.</p>
            <?php endif; ?>
            <form method="post" autocomplete="off">
              <input type="hidden" name="csrf" value="<?=h(csrf())?>">
              <input type="hidden" name="action" value="<?=$pending['mode'] === 'enroll' ? 'enroll_totp' : 'verify_totp'?>">
              <div class="form-group">
                <label class="form-label" for="adminTotpCode">Kode Google Authenticator</label>
                <input
                  class="form-control"
                  id="adminTotpCode"
                  name="totp_code"
                  type="text"
                  inputmode="numeric"
                  autocomplete="one-time-code"
                  pattern="[0-9]{6}"
                  minlength="6"
                  maxlength="6"
                  required
                  autofocus
                >
              </div>
              <button class="btn btn-primary d-grid w-100" type="submit">Verifikasi dan masuk</button>
            </form>
            <form method="post" class="mt-3">
              <input type="hidden" name="csrf" value="<?=h(csrf())?>">
              <input type="hidden" name="action" value="cancel_login">
              <button class="btn btn-outline-secondary d-grid w-100" type="submit">Kembali ke login</button>
            </form>
          <?php endif; ?>
          <a class="admin-login-back" href="../index.php"><i class="icon-base bx bx-arrow-back me-2"></i>Kembali ke website</a>
        </div>
      </section>
    </div>
  </main>
  <?php if ($pending && $pending['mode'] === 'enroll'): ?>
    <script src="../assets/js/qrcode.min.js?v=<?=filemtime(__DIR__ . '/../assets/js/qrcode.min.js')?>"></script>
    <script>
      document.addEventListener('DOMContentLoaded', function () {
        var qrElement = document.getElementById('adminTotpQr');
        if (qrElement) {
          new QRCode(qrElement, {
            text: qrElement.getAttribute('data-otpauth-uri'),
            width: 220,
            height: 220,
            correctLevel: QRCode.CorrectLevel.M
          });
        }
      });
    </script>
  <?php endif; ?>
  <script src="../assets/js/password-toggle.js?v=<?=filemtime(__DIR__ . '/../assets/js/password-toggle.js')?>" defer></script>
</body>
</html>
