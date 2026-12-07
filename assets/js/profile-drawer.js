(() => {
  const backdrop = document.getElementById('guestProfileDrawer');
  const frame = document.getElementById('guestProfileDrawerFrame');
  const panel = backdrop?.querySelector('.profile-drawer');
  const backButton = document.getElementById('guestProfileDrawerBack');
  const closeButton = document.getElementById('guestProfileDrawerClose');
  if (!backdrop || !frame || !panel || !backButton || !closeButton) return;

  let returnFocus = null;
  let closeTimer = 0;

  const openDrawer = trigger => {
    window.clearTimeout(closeTimer);
    returnFocus = trigger;
    const target = new URL(trigger.href, window.location.href);
    const targetHash = target.hash;
    const frameUrl = `guest-profile.php?drawer=1${targetHash}`;
    if (frame.getAttribute('src') !== frameUrl) frame.src = frameUrl;
    backdrop.hidden = false;
    backdrop.setAttribute('aria-hidden', 'false');
    document.body.classList.add('profile-drawer-open');
    window.requestAnimationFrame(() => {
      backdrop.classList.add('is-open');
      window.setTimeout(() => backButton.focus(), 80);
    });
  };

  const closeDrawer = () => {
    if (backdrop.hidden) return;
    backdrop.classList.remove('is-open');
    backdrop.setAttribute('aria-hidden', 'true');
    document.body.classList.remove('profile-drawer-open');
    closeTimer = window.setTimeout(() => {
      backdrop.hidden = true;
      if (returnFocus?.isConnected) returnFocus.focus();
    }, 350);
  };

  document.addEventListener('click', event => {
    const trigger = event.target.closest('[data-profile-drawer-trigger]');
    if (!trigger) return;
    event.preventDefault();
    openDrawer(trigger);
  });
  backButton.addEventListener('click', closeDrawer);
  closeButton.addEventListener('click', closeDrawer);
  backdrop.addEventListener('click', event => {
    if (event.target === backdrop) closeDrawer();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && !backdrop.hidden) {
      event.preventDefault();
      closeDrawer();
    }
  });
})();
