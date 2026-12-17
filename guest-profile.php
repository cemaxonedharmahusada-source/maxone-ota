<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
require_once __DIR__ . '/includes/room-booking.php';

function guest_profile_upload_avatar(): ?string
{
    if (!isset($_FILES['avatar_file'])) {
        return null;
    }
    $file = $_FILES['avatar_file'];
    if (!is_array($file)) {
        throw new RuntimeException(guest_auth_translate('avatar_upload_error'));
    }

    $uploadError = (int)($file['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($uploadError === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($uploadError !== UPLOAD_ERR_OK) {
        throw new RuntimeException(guest_auth_translate('avatar_upload_error'));
    }

    $temporaryPath = $file['tmp_name'] ?? null;
    if (!is_string($temporaryPath) || !is_uploaded_file($temporaryPath)) {
        throw new RuntimeException(guest_auth_translate('avatar_upload_error'));
    }
    if ((int)($file['size'] ?? 0) > 5 * 1024 * 1024) {
        throw new RuntimeException(guest_auth_translate('avatar_size_error'));
    }

    $imageInfo = getimagesize($temporaryPath);
    $extensions = [
        IMAGETYPE_JPEG => 'jpg',
        IMAGETYPE_PNG => 'png',
        IMAGETYPE_WEBP => 'webp',
    ];
    if ($imageInfo === false || !isset($extensions[$imageInfo[2]])) {
        throw new RuntimeException(guest_auth_translate('avatar_invalid_error'));
    }
    if ($imageInfo[0] !== $imageInfo[1]) {
        throw new RuntimeException(guest_auth_translate('avatar_crop_required'));
    }

    $uploadDirectory = realpath(__DIR__ . '/uploads');
    if ($uploadDirectory === false || !is_writable($uploadDirectory)) {
        throw new RuntimeException(guest_auth_translate('avatar_storage_error'));
    }

    $fileName = bin2hex(random_bytes(16)) . '.' . $extensions[$imageInfo[2]];
    if (!move_uploaded_file($temporaryPath, $uploadDirectory . DIRECTORY_SEPARATOR . $fileName)) {
        throw new RuntimeException(guest_auth_translate('avatar_storage_error'));
    }

    return 'uploads/' . $fileName;
}

function guest_profile_delete_avatar(?string $avatarPath): void
{
    if (!is_string($avatarPath) || !preg_match('~^uploads/[a-f0-9]{32}\.(?:jpg|png|webp)$~D', $avatarPath)) {
        return;
    }

    $uploadDirectory = realpath(__DIR__ . '/uploads');
    $avatarFile = realpath(__DIR__ . '/' . $avatarPath);
    if ($uploadDirectory === false || $avatarFile === false || dirname($avatarFile) !== $uploadDirectory) {
        return;
    }
    if (!unlink($avatarFile)) {
        error_log('Unable to remove a replaced guest profile photo.');
    }
}

guest_auth_no_store();
$user = guest_auth_require_user($pdo);
$passwordChangeKeepOnGet = ($_SESSION['profile_password_change_keep_on_get'] ?? false) === true;
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    unset($_SESSION['profile_password_change_keep_on_get']);
    if (!$passwordChangeKeepOnGet) {
        unset(
            $_SESSION['profile_password_change_guest_id'],
            $_SESSION['profile_password_change_requested'],
            $_SESSION['profile_password_change_verified_until']
        );
    }
}
$error = is_string($_SESSION['profile_password_change_flash_error'] ?? null)
    ? $_SESSION['profile_password_change_flash_error']
    : '';
$success = is_string($_SESSION['profile_password_change_flash_success'] ?? null)
    ? $_SESSION['profile_password_change_flash_success']
    : (is_string($_SESSION['guest_success_notice'] ?? null) ? $_SESSION['guest_success_notice'] : '');
unset(
    $_SESSION['profile_password_change_flash_error'],
    $_SESSION['profile_password_change_flash_success']
);
unset($_SESSION['guest_success_notice']);
$phoneParts = guest_auth_phone_parts((string) $user['phone']);
$values = [
    'full_name' => (string) $user['full_name'],
    'email' => (string) $user['email'],
    'phone_country_code' => $phoneParts['country_code'],
    'phone_local' => $phoneParts['local_number'],
    'address' => (string) ($user['address'] ?? ''),
];
$pendingProfileValues = $_SESSION['pending_profile_values'] ?? null;
if (is_array($pendingProfileValues)) {
    foreach (array_keys($values) as $field) {
        if (is_string($pendingProfileValues[$field] ?? null)) {
            $values[$field] = $pendingProfileValues[$field];
        }
    }
}
$emailChangeAuthorized = is_string($_SESSION['profile_email_change_authorized_email'] ?? null)
    && hash_equals((string)$_SESSION['profile_email_change_authorized_email'], $values['email'])
    && (int)($_SESSION['profile_email_change_authorized_until'] ?? 0) >= time();
$emailOtpPending = is_array($_SESSION['pending_profile_values'] ?? null) && !$emailChangeAuthorized;
$profilePasswordChangeSessionGuestId = (int)($_SESSION['profile_password_change_guest_id'] ?? 0);
$profilePasswordVerified = $profilePasswordChangeSessionGuestId === (int)$user['id']
    && (int)($_SESSION['profile_password_change_verified_until'] ?? 0) >= time();
$profilePasswordOtpPending = $profilePasswordChangeSessionGuestId === (int)$user['id']
    && ($_SESSION['profile_password_change_requested'] ?? false) === true
    && !$profilePasswordVerified;
