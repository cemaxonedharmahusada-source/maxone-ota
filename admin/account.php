<?php
require_once __DIR__ . '/../config.php';
admin_only();

$adminId = (int)$_SESSION['admin_id'];
$statement = $pdo->prepare('SELECT id, username, password_hash FROM admins WHERE id=?');
$statement->execute([$adminId]);
$admin = $statement->fetch();
if (!$admin) {
  session_destroy();
  header('Location: login.php');
  exit;
}

$msg = '';
$msgClass = 'info';
$formValues = [];
if (isset($_SESSION['admin_flash']) && is_array($_SESSION['admin_flash'])) {
  $flash = $_SESSION['admin_flash'];
  unset($_SESSION['admin_flash']);
  $msg = is_string($flash['message'] ?? null) ? $flash['message'] : '';
  $msgClass = in_array($flash['class'] ?? '', ['success', 'warning', 'danger', 'info'], true) ? $flash['class'] : 'info';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  check_csrf();
  $formValues = array_filter($_POST, fn($value) => is_scalar($value));
  $username = trim((string)($_POST['username'] ?? ''));
  $currentPassword = (string)($_POST['current_password'] ?? '');
  $newPassword = (string)($_POST['new_password'] ?? '');
  $confirmPassword = (string)($_POST['confirm_password'] ?? '');

  if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/D', $username)) {
    $msg = 'Username harus 3–80 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
    $msgClass = 'danger';
  } elseif (!password_verify($currentPassword, $admin['password_hash'])) {
    $msg = 'Password saat ini tidak sesuai.';
    $msgClass = 'danger';
  } elseif ($newPassword !== '' && strlen($newPassword) < 12) {
    $msg = 'Password baru minimal 12 karakter.';
    $msgClass = 'danger';
  } elseif (strlen($newPassword) > 200) {
    $msg = 'Password baru maksimal 200 karakter.';
    $msgClass = 'danger';
  } elseif ($newPassword !== '' && !hash_equals($newPassword, $confirmPassword)) {
    $msg = 'Konfirmasi password baru tidak cocok.';
    $msgClass = 'danger';
  } else {
    try {
      if ($newPassword !== '') {
        $update = $pdo->prepare('UPDATE admins SET username=?, password_hash=? WHERE id=?');
        $update->execute([$username, password_hash($newPassword, PASSWORD_DEFAULT), $adminId]);
      } else {
        $update = $pdo->prepare('UPDATE admins SET username=? WHERE id=?');
        $update->execute([$username, $adminId]);
      }
      session_regenerate_id(true);
      $_SESSION['admin_name'] = $username;
      $_SESSION['admin_flash'] = ['message' => 'Akun admin berhasil diperbarui.', 'class' => 'success'];
      header('Location: account.php');
      exit;
    } catch (PDOException $e) {
      if ($e->getCode() === '23000') {
        $msg = 'Username tersebut sudah digunakan.';
        $msgClass = 'danger';
      } else {
        error_log('Admin account update failed: ' . $e->getMessage());
        $msg = 'Akun tidak dapat diperbarui. Periksa status database.';
        $msgClass = 'danger';
      }
    }
  }
}
?>
<?php
$adminPageTitle = 'Akun Admin';
include __DIR__ . '/layout-header.php';
?>
    <section class="content-header"><div class="admin-page-heading"><div><span class="admin-kicker">KEAMANAN AKUN</span><h1>Akun admin</h1><p>Ubah username dan password akun yang sedang digunakan.</p></div></div></section>
    <section class="content">
      <?php if ($msg): ?><div class="alert alert-<?=h($msgClass)?>" role="<?=$msgClass === 'danger' ? 'alert' : 'status'?>" aria-live="<?=$msgClass === 'danger' ? 'assertive' : 'polite'?>"><?=h($msg)?></div><?php endif; ?>
      <div class="card admin-settings-card">
        <div class="card-header"><h3 class="card-title">Perbarui kredensial admin</h3></div>
        <form method="post" autocomplete="off">
          <div class="card-body">
            <input type="hidden" name="csrf" value="<?=h(csrf())?>">
            <div class="form-group"><label for="adminUsername">Username</label><input class="form-control" id="adminUsername" name="username" minlength="3" maxlength="80" pattern="[A-Za-z0-9._-]+" autocomplete="username" value="<?=h($formValues['username'] ?? $admin['username'])?>" required></div>
            <div class="form-group"><label for="currentPassword">Password saat ini</label><div class="admin-password-control"><input class="form-control" id="currentPassword" type="password" name="current_password" autocomplete="current-password" required><button class="admin-password-toggle" type="button" data-password-toggle aria-controls="currentPassword" aria-pressed="false" data-show-label="Tampilkan" data-hide-label="Sembunyikan" aria-label="Tampilkan">Tampilkan</button></div></div>
            <div class="form-group"><label for="newPassword">Password baru (opsional)</label><div class="admin-password-control"><input class="form-control" id="newPassword" type="password" name="new_password" minlength="12" maxlength="200" autocomplete="new-password"><button class="admin-password-toggle" type="button" data-password-toggle aria-controls="newPassword" aria-pressed="false" data-show-label="Tampilkan" data-hide-label="Sembunyikan" aria-label="Tampilkan">Tampilkan</button></div><small class="form-text text-muted">Kosongkan jika hanya ingin mengubah username. Password baru minimal 12 karakter.</small></div>
            <div class="form-group"><label for="confirmPassword">Konfirmasi password baru</label><div class="admin-password-control"><input class="form-control" id="confirmPassword" type="password" name="confirm_password" minlength="12" maxlength="200" autocomplete="new-password"><button class="admin-password-toggle" type="button" data-password-toggle aria-controls="confirmPassword" aria-pressed="false" data-show-label="Tampilkan" data-hide-label="Sembunyikan" aria-label="Tampilkan">Tampilkan</button></div></div>
          </div>
          <div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-user-shield mr-2"></i>Simpan akun</button></div>
        </form>
      </div>
    </section>
<?php include __DIR__ . '/layout-footer.php'; ?>
