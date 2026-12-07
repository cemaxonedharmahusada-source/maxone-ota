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
$error = '';
$success = is_string($_SESSION['guest_success_notice'] ?? null) ? $_SESSION['guest_success_notice'] : '';
unset($_SESSION['guest_success_notice']);
$phoneParts = guest_auth_phone_parts((string) $user['phone']);
$values = [
    'full_name' => (string) $user['full_name'],
    'email' => (string) $user['email'],
    'phone_country_code' => $phoneParts['country_code'],
    'phone_local' => $phoneParts['local_number'],
    'address' => (string) ($user['address'] ?? ''),
];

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
    } elseif ($action === 'update_profile') {
        foreach (array_keys($values) as $field) {
            $values[$field] = trim(guest_auth_post_string($field));
        }
        $values['email'] = strtolower($values['email']);
        $phone = guest_auth_compose_phone($values['phone_country_code'], $values['phone_local']);
        $currentPassword = guest_auth_post_string('current_password');
        $newPassword = guest_auth_post_string('new_password');
        $passwordConfirmation = guest_auth_post_string('password_confirmation');
        $credentialsChanged = $values['email'] !== (string)$user['email'] || $newPassword !== '';
        $error = $phone === null
            ? guest_auth_translate('error_phone')
            : (guest_auth_validate_profile($values['full_name'], $phone, $values['address']) ?? '');
        if ($error === '' && (filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false || strlen($values['email']) > 254)) {
            $error = guest_auth_translate('error_email');
        }
        if ($error === '' && $newPassword !== '' && (guest_auth_text_length($newPassword) < 12 || strlen($newPassword) > 72)) {
            $error = guest_auth_translate('error_password');
        }
        if ($error === '' && !hash_equals($newPassword, $passwordConfirmation)) {
            $error = guest_auth_translate('error_password_confirm');
        }
        if ($error === '' && $credentialsChanged && $currentPassword === '') {
            $error = guest_auth_translate('error_current_password_required');
        }
        if ($error === '' && $credentialsChanged) {
            $passwordQuery = $pdo->prepare('SELECT password_hash FROM guest_accounts WHERE id = ? LIMIT 1');
            $passwordQuery->execute([(int)$user['id']]);
            $passwordHash = $passwordQuery->fetchColumn();
            if (!is_string($passwordHash) || !password_verify($currentPassword, $passwordHash)) {
                $error = guest_auth_translate('error_current_password');
            }
        }
        if ($error === '' && $values['email'] !== (string)$user['email']) {
            $emailQuery = $pdo->prepare('SELECT id FROM guest_accounts WHERE email = ? AND id <> ? LIMIT 1');
            $emailQuery->execute([$values['email'], (int)$user['id']]);
            if ($emailQuery->fetchColumn() !== false) {
                $error = guest_auth_translate('error_email_duplicate');
            }
        }
        if ($error === '') {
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
                if ($newPassword !== '') {
                    $updateSql .= ', password_hash = ?';
                    $updateParameters[] = password_hash($newPassword, PASSWORD_DEFAULT);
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
                $user['full_name'] = $values['full_name'];
                $user['email'] = $values['email'];
                $user['phone'] = $phone;
                $user['address'] = $values['address'];
                $user['avatar_path'] = $avatarPath;
                if ($currentAvatarPath !== $avatarPath) {
                    guest_profile_delete_avatar($currentAvatarPath);
                }
                $success = guest_auth_translate('profile_updated');
            }
        }
    } else {
        http_response_code(400);
        exit('Permintaan tidak valid.');
    }
}

$today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
$guestIsNew = maxone_room_booking_guest_is_new($pdo, (int)$user['id']);
$voucherQuery = $pdo->prepare(
    "SELECT p.id, p.code, p.audience, p.applies_to, p.discount_type, p.discount_value, p.maximum_discount_amount,
            p.minimum_transaction_amount, p.valid_until, p.total_quota,
            pc.id AS claim_id, pc.redeemed_booking_id, pc.redeemed_restaurant_order_id,
            redeemed.payment_status AS redeemed_payment_status,
            redeemed.booking_status AS redeemed_booking_status,
            redeemed.payment_expires_at AS redeemed_payment_expires_at,
            restaurant_redeemed.payment_status AS redeemed_restaurant_payment_status,
            restaurant_redeemed.payment_expires_at AS redeemed_restaurant_payment_expires_at,
            (SELECT COUNT(*) FROM promo_claims claims WHERE claims.promo_code_id=p.id) AS claimed_count
     FROM promo_codes p
     LEFT JOIN promo_claims pc ON pc.promo_code_id=p.id AND pc.guest_account_id=?
     LEFT JOIN room_bookings redeemed ON redeemed.id=pc.redeemed_booking_id
     LEFT JOIN restaurant_orders restaurant_redeemed ON restaurant_redeemed.id=pc.redeemed_restaurant_order_id
     WHERE p.promo_type='voucher_claim' AND p.is_active=1
       AND (p.valid_from IS NULL OR p.valid_from<=?)
       AND (p.valid_until IS NULL OR p.valid_until>=?)
       AND (pc.id IS NOT NULL OR p.audience='all_users' OR ?=1)
     ORDER BY p.valid_until IS NULL, p.valid_until, p.id DESC"
);
$voucherQuery->execute([(int)$user['id'], $today, $today, $guestIsNew ? 1 : 0]);
$vouchers = $voucherQuery->fetchAll();
$vouchersByAudience = ['new_users' => [], 'all_users' => []];
foreach ($vouchers as $voucher) {
    if (!array_key_exists($voucher['audience'], $vouchersByAudience)) {
        throw new UnexpectedValueException('Promo voucher has an unknown audience.');
    }
    $vouchersByAudience[$voucher['audience']][] = $voucher;
}

