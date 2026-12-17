<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
guest_auth_no_store();

if (guest_auth_current_user($pdo) !== null) {
    header('Location: index.php');
    exit;
}

$error = '';
$success = '';
$guestId = null;
$stage = 'form';
$resendWaitSeconds = 0;
$values = [
    'full_name' => '',
    'email' => '',
    'phone_country_code' => '+62',
    'phone_local' => '',
    'address' => '',
];
$pendingEmail = strtolower(trim((string)($_SESSION['pending_email'] ?? '')));
if ($pendingEmail !== '') {
    $accountQuery = $pdo->prepare('SELECT id, email_verified_at FROM guest_accounts WHERE email=? LIMIT 1');
    $accountQuery->execute([$pendingEmail]);
    $pendingAccount = $accountQuery->fetch(PDO::FETCH_ASSOC);
    if (is_array($pendingAccount)) {
        $guestId = (int)$pendingAccount['id'];
        $values['email'] = $pendingEmail;
        if ($pendingAccount['email_verified_at'] !== null) {
            $stage = 'verified';
            $success = guest_auth_translate('verification_success');
            unset($_SESSION['pending_email']);
        } else {
            $stage = 'otp';
            $resendWaitSeconds = guest_auth_email_otp_resend_wait($pdo, $guestId);
        }
    } else {
        unset($_SESSION['pending_email']);
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
    $action = guest_auth_post_string('action');
    if ($action === 'register') {
        foreach (array_keys($values) as $field) {
            $values[$field] = trim(guest_auth_post_string($field));
        }
        $values['email'] = strtolower($values['email']);
        $password = guest_auth_post_string('password');
        $passwordConfirmation = guest_auth_post_string('password_confirmation');
        $phone = guest_auth_compose_phone($values['phone_country_code'], $values['phone_local']);
        $error = $phone === null
            ? guest_auth_translate('error_phone')
            : (guest_auth_validate_profile($values['full_name'], $phone, $values['address']) ?? '');
        if ($error === '' && (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false || strlen($values['email']) > 254)) {
            $error = guest_auth_translate('error_email');
        }
        if ($error === '' && (guest_auth_text_length($password) < 8 || strlen($password) > 72)) {
            $error = guest_auth_translate('error_password');
        }
        if ($error === '' && !hash_equals($password, $passwordConfirmation)) {
            $error = guest_auth_translate('error_password_confirm');
        }
        if ($error === '') {
            try {
                $statement = $pdo->prepare(
                    'INSERT INTO guest_accounts
                     (full_name, email, phone, address, password_hash)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $statement->execute([
                    $values['full_name'],
                    $values['email'],
                    $phone,
                    $values['address'] !== '' ? $values['address'] : null,
                    password_hash($password, PASSWORD_DEFAULT),
                ]);
                $guestId = (int)$pdo->lastInsertId();
            } catch (PDOException $exception) {
                if (($exception->errorInfo[0] ?? '') !== '23000') {
                    throw $exception;
                }
                $error = guest_auth_translate('error_registration_email_duplicate');
            }
        }
        if ($guestId !== null) {
            session_regenerate_id(true);
            $_SESSION['pending_email'] = $values['email'];
            $stage = 'otp';
            try {
                $code = guest_auth_create_email_otp($pdo, $guestId);
                if ($code === null) {
                    throw new RuntimeException('Could not create an email verification code.');
                }
                guest_auth_send_email_otp($pdo, $values['email'], $code);
                $success = guest_auth_translate('verification_otp_sent');
            } catch (RuntimeException $exception) {
                $pdo->prepare(
                    'UPDATE guest_accounts SET email_verification_code_hash=NULL,
                        email_verification_code_expires_at=NULL
                     WHERE id=? AND email_verified_at IS NULL'
                )->execute([$guestId]);
                error_log('Guest email OTP delivery failed: ' . $exception->getMessage());
                $error = guest_auth_translate('verification_send_failed');
            }
            $resendWaitSeconds = guest_auth_email_otp_resend_wait($pdo, $guestId);
        }
    } elseif ($action === 'verify_email_otp' || $action === 'resend_email_otp') {
        $pendingEmail = strtolower(trim((string)($_SESSION['pending_email'] ?? '')));
        $submittedEmail = strtolower(trim(guest_auth_post_string('email')));
        if ($pendingEmail === '' || !hash_equals($pendingEmail, $submittedEmail)) {
            http_response_code(400);
            exit(guest_auth_translate('invalid_request'));
        }
        $values['email'] = $pendingEmail;
        $accountQuery = $pdo->prepare('SELECT id, email_verified_at FROM guest_accounts WHERE email=? LIMIT 1');
        $accountQuery->execute([$pendingEmail]);
        $pendingAccount = $accountQuery->fetch(PDO::FETCH_ASSOC);
        if (!is_array($pendingAccount)) {
            unset($_SESSION['pending_email']);
            http_response_code(400);
            exit(guest_auth_translate('invalid_request'));
        }
        $guestId = (int)$pendingAccount['id'];
        if ($pendingAccount['email_verified_at'] !== null) {
            $stage = 'verified';
            $success = guest_auth_translate('verification_success');
            unset($_SESSION['pending_email']);
        } else {
            $stage = 'otp';
            if ($action === 'verify_email_otp') {
                $result = guest_auth_verify_email_otp($pdo, $pendingEmail, trim(guest_auth_post_string('code')));
                if ($result === 'verified' || $result === 'already_verified') {
                    $stage = 'verified';
                    $success = guest_auth_translate('verification_success');
                    unset($_SESSION['pending_email']);
                } elseif ($result === 'expired') {
                    $error = guest_auth_translate('verification_code_expired');
                } elseif ($result === 'attempt_limit') {
                    $error = guest_auth_translate('verification_attempt_limit');
                } else {
                    $error = guest_auth_translate('verification_code_invalid');
                }
            } else {
                try {
                    $code = guest_auth_create_email_otp($pdo, $guestId);
                    if ($code === null) {
                        $error = guest_auth_translate('verification_resend_limited');
                    } else {
                        guest_auth_send_email_otp($pdo, $pendingEmail, $code);
                        $success = guest_auth_translate('verification_otp_sent');
                    }
                } catch (RuntimeException $exception) {
                    $pdo->prepare(
                        'UPDATE guest_accounts SET email_verification_code_hash=NULL,
                            email_verification_code_expires_at=NULL
                         WHERE id=? AND email_verified_at IS NULL'
                    )->execute([$guestId]);
                    error_log('Guest email OTP resend failed: ' . $exception->getMessage());
                    $error = guest_auth_translate('verification_send_failed');
                }
            }
            $resendWaitSeconds = guest_auth_email_otp_resend_wait($pdo, $guestId);
        }
    } else {
        http_response_code(400);
        exit(guest_auth_translate('invalid_request'));
    }
}

$guestUseEmailOtpResend = $stage === 'otp';
$guestPageTitle = guest_auth_translate('title_register');
$guestBodyClass = 'guest-auth-page';
$guestHideBrand = true;
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card" aria-labelledby="guestRegisterTitle" <?php if ($stage === 'verified'): ?>data-guest-email-verified<?php endif; ?>>
  <h1 id="guestRegisterTitle"><?=h(guest_auth_translate('register_heading'))?></h1>
  <?php if ($stage === 'form'): ?><p class="guest-account-intro"><?=h(guest_auth_translate('register_intro'))?></p><?php endif; ?>
  <?php if ($success !== ''): ?><p class="guest-account-message guest-account-success" role="status"><?=h($success)?></p><?php endif; ?>
  <?php if ($error !== ''): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
  <?php if ($stage === 'verified'): ?>
    <p class="guest-account-links"><a href="guest-login.php"><?=h(guest_auth_translate('login_link'))?></a></p>
  <?php elseif ($stage === 'otp' && $guestId !== null): ?>
    <p class="guest-account-intro"><?=h(guest_auth_translate('verification_intro'))?></p>
    <form class="guest-account-form" method="post" action="guest-register.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="verify_email_otp">
      <label for="guestEmail"><?=h(guest_auth_translate('email'))?>
        <input id="guestEmail" type="email" name="email" value="<?=h($values['email'])?>" readonly>
      </label>
      <label for="guestEmailCode"><?=h(guest_auth_translate('verification_code'))?>
        <input id="guestEmailCode" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
      </label>
      <button class="button" type="submit"><?=h(guest_auth_translate('verification_confirm'))?></button>
    </form>
    <form class="guest-account-form guest-email-otp-resend-form" method="post" action="guest-register.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="resend_email_otp">
      <input type="hidden" name="email" value="<?=h($values['email'])?>">
      <button
        class="button guest-email-otp-resend-button"
        type="submit"
        data-email-otp-resend
        data-wait-seconds="<?=(int)$resendWaitSeconds?>"
        data-wait-template="<?=h(guest_auth_translate('verification_resend_wait'))?>"
        data-resend-label="<?=h(guest_auth_translate('verification_resend'))?>"
        <?php if ($resendWaitSeconds > 0): ?>disabled<?php endif; ?>
      ><?=h(guest_auth_translate('verification_resend'))?></button>
    </form>
  <?php else: ?>
  <form class="guest-account-form" method="post" action="guest-register.php">
    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
    <input type="hidden" name="action" value="register">
    <label for="guestName"><?=h(guest_auth_translate('full_name'))?>
      <input id="guestName" name="full_name" value="<?=h($values['full_name'])?>" maxlength="160" autocomplete="name" required>
    </label>
    <label for="guestEmail"><?=h(guest_auth_translate('email'))?>
      <input id="guestEmail" type="email" name="email" value="<?=h($values['email'])?>" maxlength="254" autocomplete="email" required>
    </label>
    <div class="guest-phone-field">
      <span class="guest-phone-label"><?=h(guest_auth_translate('phone'))?></span>
      <span class="guest-phone-controls">
        <?php $phoneCountryCode = $values['phone_country_code']; $phoneCountrySelectId = 'guestPhoneCountry'; include __DIR__ . '/includes/guest-phone-country-select.php'; ?>
        <input id="guestPhone" type="tel" name="phone_local" value="<?=h($values['phone_local'])?>" maxlength="34" autocomplete="tel-national" aria-label="<?=h(guest_auth_translate('phone'))?>" placeholder="<?=h(guest_auth_translate('phone_placeholder'))?>" required>
      </span>
    </div>
    <label for="guestAddress"><?=h(guest_auth_translate('address'))?> <span>(<?=h(guest_auth_translate('optional'))?>)</span>
      <textarea id="guestAddress" name="address" maxlength="255" autocomplete="street-address"><?=h($values['address'])?></textarea>
    </label>
    <div class="guest-password-field">
      <label for="guestPassword"><?=h(guest_auth_translate('password_rule'))?></label>
      <span class="guest-password-control">
        <input id="guestPassword" type="password" name="password" minlength="8" maxlength="72" autocomplete="new-password" required>
        <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestPassword" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
      </span>
    </div>
    <div class="guest-password-field">
      <label for="guestPasswordConfirmation"><?=h(guest_auth_translate('password_repeat'))?></label>
      <span class="guest-password-control">
        <input id="guestPasswordConfirmation" type="password" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required>
        <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestPasswordConfirmation" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
      </span>
    </div>
    <button class="button" type="submit"><?=h(guest_auth_translate('register_submit'))?></button>
  </form>
  <?php endif; ?>
  <p class="guest-account-links guest-account-switch"><?=h(guest_auth_translate('existing_question'))?> <a href="guest-login.php"><?=h(guest_auth_translate('login_link'))?></a></p>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
