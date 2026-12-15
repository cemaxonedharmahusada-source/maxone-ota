<?php
require '../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';

$adminModules = [
    ['label' => 'Identitas & Landing Page', 'icon' => 'fa-hotel', 'url' => 'settings.php', 'permission_code' => 'hotel_settings.manage'],
    ['label' => 'Payment Gateway', 'icon' => 'fa-credit-card', 'url' => 'payment-settings.php', 'permission_code' => 'payment_settings.manage'],
    ['label' => 'Email & SMTP', 'icon' => 'fa-envelope', 'url' => 'email-settings.php', 'permission_code' => 'email_settings.manage'],
    ['label' => 'Integrasi D-EDGE', 'icon' => 'fa-plug', 'url' => 'channel-settings.php', 'permission_code' => 'd_edge.manage'],
    ['label' => 'Akun Admin', 'icon' => 'fa-user-cog', 'url' => 'account.php', 'permission_code' => 'admin_account.manage'],
    ['label' => 'User Administration', 'icon' => 'fa-user-shield', 'url' => 'user-administration.php', 'permission_code' => 'admin.users.manage'],
    ['label' => 'User Access Definition', 'icon' => 'fa-key', 'url' => 'user-access-definition.php', 'permission_code' => 'admin.access_definition.manage'],
];
maxone_admin_require_any_permission($pdo, array_column($adminModules, 'permission_code'));

$adminPageTitle = 'Pengaturan';
include __DIR__ . '/layout-header.php';
$adminId = (int)$_SESSION['admin_id'];
$adminModules = array_values(array_filter(
    $adminModules,
    static fn(array $module): bool => maxone_admin_has_permission($pdo, $adminId, $module['permission_code'])
));
?>
<section class="content">
  <div class="admin-launcher-heading">
    <div>
      <span class="admin-kicker">PANEL ADMIN</span>
      <h1>Pengaturan</h1>
      <p>Pilih modul pengaturan yang ingin dikelola.</p>
    </div>
    <a class="btn btn-outline-primary" href="index.php">
      <i class="fas fa-arrow-left mr-2" aria-hidden="true"></i>Kembali ke menu
    </a>
  </div>
  <?php include __DIR__ . '/module-grid.php'; ?>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
