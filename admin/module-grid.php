<nav class="admin-module-grid" aria-label="Modul administrasi">
  <?php foreach ($adminModules as $module): ?>
    <?php if (isset($module['url'])): ?>
    <a class="admin-module-card" href="<?=h($module['url'])?>" data-permission-code="<?=h($module['permission_code'])?>">
      <span class="admin-module-icon" aria-hidden="true"><i class="<?=h($module['icon_family'] ?? 'fas')?> <?=h($module['icon'])?>"></i></span>
      <span class="admin-module-label"><?=h($module['label'])?></span>
      <?php if (isset($module['summary'])): ?><span class="admin-module-summary"><?=h($module['summary'])?></span><?php endif; ?>
      <span class="admin-module-code" aria-label="Kode akses <?=h($module['permission_code'])?>"><?=h($module['permission_code'])?></span>
    </a>
    <?php else: ?>
    <div class="admin-module-card admin-module-card-disabled" data-permission-code="<?=h($module['permission_code'])?>" aria-disabled="true">
      <span class="admin-module-icon" aria-hidden="true"><i class="<?=h($module['icon_family'] ?? 'fas')?> <?=h($module['icon'])?>"></i></span>
      <span class="admin-module-label"><?=h($module['label'])?></span>
      <span class="admin-module-summary"><?=h($module['summary'])?></span>
      <span class="admin-module-code" aria-label="Kode akses <?=h($module['permission_code'])?>"><?=h($module['permission_code'])?></span>
    </div>
    <?php endif; ?>
  <?php endforeach; ?>
</nav>
