(() => {
  const banner = document.querySelector('[data-room-pending-payment]');
  if (!banner) return;

  const payButton = banner.querySelector('[data-room-pending-pay]');
  const cancelButton = banner.querySelector('[data-room-pending-cancel]');
  const closeButton = banner.querySelector('[data-room-pending-close]');
  const detailsLink = banner.querySelector('[data-room-pending-details]');
  const agreement = banner.querySelector('[data-room-pending-agreement]');
  const countdown = banner.querySelector('[data-room-pending-countdown]');
  const message = banner.querySelector('[data-room-pending-message]');
  const strings = {
    countdown: banner.dataset.countdownTemplate,
    expired: banner.dataset.expiredMessage,
    checking: banner.dataset.checkingMessage,
    canceling: banner.dataset.cancelingMessage,
    cancelled: banner.dataset.cancelledMessage,
    error: banner.dataset.errorMessage,
    paid: banner.dataset.paidMessage,
    expiredNotice: banner.dataset.expiredNotice
  };
  const endpoint = 'api/room-pending-checkout.php';
  const statusEndpoint = 'api/room-booking-status.php';
  const csrfToken = banner.dataset.csrf || '';
  let booking = null;
  let expiryTimer = 0;
  let busy = false;
  let loading = false;
  let refreshAfterLoad = false;

  const updatePayButton = () => {
    const active = booking && Date.parse(booking.payment_expires_at) > Date.now();
    payButton.disabled = busy || !agreement.checked || !active;
  };
  const showMessage = text => {
    message.textContent = text;
    message.hidden = text === '';
  };
  const showNotice = text => {
    const notice = document.createElement('p');
    notice.className = 'room-pending-payment-toast';
    notice.setAttribute('role', 'status');
    notice.textContent = text;
    document.body.append(notice);
    window.setTimeout(() => notice.remove(), 8000);
  };
  const closeBanner = () => {
    if (expiryTimer) window.clearInterval(expiryTimer);
    expiryTimer = 0;
    banner.hidden = true;
    banner.classList.remove('is-visible');
    booking = null;
  };
  const renderCountdown = () => {
    if (!booking) return;
    const remaining = Date.parse(booking.payment_expires_at) - Date.now();
    if (!Number.isFinite(remaining) || remaining <= 0) {
      countdown.textContent = strings.expired;
      updatePayButton();
      cancelButton.disabled = true;
      if (expiryTimer) window.clearInterval(expiryTimer);
      expiryTimer = 0;
      window.setTimeout(() => {
        closeBanner();
        showNotice(strings.expiredNotice);
      }, 1800);
      return;
    }
    const minutes = Math.floor(remaining / 60000);
    const seconds = Math.floor((remaining % 60000) / 1000);
    countdown.textContent = strings.countdown.replace(
      '{time}',
      `${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`
    );
  };
  const openBanner = data => {
    booking = data;
    busy = false;
    agreement.checked = false;
    updatePayButton();
    cancelButton.disabled = false;
    detailsLink.href = `room-payment-status.php?invoice=${encodeURIComponent(data.invoice)}`;
    banner.querySelector('[data-room-pending-room]').textContent = data.room_name;
    banner.querySelector('[data-room-pending-invoice]').textContent = data.invoice;
    showMessage('');
    banner.hidden = false;
    window.requestAnimationFrame(() => banner.classList.add('is-visible'));
    renderCountdown();
    if (expiryTimer) window.clearInterval(expiryTimer);
    if (Date.parse(data.payment_expires_at) > Date.now()) {
      expiryTimer = window.setInterval(renderCountdown, 1000);
    }
  };
  const loadBooking = async (force = false) => {
    if (loading) {
      if (force) refreshAfterLoad = true;
      return;
    }
    if (booking && !force) return;
    if (force) closeBanner();
    loading = true;
    try {
      const invoice = banner.dataset.invoice.trim();
      const url = invoice ? `${endpoint}?invoice=${encodeURIComponent(invoice)}` : endpoint;
      const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' }
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) {
        if (response.status !== 401) throw new Error(strings.error);
        return;
      }
      if (result.booking) openBanner(result.booking);
    } catch (error) {
      console.error('Unable to load pending room payment.', error);
    } finally {
      loading = false;
      if (refreshAfterLoad) {
        refreshAfterLoad = false;
        void loadBooking(true);
      }
    }
  };
  const setBusy = value => {
    busy = value;
    updatePayButton();
    cancelButton.disabled = value;
  };
  closeButton.addEventListener('click', closeBanner);
  agreement.addEventListener('change', updatePayButton);
  payButton.addEventListener('click', async () => {
    if (!booking || busy || !agreement.checked) return;
    setBusy(true);
    showMessage(strings.checking);
    try {
      const response = await fetch(statusEndpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({ invoice: booking.invoice })
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) throw new Error(strings.error);
      if (result.payment_status === 'paid' && result.booking_status === 'confirmed' && result.bill_url) {
        window.location.assign(result.bill_url);
        return;
      }
      if (result.payment_status === 'paid' || result.cancellation_status === 'cancelled'
          || ['failed', 'expired', 'refunded'].includes(result.payment_status)) {
        closeBanner();
        showNotice(result.payment_status === 'paid' ? strings.paid : strings.expiredNotice);
        return;
      }
      if (!['pending', 'unknown'].includes(result.payment_status)
          || result.booking_status !== 'pending'
          || !booking.payment_url
          || Date.parse(booking.payment_expires_at) <= Date.now()) {
        throw new Error(strings.error);
      }
      window.location.assign(booking.payment_url);
    } catch (error) {
      showMessage(error instanceof Error ? error.message : strings.error);
      setBusy(false);
    }
  });
  cancelButton.addEventListener('click', async () => {
    if (!booking || busy) return;
    setBusy(true);
    showMessage(strings.canceling);
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({ invoice: booking.invoice })
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true || result.cancelled !== true) {
        throw new Error(strings.error);
      }
      const cancelledInvoice = booking.invoice;
      closeBanner();
      showNotice(strings.cancelled);
      window.dispatchEvent(new CustomEvent('room-pending-payment-cancelled', {
        detail: { invoice: cancelledInvoice }
      }));
    } catch (error) {
      showMessage(error instanceof Error ? error.message : strings.error);
      setBusy(false);
    }
  });
  window.addEventListener('room-payment-status-updated', event => {
    const result = event.detail;
    if (!booking || result.invoice !== booking.invoice) return;
    if (result.cancellation_status === 'cancelled'
        || ['paid', 'failed', 'expired', 'refunded'].includes(result.payment_status)) {
      closeBanner();
    }
  });
  window.addEventListener('room-pending-payment-refresh', () => void loadBooking(true));
  window.addEventListener('pageshow', event => {
    if (event.persisted) void loadBooking(true);
  });
  void loadBooking();
})();
