    </div>
  </main>
  <?php if (empty($guestProfileDrawer)): ?>
    <footer class="guest-account-footer">© <?=date('Y')?> MAXONE Hotel Dharmahusada</footer>
    <script>
      const guestThemeToggle=document.getElementById('guestThemeToggle');
      guestThemeToggle?.addEventListener('click',()=>{
        const dark=document.documentElement.dataset.theme!=='dark';
        if(dark)document.documentElement.dataset.theme='dark';
        else delete document.documentElement.dataset.theme;
        localStorage.setItem('maxone-theme',dark?'dark':'light');
      });
    </script>
  <?php endif; ?>
  <?php if (!empty($guestUseAvatarCropper)): ?><script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js" defer></script><?php endif; ?>
  <script src="assets/js/password-toggle.js" defer></script>
  <script src="assets/js/notifications.js?v=<?=filemtime(__DIR__ . '/../assets/js/notifications.js')?>" defer></script>
  <?php if (!empty($guestUseAvatarCropper)): ?><script src="assets/js/guest-profile.js?v=<?=filemtime(__DIR__ . '/../assets/js/guest-profile.js')?>" defer></script><?php endif; ?>
</body>
</html>
