<?php
require '../config.php';
require_once __DIR__ . '/../includes/admin-permissions.php';
admin_only();

$sections = [
    'promos' => ['label' => 'Tipe Kamar', 'icon' => 'fa-bed', 'url' => 'manage.php?type=promos', 'has_images' => true],
    'gallery' => ['label' => 'Galeri', 'icon' => 'fa-images', 'url' => 'manage.php?type=gallery', 'has_images' => true],
    'restaurant_menu_items' => ['label' => 'Menu Restoran', 'icon' => 'fa-utensils', 'url' => 'manage.php?type=restaurant_menu_items', 'has_images' => false],
];

foreach ($sections as $table => &$section) {
    $section['count'] = (int) $pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    if ($section['has_images']) {
        $section['image_count'] = (int) $pdo->query(
            "SELECT COUNT(*) FROM `$table` WHERE image IS NOT NULL AND TRIM(image) <> ''"
        )->fetchColumn();
        $section['image_percent'] = $section['count'] > 0
            ? (int) round($section['image_count'] / $section['count'] * 100)
            : 0;
    } elseif ($table === 'restaurant_menu_items') {
        $section['available_count'] = (int) $pdo->query(
            'SELECT COUNT(*) FROM restaurant_menu_items WHERE is_available=1'
        )->fetchColumn();
    }
}
unset($section);
$activeRoomTypeCount = (int)$pdo->query(
    'SELECT COUNT(*) FROM promos WHERE is_available=1'
)->fetchColumn();
?>
<?php
$adminPageTitle = 'Menu utama';
include __DIR__ . '/layout-header.php';
$adminModules = [
    ['label' => 'Tipe Kamar', 'icon' => 'fa-bed', 'url' => 'manage.php?type=promos', 'permission_code' => 'room_types.manage', 'summary' => number_format($sections['promos']['count']) . ' tipe kamar'],
    ['label' => 'Allotment & Harga', 'icon' => 'fa-calendar-alt', 'icon_family' => 'far', 'url' => 'room-allotment.php', 'permission_code' => 'room_inventory.manage', 'summary' => number_format($activeRoomTypeCount) . ' tipe kamar aktif'],
    ['label' => 'Galeri', 'icon' => 'fa-images', 'url' => 'manage.php?type=gallery', 'permission_code' => 'gallery.manage', 'summary' => $sections['gallery']['image_count'] . ' gambar dari ' . $sections['gallery']['count'] . ' album'],
    ['label' => 'Menu Restoran', 'icon' => 'fa-utensils', 'url' => 'manage.php?type=restaurant_menu_items', 'permission_code' => 'restaurant_menu.manage', 'summary' => $sections['restaurant_menu_items']['available_count'] . ' menu tersedia'],
    ['label' => 'Pesanan Restoran', 'icon' => 'fa-receipt', 'url' => 'restaurant-orders.php', 'permission_code' => 'restaurant_orders.manage'],
    ['label' => 'Akun Tamu', 'icon' => 'fa-users', 'url' => 'guest-accounts.php', 'permission_code' => 'guest_accounts.manage'],
    ['label' => 'Voucher & Kode Promo', 'icon' => 'fa-ticket-alt', 'url' => 'manage.php?type=promo_codes', 'permission_code' => 'promo_codes.manage'],
    ['label' => 'Banner Promo', 'icon' => 'fa-images', 'url' => 'manage.php?type=promo_banners', 'permission_code' => 'promo_banners.manage'],
];
$adminModules[] = [
    'label' => 'Pengaturan',
    'icon' => 'fa-cog',
    'url' => 'settings-menu.php',
    'permission_code' => 'admin.settings.view',
    'summary' => 'Kelola modul',
];
if ($canReviewRoomBookings) {
    array_splice($adminModules, 2, 0, [[
        'label' => 'Tinjauan Booking Kamar',
        'icon' => 'fa-clipboard-check',
        'url' => 'room-manual-review.php',
        'permission_code' => 'room_booking.manual_review',
    ]]);
}
array_splice($adminModules, $canReviewRoomBookings ? 3 : 2, 0, [[
    'label' => 'Reservasi Masuk',
    'icon' => 'fa-calendar-check',
    'url' => 'room-reservations.php',
    'permission_code' => 'room_bookings.view',
]]);
$settingsPermissionCodes = [
    'hotel_settings.manage',
    'payment_settings.manage',
    'email_settings.manage',
    'd_edge.manage',
    'admin_account.manage',
    'admin.users.manage',
    'admin.access_definition.manage',
];
$adminId = (int)$_SESSION['admin_id'];
$adminModules = array_values(array_filter(
    $adminModules,
    static function (array $module) use ($pdo, $adminId, $settingsPermissionCodes): bool {
        if ($module['permission_code'] === 'admin.settings.view') {
            return maxone_admin_has_any_permission($pdo, $adminId, $settingsPermissionCodes);
        }
        return maxone_admin_has_permission($pdo, $adminId, $module['permission_code']);
    }
));
?>
<section class="content">
  <div class="admin-launcher-heading">
    <div>
      <span class="admin-kicker">PANEL ADMIN</span>
      <h1>Menu utama</h1>
      <p>Selamat datang, <?=h($_SESSION['admin_name'] ?? 'Admin')?>. Pilih modul yang ingin dikelola.</p>
    </div>
    <a class="btn btn-primary" href="../index.php" target="_blank" rel="noopener">
      <i class="fas fa-external-link-alt mr-2" aria-hidden="true"></i>Preview website
    </a>
  </div>
  <?php if ($adminModules): ?>
    <?php include __DIR__ . '/module-grid.php'; ?>
  <?php else: ?>
    <div class="alert alert-warning" role="status">Akun Anda belum diberi akses ke modul apa pun. Hubungi superadmin.</div>
  <?php endif; ?>
</section>
<?php include __DIR__ . '/layout-footer.php'; ?>
