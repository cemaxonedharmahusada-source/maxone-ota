<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
guest_auth_no_store();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');
    http_response_code(405);
    exit(guest_auth_translate('method_not_allowed'));
}

guest_auth_check_csrf();
unset($_SESSION['guest_id']);
session_regenerate_id(true);
$_SESSION['guest_success_notice'] = guest_auth_translate('logout_success');
header('Location: index.php');
exit;
