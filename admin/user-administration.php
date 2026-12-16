<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
require_once __DIR__ . '/../includes/admin-totp.php';
maxone_admin_require_permission($pdo, 'admin.users.manage');

$actorId = (int)$_SESSION['admin_id'];
$actorIsSuperadmin = maxone_admin_is_superadmin($pdo, $actorId);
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

$redirectWithMessage = static function (string $text, string $class = 'success'): void {
    $_SESSION['admin_flash'] = ['message' => $text, 'class' => $class];
    header('Location: user-administration.php');
    exit;
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';

    if ($action === 'create') {
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';

        if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/D', $username)) {
            $message = 'Username harus 3–80 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
            $messageClass = 'danger';
        } elseif (strlen($password) < 12 || strlen($password) > 200) {
            $message = 'Password harus 12–200 karakter.';
            $messageClass = 'danger';
        } elseif (!hash_equals($password, $confirmPassword)) {
            $message = 'Konfirmasi password tidak cocok.';
            $messageClass = 'danger';
        } else {
            try {
                $pdo->beginTransaction();
                $insertAdmin = $pdo->prepare(
                    'INSERT INTO admins (username, password_hash, is_active, is_superadmin) VALUES (?, ?, 1, 0)'
                );
                $insertAdmin->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
                $newAdminId = (int)$pdo->lastInsertId();
                $grantOwnAccount = $pdo->prepare(
                    'INSERT INTO admin_permissions (admin_id, permission_code, granted_by_admin_id, granted_at)
                     VALUES (?, ?, ?, UTC_TIMESTAMP())'
                );
                $grantOwnAccount->execute([$newAdminId, 'admin_account.manage', $actorId]);
                $pdo->commit();
                $redirectWithMessage('Akun admin berhasil dibuat. Hak akses modul lainnya dapat diatur melalui User Access Definition.');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                if (($e->errorInfo[1] ?? null) === 1062) {
                    $message = 'Username tersebut sudah digunakan.';
                } else {
                    error_log('Admin user creation failed: ' . $e->getMessage());
                    $message = 'Akun tidak dapat dibuat. Periksa status database.';
                }
                $messageClass = 'danger';
            }
        }
    } elseif (in_array($action, ['update', 'toggle_active', 'set_role', 'reset_totp'], true)) {
        $targetId = filter_var($_POST['admin_id'] ?? null, FILTER_VALIDATE_INT);
        $targetId = $targetId !== false && $targetId !== null && $targetId > 0 ? (int)$targetId : 0;
        $targetQuery = $pdo->prepare('SELECT id, username, is_active, is_superadmin FROM admins WHERE id=? LIMIT 1');
        $targetQuery->execute([$targetId]);
        $target = $targetQuery->fetch();

        if (!$target) {
            $message = 'Akun admin tidak ditemukan.';
            $messageClass = 'danger';
        } elseif ($targetId === $actorId) {
            $message = 'Akun yang sedang digunakan tidak dapat diubah dari halaman ini. Gunakan menu Akun Admin.';
            $messageClass = 'danger';
        } elseif ((int)$target['is_superadmin'] === 1 && !maxone_admin_is_superadmin($pdo, $actorId)) {
            $message = 'Hanya superadmin yang dapat mengelola akun superadmin.';
            $messageClass = 'danger';
        } elseif ($action === 'reset_totp') {
            if (!$actorIsSuperadmin) {
                $message = 'Hanya superadmin yang dapat mereset Google Authenticator admin lain.';
                $messageClass = 'danger';
            } else {
                try {
                    $pdo->beginTransaction();
                    $lockAdmins = $pdo->prepare(
                        'SELECT id, username, is_active, is_superadmin
                         FROM admins WHERE id IN (?, ?) ORDER BY id FOR UPDATE'
                    );
                    $lockAdmins->execute([$actorId, $targetId]);
                    $lockedAdmins = [];
                    foreach ($lockAdmins->fetchAll() as $lockedAdmin) {
                        $lockedAdmins[(int)$lockedAdmin['id']] = $lockedAdmin;
                    }
                    $lockedActor = $lockedAdmins[$actorId] ?? null;
                    $lockedTarget = $lockedAdmins[$targetId] ?? null;
                    if (!$lockedActor || (int)$lockedActor['is_active'] !== 1
                        || (int)$lockedActor['is_superadmin'] !== 1) {
                        $pdo->rollBack();
                        $message = 'Akun pengelola tidak lagi memiliki hak superadmin.';
                        $messageClass = 'danger';
                    } elseif (!$lockedTarget || $targetId === $actorId) {
                        $pdo->rollBack();
                        $message = 'Akun admin tujuan tidak valid.';
                        $messageClass = 'danger';
                    } else {
                        maxone_admin_totp_reset($pdo, $targetId);
                        $pdo->commit();
                        error_log(
                            'Admin TOTP reset performed by admin ' . $actorId
                            . ' for admin ' . $targetId . '.'
                        );
                        $redirectWithMessage(
                            'Google Authenticator akun ' . $lockedTarget['username']
                            . ' berhasil direset. Admin tersebut harus menautkan ulang authenticator saat login berikutnya.'
                        );
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Admin TOTP reset failed: ' . $e->getMessage());
                    $message = 'Google Authenticator tidak dapat direset. Periksa status database.';
                    $messageClass = 'danger';
                }
            }
        } elseif ($action === 'update') {
            $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
            $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
            $confirmPassword = is_string($_POST['confirm_password'] ?? null) ? $_POST['confirm_password'] : '';
            if (!preg_match('/^[A-Za-z0-9._-]{3,80}$/D', $username)) {
                $message = 'Username harus 3–80 karakter dan hanya boleh berisi huruf, angka, titik, garis bawah, atau tanda hubung.';
                $messageClass = 'danger';
            } elseif ($password !== '' && (strlen($password) < 12 || strlen($password) > 200)) {
                $message = 'Password baru harus 12–200 karakter.';
                $messageClass = 'danger';
            } elseif (($password === '' && $confirmPassword !== '')
                || ($password !== '' && !hash_equals($password, $confirmPassword))) {
                $message = 'Konfirmasi password baru tidak cocok.';
                $messageClass = 'danger';
            } else {
                try {
                    if ($password === '') {
                        $update = $pdo->prepare('UPDATE admins SET username=? WHERE id=?');
                        $update->execute([$username, $targetId]);
                    } else {
                        $update = $pdo->prepare('UPDATE admins SET username=?, password_hash=? WHERE id=?');
                        $update->execute([$username, password_hash($password, PASSWORD_DEFAULT), $targetId]);
                    }
                    $redirectWithMessage('Akun admin berhasil diperbarui.');
                } catch (PDOException $e) {
                    if (($e->errorInfo[1] ?? null) === 1062) {
                        $message = 'Username tersebut sudah digunakan.';
                    } else {
                        error_log('Admin user update failed: ' . $e->getMessage());
                        $message = 'Akun tidak dapat diperbarui. Periksa status database.';
                    }
                    $messageClass = 'danger';
                }
            }
        } elseif ($action === 'toggle_active') {
            try {
                $pdo->beginTransaction();
                $lockedAdmins = $pdo->query(
                    'SELECT id, is_active, is_superadmin FROM admins FOR UPDATE'
                )->fetchAll();
                $lockedAdminsById = [];
                foreach ($lockedAdmins as $lockedAdmin) {
                    $lockedAdminsById[(int)$lockedAdmin['id']] = $lockedAdmin;
                }
                $lockedActor = $lockedAdminsById[$actorId] ?? null;
                $lockedTarget = $lockedAdminsById[$targetId] ?? null;
                if (!$lockedActor || (int)$lockedActor['is_active'] !== 1) {
                    $pdo->rollBack();
                    $message = 'Akun pengelola sudah tidak aktif.';
                    $messageClass = 'danger';
                } elseif (!$lockedTarget) {
                    $pdo->rollBack();
                    $message = 'Akun admin tidak ditemukan.';
                    $messageClass = 'danger';
                } elseif ((int)$lockedTarget['is_superadmin'] === 1 && (int)$lockedActor['is_superadmin'] !== 1) {
                    $pdo->rollBack();
                    $message = 'Hanya superadmin yang dapat mengelola akun superadmin.';
                    $messageClass = 'danger';
                } else {
                    $newStatus = (int)$lockedTarget['is_active'] === 1 ? 0 : 1;
                    $activeSuperadmins = count(array_filter(
                        $lockedAdmins,
                        static fn(array $admin): bool => (int)$admin['is_active'] === 1 && (int)$admin['is_superadmin'] === 1
                    ));
                    if ($newStatus === 0 && (int)$lockedTarget['is_superadmin'] === 1 && $activeSuperadmins <= 1) {
                        $pdo->rollBack();
                        $message = 'Superadmin aktif terakhir tidak dapat dinonaktifkan.';
                        $messageClass = 'danger';
                    } else {
                        $update = $pdo->prepare('UPDATE admins SET is_active=? WHERE id=?');
                        $update->execute([$newStatus, $targetId]);
                        $pdo->commit();
                        $redirectWithMessage($newStatus === 1 ? 'Akun admin berhasil diaktifkan.' : 'Akun admin berhasil dinonaktifkan.');
                    }
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Admin user status update failed: ' . $e->getMessage());
                $message = 'Status akun tidak dapat diperbarui. Periksa status database.';
                $messageClass = 'danger';
            }
        } elseif ($action === 'set_role') {
            $newRole = is_string($_POST['role'] ?? null) ? $_POST['role'] : '';
            if (!in_array($newRole, ['admin', 'superadmin'], true)) {
                $message = 'Peran yang dipilih tidak valid.';
                $messageClass = 'danger';
            } else {
                try {
                    $pdo->beginTransaction();
                    $lockedAdmins = $pdo->query(
                        'SELECT id, is_active, is_superadmin FROM admins FOR UPDATE'
                    )->fetchAll();
                    $lockedAdminsById = [];
                    foreach ($lockedAdmins as $lockedAdmin) {
                        $lockedAdminsById[(int)$lockedAdmin['id']] = $lockedAdmin;
                    }
                    $lockedActor = $lockedAdminsById[$actorId] ?? null;
                    $lockedTarget = $lockedAdminsById[$targetId] ?? null;
                    if (!$lockedActor || (int)$lockedActor['is_superadmin'] !== 1) {
                        $pdo->rollBack();
                        $message = 'Hanya superadmin yang dapat mengubah peran superadmin.';
                        $messageClass = 'danger';
                    } elseif (!$lockedTarget) {
                        $pdo->rollBack();
                        $message = 'Akun admin tidak ditemukan.';
                        $messageClass = 'danger';
                    } else {
                        $activeSuperadmins = count(array_filter(
                            $lockedAdmins,
                            static fn(array $admin): bool => (int)$admin['is_active'] === 1 && (int)$admin['is_superadmin'] === 1
                        ));
                        if ($newRole === 'admin'
                            && (int)$lockedTarget['is_superadmin'] === 1
                            && (int)$lockedTarget['is_active'] === 1
                            && $activeSuperadmins <= 1) {
                            $pdo->rollBack();
                            $message = 'Superadmin aktif terakhir tidak dapat diturunkan perannya.';
                            $messageClass = 'danger';
                        } else {
                            $update = $pdo->prepare('UPDATE admins SET is_superadmin=? WHERE id=?');
                            $update->execute([$newRole === 'superadmin' ? 1 : 0, $targetId]);
                            $pdo->commit();
                            $redirectWithMessage('Peran akun admin berhasil diperbarui.');
                        }
                    }
                } catch (PDOException $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    error_log('Admin user role update failed: ' . $e->getMessage());
                    $message = 'Peran akun tidak dapat diperbarui. Periksa status database.';
                    $messageClass = 'danger';
                }
            }
        }
    } else {
        $message = 'Aksi tidak dikenali.';
        $messageClass = 'danger';
    }
}

$admins = $pdo->query(
    'SELECT id, username, is_active, is_superadmin, created_at,
            CASE WHEN totp_secret_encrypted IS NOT NULL OR totp_enabled_at IS NOT NULL
                 THEN 1 ELSE 0 END AS totp_configured
     FROM admins ORDER BY id ASC'
)->fetchAll();

$adminPageTitle = 'User Administration';
include __DIR__ . '/layout-header.php';
?>
<section class="content">
  <div class="admin-page-heading">
    <div>
      <span class="admin-kicker">PENGELOLAAN AKUN</span>
      <h1>User Administration</h1>
      <p>Buat akun, perbarui kredensial, dan kelola akses admin. Superadmin juga dapat mereset Google Authenticator akun lain.</p>
    </div>
  </div>
  <?php if ($message !== ''): ?>
    <div class="alert alert-<?=h($messageClass)?>" role="<?=$messageClass === 'danger' ? 'alert' : 'status'?>"><?=h($message)?></div>
  <?php endif; ?>
  <div class="card admin-settings-card">
    <div class="card-header"><h2 class="card-title">Buat akun admin</h2></div>
    <form method="post" autocomplete="off">
      <div class="card-body">
        <input type="hidden" name="csrf" value="<?=h(csrf())?>">
        <input type="hidden" name="action" value="create">
        <div class="form-group">
          <label for="newAdminUsername">Username</label>
          <input class="form-control" id="newAdminUsername" name="username" minlength="3" maxlength="80" autocomplete="off" required>
        </div>
        <div class="form-group">
          <label for="newAdminPassword">Password sementara</label>
          <input class="form-control" id="newAdminPassword" name="password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
        </div>
        <div class="form-group">
          <label for="confirmAdminPassword">Konfirmasi password</label>
          <input class="form-control" id="confirmAdminPassword" name="confirm_password" type="password" minlength="12" maxlength="200" autocomplete="new-password" required>
        </div>
        <p class="form-text text-muted admin-user-create-note">Akun baru dibuat sebagai admin biasa, bukan superadmin. Hak awalnya hanya untuk mengelola akun sendiri.</p>
      </div>
      <div class="card-footer admin-form-actions"><button class="btn btn-primary" type="submit"><i class="fas fa-user-plus mr-2" aria-hidden="true"></i>Buat akun</button></div>
    </form>
  </div>

  <div class="card admin-table-card">
    <div class="card-header"><h2 class="card-title">Daftar akun admin</h2></div>
    <div class="table-responsive">
      <table class="table admin-table">
        <thead><tr><th>Akun</th><th>Peran</th><th>Status</th><th>Google Authenticator</th><th>Dibuat</th><th>Aksi</th><th>Reset TOTP</th></tr></thead>
        <tbody>
          <?php foreach ($admins as $admin): ?>
            <?php
              $targetId = (int)$admin['id'];
              $isSelf = $targetId === $actorId;
              $isProtectedSuperadmin = (int)$admin['is_superadmin'] === 1 && !$actorIsSuperadmin;
              $canManageTarget = !$isSelf && !$isProtectedSuperadmin;
            ?>
            <tr>
              <td>
                <?php if ($canManageTarget): ?>
                  <form method="post" class="admin-user-edit-form">
                    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                    <input type="hidden" name="action" value="update">
                    <input type="hidden" name="admin_id" value="<?=$targetId?>">
                    <label class="sr-only" for="username-<?=$targetId?>">Username admin</label>
                    <input class="form-control form-control-sm" id="username-<?=$targetId?>" name="username" maxlength="80" value="<?=h($admin['username'])?>" required>
                    <label class="sr-only" for="password-<?=$targetId?>">Password baru opsional</label>
                    <input class="form-control form-control-sm" id="password-<?=$targetId?>" name="password" type="password" minlength="12" maxlength="200" autocomplete="new-password" placeholder="Password baru (opsional)">
                    <label class="sr-only" for="confirm-password-<?=$targetId?>">Konfirmasi password baru</label>
                    <input class="form-control form-control-sm" id="confirm-password-<?=$targetId?>" name="confirm_password" type="password" minlength="12" maxlength="200" autocomplete="new-password" placeholder="Konfirmasi password baru">
                    <button class="btn btn-sm btn-outline-primary" type="submit">Simpan</button>
                  </form>
                <?php else: ?>
                  <strong><?=h($admin['username'])?></strong>
                  <?php if ($isSelf): ?><small class="d-block text-muted">Akun yang sedang digunakan</small><?php endif; ?>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($actorIsSuperadmin && !$isSelf): ?>
                  <form method="post" class="admin-user-role-form">
                    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                    <input type="hidden" name="action" value="set_role">
                    <input type="hidden" name="admin_id" value="<?=$targetId?>">
                    <label class="sr-only" for="role-<?=$targetId?>">Peran admin</label>
                    <select class="form-control form-control-sm" id="role-<?=$targetId?>" name="role">
                      <option value="admin" <?=(int)$admin['is_superadmin'] === 0 ? 'selected' : ''?>>Admin</option>
                      <option value="superadmin" <?=(int)$admin['is_superadmin'] === 1 ? 'selected' : ''?>>Superadmin</option>
                    </select>
                    <button class="btn btn-sm btn-outline-secondary" type="submit">Ubah</button>
                  </form>
                <?php else: ?>
                  <span class="badge badge-<?=((int)$admin['is_superadmin'] === 1 ? 'primary' : 'secondary')?>"><?=((int)$admin['is_superadmin'] === 1 ? 'Superadmin' : 'Admin')?></span>
                <?php endif; ?>
              </td>
              <td><span class="badge badge-<?=((int)$admin['is_active'] === 1 ? 'success' : 'secondary')?>"><?=((int)$admin['is_active'] === 1 ? 'Aktif' : 'Nonaktif')?></span></td>
              <td><?=((int)$admin['totp_configured'] === 1 ? 'Aktif' : 'Belum ditautkan')?></td>
              <td><?=h($admin['created_at'])?></td>
              <td>
                <?php if ($canManageTarget): ?>
                  <form method="post">
                    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                    <input type="hidden" name="action" value="toggle_active">
                    <input type="hidden" name="admin_id" value="<?=$targetId?>">
                    <button class="btn btn-sm <?=((int)$admin['is_active'] === 1 ? 'btn-outline-danger' : 'btn-outline-success')?>" type="submit">
                      <?=((int)$admin['is_active'] === 1 ? 'Nonaktifkan' : 'Aktifkan')?>
                    </button>
                  </form>
                <?php elseif ($isSelf): ?>
                  <span class="text-muted">Kelola profil melalui Akun Admin</span>
                <?php else: ?>
                  <span class="text-muted">Perlu superadmin</span>
                <?php endif; ?>
              </td>
              <td>
                <?php if ($isSelf): ?>
                  <span class="text-muted">Akun sendiri</span>
                <?php elseif (!$actorIsSuperadmin): ?>
                  <span class="text-muted">Perlu superadmin</span>
                <?php elseif ((int)$admin['totp_configured'] !== 1): ?>
                  <span class="text-muted">TOTP belum aktif</span>
                <?php else: ?>
                  <form method="post" onsubmit="return confirm('Reset Google Authenticator admin ini? Admin harus menautkan ulang saat login berikutnya.')">
                    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                    <input type="hidden" name="action" value="reset_totp">
                    <input type="hidden" name="admin_id" value="<?=$targetId?>">
                    <button class="btn btn-sm btn-outline-danger" type="submit">Reset TOTP</button>
                  </form>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
