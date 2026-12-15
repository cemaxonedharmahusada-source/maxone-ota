<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
maxone_admin_require_permission($pdo, 'admin.access_definition.manage');

$actorId = (int)$_SESSION['admin_id'];
$actorIsSuperadmin = maxone_admin_is_superadmin($pdo, $actorId);
$permissionCatalog = maxone_admin_permission_catalog();
$protectedCodes = ['admin.users.manage', 'admin.access_definition.manage'];
$grantableCatalog = $permissionCatalog;
if (!$actorIsSuperadmin) {
    foreach ($protectedCodes as $protectedCode) {
        unset($grantableCatalog[$protectedCode]);
    }
}

$message = '';
$messageClass = 'info';
$flash = $_SESSION['admin_flash'] ?? null;
if (is_array($flash)) {
    unset($_SESSION['admin_flash']);
    $message = is_string($flash['message'] ?? null) ? $flash['message'] : '';
    $messageClass = in_array($flash['class'] ?? '', ['success', 'warning', 'danger', 'info'], true)
        ? $flash['class']
        : 'info';
}

$adminUsers = $pdo->query(
    'SELECT id, username, is_active FROM admins WHERE is_superadmin=0 ORDER BY username ASC'
)->fetchAll();
$selectedAdminId = filter_var(
    $_POST['admin_id'] ?? $_GET['admin_id'] ?? null,
    FILTER_VALIDATE_INT
);
$selectedAdminId = $selectedAdminId !== false && $selectedAdminId !== null && $selectedAdminId > 0
    ? (int)$selectedAdminId
    : 0;
