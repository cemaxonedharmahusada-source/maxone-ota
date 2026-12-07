<?php
$settingsMenuPages = [
  'settings.php' => 'site',
  'account.php' => 'account',
  'payment-settings.php' => 'payment',
  'channel-settings.php' => 'channel',
];
$settingsMenuCurrent = basename($_SERVER['SCRIPT_NAME'] ?? '');
$activeSettingsMenu = $settingsMenuPages[$settingsMenuCurrent] ?? '';
?>
<li class="menu-item <?=$activeSettingsMenu !== '' ? 'active open' : ''?>">
  <a href="settings.php" class="menu-link menu-toggle">
    <i class="menu-icon icon-base bx bx-cog"></i><div>Pengaturan</div>
  </a>
  <ul class="menu-sub">
    <li class="menu-item <?=$activeSettingsMenu === 'site' ? 'active' : ''?>">
      <a href="settings.php" class="menu-link" <?=$activeSettingsMenu === 'site' ? 'aria-current="page"' : ''?>><i class="menu-icon icon-base bx bx-building-house"></i><div>Identitas & landing page</div></a>
    </li>
    <li class="menu-item <?=$activeSettingsMenu === 'account' ? 'active' : ''?>">
      <a href="account.php" class="menu-link" <?=$activeSettingsMenu === 'account' ? 'aria-current="page"' : ''?>><i class="menu-icon icon-base bx bx-user"></i><div>Akun admin</div></a>
    </li>
    <li class="menu-item <?=$activeSettingsMenu === 'payment' ? 'active' : ''?>">
      <a href="payment-settings.php" class="menu-link" <?=$activeSettingsMenu === 'payment' ? 'aria-current="page"' : ''?>><i class="menu-icon icon-base bx bx-credit-card"></i><div>Payment gateway</div></a>
    </li>
    <li class="menu-item <?=$activeSettingsMenu === 'channel' ? 'active' : ''?>">
      <a href="channel-settings.php" class="menu-link" <?=$activeSettingsMenu === 'channel' ? 'aria-current="page"' : ''?>><i class="menu-icon icon-base bx bx-link-alt"></i><div>Integrasi D-EDGE</div></a>
    </li>
  </ul>
</li>
