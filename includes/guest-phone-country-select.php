<?php
$phoneCountryCode = isset($phoneCountryCode) && is_string($phoneCountryCode)
    && array_key_exists($phoneCountryCode, guest_auth_phone_countries())
    ? $phoneCountryCode
    : '+62';
$phoneCountrySelectId = isset($phoneCountrySelectId) && is_string($phoneCountrySelectId)
    ? $phoneCountrySelectId
    : 'guestPhoneCountry';
$phoneCountryMenuId = $phoneCountrySelectId . 'Menu';
?>
<span class="guest-phone-country-select" data-phone-country>
  <input id="<?=h($phoneCountrySelectId)?>" type="hidden" name="phone_country_code" value="<?=h($phoneCountryCode)?>" data-phone-country-value>
  <button class="guest-phone-country-toggle" type="button" aria-label="<?=h(guest_auth_translate('phone_country_code') . ' ' . $phoneCountryCode)?>" aria-haspopup="menu" aria-expanded="false" aria-controls="<?=h($phoneCountryMenuId)?>" data-phone-country-toggle data-phone-country-label="<?=h(guest_auth_translate('phone_country_code'))?>"><?=h($phoneCountryCode)?></button>
  <span class="guest-phone-country-menu" id="<?=h($phoneCountryMenuId)?>" role="menu" hidden data-phone-country-menu>
    <?php foreach (guest_auth_phone_countries() as $dialCode => $countryName): ?>
      <button class="guest-phone-country-option" type="button" role="menuitemradio" aria-checked="<?=$phoneCountryCode === $dialCode ? 'true' : 'false'?>" data-phone-country-option="<?=h($dialCode)?>"><?=h($countryName)?> (<?=h($dialCode)?>)</button>
    <?php endforeach; ?>
  </span>
</span>
