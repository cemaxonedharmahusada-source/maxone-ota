<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking-access.php';
guest_auth_no_store();

$loginReturnPath = maxone_room_booking_login_return_path($_GET['return'] ?? $_POST['return'] ?? null);
if (guest_auth_current_user($pdo) !== null) {
    header('Location: ' . $loginReturnPath);
    exit;
}

$passwordResetNotice = is_string($_SESSION['password_reset_login_notice'] ?? null)
    ? $_SESSION['password_reset_login_notice']
    : '';
unset($_SESSION['password_reset_login_notice']);
$error = '';
$email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
    $email = strtolower(trim(guest_auth_post_string('email')));
    $password = guest_auth_post_string('password');
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
        $error = guest_auth_translate('login_error');
    } else {
        $attemptKey = guest_auth_attempt_key($email);
        if (guest_auth_is_rate_limited($pdo, $attemptKey)) {
            $error = guest_auth_translate('login_limited');
        } else {
            $statement = $pdo->prepare('SELECT id, password_hash, email_verified_at FROM guest_accounts WHERE email = ? LIMIT 1');
            $statement->execute([$email]);
            $account = $statement->fetch();
            if (is_array($account) && strlen($password) <= 72 && password_verify($password, (string) $account['password_hash'])) {
                guest_auth_clear_failed_logins($pdo, $attemptKey);
                if ($account['email_verified_at'] === null) {
                    session_regenerate_id(true);
                    $_SESSION['pending_email'] = $email;
                    header('Location: verify-email.php');
                    exit;
                } else {
                    if (password_needs_rehash((string) $account['password_hash'], PASSWORD_DEFAULT)) {
                        $replacementHash = password_hash($password, PASSWORD_DEFAULT);
                        $pdo->prepare('UPDATE guest_accounts SET password_hash = ? WHERE id = ?')
                            ->execute([$replacementHash, (int) $account['id']]);
                    }
                    session_regenerate_id(true);
                    unset($_SESSION['pending_email']);
                    $_SESSION['guest_id'] = (int) $account['id'];
                    $_SESSION['guest_success_notice'] = guest_auth_translate('login_success');
                    header('Location: ' . $loginReturnPath);
                    exit;
                }
            }
            if ($error === '') {
                guest_auth_record_failed_login($pdo, $attemptKey);
                $error = guest_auth_translate('login_error');
            }
        }
    }
}

$guestPageTitle = guest_auth_translate('title_login');
$guestBodyClass = 'guest-auth-page';
$guestHideBrand = true;
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card" aria-labelledby="guestLoginTitle">
  <?php if ($passwordResetNotice !== ''): ?><p class="guest-account-message guest-account-success guest-password-reset-login-notice" role="status"><?=h($passwordResetNotice)?></p><?php endif; ?>
  <?php if ($error !== ''): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
  <h1 id="guestLoginTitle"><?=h(guest_auth_translate('login_heading'))?></h1>
  <p class="guest-account-intro"><?=h(guest_auth_translate('login_intro'))?></p>
  <form class="guest-account-form" method="post" action="guest-login.php" autocomplete="off">
    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
    <input type="hidden" name="return" value="<?=h($loginReturnPath)?>">
    <label for="guestEmail"><?=h(guest_auth_translate('email'))?>
      <input id="guestEmail" type="email" name="email" maxlength="254" autocomplete="off" required>
    </label>
    <div class="guest-password-field">
      <label for="guestPassword"><?=h(guest_auth_translate('password'))?></label>
      <span class="guest-password-control">
        <input id="guestPassword" type="password" name="password" maxlength="72" autocomplete="new-password" required>
        <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestPassword" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
      </span>
    </div>
    <a class="guest-account-forgot" href="guest-password-reset.php?start=1"><?=h(guest_auth_translate('forgot_password'))?></a>
    <button class="button" type="submit"><?=h(guest_auth_translate('login_submit'))?></button>
  </form>
  <p class="guest-account-links guest-account-switch"><?=h(guest_auth_translate('register_question'))?> <a href="guest-register.php"><?=h(guest_auth_translate('register_link'))?></a></p>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
