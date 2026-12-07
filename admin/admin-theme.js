(function () {
  const storageKey = 'maxone-admin-theme';
  const theme = window.localStorage.getItem(storageKey) === 'dark' ? 'dark' : 'light';
  const root = document.documentElement;
  root.setAttribute('data-bs-theme', theme);

  document.addEventListener('DOMContentLoaded', function () {
    const toggle = document.getElementById('adminThemeToggle');
    if (!toggle) return;

    const updateToggle = function () {
      const isDark = root.getAttribute('data-bs-theme') === 'dark';
      const icon = toggle.querySelector('i');
      toggle.setAttribute('aria-label', isDark ? 'Ganti ke tema terang' : 'Ganti ke tema gelap');
      if (icon) {
        icon.classList.toggle('bx-moon', !isDark);
        icon.classList.toggle('bx-sun', isDark);
      }
    };

    updateToggle();
    toggle.addEventListener('click', function () {
      const nextTheme = root.getAttribute('data-bs-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-bs-theme', nextTheme);
      window.localStorage.setItem(storageKey, nextTheme);
      updateToggle();
    });
  });
})();
