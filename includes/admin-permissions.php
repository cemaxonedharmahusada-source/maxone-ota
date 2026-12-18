<?php
declare(strict_types=1);

function maxone_admin_permission_catalog(): array
{
    return [
        'room_types.manage' => 'Tipe Kamar',
        'room_inventory.manage' => 'Allotment & Harga',
        'gallery.manage' => 'Galeri',
        'restaurant_menu.manage' => 'Menu Restoran',
        'restaurant_orders.manage' => 'Pesanan Restoran',
        'guest_accounts.manage' => 'Akun Tamu',
        'promo_codes.manage' => 'Voucher & Kode Promo',
        'promo_banners.manage' => 'Banner Promo',
        'hotel_settings.manage' => 'Identitas & Landing Page',
        'payment_settings.manage' => 'Payment Gateway',
        'email_settings.manage' => 'Email & SMTP',
        'd_edge.manage' => 'Integrasi D-EDGE',
        'admin_account.manage' => 'Akun Admin',
        'admin.users.manage' => 'User Administration',
        'admin.access_definition.manage' => 'User Access Definition',
        'room_bookings.view' => 'Reservasi Masuk',
        'room_booking.manual_review' => 'Tinjauan Booking Kamar',
    ];
}

function maxone_admin_is_superadmin(PDO $pdo, int $adminId): bool
{
    $query = $pdo->prepare('SELECT is_superadmin FROM admins WHERE id=? AND is_active=1 LIMIT 1');
    $query->execute([$adminId]);
    return (int)$query->fetchColumn() === 1;
}

function maxone_admin_has_permission(PDO $pdo, int $adminId, string $permissionCode): bool
{
    if (maxone_admin_is_superadmin($pdo, $adminId)) {
        return true;
    }

    $query = $pdo->prepare(
        'SELECT 1 FROM admin_permissions p
         INNER JOIN admins a ON a.id=p.admin_id
         WHERE p.admin_id=? AND p.permission_code=? AND a.is_active=1
         LIMIT 1'
    );
    $query->execute([$adminId, $permissionCode]);
    return $query->fetchColumn() !== false;
}

function maxone_admin_has_any_permission(PDO $pdo, int $adminId, array $permissionCodes): bool
{
    if (maxone_admin_is_superadmin($pdo, $adminId)) {
        return true;
    }

    $permissionCodes = array_values(array_unique(array_filter(
        $permissionCodes,
        static fn($code): bool => is_string($code) && $code !== ''
    )));
    if ($permissionCodes === []) {
        return false;
    }

    $placeholders = implode(',', array_fill(0, count($permissionCodes), '?'));
    $query = $pdo->prepare(
        "SELECT 1 FROM admin_permissions p
         INNER JOIN admins a ON a.id=p.admin_id
         WHERE p.admin_id=? AND p.permission_code IN ($placeholders) AND a.is_active=1
         LIMIT 1"
    );
    $query->execute(array_merge([$adminId], $permissionCodes));
    return $query->fetchColumn() !== false;
}

function maxone_admin_require_permission(PDO $pdo, string $permissionCode): void
{
    admin_only();
    if (!maxone_admin_has_permission($pdo, (int)$_SESSION['admin_id'], $permissionCode)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Akses ditolak. Anda tidak memiliki izin untuk modul ini.');
    }
}

function maxone_admin_require_any_permission(PDO $pdo, array $permissionCodes): void
{
    admin_only();
    if (!maxone_admin_has_any_permission($pdo, (int)$_SESSION['admin_id'], $permissionCodes)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        exit('Akses ditolak. Anda tidak memiliki izin ke modul Pengaturan.');
    }
}
