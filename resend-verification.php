<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
guest_auth_no_store();

$message = '';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
    $email = strtolower(trim(guest_auth_post_string('email')));
    if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
        $error = guest_auth_translate('error_email');
    } else {
        try {
            $accountQuery = $pdo->prepare(
                'SELECT id FROM guest_accounts WHERE email = ? AND email_verified_at IS NULL LIMIT 1'
            );
            $accountQuery->execute([$email]);
            $guestId = $accountQuery->fetchColumn();
            if ($guestId !== false) {
                $_SESSION['pending_email'] = $email;
                $code = guest_auth_create_email_otp($pdo, (int)$guestId);
                if ($code !== null) {
                    try {
                        guest_auth_send_email_otp($pdo, $email, $code);
                    } catch (RuntimeException $exception) {
                        $pdo->prepare(
                            'UPDATE guest_accounts SET email_verification_code_hash=NULL,
                                email_verification_code_expires_at=NULL
                             WHERE id=? AND email_verified_at IS NULL'
                        )->execute([(int)$guestId]);
                        throw $exception;
                    }
                }
            }
            $message = guest_auth_translate('verification_resend_notice');
        } catch (RuntimeException $exception) {
            error_log('Guest email verification resend failed: ' . $exception->getMessage());
            $error = guest_auth_translate('verification_resend_failed');
        }
    }
}

$guestPageTitle = guest_auth_translate('verification_resend');
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card" aria-labelledby="guestResendTitle">
  <p class="guest-account-kicker"><?=h(guest_auth_translate('kicker'))?></p>
  <h1 id="guestResendTitle"><?=h(guest_auth_translate('verification_resend'))?></h1>
  <p class="guest-account-intro"><?=h(guest_auth_translate('verification_resend_intro'))?></p>
  <?php if ($message !== ''): ?><p class="guest-account-message guest-account-success" role="status"><?=h($message)?></p><?php endif; ?>
  <?php if ($error !== ''): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
  <p class="guest-account-links"><a href="verify-email.php"><?=h(guest_auth_translate('verification_enter_code'))?></a></p>
  <form class="guest-account-form" method="post" action="resend-verification.php">
    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
    <label for="guestEmail"><?=h(guest_auth_translate('email'))?>
      <input id="guestEmail" type="email" name="email" maxlength="254" autocomplete="email" required>
    </label>
    <button class="button" type="submit"><?=h(guest_auth_translate('verification_resend'))?></button>
  </form>
  <p class="guest-account-links"><a href="guest-login.php"><?=h(guest_auth_translate('login_link'))?></a></p>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
