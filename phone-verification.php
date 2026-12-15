<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
guest_auth_no_store();

if (is_string($_SESSION['pending_email'] ?? null) && $_SESSION['pending_email'] !== '') {
    header('Location: verify-email.php');
} elseif (guest_auth_current_user($pdo) !== null) {
    header('Location: guest-profile.php');
} else {
    header('Location: guest-login.php');
}
exit;
