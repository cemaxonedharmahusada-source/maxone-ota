<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
guest_auth_no_store();

function guest_password_reset_is_missing_otp_table(PDOException $exception): bool
{
    return ($exception->errorInfo[0] ?? $exception->getCode()) === '42S02'
        || (int)($exception->errorInfo[1] ?? 0) === 1146;
}

function guest_password_reset_format_wait(int $seconds): string
{
    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $remainingSeconds = $seconds % 60;
    return $hours > 0
        ? sprintf('%02d:%02d:%02d', $hours, $minutes, $remainingSeconds)
        : sprintf('%02d:%02d', $minutes, $remainingSeconds);
}

$currentUser = guest_auth_current_user($pdo);
$signedIn = $currentUser !== null;
$email = $signedIn ? (string)$currentUser['email'] : '';
if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['start'] ?? '') === '1') {
    unset(
        $_SESSION['password_reset_guest_id'],
        $_SESSION['password_reset_requested'],
        $_SESSION['password_reset_otp_verified_at'],
        $_SESSION['password_reset_last_request_at'],
        $_SESSION['password_reset_completed'],
        $_SESSION['password_reset_email']
    );
}
$email = $signedIn
    ? (string)$currentUser['email']
    : (is_string($_SESSION['password_reset_email'] ?? null) ? $_SESSION['password_reset_email'] : '');
$resetStorageAvailable = true;
try {
    $pdo->query('SELECT 1 FROM guest_email_action_otps LIMIT 0');
} catch (PDOException $exception) {
    if (!guest_password_reset_is_missing_otp_table($exception)) {
        throw $exception;
    }
    error_log('Guest password reset OTP table is missing: ' . $exception->getMessage());
    $resetStorageAvailable = false;
}
$error = $resetStorageAvailable ? '' : guest_auth_translate('password_reset_setup_required');
$success = '';
$resendLimitNotice = false;
$otpRequested = $resetStorageAvailable
    && ($_SESSION['password_reset_requested'] ?? false) === true;
$otpVerified = false;
$passwordResetVerifiedAt = filter_var($_SESSION['password_reset_otp_verified_at'] ?? null, FILTER_VALIDATE_INT);
if ($otpRequested
    && $passwordResetVerifiedAt !== false
    && $passwordResetVerifiedAt !== null
    && $passwordResetVerifiedAt <= time()
    && time() - $passwordResetVerifiedAt <= 600) {
    $otpVerified = true;
} elseif (array_key_exists('password_reset_otp_verified_at', $_SESSION)) {
    unset($_SESSION['password_reset_otp_verified_at']);
    if ($otpRequested) {
        $error = guest_auth_translate('password_reset_invalid');
    }
}
$resendWaitSeconds = 0;
if (!$resetStorageAvailable) {
    unset(
        $_SESSION['password_reset_guest_id'],
        $_SESSION['password_reset_requested'],
        $_SESSION['password_reset_last_request_at'],
        $_SESSION['password_reset_otp_verified_at'],
        $_SESSION['password_reset_completed'],
        $_SESSION['password_reset_email']
    );
}

if ($signedIn && $resetStorageAvailable) {
    $_SESSION['password_reset_guest_id'] = (int)$currentUser['id'];
}

