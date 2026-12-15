<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
guest_auth_no_store();
header('Referrer-Policy: no-referrer');

$token = $_SERVER['REQUEST_METHOD'] === 'POST'
    ? guest_auth_post_string('token')
    : (is_string($_GET['token'] ?? null) ? $_GET['token'] : '');
$verified = false;
$validLegacyToken = false;
$email = strtolower(trim((string)($_SESSION['pending_email'] ?? '')));
$notice = is_string($_SESSION['email_otp_notice'] ?? null) ? $_SESSION['email_otp_notice'] : '';
unset($_SESSION['email_otp_notice']);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
    if ($token !== '') {
        $verified = guest_auth_consume_email_verification($pdo, $token);
        $validLegacyToken = !$verified && guest_auth_email_verification_is_valid($pdo, $token);
    } elseif (guest_auth_post_string('action') === 'verify_otp') {
        $email = strtolower(trim(guest_auth_post_string('email')));
        $result = guest_auth_verify_email_otp($pdo, $email, trim(guest_auth_post_string('code')));
        if ($result === 'verified' || $result === 'already_verified') {
            $verified = true;
            unset($_SESSION['pending_email']);
        } elseif ($result === 'expired') {
            $error = guest_auth_translate('verification_code_expired');
        } elseif ($result === 'attempt_limit') {
            $error = guest_auth_translate('verification_attempt_limit');
        } else {
            $error = guest_auth_translate('verification_code_invalid');
        }
    } else {
        http_response_code(400);
        exit(guest_auth_translate('invalid_request'));
    }
} elseif ($token !== '') {
    $validLegacyToken = guest_auth_email_verification_is_valid($pdo, $token);
}

$guestPageTitle = guest_auth_translate('verification_heading');
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card" aria-labelledby="guestVerifyTitle">
  <p class="guest-account-kicker"><?=h(guest_auth_translate('kicker'))?></p>
  <h1 id="guestVerifyTitle"><?=h(guest_auth_translate('verification_heading'))?></h1>
  <?php if ($verified): ?>
    <p class="guest-account-intro"><?=h(guest_auth_translate('verification_success'))?></p>
    <p class="guest-account-links"><a href="guest-login.php"><?=h(guest_auth_translate('login_link'))?></a></p>
  <?php elseif ($token !== '' && !$validLegacyToken): ?>
    <p class="guest-account-message" role="alert"><?=h(guest_auth_translate('verification_invalid'))?></p>
    <p class="guest-account-links"><a href="resend-verification.php"><?=h(guest_auth_translate('verification_resend'))?></a></p>
  <?php elseif ($validLegacyToken): ?>
    <p class="guest-account-intro"><?=h(guest_auth_translate('verification_legacy_intro'))?></p>
    <form class="guest-account-form" method="post" action="verify-email.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="token" value="<?=h($token)?>">
      <button class="button" type="submit"><?=h(guest_auth_translate('verification_confirm'))?></button>
    </form>
  <?php else: ?>
    <?php if ($notice !== ''): ?><p class="guest-account-message guest-account-success" role="status"><?=h($notice)?></p><?php endif; ?>
    <p class="guest-account-intro"><?=h(guest_auth_translate('verification_intro'))?></p>
    <?php if ($error !== ''): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
    <form class="guest-account-form" method="post" action="verify-email.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="verify_otp">
      <label for="guestEmail"><?=h(guest_auth_translate('email'))?>
        <input id="guestEmail" type="email" name="email" value="<?=h($email)?>" maxlength="254" autocomplete="email" required>
      </label>
      <label for="guestEmailCode"><?=h(guest_auth_translate('verification_code'))?>
        <input id="guestEmailCode" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
      </label>
      <button class="button" type="submit"><?=h(guest_auth_translate('verification_confirm'))?></button>
    </form>
    <p class="guest-account-links"><a href="resend-verification.php"><?=h(guest_auth_translate('verification_resend'))?></a></p>
  <?php endif; ?>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