$selectedAdmin = null;
foreach ($adminUsers as $adminUser) {
    if ((int)$adminUser['id'] === $selectedAdminId) {
        $selectedAdmin = $adminUser;
        break;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $submittedCodes = $_POST['permission_codes'] ?? [];
    if (!$selectedAdmin) {
        $message = 'Pilih akun admin biasa yang valid. Hak akses superadmin tidak dapat dibatasi dari halaman ini.';
        $messageClass = 'danger';
    } elseif (!is_array($submittedCodes)) {
        $message = 'Daftar hak akses tidak valid.';
        $messageClass = 'danger';
    } else {
        $selectedPermissions = [];
        $invalidCode = false;
        foreach ($submittedCodes as $code) {
            if (!is_string($code) || !array_key_exists($code, $grantableCatalog)) {
                $invalidCode = true;
                break;
            }
            $selectedPermissions[$code] = true;
        }

        if ($invalidCode) {
            $message = 'Kode akses yang dikirim tidak valid atau tidak dapat dikelola oleh akun Anda.';
            $messageClass = 'danger';
        } else {
            try {
                $pdo->beginTransaction();
                $lockAdmins = $pdo->prepare(
                    'SELECT id, is_active, is_superadmin FROM admins WHERE id IN (?, ?) FOR UPDATE'
                );
                $lockAdmins->execute([$actorId, $selectedAdminId]);
                $lockedAdmins = [];
                foreach ($lockAdmins->fetchAll() as $lockedAdmin) {
                    $lockedAdmins[(int)$lockedAdmin['id']] = $lockedAdmin;
                }
                $lockedActor = $lockedAdmins[$actorId] ?? null;
                $lockedTarget = $lockedAdmins[$selectedAdminId] ?? null;
                $permissionLocks = $pdo->prepare(
                    'SELECT id FROM admin_permissions WHERE admin_id IN (?, ?) FOR UPDATE'
                );
                $permissionLocks->execute([$actorId, $selectedAdminId]);
                $permissionLocks->fetchAll();

                $currentActorIsSuperadmin = $lockedActor && (int)$lockedActor['is_active'] === 1
                    && (int)$lockedActor['is_superadmin'] === 1;
                $actorCanManageAccess = $currentActorIsSuperadmin
                    || maxone_admin_has_permission($pdo, $actorId, 'admin.access_definition.manage');
                if (!$lockedActor || (int)$lockedActor['is_active'] !== 1 || !$actorCanManageAccess) {
                    $pdo->rollBack();
                    $message = 'Hak akses Anda sudah tidak berlaku. Muat ulang halaman dan coba kembali.';
                    $messageClass = 'danger';
                } elseif (!$lockedTarget || (int)$lockedTarget['is_superadmin'] === 1) {
                    $pdo->rollBack();
                    $message = 'Akun tujuan tidak tersedia untuk pengaturan izin.';
                    $messageClass = 'danger';
                } elseif (!$currentActorIsSuperadmin && array_intersect(array_keys($selectedPermissions), $protectedCodes) !== []) {
                    $pdo->rollBack();
                    $message = 'Hanya superadmin yang dapat memberikan akses User Administration atau User Access Definition.';
                    $messageClass = 'danger';
                } elseif ($currentActorIsSuperadmin) {
                    $delete = $pdo->prepare('DELETE FROM admin_permissions WHERE admin_id=?');
                    $delete->execute([$selectedAdminId]);
                } else {
                    $delete = $pdo->prepare(
                        'DELETE FROM admin_permissions
                         WHERE admin_id=? AND permission_code NOT IN (?, ?)'
                    );
                    $delete->execute([$selectedAdminId, $protectedCodes[0], $protectedCodes[1]]);
                }
                if ($pdo->inTransaction()) {
                    if ($selectedPermissions !== []) {
                        $insert = $pdo->prepare(
                            'INSERT INTO admin_permissions (admin_id, permission_code, granted_by_admin_id, granted_at)
                             VALUES (?, ?, ?, UTC_TIMESTAMP())'
                        );
                        foreach (array_keys($selectedPermissions) as $code) {
                            $insert->execute([$selectedAdminId, $code, $actorId]);
                        }
                    }
                    $pdo->commit();
                    $_SESSION['admin_flash'] = ['message' => 'Hak akses modul berhasil disimpan.', 'class' => 'success'];
                    header('Location: user-access-definition.php?admin_id=' . $selectedAdminId);
                    exit;
                }
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Admin permission update failed: ' . $e->getMessage());
                $message = 'Hak akses tidak dapat disimpan. Periksa status database.';
                $messageClass = 'danger';
            }
        }
    }
}

$assignedPermissions = [];
if ($selectedAdmin) {
    $query = $pdo->prepare('SELECT permission_code FROM admin_permissions WHERE admin_id=?');
    $query->execute([$selectedAdminId]);
    $assignedPermissions = array_fill_keys($query->fetchAll(PDO::FETCH_COLUMN), true);
}

$adminPageTitle = 'User Access Definition';
include __DIR__ . '/layout-header.php';
?>
<section class="content">
  <div class="admin-page-heading">
    <div>
      <span class="admin-kicker">HAK AKSES MODUL</span>
      <h1>User Access Definition</h1>
      <p>Tentukan modul yang dapat dibuka oleh setiap akun admin.</p>
    </div>
    <a class="btn btn-outline-primary" href="user-administration.php"><i class="fas fa-users-cog mr-2" aria-hidden="true"></i>Kelola akun</a>
  </div>
  <?php if ($message !== ''): ?>
    <div class="alert alert-<?=h($messageClass)?>" role="<?=$messageClass === 'danger' ? 'alert' : 'status'?>"><?=h($message)?></div>
  <?php endif; ?>
  <?php if ($adminUsers === []): ?>
    <div class="alert alert-info" role="status">Belum ada akun admin biasa. Buat akun terlebih dahulu melalui User Administration.</div>
  <?php else: ?>
    <div class="card admin-settings-card">
      <div class="card-header">
        <h2 class="card-title">Pilih akun admin</h2>
        <p class="mb-0 mt-2 text-muted">Superadmin memiliki akses penuh dan tidak dibatasi oleh daftar izin modul.</p>
      </div>
      <form method="get" class="admin-access-user-select">
        <div class="card-body">
          <div class="form-group">
            <label for="accessAdminId">Akun admin</label>
            <select class="form-control" id="accessAdminId" name="admin_id" required>
              <option value="">Pilih akun</option>
              <?php foreach ($adminUsers as $adminUser): ?>
                <option value="<?=(int)$adminUser['id']?>" <?=(int)$adminUser['id'] === $selectedAdminId ? 'selected' : ''?>>
                  <?=h($adminUser['username'])?><?=((int)$adminUser['is_active'] === 1 ? '' : ' (nonaktif)')?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group admin-access-select-action"><button class="btn btn-outline-primary" type="submit">Tampilkan hak akses</button></div>
        </div>
      </form>
    </div>

    <?php if ($selectedAdmin): ?>
      <div class="card admin-settings-card">
        <div class="card-header">
          <h2 class="card-title">Hak akses: <?=h($selectedAdmin['username'])?></h2>
          <p class="mb-0 mt-2 text-muted">Pilih izin untuk tiap modul. Perubahan berlaku pada permintaan berikutnya.</p>
          <?php if (!$actorIsSuperadmin): ?>
            <p class="mb-0 mt-2 text-muted">Izin User Administration dan User Access Definition hanya dapat diubah oleh superadmin.</p>
          <?php endif; ?>
        </div>
        <form method="post">
          <div class="card-body admin-access-permission-body">
            <input type="hidden" name="csrf" value="<?=h(csrf())?>">
            <input type="hidden" name="admin_id" value="<?=$selectedAdminId?>">
            <div class="admin-access-permission-grid">
              <?php foreach ($permissionCatalog as $code => $label): ?>
                <?php
                  $isProtected = in_array($code, $protectedCodes, true);
                  $isDisabled = $isProtected && !$actorIsSuperadmin;
                ?>
                <label class="admin-access-permission-option <?=$isDisabled ? 'is-restricted' : ''?>">
                  <input type="checkbox" name="permission_codes[]" value="<?=h($code)?>" <?=isset($assignedPermissions[$code]) ? 'checked' : ''?> <?=$isDisabled ? 'disabled' : ''?>>
                  <span class="admin-access-permission-label">
                    <strong><?=h($label)?></strong>
                    <code><?=h($code)?></code>
                  </span>
                  <?php if ($isDisabled): ?><span class="admin-access-restricted-label">Superadmin</span><?php endif; ?>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="card-footer admin-form-actions">
            <button class="btn btn-primary" type="submit"><i class="fas fa-save mr-2" aria-hidden="true"></i>Simpan hak akses</button>
          </div>
        </form>
      </div>
    <?php elseif ($selectedAdminId > 0): ?>
      <div class="alert alert-warning" role="alert">Akun tersebut tidak tersedia untuk pengaturan izin. Pilih akun admin biasa.</div>
    <?php endif; ?>
  <?php endif; ?>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