$roomBookingsQuery = $pdo->prepare(
    "SELECT b.invoice_number, COALESCE(NULLIF(b.room_name_snapshot, ''), p.title) AS room_name,
            b.checkin, b.checkout, b.room_count, b.guests, b.room_preference, b.bed_preference, b.extra_bed, b.special_requests,
            b.include_breakfast, b.transport_addon,
            b.transport_capacity, b.transport_pickup_name, b.transport_pickup_address, b.transport_pickup_time, b.transport_maps_pin,
            b.promo_code_snapshot,
            b.amount, b.currency, b.payment_status, b.booking_status,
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
$guestPageTitle = guest_auth_translate('title_profile');
$guestBodyClass = $guestProfileDrawer ? 'guest-profile-drawer-page' : '';
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card guest-account-shell-wide" aria-labelledby="guestProfileTitle">
  <div class="guest-profile-heading">
    <div>
      <p class="guest-account-kicker"><?=h(guest_auth_translate('kicker'))?></p>
      <h1 id="guestProfileTitle"><?=h(guest_auth_translate('profile_heading'))?></h1>
    </div>
  </div>
  <nav class="guest-profile-nav" role="tablist" aria-label="<?=h(guest_auth_translate('title_profile'))?>">
    <a id="guest-profile-tab" class="is-active" role="tab" href="#guest-profile" aria-controls="guest-profile" aria-selected="true" tabindex="0"><?=h(guest_auth_translate('profile_tab'))?></a>
    <a id="guest-bookings-tab" role="tab" href="#guest-bookings" aria-controls="guest-bookings" aria-selected="false" tabindex="-1"><?=h(guest_auth_translate('booking_tab'))?></a>
    <a id="guest-vouchers-tab" role="tab" href="#guest-vouchers" aria-controls="guest-vouchers" aria-selected="false" tabindex="-1"><?=h(guest_auth_translate('vouchers_tab'))?></a>
  </nav>
  <?php if ($error !== ''): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
  <?php if ($success !== ''): ?><p class="guest-account-message guest-account-success" role="status"><?=h($success)?></p><?php endif; ?>
  <div id="guest-profile" class="guest-profile-panel" role="tabpanel" aria-labelledby="guest-profile-tab" tabindex="0">
    <section class="guest-profile-summary" id="guestProfileSummary"<?=$error !== '' ? ' hidden' : ''?>>
      <div class="guest-profile-summary-avatar">
        <?php if (($summaryAvatarSrc = guest_auth_avatar_src($user['avatar_path'] ?? null)) !== null): ?>
          <img src="<?=h($summaryAvatarSrc)?>" alt="">
        <?php else: ?>
          <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25"/><circle cx="12" cy="9" r="3.1"/><path d="M5.8 18.7c.8-2.8 3-4.2 6.2-4.2s5.4 1.4 6.2 4.2"/></svg>
        <?php endif; ?>
      </div>
      <div class="guest-profile-summary-details">
        <h2><?=h($user['full_name'])?></h2>
        <p><?=h($user['email'])?></p>
        <p><?=h($user['phone'])?></p>
        <?php if (trim((string)($user['address'] ?? '')) !== ''): ?><p><?=h($user['address'])?></p><?php endif; ?>
      </div>
      <button class="button guest-profile-edit-button" type="button" data-profile-edit-open><?=h(guest_auth_translate('edit_profile'))?></button>
    </section>
  <form id="guestProfileEditForm" class="guest-account-form guest-profile-form" method="post" enctype="multipart/form-data" action="guest-profile.php<?=$guestProfileDrawer ? '?drawer=1' : ''?>#guest-profile" data-avatar-size-error="<?=h(guest_auth_translate('avatar_size_error'))?>" data-avatar-invalid-error="<?=h(guest_auth_translate('avatar_invalid_error'))?>" data-avatar-crop-error="<?=h(guest_auth_translate('avatar_crop_required'))?>" data-crop-library-error="<?=h(guest_auth_translate('avatar_crop_library_error'))?>" data-avatar-ready-message="<?=h(guest_auth_translate('avatar_crop_ready'))?>"<?=$error === '' ? ' hidden' : ''?>>
    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
    <input type="hidden" name="action" value="update_profile">
    <input id="guestAvatarCropped" type="hidden" name="avatar_cropped" value="0">
    <div class="guest-profile-avatar-field">
      <label for="guestAvatar"><?=h(guest_auth_translate('profile_photo'))?></label>
      <div class="guest-profile-avatar-control">
        <div class="guest-profile-avatar-preview" id="guestAvatarPreview">
          <?php if (($avatarSrc = guest_auth_avatar_src($user['avatar_path'] ?? null)) !== null): ?>
            <img src="<?=h($avatarSrc)?>" alt="<?=h($user['full_name'])?>">
          <?php else: ?>
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="9.25"/><circle cx="12" cy="9" r="3.1"/><path d="M5.8 18.7c.8-2.8 3-4.2 6.2-4.2s5.4 1.4 6.2 4.2"/></svg>
          <?php endif; ?>
        </div>
        <div class="guest-profile-avatar-input">
          <input id="guestAvatar" type="file" name="avatar_file" accept="image/jpeg,image/png,image/webp">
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
    <label class="guest-phone-field"><?=h(guest_auth_translate('phone'))?>
      <span class="guest-phone-controls">
        <select id="guestPhoneCountry" name="phone_country_code" autocomplete="tel-country-code" aria-label="<?=h(guest_auth_translate('phone_country_code'))?>" required>
          <?php foreach (guest_auth_phone_countries() as $dialCode => $countryName): ?>
            <option value="<?=h($dialCode)?>" <?=$values['phone_country_code'] === $dialCode ? 'selected' : ''?>><?=h($countryName)?> (<?=h($dialCode)?>)</option>
          <?php endforeach; ?>
        </select>
        <input id="guestPhone" type="tel" name="phone_local" value="<?=h($values['phone_local'])?>" maxlength="34" autocomplete="tel-national" aria-label="<?=h(guest_auth_translate('phone'))?>" placeholder="<?=h(guest_auth_translate('phone_placeholder'))?>" required>
      </span>
    </label>
    <label for="guestAddress"><?=h(guest_auth_translate('address'))?> <span>(<?=h(guest_auth_translate('optional'))?>)</span>
      <textarea id="guestAddress" name="address" maxlength="255" autocomplete="street-address"><?=h($values['address'])?></textarea>
    </label>
    <div class="guest-profile-password-fields">
      <p><?=h(guest_auth_translate('password_change_help'))?></p>
      <label for="guestCurrentPassword"><?=h(guest_auth_translate('current_password'))?>
        <span class="guest-password-control">
          <input id="guestCurrentPassword" type="password" name="current_password" maxlength="72" autocomplete="current-password">
          <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestCurrentPassword" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
        </span>
      </label>
      <label for="guestNewPassword"><?=h(guest_auth_translate('password_rule'))?>
        <span class="guest-password-control">
          <input id="guestNewPassword" type="password" name="new_password" minlength="12" maxlength="72" autocomplete="new-password">
          <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestNewPassword" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
        </span>
      </label>
      <label for="guestPasswordConfirmation"><?=h(guest_auth_translate('password_repeat'))?>
        <span class="guest-password-control">
          <input id="guestPasswordConfirmation" type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password">
          <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestPasswordConfirmation" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
        </span>
      </label>
    </div>
    <div class="guest-profile-form-actions">
      <button class="button" type="submit"><?=h(guest_auth_translate('save_profile'))?></button>
      <button class="guest-profile-edit-cancel" type="button" data-profile-edit-cancel><?=h(guest_auth_translate('cancel_edit'))?></button>
    </div>
  </form>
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
  </div>
  <section id="guest-vouchers" class="guest-profile-section" aria-labelledby="guest-vouchers-tab" role="tabpanel" tabindex="0">
    <h2 id="guestVouchersTitle"><?=h(guest_auth_translate('vouchers_tab'))?></h2>
    <p>Voucher yang diklaim tersimpan di akun ini dan hanya dapat digunakan satu kali. Redeem code dari media sosial dapat dimasukkan langsung saat reservasi.</p>
    <?php if ($vouchers === []): ?>
      <p>Belum ada Voucher Klaim yang tersedia.</p>
    <?php else: ?>
      <?php foreach ($vouchersByAudience as $audience => $audienceVouchers):
        if ($audienceVouchers === []) continue;
      ?>
        <div class="guest-voucher-group">
          <h3><?=$audience === 'new_users' ? 'Khusus user baru (akun dibuat dalam 30 hari terakhir)' : 'Untuk semua user'?></h3>
          <div class="room-booking-history">
          <?php foreach ($audienceVouchers as $voucher):
          $voucherClaimed = $voucher['claim_id'] !== null;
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
          <article class="room-booking-history-item">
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
                <span class="room-booking-history-status">Diklaim</span>
                <a href="<?=h($voucherUseUrl)?>"<?=$guestNavigationTarget?>><?= $voucher['applies_to']==='restaurant' ? 'Gunakan di restoran' : 'Gunakan saat reservasi' ?></a>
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
        ?>
          <article class="room-booking-history-item">
            <div>
              <strong><?=h($roomBooking['room_name'] ?: 'Kamar')?></strong>
              <span><?=h($roomBooking['checkin'])?> – <?=h($roomBooking['checkout'])?> · <?=h($roomBooking['room_count'])?> kamar · <?=h($roomBooking['guests'])?> tamu</span>
              <span><?= (int)$roomBooking['include_breakfast'] === 1 ? 'Include Breakfast' : 'Room Only' ?><?= (int)$roomBooking['transport_addon'] === 1 ? (maxone_room_transport_has_pickup_details($roomBooking) ? ' · Penjemputan ke hotel' : ' · Antar-jemput pulang-pergi') : '' ?><?= $roomBooking['promo_code_snapshot'] ? ' · Promo '.h($roomBooking['promo_code_snapshot']) : '' ?></span>
              <?php if ((int)$roomBooking['transport_addon'] === 1 && maxone_room_transport_has_pickup_details($roomBooking)): ?><span>Nama: <?=h($roomBooking['transport_pickup_name'])?><?= (int)($roomBooking['transport_capacity'] ?? 0) > 0 ? ' · Mobil maks. '.(int)$roomBooking['transport_capacity'].' orang' : '' ?> · <?=h((new DateTimeImmutable($roomBooking['checkin']))->format('d/m/Y'))?> pukul <?=h(substr((string)$roomBooking['transport_pickup_time'], 0, 5))?> · <?=h($roomBooking['transport_pickup_address'])?></span><?php endif; ?>
              <span>Bed: <?=h(maxone_room_bed_preference_label($roomBooking['bed_preference'] !== null ? (string)$roomBooking['bed_preference'] : null))?></span>
              <?php if ((int)$roomBooking['extra_bed'] === 1): ?><span>Extra bed · <?=h($roomBooking['room_count'])?> kamar</span><?php endif; ?>
              <span>Preferensi: <?= $roomBooking['room_preference'] === 'smoking' ? 'Smoking' : 'Non-Smoking' ?></span>
              <?php if ($roomBooking['special_requests']): ?><span>Permintaan khusus: <?=h($roomBooking['special_requests'])?></span><?php endif; ?>
              <span>Invoice <?=h($roomBooking['invoice_number'])?></span>
            </div>
            <div class="room-booking-history-meta">
              <strong>Rp <?=number_format((int)$roomBooking['amount'], 0, ',', '.')?></strong>
              <span class="room-booking-history-status"><?=$bookingPaid ? 'Lunas' : h($roomPaymentStatusLabels[$roomBooking['payment_status']] ?? 'Status tidak tersedia')?></span>
              <?php if ($bookingPaid): ?>
                <a href="room-booking-bill.php?invoice=<?=rawurlencode($roomBooking['invoice_number'])?>"<?=$guestNavigationTarget?>>Lihat / cetak bill</a>
              <?php elseif ($roomBooking['payment_status'] === 'pending' && $roomBooking['payment_provider'] === 'simulation'): ?>
                <a href="room-test-payment.php?invoice=<?=rawurlencode($roomBooking['invoice_number'])?>"<?=$guestNavigationTarget?>>Lanjutkan simulasi lokal</a>
              <?php elseif ($roomBooking['payment_status'] === 'pending'): ?>
                <a href="room-payment-status.php?invoice=<?=rawurlencode($roomBooking['invoice_number'])?>"<?=$guestNavigationTarget?>>Cek status pembayaran</a>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <div class="guest-profile-actions">
    <form class="guest-logout-form" method="post" action="guest-logout.php"<?=$guestNavigationTarget?>>
      <input type="hidden" name="csrf" value="<?=h(csrf())?>">
      <button class="guest-logout-button" type="submit"><?=h(guest_auth_translate('logout'))?></button>
    </form>
  </div>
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
</script>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
