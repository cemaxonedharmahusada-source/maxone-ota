(() => {
  const widgets = document.querySelectorAll('[data-phone-country]');

  widgets.forEach((widget) => {
    const toggle = widget.querySelector('[data-phone-country-toggle]');
    const menu = widget.querySelector('[data-phone-country-menu]');
    const value = widget.querySelector('[data-phone-country-value]');
    const label = toggle?.dataset.phoneCountryLabel || '';
    const options = Array.from(widget.querySelectorAll('[data-phone-country-option]'));
    if (!(toggle instanceof HTMLButtonElement) || !(menu instanceof HTMLElement) || !(value instanceof HTMLInputElement)) return;

    const close = (returnFocus = false) => {
      menu.hidden = true;
      toggle.setAttribute('aria-expanded', 'false');
      if (returnFocus) toggle.focus();
    };
    const open = (focusSelected = false) => {
      menu.hidden = false;
      toggle.setAttribute('aria-expanded', 'true');
      if (focusSelected) {
        const selected = options.find((option) => option.getAttribute('aria-checked') === 'true');
        (selected || options[0])?.focus();
      }
    };

    toggle.addEventListener('click', () => {
      if (menu.hidden) open();
      else close();
    });
    toggle.addEventListener('keydown', (event) => {
      if (event.key === 'ArrowDown') {
        event.preventDefault();
        open(true);
      }
    });
    menu.addEventListener('keydown', (event) => {
      if (event.key === 'Escape') {
        event.preventDefault();
        close(true);
      } else if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
        event.preventDefault();
        const currentIndex = options.indexOf(document.activeElement);
        const direction = event.key === 'ArrowDown' ? 1 : -1;
        const nextIndex = (currentIndex + direction + options.length) % options.length;
        options[nextIndex]?.focus();
      }
    });
    options.forEach((option) => {
      option.addEventListener('click', () => {
        const dialCode = option.dataset.phoneCountryOption;
        if (!dialCode) return;
        value.value = dialCode;
        toggle.textContent = dialCode;
        toggle.setAttribute('aria-label', `${label} ${dialCode}`.trim());
        options.forEach((item) => item.setAttribute('aria-checked', item === option ? 'true' : 'false'));
        close(true);
      });
    });
    document.addEventListener('click', (event) => {
      if (!widget.contains(event.target)) close();
    });
  });
})();
