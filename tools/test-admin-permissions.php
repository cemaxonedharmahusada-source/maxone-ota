<?php
declare(strict_types=1);

function admin_permission_test_assert(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    'CREATE TABLE admins (id INTEGER PRIMARY KEY, is_active INTEGER NOT NULL, is_superadmin INTEGER NOT NULL)'
);
$pdo->exec(
    'CREATE TABLE admin_permissions (admin_id INTEGER NOT NULL, permission_code TEXT NOT NULL)'
);
$pdo->exec(
    'INSERT INTO admins (id, is_active, is_superadmin) VALUES (1, 1, 1), (2, 1, 0), (3, 0, 1)'
);
$pdo->exec(
    "INSERT INTO admin_permissions (admin_id, permission_code)
     VALUES (2, 'room_types.manage'), (2, 'admin.access_definition.manage'), (3, 'payment_settings.manage')"
);
require_once dirname(__DIR__) . '/includes/admin-permissions.php';

admin_permission_test_assert(
    maxone_admin_has_permission($pdo, 1, 'payment_settings.manage'),
    'Superadmins should bypass individual module grants.'
);
admin_permission_test_assert(
    maxone_admin_has_permission($pdo, 2, 'room_types.manage'),
    'Regular admins should receive explicitly granted modules.'
);
admin_permission_test_assert(
    !maxone_admin_has_permission($pdo, 2, 'payment_settings.manage'),
    'Regular admins should not receive unassigned modules.'
);
admin_permission_test_assert(
    array_key_exists('room_bookings.view', maxone_admin_permission_catalog())
        && !maxone_admin_has_permission($pdo, 2, 'room_bookings.view'),
    'Incoming room reservations should be a catalogued permission and remain unassigned by default.'
);
$pdo->exec(
    "INSERT INTO admin_permissions (admin_id, permission_code) VALUES (2, 'room_bookings.view')"
);
admin_permission_test_assert(
    maxone_admin_has_permission($pdo, 2, 'room_bookings.view'),
    'Regular admins should be able to receive incoming room reservation access explicitly.'
);
admin_permission_test_assert(
    maxone_admin_has_any_permission($pdo, 2, ['payment_settings.manage', 'admin.access_definition.manage']),
    'Settings access should appear when at least one settings module is granted.'
);
admin_permission_test_assert(
    !maxone_admin_has_permission($pdo, 3, 'payment_settings.manage')
        && !maxone_admin_has_any_permission($pdo, 3, ['payment_settings.manage']),
    'Inactive admins should not retain permissions.'
);
echo "Admin permission tests passed.\n";