$profileEditOpen = ($error !== '' && !$profilePasswordOtpPending && !$profilePasswordVerified)
    || is_array($_SESSION['pending_profile_values'] ?? null);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
    $action = guest_auth_post_string('action');
    if ($action === 'claim_voucher') {
        try {
            $claimedCode = maxone_room_booking_claim_voucher(
                $pdo,
                guest_auth_post_string('promo_code'),
                (int)$user['id']
            );
            $success = 'Voucher ' . $claimedCode . ' berhasil diklaim. Gunakan kode ini saat reservasi.';
        } catch (RoomPromoUnavailableException $e) {
            $error = $e->getMessage();
        }
    } elseif ($action === 'verify_profile_email_change_otp') {
        if (!$emailOtpPending) {
            $error = guest_auth_translate('profile_email_otp_expired');
        } else {
            $result = guest_auth_verify_email_action_otp(
                $pdo,
                (int)$user['id'],
                'profile_email_change',
                trim(guest_auth_post_string('code'))
            );
            if ($result === 'verified') {
                $_SESSION['profile_email_change_authorized_email'] = $values['email'];
                $_SESSION['profile_email_change_authorized_until'] = time() + 600;
                $emailChangeAuthorized = true;
                $emailOtpPending = false;
                $success = guest_auth_translate('profile_email_otp_verified');
            } else {
                $error = guest_auth_translate([
                    'invalid' => 'profile_email_otp_invalid',
                    'expired' => 'profile_email_otp_expired',
                    'attempt_limit' => 'profile_email_otp_attempt_limit',
                ][$result] ?? 'profile_email_otp_expired');
            }
        }
    } elseif ($action === 'resend_profile_email_change_otp') {
        if (!$emailOtpPending) {
            $error = guest_auth_translate('profile_email_otp_expired');
        } else {
            $code = guest_auth_create_email_action_otp($pdo, (int)$user['id'], 'profile_email_change');
            if ($code === null) {
                $error = guest_auth_translate('verification_resend_limited');
            } else {
                try {
                    guest_auth_send_email_otp($pdo, (string)$user['email'], $code);
                    $success = guest_auth_translate('profile_email_otp_sent');
                } catch (RuntimeException $exception) {
                    $pdo->prepare(
                        'UPDATE guest_email_action_otps SET code_hash=NULL, expires_at=NULL
                         WHERE guest_account_id=? AND purpose=?'
                    )->execute([(int)$user['id'], 'profile_email_change']);
                    error_log('Guest profile email-change OTP resend failed: ' . $exception->getMessage());
                    $error = guest_auth_translate('profile_email_otp_send_failed');
                }
            }
        }
    } elseif ($action === 'request_profile_password_change_otp') {
        $_SESSION['profile_password_change_guest_id'] = (int)$user['id'];
        $_SESSION['profile_password_change_requested'] = true;
        unset($_SESSION['profile_password_change_verified_until']);
        $profilePasswordOtpPending = true;
        $profilePasswordVerified = false;
        $code = guest_auth_create_email_action_otp($pdo, (int)$user['id'], 'password_reset');
        if ($code === null) {
            $error = guest_auth_translate('verification_resend_limited');
        } else {
            try {
                guest_auth_send_email_otp($pdo, (string)$user['email'], $code);
                $success = guest_auth_translate('password_change_otp_sent');
            } catch (RuntimeException $exception) {
                $pdo->prepare(
                    'UPDATE guest_email_action_otps SET code_hash=NULL, expires_at=NULL
                     WHERE guest_account_id=? AND purpose=?'
                )->execute([(int)$user['id'], 'password_reset']);
                error_log('Guest profile password-change OTP delivery failed: ' . $exception->getMessage());
                $error = guest_auth_translate('password_reset_send_failed');
            }
        }
    } elseif ($action === 'verify_profile_password_change_otp') {
        if (!$profilePasswordOtpPending) {
            $error = guest_auth_translate('password_reset_invalid');
        } else {
            $result = guest_auth_verify_email_action_otp(
                $pdo,
                (int)$user['id'],
                'password_reset',
                trim(guest_auth_post_string('code'))
            );
            if ($result === 'verified') {
                $_SESSION['profile_password_change_verified_until'] = time() + 600;
                $profilePasswordOtpPending = false;
                $profilePasswordVerified = true;
                $success = guest_auth_translate('password_change_otp_verified');
            } else {
                $error = guest_auth_translate('password_reset_invalid');
            }
        }
    } elseif ($action === 'resend_profile_password_change_otp') {
        if (!$profilePasswordOtpPending) {
            $error = guest_auth_translate('password_reset_invalid');
        } else {
            $code = guest_auth_create_email_action_otp($pdo, (int)$user['id'], 'password_reset');
            if ($code === null) {
                $error = guest_auth_translate('verification_resend_limited');
            } else {
                try {
                    guest_auth_send_email_otp($pdo, (string)$user['email'], $code);
                    $success = guest_auth_translate('password_change_otp_sent');
                } catch (RuntimeException $exception) {
                    $pdo->prepare(
                        'UPDATE guest_email_action_otps SET code_hash=NULL, expires_at=NULL
                         WHERE guest_account_id=? AND purpose=?'
                    )->execute([(int)$user['id'], 'password_reset']);
                    error_log('Guest profile password-change OTP resend failed: ' . $exception->getMessage());
                    $error = guest_auth_translate('password_reset_send_failed');
                }
            }
        }
    } elseif ($action === 'complete_profile_password_change') {
        $newPassword = guest_auth_post_string('new_password');
        $passwordConfirmation = guest_auth_post_string('password_confirmation');
        if (!$profilePasswordVerified) {
            $error = guest_auth_translate('password_reset_invalid');
        } elseif (guest_auth_text_length($newPassword) < 8 || strlen($newPassword) > 72) {
            $error = guest_auth_translate('error_password');
        } elseif (!hash_equals($newPassword, $passwordConfirmation)) {
            $error = guest_auth_translate('error_password_confirm');
        } else {
            if (!guest_auth_update_password($pdo, (int)$user['id'], $newPassword)) {
                $error = guest_auth_translate('password_reset_invalid');
            } else {
                unset(
                    $_SESSION['profile_password_change_guest_id'],
                    $_SESSION['profile_password_change_requested'],
                    $_SESSION['profile_password_change_verified_until']
                );
                $profilePasswordOtpPending = false;
                $profilePasswordVerified = false;
                $success = guest_auth_translate('password_reset_success');
            }
        }
    } elseif ($action === 'update_profile') {
        foreach (array_keys($values) as $field) {
            $values[$field] = trim(guest_auth_post_string($field));
        }
        $values['email'] = strtolower($values['email']);
        $phone = guest_auth_compose_phone($values['phone_country_code'], $values['phone_local']);
        $emailChanged = $values['email'] !== (string)$user['email'];
        $error = $phone === null
            ? guest_auth_translate('error_phone')
            : (guest_auth_validate_profile($values['full_name'], $phone, $values['address']) ?? '');
        if ($error === '' && (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false || strlen($values['email']) > 254)) {
            $error = guest_auth_translate('error_email');
        }
        if ($error === '' && $values['email'] !== (string)$user['email']) {
            $emailQuery = $pdo->prepare('SELECT id FROM guest_accounts WHERE email = ? AND id <> ? LIMIT 1');
            $emailQuery->execute([$values['email'], (int)$user['id']]);
            if ($emailQuery->fetchColumn() !== false) {
                $error = guest_auth_translate('error_email_duplicate');
            }
        }
        $emailChangeAuthorized = $emailChanged
            && is_string($_SESSION['profile_email_change_authorized_email'] ?? null)
            && hash_equals((string)$_SESSION['profile_email_change_authorized_email'], $values['email'])
            && (int)($_SESSION['profile_email_change_authorized_until'] ?? 0) >= time();
        if ($error === '' && $emailChanged && !$emailChangeAuthorized) {
            $_SESSION['pending_profile_values'] = $values;
            $code = guest_auth_create_email_action_otp($pdo, (int)$user['id'], 'profile_email_change');
            if ($code === null) {
                $error = guest_auth_translate('verification_resend_limited');
            } else {
                try {
                    guest_auth_send_email_otp($pdo, (string)$user['email'], $code);
                    $success = guest_auth_translate('profile_email_otp_sent');
                } catch (RuntimeException $exception) {
                    $pdo->prepare(
                        'UPDATE guest_email_action_otps SET code_hash=NULL, expires_at=NULL
                         WHERE guest_account_id=? AND purpose=?'
                    )->execute([(int)$user['id'], 'profile_email_change']);
                    error_log('Guest profile email-change OTP delivery failed: ' . $exception->getMessage());
                    $error = guest_auth_translate('profile_email_otp_send_failed');
                }
            }
            $emailOtpPending = true;
        }
        if ($error === '' && (!$emailChanged || $emailChangeAuthorized)) {
            $currentAvatarPath = guest_auth_avatar_src($user['avatar_path'] ?? null);
            $uploadedAvatarPath = null;
            try {
                if (
                    isset($_FILES['avatar_file'])
                    && is_array($_FILES['avatar_file'])
                    && (int)($_FILES['avatar_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE
                    && guest_auth_post_string('avatar_cropped') !== '1'
                ) {
                    throw new RuntimeException(guest_auth_translate('avatar_crop_required'));
                }
                $uploadedAvatarPath = guest_profile_upload_avatar();
                $avatarPath = $uploadedAvatarPath;
                if ($avatarPath === null) {
                    $avatarPath = guest_auth_post_string('remove_avatar') === '1' ? null : $currentAvatarPath;
                }

                $updateSql = 'UPDATE guest_accounts SET full_name = ?, email = ?, phone = ?, address = ?, avatar_path = ?';
                $updateParameters = [
                    $values['full_name'],
                    $values['email'],
                    $phone,
                    $values['address'] !== '' ? $values['address'] : null,
                    $avatarPath,
                ];
                if ($emailChanged) {
                    $updateSql .= ', email_verified_at = NULL, email_verification_token_hash = NULL,
                        email_verification_expires_at = NULL, email_verification_sent_at = NULL,
                        email_verification_code_hash = NULL, email_verification_code_expires_at = NULL,
                        email_verification_attempts = 0, email_verification_code_sent_at = NULL,
                        email_verification_send_count = 0, email_verification_send_window_started_at = NULL';
                }
                $phoneChanged = $phone !== (string)$user['phone'];
                if ($phoneChanged) {
                    $updateSql .= ', phone_verified_at = NULL, phone_whatsapp_opted_in_at = NULL, phone_verification_code_hash = NULL, phone_verification_expires_at = NULL, phone_verification_sent_at = NULL, phone_verification_attempts = 0, phone_verification_send_count = 0, phone_verification_send_window_started_at = NULL';
                }
                $updateSql .= ' WHERE id = ?';
                $updateParameters[] = (int)$user['id'];
                try {
                    $statement = $pdo->prepare($updateSql);
                    $statement->execute($updateParameters);
                } catch (PDOException $exception) {
                    guest_profile_delete_avatar($uploadedAvatarPath);
                    if (($exception->errorInfo[0] ?? '') === '23000' && $values['email'] !== (string)$user['email']) {
                        $error = guest_auth_translate('error_email_duplicate');
                    } else {
                        throw $exception;
                    }
                }
            } catch (RuntimeException $exception) {
                $error = $exception->getMessage();
            }

            if ($error === '') {
                unset(
                    $_SESSION['pending_profile_values'],
                    $_SESSION['profile_email_change_authorized_email'],
                    $_SESSION['profile_email_change_authorized_until']
                );
                $user['full_name'] = $values['full_name'];
                $user['email'] = $values['email'];
                $user['phone'] = $phone;
                $user['address'] = $values['address'];
                if ($emailChanged) {
                    $user['email_verified_at'] = null;
                }
                $user['avatar_path'] = $avatarPath;
                if ($currentAvatarPath !== $avatarPath) {
                    guest_profile_delete_avatar($currentAvatarPath);
                }
                if ($emailChanged) {
                    $_SESSION['pending_email'] = $values['email'];
                    try {
                        $code = guest_auth_create_email_otp($pdo, (int)$user['id']);
                        if ($code === null) {
                            throw new RuntimeException('Could not create an email verification code.');
                        }
                        guest_auth_send_email_otp($pdo, $values['email'], $code);
                        $success = guest_auth_translate('verification_email_changed');
                    } catch (RuntimeException $exception) {
                        $pdo->prepare(
                            'UPDATE guest_accounts SET email_verification_code_hash=NULL,
                                email_verification_code_expires_at=NULL
                             WHERE id=? AND email_verified_at IS NULL'
                        )->execute([(int)$user['id']]);
                        error_log('Guest email OTP delivery failed after profile email change: ' . $exception->getMessage());
                        $success = guest_auth_translate('verification_send_failed');
                    }
                    $_SESSION['email_otp_notice'] = $success;
                    unset($_SESSION['guest_id']);
                    header('Location: verify-email.php');
                    exit;
                } else {
                    $success = guest_auth_translate('profile_updated');
                }
            }
        }
    } else {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }
    if (in_array($action, [
        'request_profile_password_change_otp',
        'verify_profile_password_change_otp',
        'resend_profile_password_change_otp',
        'complete_profile_password_change',
    ], true)) {
        $_SESSION['profile_password_change_keep_on_get'] = true;
        if ($error !== '') {
            $_SESSION['profile_password_change_flash_error'] = $error;
        }
        if ($success !== '') {
            $_SESSION['profile_password_change_flash_success'] = $success;
        }
        $redirectUrl = 'guest-profile.php'
            . (isset($_GET['drawer']) && $_GET['drawer'] === '1' ? '?drawer=1' : '')
            . '#guest-profile';
        header('Location: ' . $redirectUrl);
        exit;
    }
}

$emailOtpPending = is_array($_SESSION['pending_profile_values'] ?? null)
    && !(is_string($_SESSION['profile_email_change_authorized_email'] ?? null)
        && hash_equals((string)$_SESSION['profile_email_change_authorized_email'], $values['email'])
        && (int)($_SESSION['profile_email_change_authorized_until'] ?? 0) >= time());
$profilePasswordChangeSessionGuestId = (int)($_SESSION['profile_password_change_guest_id'] ?? 0);
$profilePasswordVerified = $profilePasswordChangeSessionGuestId === (int)$user['id']
    && (int)($_SESSION['profile_password_change_verified_until'] ?? 0) >= time();
$profilePasswordOtpPending = $profilePasswordChangeSessionGuestId === (int)$user['id']
    && ($_SESSION['profile_password_change_requested'] ?? false) === true
    && !$profilePasswordVerified;
$profileEditOpen = ($error !== '' && !$profilePasswordOtpPending && !$profilePasswordVerified)
    || is_array($_SESSION['pending_profile_values'] ?? null);
$profileEmailOtpWaitSeconds = $emailOtpPending
    ? guest_auth_email_action_otp_resend_wait($pdo, (int)$user['id'], 'profile_email_change')
    : 0;
$profilePasswordOtpWaitSeconds = $profilePasswordOtpPending
    ? guest_auth_email_action_otp_resend_wait($pdo, (int)$user['id'], 'password_reset')
    : 0;

$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$guestIsNew = maxone_room_booking_guest_is_new($pdo, (int)$user['id']);
$voucherQuery = $pdo->prepare(
    "SELECT p.id, p.code, p.promo_type, p.audience, p.applies_to, p.discount_type, p.discount_value, p.maximum_discount_amount,
            p.minimum_transaction_amount, p.valid_until, p.total_quota,
            pc.id AS claim_id, assignment.id AS assignment_id,
            pc.redeemed_booking_id, pc.redeemed_restaurant_order_id,
            redeemed.payment_status AS redeemed_payment_status,
            redeemed.booking_status AS redeemed_booking_status,
            redeemed.payment_expires_at AS redeemed_payment_expires_at,
            restaurant_redeemed.payment_status AS redeemed_restaurant_payment_status,
            restaurant_redeemed.payment_expires_at AS redeemed_restaurant_payment_expires_at,
            (SELECT COUNT(*) FROM promo_claims claims WHERE claims.promo_code_id=p.id) AS claimed_count
     FROM promo_codes p
     LEFT JOIN promo_claims pc ON pc.promo_code_id=p.id AND pc.guest_account_id=?
     LEFT JOIN promo_voucher_assignments assignment
       ON assignment.promo_code_id=p.id AND assignment.guest_account_id=?
     LEFT JOIN room_bookings redeemed ON redeemed.id=pc.redeemed_booking_id
     LEFT JOIN restaurant_orders restaurant_redeemed ON restaurant_redeemed.id=pc.redeemed_restaurant_order_id
     WHERE p.is_active=1
       AND (p.valid_from IS NULL OR p.valid_from<=?)
       AND (p.valid_until IS NULL OR p.valid_until>=?)
       AND (
         (p.promo_type='voucher_claim'
           AND (p.audience<>'assigned_users' OR assignment.id IS NOT NULL)
           AND (pc.id IS NOT NULL OR p.audience='all_users' OR (p.audience='new_users' AND ?=1)))
         OR (p.promo_type='promo_code' AND p.audience='assigned_users' AND assignment.id IS NOT NULL)
       )
     ORDER BY p.valid_until IS NULL, p.valid_until, p.id DESC"
);
$voucherQuery->execute([(int)$user['id'], (int)$user['id'], $today, $today, $guestIsNew ? 1 : 0]);
$vouchers = $voucherQuery->fetchAll();
$vouchersByAudience = ['assigned_users' => [], 'new_users' => [], 'all_users' => []];
foreach ($vouchers as $voucher) {
    if (!array_key_exists($voucher['audience'], $vouchersByAudience)) {
        throw new UnexpectedValueException('Promo voucher has an unknown audience.');
    }
    $vouchersByAudience[$voucher['audience']][] = $voucher;
}

$roomBookingsQuery = $pdo->prepare(
    "SELECT b.invoice_number, COALESCE(NULLIF(b.room_name_snapshot, ''), p.title) AS room_name,
            b.checkin, b.checkout, b.room_count, b.guests, b.adults, b.children, b.room_preference, b.bed_preference, b.extra_bed, b.special_requests,
            b.include_breakfast, b.transport_addon,
            b.transport_capacity, b.transport_pickup_name, b.transport_pickup_whatsapp, b.transport_pickup_address, b.transport_pickup_time, b.transport_maps_pin,
            b.special_greetings_json,
            b.promo_code_snapshot,
            b.amount, b.currency, b.payment_status, b.booking_status, b.cancellation_status,
            b.payment_provider, b.created_at
     FROM room_bookings b
     LEFT JOIN promos p ON p.id = b.room_type_id
     WHERE b.guest_account_id = ?
     ORDER BY b.created_at DESC
     LIMIT 20"
);
$roomBookingsQuery->execute([(int)$user['id']]);
$roomBookings = $roomBookingsQuery->fetchAll();
$roomPaymentStatusLabels = [
    'paid' => 'Lunas',
    'pending' => 'Menunggu pembayaran',
    'failed' => 'Gagal',
    'expired' => 'Kedaluwarsa',
    'refunded' => 'Dikembalikan',
];
$guestProfileDrawer = isset($_GET['drawer']) && $_GET['drawer'] === '1';
$guestNavigationTarget = $guestProfileDrawer ? ' target="_top"' : '';
$guestProfilePage = true;
$guestUseAvatarCropper = true;
$guestUseEmailOtpResend = true;
$guestPageTitle = guest_auth_translate('title_profile');
$guestBodyClass = ($guestProfileDrawer ? 'guest-profile-drawer-page ' : '') . 'guest-profile-page';
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card guest-account-shell-wide" aria-labelledby="guestProfileTitle">
  <div class="guest-profile-heading">
    <div>
      <p class="guest-account-kicker"><?=h(guest_auth_translate('kicker'))?></p>
      <h1 id="guestProfileTitle"><?=h(guest_auth_translate('profile_heading'))?></h1>
    </div>
  </div>
  <?php $roomPendingInvoice = ''; include __DIR__ . '/includes/room-pending-payment-modal.php'; ?>
  <nav class="guest-profile-nav" role="tablist" aria-label="<?=h(guest_auth_translate('title_profile'))?>">
    <a id="guest-profile-tab" class="is-active" role="tab" href="#guest-profile" aria-controls="guest-profile" aria-selected="true" tabindex="0"><?=h(guest_auth_translate('profile_tab'))?></a>
    <a id="guest-bookings-tab" role="tab" href="#guest-bookings" aria-controls="guest-bookings" aria-selected="false" tabindex="-1"><?=h(guest_auth_translate('booking_tab'))?></a>
    <a id="guest-vouchers-tab" role="tab" href="#guest-vouchers" aria-controls="guest-vouchers" aria-selected="false" tabindex="-1"><?=h(guest_auth_translate('vouchers_tab'))?></a>
  </nav>
  <?php if ($error !== '' && !$profilePasswordOtpPending && !$profilePasswordVerified): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
  <?php if ($success !== '' && !$profilePasswordOtpPending && !$profilePasswordVerified): ?><p class="guest-account-message guest-account-success" role="status"><?=h($success)?></p><?php endif; ?>
  <div id="guest-profile" class="guest-profile-panel" role="tabpanel" aria-labelledby="guest-profile-tab" tabindex="0">
    <section class="guest-profile-summary" id="guestProfileSummary"<?=$profileEditOpen ? ' hidden' : ''?>>
      <div class="guest-profile-summary-avatar">
        <?php if (($summaryAvatarSrc = guest_auth_avatar_src($user['avatar_path'] ?? null)) !== null): ?>
          <img src="<?=h($summaryAvatarSrc)?>" alt="">
        <?php else: ?>
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25"/><circle cx="12" cy="9" r="3.1"/><path d="M5.8 18.7c.8-2.8 3-4.2 6.2-4.2s5.4 1.4 6.2 4.2"/></svg>
        <?php endif; ?>
        <?php if ($user['email_verified_at'] !== null): ?>
          <span class="guest-profile-avatar-verification" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="m6 12.5 4 4L18 8.5"/></svg>
          </span>
        <?php endif; ?>
      </div>
      <div class="guest-profile-summary-details">
        <h2><?=h($user['full_name'])?></h2>
        <p class="guest-profile-summary-contact">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="3.5" y="5.5" width="17" height="13" rx="2"/><path d="m4.5 7 7.5 6 7.5-6"/></svg>
          <span><?=h($user['email'])?></span>
        </p>
        <p class="guest-profile-summary-verification">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M12 3.5 19 6v5.3c0 4.3-2.8 7.4-7 9.2-4.2-1.8-7-4.9-7-9.2V6l7-2.5Z"/><path d="m8.8 11.8 2 2 4.5-4.5"/></svg>
          <span><?=h(guest_auth_translate('profile_email_verification'))?>:</span>
          <strong class="guest-profile-verification-status<?=$user['email_verified_at'] !== null ? ' is-verified' : ' is-unverified'?>"><?=h($user['email_verified_at'] !== null ? guest_auth_translate('verification_status_verified') : guest_auth_translate('verification_status_unverified'))?></strong>
        </p>
        <p class="guest-profile-summary-contact">
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m6.3 3.7 2.6-.4 1.7 4.1-2 1.5a15 15 0 0 0 6.5 6.5l1.5-2 4.1 1.7-.4 2.6a2 2 0 0 1-2.2 1.7A16.7 16.7 0 0 1 4.6 5.9a2 2 0 0 1 1.7-2.2Z"/></svg>
          <span><?=h($user['phone'])?></span>
        </p>
        <?php if (trim((string)($user['address'] ?? '')) !== ''): ?><p><?=h($user['address'])?></p><?php endif; ?>
      </div>
      <button class="button guest-profile-edit-button" type="button" data-profile-edit-open>
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="m14.5 5.5 4 4M4 20l4.2-1 10.9-10.9a2 2 0 0 0-2.8-2.8L5.4 16.2 4 20Z"/></svg>
        <?=h(guest_auth_translate('edit_profile'))?>
      </button>
    </section>
  <form id="guestProfileEditForm" class="guest-account-form guest-profile-form" method="post" enctype="multipart/form-data" action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile" data-avatar-size-error="<?=h(guest_auth_translate('avatar_size_error'))?>" data-avatar-invalid-error="<?=h(guest_auth_translate('avatar_invalid_error'))?>" data-avatar-crop-error="<?=h(guest_auth_translate('avatar_crop_required'))?>" data-crop-library-error="<?=h(guest_auth_translate('avatar_crop_library_error'))?>" data-avatar-ready-message="<?=h(guest_auth_translate('avatar_crop_ready'))?>"<?=$profileEditOpen ? '' : ' hidden'?>>
    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
    <input type="hidden" name="action" value="update_profile">
    <input id="guestAvatarCropped" type="hidden" name="avatar_cropped" value="0">
    <div class="guest-profile-avatar-field">
      <span class="guest-profile-avatar-title"><?=h(guest_auth_translate('profile_photo'))?></span>
      <div class="guest-profile-avatar-control">
        <div class="guest-profile-avatar-preview" id="guestAvatarPreview">
          <?php if (($avatarSrc = guest_auth_avatar_src($user['avatar_path'] ?? null)) !== null): ?>
            <img src="<?=h($avatarSrc)?>" alt="<?=h($user['full_name'])?>">
          <?php else: ?>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25"/><circle cx="12" cy="9" r="3.1"/><path d="M5.8 18.7c.8-2.8 3-4.2 6.2-4.2s5.4 1.4 6.2 4.2"/></svg>
          <?php endif; ?>
          <span class="guest-profile-avatar-camera" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none"><path d="M4 7.5h3l1.5-2h7l1.5 2h3v11H4z"/><circle cx="12" cy="13" r="3.2"/></svg>
          </span>
        </div>
        <div class="guest-profile-avatar-input">
          <input id="guestAvatar" class="guest-profile-avatar-file" type="file" name="avatar_file" accept="image/jpeg,image/png,image/webp">
          <label class="guest-profile-avatar-upload" for="guestAvatar">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M4 7.5h3l1.5-2h7l1.5 2h3v11H4z"/><circle cx="12" cy="13" r="3.2"/></svg>
            <?=h(guest_auth_translate('change_profile_photo'))?>
          </label>
          <small><?=h(guest_auth_translate('profile_photo_help'))?></small>
          <?php if (guest_auth_avatar_src($user['avatar_path'] ?? null) !== null): ?>
            <label class="guest-profile-avatar-remove"><input type="checkbox" name="remove_avatar" value="1"> <span><?=h(guest_auth_translate('remove_profile_photo'))?></span></label>
          <?php endif; ?>
        </div>
      </div>
    </div>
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
    <div class="guest-profile-form-actions">
      <button class="button" type="submit"><?=h(guest_auth_translate('save_profile'))?></button>
      <button class="guest-profile-edit-cancel" type="button" data-profile-edit-cancel><?=h(guest_auth_translate('cancel_edit'))?></button>
    </div>
  </form>
  <div class="guest-profile-password-actions">
    <button class="guest-profile-change-password" type="button" data-profile-password-change-open
      <?php if ($profilePasswordOtpPending || $profilePasswordVerified): ?>hidden<?php endif; ?>
    ><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><rect x="5" y="10" width="14" height="10" rx="2"/><path d="M8 10V7a4 4 0 1 1 8 0v3"/></svg><?=h(guest_auth_translate('change_password'))?></button>
  </div>
  <section id="guestProfilePasswordChangeFlow" class="guest-profile-password-change-flow"
    data-sending-otp="<?=h(guest_auth_translate('password_change_sending_otp'))?>"
    data-verifying-otp="<?=h(guest_auth_translate('password_change_verifying_otp'))?>"
    data-saving-password="<?=h(guest_auth_translate('password_change_saving'))?>"
    data-request-error="<?=h(guest_auth_translate('password_change_request_error'))?>"
    <?php if (!$profilePasswordOtpPending && !$profilePasswordVerified): ?>hidden<?php endif; ?>
  >
    <p class="guest-profile-password-change-status<?=($error !== '' ? ' guest-account-message' : ($success !== '' ? ' guest-account-message guest-account-success' : ''))?>"
      data-profile-password-change-status
      role="<?=$error !== '' ? 'alert' : 'status'?>"
      <?php if ($error === '' && $success === ''): ?>hidden<?php endif; ?>
    ><?=h($error !== '' ? $error : $success)?></p>
    <div data-profile-password-otp-stage<?php if (!$profilePasswordOtpPending): ?> hidden<?php endif; ?>>
    <p class="guest-account-intro"><?=h(guest_auth_translate('password_change_otp_sent_to'))?> <?=h($user['email'])?></p>
    <form class="guest-account-form guest-profile-password-change-form" method="post" data-profile-password-change-form action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="verify_profile_password_change_otp">
      <label for="guestProfilePasswordCode"><?=h(guest_auth_translate('password_reset_code'))?>
        <input id="guestProfilePasswordCode" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
      </label>
      <button class="button" type="submit"><?=h(guest_auth_translate('password_change_verify_otp'))?></button>
    </form>
    <form class="guest-account-form guest-email-otp-resend-form" method="post" data-profile-password-change-form action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="resend_profile_password_change_otp">
      <button class="button guest-email-otp-resend-button" type="submit" data-email-otp-resend
        data-wait-seconds="<?=(int)$profilePasswordOtpWaitSeconds?>"
        data-wait-template="<?=h(guest_auth_translate('verification_resend_wait'))?>"
        data-resend-label="<?=h(guest_auth_translate('password_reset_resend'))?>"
        <?php if ($profilePasswordOtpWaitSeconds > 0): ?>disabled<?php endif; ?>
      ><?=h(guest_auth_translate('password_reset_resend'))?></button>
    </form>
    </div>
    <div data-profile-password-new-stage<?php if (!$profilePasswordVerified): ?> hidden<?php endif; ?>>
    <form class="guest-account-form guest-profile-password-change-form" method="post" data-profile-password-change-form action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="complete_profile_password_change">
      <label for="guestProfileNewPassword"><?=h(guest_auth_translate('password_rule'))?>
        <input id="guestProfileNewPassword" type="password" name="new_password" minlength="8" maxlength="72" autocomplete="new-password" required>
      </label>
      <label for="guestProfilePasswordConfirmation"><?=h(guest_auth_translate('password_repeat'))?>
        <input id="guestProfilePasswordConfirmation" type="password" name="password_confirmation" minlength="8" maxlength="72" autocomplete="new-password" required>
      </label>
      <button class="button" type="submit"><?=h(guest_auth_translate('password_reset_submit'))?></button>
    </form>
    </div>
  </section>
  <dialog class="guest-password-confirm-dialog" id="guestPasswordChangeConfirmDialog" aria-labelledby="guestPasswordChangeConfirmTitle">
    <div class="guest-password-confirm-content">
      <h2 id="guestPasswordChangeConfirmTitle"><?=h(guest_auth_translate('change_password'))?></h2>
      <p><?=h(guest_auth_translate('password_change_confirm'))?></p>
      <form method="post" data-profile-password-change-form action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile">
        <input type="hidden" name="csrf" value="<?=h(csrf())?>">
        <input type="hidden" name="action" value="request_profile_password_change_otp">
        <div class="guest-password-confirm-actions">
          <button class="guest-profile-edit-cancel" type="button" data-profile-password-change-cancel><?=h(guest_auth_translate('cancel_edit'))?></button>
          <button class="button" type="submit"><?=h(guest_auth_translate('password_change_send_otp'))?></button>
        </div>
      </form>
    </div>
  </dialog>
  <?php if ($emailOtpPending): ?>
    <p class="guest-account-intro"><?=h(guest_auth_translate('profile_email_otp_intro'))?></p>
    <form class="guest-account-form" method="post" action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="verify_profile_email_change_otp">
      <label for="guestProfileEmailCode"><?=h(guest_auth_translate('verification_code'))?>
        <input id="guestProfileEmailCode" name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" autocomplete="one-time-code" required>
      </label>
      <button class="button" type="submit"><?=h(guest_auth_translate('verification_confirm'))?></button>
    </form>
    <form class="guest-account-form guest-email-otp-resend-form" method="post" action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile">
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <input type="hidden" name="action" value="resend_profile_email_change_otp">
      <button class="button guest-email-otp-resend-button" type="submit" data-email-otp-resend
        data-wait-seconds="<?=(int)$profileEmailOtpWaitSeconds?>"
        data-wait-template="<?=h(guest_auth_translate('verification_resend_wait'))?>"
        data-resend-label="<?=h(guest_auth_translate('profile_email_otp_resend'))?>"
        <?php if ($profileEmailOtpWaitSeconds > 0): ?>disabled<?php endif; ?>
      ><?=h(guest_auth_translate('profile_email_otp_resend'))?></button>
    </form>
  <?php endif; ?>
  <dialog class="guest-avatar-crop-dialog" id="guestAvatarCropDialog" aria-labelledby="guestAvatarCropTitle">
    <div class="guest-avatar-crop-box">
      <h2 id="guestAvatarCropTitle"><?=h(guest_auth_translate('crop_profile_photo'))?></h2>
      <div class="guest-avatar-crop-viewport"><img id="guestAvatarCropImage" alt="<?=h(guest_auth_translate('crop_profile_photo'))?>"></div>
      <div class="guest-avatar-crop-actions">
        <button class="guest-avatar-crop-cancel" id="guestAvatarCropCancel" type="button"><?=h(guest_auth_translate('crop_cancel'))?></button>
        <button class="button" id="guestAvatarCropApply" type="button"><?=h(guest_auth_translate('crop_apply'))?></button>
      </div>
    </div>
  </dialog>
  <div class="guest-profile-actions">
    <form class="guest-logout-form" method="post" action="guest-logout.php"<?=$guestNavigationTarget?>>
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <button class="guest-logout-button" type="submit">
        <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M14 4h5v16h-5M10 8l4 4-4 4M14 12H4"/></svg>
        <?=h(guest_auth_translate('logout'))?>
      </button>
    </form>
  </div>
  </div>
  <section id="guest-vouchers" class="guest-profile-section" aria-labelledby="guest-vouchers-tab" role="tabpanel" tabindex="0">
    <h2 id="guestVouchersTitle"><?=h(guest_auth_translate('vouchers_tab'))?></h2>
    <p>Voucher yang diklaim atau diberikan khusus tersimpan di akun ini. Redeem Code khusus dapat langsung dimasukkan saat pemesanan.</p>
    <?php if ($vouchers === []): ?>
      <p>Belum ada Voucher Klaim yang tersedia.</p>
    <?php else: ?>
      <?php foreach ($vouchersByAudience as $audience => $audienceVouchers):
        if ($audienceVouchers === []) continue;
      ?>
        <div class="guest-voucher-group">
          <h3><?=$audience === 'assigned_users' ? 'Voucher khusus untuk akun ini' : ($audience === 'new_users' ? 'Khusus user baru (akun dibuat dalam 30 hari terakhir)' : 'Untuk semua user')?></h3>
          <div class="room-booking-history">
          <?php foreach ($audienceVouchers as $voucher):
          $voucherClaimed = $voucher['promo_type'] === 'promo_code' || $voucher['claim_id'] !== null;
          $voucherRedeemed = $voucher['redeemed_booking_id'] !== null
            && (
              ($voucher['redeemed_payment_status'] === 'paid' && $voucher['redeemed_booking_status'] === 'confirmed')
              || (
                $voucher['redeemed_payment_status'] === 'pending'
                && $voucher['redeemed_booking_status'] === 'pending'
                && strtotime((string)$voucher['redeemed_payment_expires_at'] . ' UTC') > time()
              )
            );
          $voucherRedeemed = $voucherRedeemed || (
            $voucher['redeemed_restaurant_order_id'] !== null
            && (
              $voucher['redeemed_restaurant_payment_status'] === 'paid'
              || (
                $voucher['redeemed_restaurant_payment_status'] === 'pending'
                && $voucher['redeemed_restaurant_payment_expires_at'] !== null
                && strtotime((string)$voucher['redeemed_restaurant_payment_expires_at'] . ' UTC') > time()
              )
            )
          );
          $voucherQuotaFull = $voucher['total_quota'] !== null && (int)$voucher['claimed_count'] >= (int)$voucher['total_quota'];
          $voucherDiscount = $voucher['discount_type'] === 'percent'
            ? (int)$voucher['discount_value'] . '%'
            : 'Rp ' . number_format((int)$voucher['discount_value'], 0, ',', '.');
          $voucherUseUrl = $voucher['applies_to'] === 'restaurant'
            ? 'restaurant.php#order'
            : 'index.php?promo=' . rawurlencode((string)$voucher['code']) . '#booking';
          ?>
          <article class="room-booking-history-item" data-voucher-code="<?=h($voucher['code'])?>">
            <div>
              <strong><?=h($voucherClaimed ? $voucher['code'] : ($voucher['applies_to']==='restaurant'?'Voucher restoran':'Voucher reservasi kamar'))?></strong>
              <span>Berlaku untuk <?= $voucher['applies_to']==='restaurant' ? 'pesanan restoran' : 'reservasi kamar' ?></span>
              <span>Diskon <?=$voucherDiscount?><?php if ($voucher['maximum_discount_amount'] !== null): ?> · maksimal Rp <?=number_format((int)$voucher['maximum_discount_amount'], 0, ',', '.') ?><?php endif; ?></span>
              <span>Minimum transaksi Rp <?=number_format((int)$voucher['minimum_transaction_amount'], 0, ',', '.')?></span>
              <?php if ($voucher['valid_until'] !== null): ?><span>Berlaku sampai <?=h($voucher['valid_until'])?></span><?php endif; ?>
              <?php if ($voucher['total_quota'] !== null): ?><span>Sisa klaim <?=max(0, (int)$voucher['total_quota'] - (int)$voucher['claimed_count'])?> dari <?=h($voucher['total_quota'])?></span><?php endif; ?>
            </div>
            <div class="room-booking-history-meta">
              <?php if ($voucherRedeemed): ?>
                <span class="room-booking-history-status">Sudah digunakan</span>
              <?php elseif ($voucherClaimed): ?>
                <span class="room-booking-history-status"><?=$voucher['promo_type']==='promo_code'?'Redeem Code khusus — masukkan saat pemesanan':($voucher['assignment_id'] !== null ? 'Diberikan oleh hotel' : 'Diklaim')?></span>
                <?php if($voucher['promo_type']!=='promo_code'):?><a href="<?=h($voucherUseUrl)?>"<?=$guestNavigationTarget?>><?= $voucher['applies_to']==='restaurant' ? 'Gunakan di restoran' : 'Gunakan saat reservasi' ?></a><?php endif;?>
              <?php elseif ($voucherQuotaFull): ?>
                <span class="room-booking-history-status">Kuota habis</span>
              <?php else: ?>
                <form method="post" action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-vouchers">
                  <input type="hidden" name="csrf" value="<?=h(csrf())?>">
                  <input type="hidden" name="action" value="claim_voucher">
                  <input type="hidden" name="promo_code" value="<?=h($voucher['code'])?>">
                  <button class="button" type="submit">Klaim Voucher</button>
                </form>
              <?php endif; ?>
            </div>
          </article>
          <?php endforeach; ?>
          </div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
  <section id="guest-bookings" class="guest-profile-section" aria-labelledby="guest-bookings-tab" role="tabpanel" tabindex="0">
    <h2 id="guestHistoryTitle"><?=h(guest_auth_translate('history_heading'))?></h2>
    <?php if ($roomBookings === []): ?>
      <p>Belum ada reservasi kamar.</p>
    <?php else: ?>
      <div class="room-booking-history">
        <?php foreach ($roomBookings as $roomBooking):
          $bookingPaid = $roomBooking['payment_status'] === 'paid' && $roomBooking['booking_status'] === 'confirmed';
          $bookingCancelled = $roomBooking['cancellation_status'] === 'cancelled';
          $specialGreetings = maxone_room_booking_decode_special_greetings_snapshot(
            is_string($roomBooking['special_greetings_json'] ?? null) ? $roomBooking['special_greetings_json'] : null
          );
        ?>
          <article class="room-booking-history-item">
            <div>
              <strong><?=h($roomBooking['room_name'] ?: 'Kamar')?></strong>
              <span><?=h($roomBooking['checkin'])?> – <?=h($roomBooking['checkout'])?> · <?=h($roomBooking['room_count'])?> kamar · <?=h($roomBooking['guests'])?> tamu (<?=h($roomBooking['adults'])?> dewasa, <?=h($roomBooking['children'])?> anak)</span>
              <span><?= (int)$roomBooking['include_breakfast'] === 1 ? 'Include Breakfast' : 'Room Only' ?><?= (int)$roomBooking['transport_addon'] === 1 ? (maxone_room_transport_has_pickup_details($roomBooking) ? ' · Penjemputan ke hotel' : ' · Antar-jemput pulang-pergi') : '' ?><?= $roomBooking['promo_code_snapshot'] ? ' · Promo '.h($roomBooking['promo_code_snapshot']) : '' ?></span>
              <?php if ((int)$roomBooking['transport_addon'] === 1 && maxone_room_transport_has_pickup_details($roomBooking)): ?><span>Nama: <?=h($roomBooking['transport_pickup_name'])?><?= !empty($roomBooking['transport_pickup_whatsapp']) ? ' · WhatsApp: '.h($roomBooking['transport_pickup_whatsapp']) : '' ?><?= (int)($roomBooking['transport_capacity'] ?? 0) > 0 ? ' · Mobil maks. '.(int)$roomBooking['transport_capacity'].' orang' : '' ?> · <?=h((new DateTimeImmutable($roomBooking['checkin']))->format('d/m/Y'))?> pukul <?=h(substr((string)$roomBooking['transport_pickup_time'], 0, 5))?> · <?=h($roomBooking['transport_pickup_address'])?></span><?php endif; ?>
              <?php if ($roomBooking['bed_preference'] !== null): ?><span>Bed: <?=h(maxone_room_bed_preference_label((string)$roomBooking['bed_preference']))?></span><?php endif; ?>
              <?php if ((int)$roomBooking['extra_bed'] === 1): ?><span>Extra bed · <?=h($roomBooking['room_count'])?> kamar</span><?php endif; ?>
              <?php if ($roomBooking['room_preference'] === 'smoking'): ?><span>Preferensi: Smoking</span><?php endif; ?>
              <?php if ($roomBooking['special_requests']): ?><span>Permintaan khusus: <?=h($roomBooking['special_requests'])?></span><?php endif; ?>
              <?php if ($specialGreetings !== []): ?><span>Special Greetings: <?=implode(' · ', array_map(static fn(array $option): string => h($option['name']) . (trim((string)($option['note'] ?? '')) !== '' ? ' — Catatan: ' . h($option['note']) : ''), $specialGreetings))?></span><?php endif; ?>
              <span>Invoice <?=h($roomBooking['invoice_number'])?></span>
            </div>
            <div class="room-booking-history-meta">
              <strong>Rp <?=number_format((int)$roomBooking['amount'], 0, ',', '.')?></strong>
              <span class="room-booking-history-status" data-room-booking-status><?=$bookingCancelled ? 'Dibatalkan' : ($bookingPaid ? 'Lunas' : h($roomPaymentStatusLabels[$roomBooking['payment_status']] ?? 'Status tidak tersedia'))?></span>
              <?php if ($bookingPaid): ?>
                <a href="room-booking-bill.php?invoice=<?=rawurlencode($roomBooking['invoice_number'])?>"<?=$guestNavigationTarget?>>Lihat / cetak bill</a>
              <?php elseif (!$bookingCancelled && $roomBooking['payment_status'] === 'pending' && $roomBooking['payment_provider'] === 'simulation'): ?>
                <a href="room-test-payment.php?invoice=<?=rawurlencode($roomBooking['invoice_number'])?>"<?=$guestNavigationTarget?>>Lanjutkan simulasi lokal</a>
              <?php elseif (!$bookingCancelled && $roomBooking['payment_status'] === 'pending'): ?>
                <a data-room-booking-payment-action href="room-payment-status.php?invoice=<?=rawurlencode($roomBooking['invoice_number'])?>"<?=$guestNavigationTarget?>>Cek status pembayaran</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</section>
<script>
  const guestProfileSummary=document.getElementById('guestProfileSummary');
  const guestProfileEditForm=document.getElementById('guestProfileEditForm');
  document.querySelector('[data-profile-edit-open]')?.addEventListener('click',()=>{
    if(!guestProfileSummary||!guestProfileEditForm)return;
    guestProfileSummary.hidden=true;
    guestProfileEditForm.hidden=false;
    document.getElementById('guestName')?.focus();
  });
  document.querySelector('[data-profile-edit-cancel]')?.addEventListener('click',()=>window.location.reload());
  const guestProfileNav=document.querySelector('.guest-profile-nav');
  const guestProfileTabs=Array.from(guestProfileNav?.querySelectorAll('[role="tab"]')||[]);
  const setGuestProfileTab=activeTab=>{
    guestProfileTabs.forEach(tab=>{
      const isActive=tab===activeTab;
      tab.classList.toggle('is-active',isActive);
      tab.setAttribute('aria-selected',String(isActive));
      tab.tabIndex=isActive?0:-1;
      const panel=document.getElementById(tab.hash.slice(1));
      if(panel)panel.hidden=!isActive;
    });
  };
  const selectGuestProfileTabFromHash=()=>{
    const activeTab=guestProfileTabs.find(tab=>tab.hash===window.location.hash)||guestProfileTabs[0];
    if(activeTab)setGuestProfileTab(activeTab);
  };
  selectGuestProfileTabFromHash();
  guestProfileNav?.addEventListener('click',event=>{
    const selectedTab=event.target.closest('[role="tab"]');
    if(!selectedTab)return;
    event.preventDefault();
    setGuestProfileTab(selectedTab);
    if(window.location.hash!==selectedTab.hash)history.pushState(null,'',selectedTab.hash);
  });
  guestProfileNav?.addEventListener('keydown',event=>{
    const currentTab=event.target.closest('[role="tab"]');
    if(!currentTab)return;
    const currentIndex=guestProfileTabs.indexOf(currentTab);
    let nextIndex=currentIndex;
    if(event.key==='ArrowRight')nextIndex=(currentIndex+1)%guestProfileTabs.length;
    else if(event.key==='ArrowLeft')nextIndex=(currentIndex-1+guestProfileTabs.length)%guestProfileTabs.length;
    else if(event.key==='Home')nextIndex=0;
    else if(event.key==='End')nextIndex=guestProfileTabs.length-1;
    else return;
    event.preventDefault();
    const nextTab=guestProfileTabs[nextIndex];
    setGuestProfileTab(nextTab);
    nextTab.focus();
    if(window.location.hash!==nextTab.hash)history.pushState(null,'',nextTab.hash);
  });
  window.addEventListener('popstate',selectGuestProfileTabFromHash);
  window.addEventListener('room-pending-payment-cancelled',event=>{
    document.querySelectorAll('[data-room-booking-invoice]').forEach(booking=>{
      if(booking.dataset.roomBookingInvoice!==event.detail.invoice)return;
      const status=booking.querySelector('[data-room-booking-status]');
      if(status)status.textContent='Dibatalkan';
      booking.querySelector('[data-room-booking-payment-action]')?.remove();
    });
  });
</script>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