if (!$resetStorageAvailable) {
    $otpRequested = false;
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
    $action = guest_auth_post_string('action');

    if ($action === 'request_otp') {
        unset($_SESSION['password_reset_otp_verified_at']);
        $otpVerified = false;
        $email = $signedIn ? (string)$currentUser['email'] : strtolower(trim(guest_auth_post_string('email')));
        $_SESSION['password_reset_email'] = $email;
        $guestId = null;
        if ($signedIn) {
            $guestId = (int)$currentUser['id'];
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 254) {
            $error = guest_auth_translate('password_reset_invalid_email');
        } else {
            $accountQuery = $pdo->prepare(
                'SELECT id, email_verified_at FROM guest_accounts WHERE email=? LIMIT 1'
            );
            $accountQuery->execute([$email]);
            $account = $accountQuery->fetch(PDO::FETCH_ASSOC);
            if (!is_array($account)) {
                $error = guest_auth_translate('password_reset_email_not_registered');
            } elseif ($account['email_verified_at'] === null) {
                $error = guest_auth_translate('password_reset_email_not_verified');
            } else {
                $guestId = (int)$account['id'];
            }
        }

        if ($guestId === null) {
            unset(
                $_SESSION['password_reset_guest_id'],
                $_SESSION['password_reset_requested'],
                $_SESSION['password_reset_last_request_at']
            );
            $otpRequested = false;
        } else {
            $_SESSION['password_reset_last_request_at'] = time();
            $_SESSION['password_reset_requested'] = true;
            $_SESSION['password_reset_guest_id'] = $guestId;
            $otpRequested = true;
            $success = guest_auth_translate('password_reset_notice');
            $code = guest_auth_create_email_action_otp($pdo, $guestId, 'password_reset');
            $resendWaitSeconds = guest_auth_email_action_otp_resend_wait($pdo, $guestId, 'password_reset');
            if ($code !== null) {
                try {
                    guest_auth_send_email_otp($pdo, $email, $code, 'password_reset');
                    $success = guest_auth_translate('password_reset_notice');
                } catch (RuntimeException $exception) {
                    guest_auth_clear_failed_email_action_otp($pdo, $guestId, 'password_reset', $code);
                    unset($_SESSION['password_reset_last_request_at']);
                    error_log('Guest password reset OTP delivery failed: ' . $exception->getMessage());
                    $success = '';
                    $error = guest_auth_translate('password_reset_send_failed');
                }
            } else {
                $success = '';
                $error = guest_auth_translate('password_reset_resend_limited');
                $resendLimitNotice = true;
            }
        }
    } elseif ($action === 'resend_otp') {
        unset($_SESSION['password_reset_otp_verified_at']);
        $otpVerified = false;
        $_SESSION['password_reset_last_request_at'] = time();
        $guestId = filter_var($_SESSION['password_reset_guest_id'] ?? null, FILTER_VALIDATE_INT);
        $otpRequested = ($_SESSION['password_reset_requested'] ?? false) === true;
        $success = guest_auth_translate('password_reset_notice');
        if ($otpRequested && $guestId !== false && $guestId !== null && $guestId > 0) {
            $accountQuery = $pdo->prepare(
                'SELECT email FROM guest_accounts WHERE id=? AND email_verified_at IS NOT NULL LIMIT 1'
            );
            $accountQuery->execute([(int)$guestId]);
            $accountEmail = $accountQuery->fetchColumn();
            if (is_string($accountEmail)) {
                $code = guest_auth_create_email_action_otp($pdo, (int)$guestId, 'password_reset');
                $resendWaitSeconds = guest_auth_email_action_otp_resend_wait($pdo, (int)$guestId, 'password_reset');
                if ($code !== null) {
                    try {
                        guest_auth_send_email_otp($pdo, $accountEmail, $code, 'password_reset');
                    } catch (RuntimeException $exception) {
                        guest_auth_clear_failed_email_action_otp($pdo, (int)$guestId, 'password_reset', $code);
                        unset($_SESSION['password_reset_last_request_at']);
                        error_log('Guest password reset OTP resend failed: ' . $exception->getMessage());
                        $success = '';
                        $error = guest_auth_translate('password_reset_send_failed');
                    }
                } else {
                    $success = '';
                    $error = guest_auth_translate('password_reset_resend_limited');
                    $resendLimitNotice = true;
                }
            }
        }
    } elseif ($action === 'verify_otp') {
        unset($_SESSION['password_reset_otp_verified_at']);
        $otpVerified = false;
        $guestId = filter_var($_SESSION['password_reset_guest_id'] ?? null, FILTER_VALIDATE_INT);
        if (!$otpRequested || $guestId === false || $guestId === null || $guestId < 1) {
            $error = guest_auth_translate('password_reset_invalid');
        } else {
            $result = guest_auth_verify_email_action_otp(
                $pdo,
                (int)$guestId,
                'password_reset',
                trim(guest_auth_post_string('code'))
            );
            if ($result === 'verified') {
                $_SESSION['password_reset_otp_verified_at'] = time();
                $otpVerified = true;
                $success = guest_auth_translate('password_reset_otp_verified');
            } else {
                $error = guest_auth_translate('password_reset_invalid');
            }
        }
    } elseif ($action === 'reset_password') {
        $guestId = filter_var($_SESSION['password_reset_guest_id'] ?? null, FILTER_VALIDATE_INT);
        $newPassword = guest_auth_post_string('new_password');
        $passwordConfirmation = guest_auth_post_string('password_confirmation');
        if (!$otpRequested || !$otpVerified || $guestId === false || $guestId === null || $guestId < 1) {
            $error = guest_auth_translate('password_reset_invalid');
        } elseif (guest_auth_text_length($newPassword) < 8 || strlen($newPassword) > 72) {
            $error = guest_auth_translate('error_password');
        } elseif (!hash_equals($newPassword, $passwordConfirmation)) {
            $error = guest_auth_translate('error_password_confirm');
        } else {
            if (guest_auth_update_password($pdo, (int)$guestId, $newPassword)) {
                unset(
                    $_SESSION['password_reset_guest_id'],
                    $_SESSION['password_reset_requested'],
                    $_SESSION['password_reset_last_request_at'],
                    $_SESSION['password_reset_otp_verified_at'],
                    $_SESSION['password_reset_completed'],
                    $_SESSION['password_reset_email']
                );
                $_SESSION['password_reset_login_notice'] = guest_auth_translate('password_reset_success');
                header('Location: guest-login.php');
                exit;
            } else {
                $error = guest_auth_translate('password_reset_invalid');
            }
        }
    } elseif ($action === 'back_to_email') {
        unset(
            $_SESSION['password_reset_guest_id'],
            $_SESSION['password_reset_requested'],
            $_SESSION['password_reset_last_request_at'],
            $_SESSION['password_reset_otp_verified_at']
        );
        $otpRequested = false;
        $otpVerified = false;
        $resendWaitSeconds = 0;
        $success = '';
        $error = '';
    } else {
        http_response_code(400);
        exit(guest_auth_translate('invalid_request'));
    }
}

