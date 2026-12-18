(() => {
  const showAppToast = message => {
    const text = typeof message === 'string' ? message.trim() : '';
    if (!text) return;

    let stack = document.getElementById('appToastStack');
    const activeDialog = document.querySelector('dialog[open]');
    const host = activeDialog || document.body;
    if (!stack) {
      stack = document.createElement('div');
      stack.id = 'appToastStack';
      stack.className = 'app-toast-stack';
      stack.setAttribute('role', 'status');
      stack.setAttribute('aria-live', 'polite');
      stack.setAttribute('aria-relevant', 'additions');
      stack.setAttribute('aria-label', 'Notifikasi');
    }
    if (stack.parentElement !== host) host.append(stack);

    const toast = document.createElement('div');
    toast.className = 'app-toast';
    const messageElement = document.createElement('span');
    messageElement.className = 'app-toast-message';
    messageElement.textContent = text;
    const dismissButton = document.createElement('button');
    dismissButton.className = 'app-toast-dismiss';
    dismissButton.type = 'button';
    dismissButton.setAttribute('aria-label', 'Tutup notifikasi');
    dismissButton.textContent = '×';
    toast.append(messageElement, dismissButton);
    stack.append(toast);

    const dismiss = () => {
      toast.classList.remove('is-visible');
      window.setTimeout(() => toast.remove(), 250);
    };
    dismissButton.addEventListener('click', dismiss);
    window.requestAnimationFrame(() => toast.classList.add('is-visible'));
    window.setTimeout(dismiss, 6500);
    return toast;
  };

  window.showAppToast = showAppToast;

  document.querySelectorAll('[data-app-toast]').forEach(source => {
    showAppToast(source.dataset.appToast);
    source.remove();
  });

  const notifySuccessSources = root => {
    if (root instanceof Element && root.matches('.alert.alert-success, .guest-account-success, .room-document-paid')) {
      notifySuccessSource(root);
    }
    if (!root || typeof root.querySelectorAll !== 'function') return;
    root.querySelectorAll('.alert.alert-success, .guest-account-success, .room-document-paid').forEach(notifySuccessSource);
  };

  const notifySuccessSource = source => {
    if (source.dataset.appToastShown === 'true' || source.closest('[hidden],dialog[open]')) return;
    const message = source.textContent.trim();
    if (!message) return;
    source.dataset.appToastShown = 'true';
    source.hidden = true;
    showAppToast(message);
  };

  notifySuccessSources(document);
  if (document.body) {
    const observer = new MutationObserver(records => {
      records.forEach(record => {
        record.addedNodes.forEach(node => {
          if (node instanceof Element) notifySuccessSources(node);
        });
      });
    });
    observer.observe(document.body, { childList: true, subtree: true });
  }
})();
