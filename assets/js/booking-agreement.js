(() => {
  const dialog = document.getElementById('bookingAgreementDialog');
  if (!(dialog instanceof HTMLDialogElement)) return;

  document.addEventListener('click', event => {
    const target = event.target;
    if (!(target instanceof Element)) return;
    const openButton = target.closest('[data-booking-agreement-open]');
    if (openButton) {
      event.preventDefault();
      if (!dialog.open) dialog.showModal();
      return;
    }
    if (target.closest('[data-booking-agreement-close]')) {
      dialog.close();
    }
  });

  dialog.addEventListener('click', event => {
    if (event.target === dialog) dialog.close();
  });
})();
