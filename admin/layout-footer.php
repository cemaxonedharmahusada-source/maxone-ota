        </div>
        <footer class="content-footer footer bg-footer-theme">
          <div class="container-xxl d-flex flex-wrap justify-content-between py-2 flex-md-row flex-column">
            <div class="mb-2 mb-md-0">© <?=date('Y')?> MAXONE CMS · MAXONE Hotel Dharmahusada</div>
            <a href="../index.php" target="_blank" rel="noopener" class="footer-link">Kunjungi website</a>
          </div>
        </footer>
        <div class="content-backdrop fade"></div>
      </main>
    </div>
  </div>
<script src="<?=$sneatAssets?>vendor/js/bootstrap.js"></script>
<script src="../assets/js/notifications.js?v=<?=filemtime(__DIR__ . '/../assets/js/notifications.js')?>" defer></script>
<script src="../assets/js/password-toggle.js?v=<?=filemtime(__DIR__ . '/../assets/js/password-toggle.js')?>" defer></script>
<script>
document.querySelectorAll('[data-admin-back]').forEach(function (button) {
  button.addEventListener('click', function () {
    var previousPage;
    try {
      previousPage = new URL(document.referrer);
    } catch (error) {
      previousPage = null;
    }

    var adminBasePath = new URL('index.php', window.location.href).pathname.replace(/index\.php$/, '');
    if (previousPage
        && previousPage.origin === window.location.origin
        && previousPage.pathname.indexOf(adminBasePath) === 0
        && window.history.length > 1) {
      window.history.back();
      return;
    }
    window.location.assign('index.php');
  });
});
</script>
</body>
</html>
