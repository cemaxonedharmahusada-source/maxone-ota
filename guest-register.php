<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/guest-auth.php';
guest_auth_no_store();

if (guest_auth_current_user($pdo) !== null) {
    header('Location: guest-profile.php');
    exit;
}

$error = '';
$values = [
    'full_name' => '',
    'email' => '',
    'phone_country_code' => '+62',
    'phone_local' => '',
    'address' => '',
];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    guest_auth_check_csrf();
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
    if ($error === '' && (guest_auth_text_length($password) < 12 || strlen($password) > 72)) {
        $error = guest_auth_translate('error_password');
    }
    if ($error === '' && !hash_equals($password, $passwordConfirmation)) {
        $error = guest_auth_translate('error_password_confirm');
    }

    if ($error === '') {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        try {
            $statement = $pdo->prepare(
                'INSERT INTO guest_accounts (full_name, email, phone, address, password_hash) VALUES (?, ?, ?, ?, ?)'
            );
            $statement->execute([
                $values['full_name'],
                $values['email'],
                $phone,
                $values['address'] !== '' ? $values['address'] : null,
                $passwordHash,
            ]);
            session_regenerate_id(true);
            $_SESSION['guest_id'] = (int) $pdo->lastInsertId();
            $_SESSION['guest_success_notice'] = guest_auth_translate('register_success');
            header('Location: guest-profile.php');
            exit;
        } catch (PDOException $exception) {
            if (($exception->errorInfo[0] ?? '') !== '23000') {
                throw $exception;
            }
            $error = guest_auth_translate('error_register_duplicate');
        }
    }
}

$guestPageTitle = guest_auth_translate('title_register');
include __DIR__ . '/includes/guest-page-header.php';
?>
<section class="guest-account-card" aria-labelledby="guestRegisterTitle">
  <p class="guest-account-kicker"><?=h(guest_auth_translate('kicker'))?></p>
  <h1 id="guestRegisterTitle"><?=h(guest_auth_translate('register_heading'))?></h1>
  <p class="guest-account-intro"><?=h(guest_auth_translate('register_intro'))?></p>
  <?php if ($error !== ''): ?><p class="guest-account-message" role="alert"><?=h($error)?></p><?php endif; ?>
  <form class="guest-account-form" method="post" action="guest-register.php">
    <input type="hidden" name="csrf" value="<?=h(csrf())?>">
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
    <label for="guestPassword"><?=h(guest_auth_translate('password_rule'))?>
      <span class="guest-password-control">
        <input id="guestPassword" type="password" name="password" minlength="12" maxlength="72" autocomplete="new-password" required>
        <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestPassword" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
      </span>
    </label>
    <label for="guestPasswordConfirmation"><?=h(guest_auth_translate('password_repeat'))?>
      <span class="guest-password-control">
        <input id="guestPasswordConfirmation" type="password" name="password_confirmation" minlength="12" maxlength="72" autocomplete="new-password" required>
        <button class="guest-password-toggle" type="button" data-password-toggle aria-controls="guestPasswordConfirmation" aria-pressed="false" data-show-label="<?=h(guest_auth_translate('show_password'))?>" data-hide-label="<?=h(guest_auth_translate('hide_password'))?>" aria-label="<?=h(guest_auth_translate('show_password'))?>"><?=h(guest_auth_translate('show_password'))?></button>
      </span>
    </label>
    <button class="button" type="submit"><?=h(guest_auth_translate('register_submit'))?></button>
  </form>
  <p class="guest-account-links"><?=h(guest_auth_translate('existing_question'))?> <a href="guest-login.php"><?=h(guest_auth_translate('login_link'))?></a></p>
</section>
<?php include __DIR__ . '/includes/guest-page-footer.php'; ?>
