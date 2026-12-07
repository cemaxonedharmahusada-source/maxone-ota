<?php
$loaderVariant = $pageLoaderVariant ?? 'admin-content';
if (!in_array($loaderVariant, ['landing', 'dashboard', 'admin-content', 'admin-login'], true)) {
    $loaderVariant = 'admin-content';
}
?>
<div class="page-loader page-loader--<?=htmlspecialchars($loaderVariant, ENT_QUOTES, 'UTF-8')?>" data-page-loader aria-hidden="true">
  <?php if ($loaderVariant === 'landing'): ?>
    <div class="loader-landing-header">
      <span class="page-skeleton loader-brand"></span>
      <div class="loader-landing-nav">
        <span class="page-skeleton"></span><span class="page-skeleton"></span><span class="page-skeleton"></span><span class="page-skeleton"></span>
      </div>
      <span class="page-skeleton loader-header-button<?=!empty($guestAccount)?' loader-profile-button':''?>"></span>
      <span class="page-skeleton loader-header-button loader-language"></span>
    </div>
    <div class="loader-landing-hero">
      <div class="loader-landing-copy">
        <span class="page-skeleton loader-eyebrow"></span>
        <span class="page-skeleton loader-hero-title"></span>
        <span class="page-skeleton loader-hero-title loader-hero-title-short"></span>
        <span class="page-skeleton loader-hero-text"></span>
        <span class="page-skeleton loader-hero-text loader-hero-text-short"></span>
        <div class="loader-hero-actions"><span class="page-skeleton"></span><span class="page-skeleton"></span></div>
      </div>
    </div>
    <div class="loader-landing-booking">
      <span class="page-skeleton"></span><span class="page-skeleton"></span><span class="page-skeleton"></span><span class="page-skeleton"></span><span class="page-skeleton loader-booking-submit"></span>
    </div>
    <div class="loader-landing-section">
      <div class="loader-section-heading"><span class="page-skeleton"></span><span class="page-skeleton"></span></div>
      <div class="loader-landing-cards"><span class="page-skeleton"></span><span class="page-skeleton"></span><span class="page-skeleton"></span></div>
    </div>
  <?php elseif ($loaderVariant === 'admin-login'): ?>
    <div class="loader-login-card">
      <div class="loader-login-intro">
        <span class="page-skeleton loader-login-mark"></span>
        <span class="page-skeleton loader-login-heading"></span>
        <span class="page-skeleton loader-login-copy"></span>
        <span class="page-skeleton loader-login-copy loader-login-copy-short"></span>
      </div>
      <div class="loader-login-form">
        <span class="page-skeleton loader-login-title"></span>
        <span class="page-skeleton loader-login-label"></span>
        <span class="page-skeleton loader-login-input"></span>
        <span class="page-skeleton loader-login-label"></span>
        <span class="page-skeleton loader-login-input"></span>
        <span class="page-skeleton loader-login-submit"></span>
      </div>
    </div>
  <?php else: ?>
    <div class="loader-admin-topbar">
      <span class="page-skeleton loader-admin-menu"></span>
      <span class="page-skeleton loader-admin-link"></span>
      <span class="page-skeleton loader-admin-link"></span>
    </div>
    <div class="loader-admin-sidebar">
      <span class="page-skeleton loader-admin-brand"></span>
      <?php for ($i = 0; $i < 6; $i++): ?>
        <span class="page-skeleton loader-admin-nav"></span>
      <?php endfor; ?>
    </div>
    <main class="loader-admin-content">
      <div class="loader-admin-heading">
        <span class="page-skeleton loader-admin-title"></span>
        <span class="page-skeleton loader-admin-subtitle"></span>
      </div>
      <?php if ($loaderVariant === 'dashboard'): ?>
        <div class="page-skeleton loader-dashboard-welcome"></div>
        <div class="loader-dashboard-cards">
          <?php for ($i = 0; $i < 4; $i++): ?>
            <div class="page-skeleton"></div>
          <?php endfor; ?>
        </div>
      <?php else: ?>
        <div class="loader-admin-panels">
          <div class="page-skeleton loader-admin-panel"></div>
          <div class="page-skeleton loader-admin-panel loader-admin-panel-secondary"></div>
        </div>
      <?php endif; ?>
    </main>
  <?php endif; ?>
</div>
<script>
(() => {
  const loader = document.querySelector('[data-page-loader]');
  if (!loader) return;
  const startedAt = performance.now();
  let dismissScheduled = false;
  const dismiss = () => {
    if (dismissScheduled || !loader.isConnected) return;
    dismissScheduled = true;
    window.setTimeout(() => {
      loader.classList.add('page-loader--hidden');
      window.setTimeout(() => {
        loader.remove();
        document.documentElement.classList.remove('has-page-loader');
      }, 350);
    }, Math.max(0, 280 - (performance.now() - startedAt)));
  };
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', dismiss, { once: true });
  } else {
    dismiss();
  }
  window.setTimeout(dismiss, 4000);
})();
</script>
