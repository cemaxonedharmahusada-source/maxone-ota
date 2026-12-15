document.addEventListener('click', event => {
  if (!(event.target instanceof Element)) return;

  const button = event.target.closest('[data-password-toggle]');
  if (!button) return;

  const inputId = button.getAttribute('aria-controls');
  const input = inputId ? document.getElementById(inputId) : null;
  if (!(input instanceof HTMLInputElement)) return;

  const isVisible = input.type === 'password';
  input.type = isVisible ? 'text' : 'password';
  button.setAttribute('aria-pressed', String(isVisible));
  button.setAttribute('aria-label', isVisible ? button.dataset.hideLabel : button.dataset.showLabel);
  button.textContent = isVisible ? button.dataset.hideLabel : button.dataset.showLabel;
}, true);