if ($otpRequested && !$otpVerified) {
    $guestId = filter_var($_SESSION['password_reset_guest_id'] ?? null, FILTER_VALIDATE_INT);
    if ($guestId !== false && $guestId !== null && $guestId > 0) {
        $resendWaitSeconds = guest_auth_email_action_otp_resend_wait($pdo, (int)$guestId, 'password_reset');
    } elseif (!$signedIn) {
        $lastRequestAt = filter_var($_SESSION['password_reset_last_request_at'] ?? null, FILTER_VALIDATE_INT);
        $resendWaitSeconds = $lastRequestAt === false || $lastRequestAt === null
            ? 0
            : max(0, guest_auth_email_action_otp_lifetime_seconds('password_reset') - (time() - $lastRequestAt));
    }
}

$guestUseEmailOtpResend = $otpRequested && !$otpVerified;
$errorDisplayMessage = $resendLimitNotice
    ? str_replace('{time}', guest_password_reset_format_wait($resendWaitSeconds), $error)
    : $error;
$guestPageTitle = guest_auth_translate('title_password_reset');
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card" aria-labelledby="guestPasswordResetTitle">
  <?php if ($success !== ''): ?><p class="guest-account-message guest-account-success" role="status"><?=h($success)?></p><?php endif; ?>
  <?php if ($error !== ''): ?><p class="guest-account-message" role="alert" <?php if (!$resetStorageAvailable): ?>id="passwordResetSetupError"<?php endif; ?><?php if ($resendLimitNotice): ?> data-otp-cooldown-notice data-wait-seconds="<?=(int)$resendWaitSeconds?>" data-wait-template="<?=h($error)?>"<?php endif; ?>><?=h($errorDisplayMessage)?></p><?php endif; ?>
  <h1 id="guestPasswordResetTitle"><?=h(guest_auth_translate('password_reset_heading'))?></h1>
  <?php
  $introKey = $otpVerified
      ? 'password_reset_new_password_intro'
      : ($otpRequested ? 'password_reset_code_intro' : 'password_reset_intro');
  ?>
  <p class="guest-account-intro"><?=h(guest_auth_translate($introKey))?></p>
  <?php if (!$otpRequested): ?>
    <form class="guest-account-form" method="post" action="guest-password-reset.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="request_otp">
      <?php if ($signedIn): ?>
        <label for="guestEmail"><?=h(guest_auth_translate('email'))?>
          <input id="guestEmail" type="email" value="<?=h($email)?>" readonly>
        </label>
      <?php else: ?>
        <label for="guestEmail"><?=h(guest_auth_translate('email'))?>
          <input id="guestEmail" type="email" name="email" value="<?=h($email)?>" maxlength="254" autocomplete="email" required>
        </label>
      <?php endif; ?>
      <button class="button guest-password-reset-submit" type="submit" <?php if (!$resetStorageAvailable): ?>disabled aria-describedby="passwordResetSetupError"<?php endif; ?>><?=h(guest_auth_translate('password_reset_request'))?></button>
    </form>
    <a class="guest-password-reset-back-control" href="<?=$signedIn ? 'guest-profile.php' : 'guest-login.php'?>"><span aria-hidden="true">&larr;</span> <?=h(guest_auth_translate('password_reset_back'))?></a>
  <?php elseif (!$otpVerified): ?>
    <form class="guest-account-form" method="post" action="guest-password-reset.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="verify_otp">
      <label for="guestResetCode"><?=h(guest_auth_translate('password_reset_code'))?>
        <input id="guestResetCode" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
      </label>
      <button class="button" type="submit"><?=h(guest_auth_translate('password_reset_verify_otp'))?></button>
    </form>
    <form class="guest-account-form guest-email-otp-resend-form" method="post" action="guest-password-reset.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="resend_otp">
      <button class="button guest-email-otp-resend-button" type="submit" data-email-otp-resend
        data-wait-seconds="<?=(int)$resendWaitSeconds?>"
        data-wait-template="<?=h(guest_auth_translate('verification_resend_wait'))?>"
        data-resend-label="<?=h(guest_auth_translate('password_reset_resend'))?>"
        <?php if ($resendWaitSeconds > 0): ?>disabled<?php endif; ?>
      ><?=h(guest_auth_translate('password_reset_resend'))?></button>
    </form>
    <form class="guest-account-form guest-password-reset-back-form" method="post" action="guest-password-reset.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="back_to_email">
      <button class="guest-password-reset-back-control" type="submit"><span aria-hidden="true">&larr;</span> <?=h(guest_auth_translate('password_reset_back'))?></button>
    </form>
  <?php elseif ($resetStorageAvailable): ?>
    <form class="guest-account-form" method="post" action="guest-password-reset.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="reset_password">
      <label for="guestNewPassword"><?=h(guest_auth_translate('password_rule'))?>
        <input id="guestNewPassword" type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required>
      </label>
      <label for="guestPasswordConfirmation"><?=h(guest_auth_translate('password_repeat'))?>
        <input id="guestPasswordConfirmation" type="password" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required>
      </label>
      <button class="button" type="submit"><?=h(guest_auth_translate('password_reset_submit'))?></button>
    </form>
    <form class="guest-account-form guest-password-reset-back-form" method="post" action="guest-password-reset.php">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="back_to_email">
      <button class="guest-password-reset-back-control" type="submit"><span aria-hidden="true">&larr;</span> <?=h(guest_auth_translate('password_reset_back'))?></button>
    </form>
  <?php endif; ?>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
