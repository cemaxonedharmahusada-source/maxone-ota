(() => {
  const panel = document.querySelector('[data-restaurant-pending-payment]');
  if (!panel) return;

  const countdown = panel.querySelector('[data-restaurant-pending-countdown]');
  const total = panel.querySelector('[data-restaurant-pending-total]');
  const invoice = panel.querySelector('[data-restaurant-pending-invoice]');
  const items = panel.querySelector('[data-restaurant-pending-items]');
  const message = panel.querySelector('[data-restaurant-pending-message]');
  const agreement = panel.querySelector('[data-restaurant-pending-agreement]');
  const resumeButton = panel.querySelector('[data-restaurant-pending-resume]');
  const statusLink = panel.querySelector('[data-restaurant-pending-status]');
  const cancelButton = panel.querySelector('[data-restaurant-pending-cancel]');
  const csrfToken = panel.dataset.csrf || document.querySelector('meta[name="csrf-token"]')?.content || '';
  const endpoint = 'api/restaurant-pending-checkout.php';
  const statusEndpoint = 'api/restaurant-payment-status.php';
  let currentOrder = null;
  let countdownTimer = null;
  let requestInProgress = false;
  let loading = false;
  let refreshAfterLoad = false;
  let lastNotifiedInvoice = '';

  const formatRupiah = value => `Rp ${Math.max(0, Number(value) || 0).toLocaleString('id-ID')}`;

  const showNotice = text => {
    const notice = document.createElement('p');
    notice.className = 'restaurant-pending-payment-toast';
    notice.setAttribute('role', 'status');
    notice.textContent = text;
    document.body.append(notice);
    window.setTimeout(() => notice.remove(), 8000);
  };

  const stopCountdown = () => {
    if (countdownTimer !== null) {
      window.clearInterval(countdownTimer);
      countdownTimer = null;
    }
  };

  const updateResumeButton = () => {
    const expiresAt = Date.parse(currentOrder?.payment_expires_at || '');
    resumeButton.disabled = requestInProgress
      || !agreement.checked
      || !currentOrder?.can_resume
      || !Number.isFinite(expiresAt)
      || expiresAt <= Date.now();
    cancelButton.disabled = requestInProgress;
  };

  const closePanel = () => {
    stopCountdown();
    panel.hidden = true;
    panel.classList.remove('is-visible');
    currentOrder = null;
    agreement.checked = false;
  };

  const updateCountdown = () => {
    if (!currentOrder || !countdown) return;
    const expiresAt = Date.parse(currentOrder.payment_expires_at || '');
    if (!Number.isFinite(expiresAt)) {
      countdown.textContent = 'Waktu pembayaran belum tersedia';
      resumeButton.disabled = true;
      return;
    }

    const secondsLeft = Math.max(0, Math.ceil((expiresAt - Date.now()) / 1000));
    if (secondsLeft === 0) {
      countdown.textContent = 'Waktu pembayaran berakhir';
      resumeButton.disabled = true;
      cancelButton.hidden = true;
      message.textContent = 'Batas pembayaran berakhir. Periksa status pesanan sebelum mencoba membayar lagi.';
      stopCountdown();
      return;
    }

    const minutes = Math.floor(secondsLeft / 60);
    const seconds = String(secondsLeft % 60).padStart(2, '0');
    countdown.textContent = `Selesaikan dalam ${minutes}:${seconds}`;
    updateResumeButton();
  };

  const showLoadError = error => {
    console.error('Unable to load pending restaurant payment.', error);
    stopCountdown();
    currentOrder = null;
    panel.hidden = false;
    panel.classList.add('is-visible');
    message.textContent = 'Pesanan tertunda belum dapat dimuat. Muat ulang halaman atau hubungi hotel.';
    agreement.disabled = true;
    resumeButton.hidden = true;
    cancelButton.hidden = true;
    statusLink.hidden = true;
  };

  const loadPendingOrder = async (force = false) => {
    if (loading) {
      if (force) refreshAfterLoad = true;
      return;
    }
    if (currentOrder && !force) return;

    loading = true;
    try {
      const response = await fetch(endpoint, {
        credentials: 'same-origin',
        cache: 'no-store',
        headers: { Accept: 'application/json' }
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) throw new Error(result.code || 'pending_order_load_failed');
      if (!result.order) {
        closePanel();
        resumeButton.hidden = true;
        statusLink.hidden = true;
        cancelButton.hidden = true;
        agreement.disabled = false;
        lastNotifiedInvoice = '';
        return;
      }

      const order = result.order;
      if (typeof order !== 'object' || order === null) throw new Error('invalid_pending_restaurant_order');
      const statusUrl = new URL(order.status_url, window.location.href);
      if (statusUrl.origin !== window.location.origin) throw new Error('invalid_restaurant_status_url');

      const paymentUrl = typeof order.payment_url === 'string' ? new URL(order.payment_url) : null;
      const paymentUrlIsSafe = paymentUrl
        && paymentUrl.protocol === 'https:'
        && /(^|\.)doku\.com$/i.test(paymentUrl.hostname);
      if (order.payment_url && !paymentUrlIsSafe) throw new Error('invalid_restaurant_payment_url');

      currentOrder = {
        ...order,
        payment_url: paymentUrlIsSafe ? paymentUrl.href : '',
        can_resume: order.can_resume === true && paymentUrlIsSafe
      };
      invoice.textContent = String(order.invoice || '');
      total.textContent = formatRupiah(order.amount);
      statusLink.href = statusUrl.href;
      statusLink.hidden = false;

      items.replaceChildren();
      (Array.isArray(order.items) ? order.items : []).forEach(item => {
        const row = document.createElement('li');
        const name = document.createElement('span');
        name.textContent = `${String(item.name || 'Menu')} × ${Number(item.quantity) || 0}`;
        const amount = document.createElement('strong');
        amount.textContent = formatRupiah(item.line_total);
        row.append(name, amount);
        items.append(row);
      });

      agreement.checked = false;
      agreement.disabled = false;
      resumeButton.hidden = !currentOrder.can_resume;
      resumeButton.disabled = true;
      cancelButton.hidden = order.can_cancel !== true;

      if (order.payment_status === 'unknown' || !currentOrder.can_resume) {
        message.textContent = 'Ada pesanan restoran yang belum dibayar. Periksa statusnya sebelum membuat pembayaran baru.';
      } else {
        message.textContent = 'Pesanan belum dibayar. Setujui untuk memeriksa status dan melanjutkan pembayaran.';
      }

      panel.hidden = false;
      window.requestAnimationFrame(() => panel.classList.add('is-visible'));
      stopCountdown();
      updateCountdown();
      countdownTimer = window.setInterval(updateCountdown, 1000);

      if (lastNotifiedInvoice !== String(order.invoice || '')) {
        lastNotifiedInvoice = String(order.invoice || '');
        showNotice('Ada pesanan restoran yang belum dibayar. Periksa notifikasi untuk melanjutkan atau melihat statusnya.');
      }
    } catch (error) {
      showLoadError(error);
    } finally {
      loading = false;
      if (refreshAfterLoad) {
        refreshAfterLoad = false;
        void loadPendingOrder(true);
      }
    }
  };

  agreement.addEventListener('change', updateResumeButton);

  resumeButton.addEventListener('click', async () => {
    if (!currentOrder || requestInProgress || !agreement.checked || !currentOrder.can_resume) return;

    requestInProgress = true;
    updateResumeButton();
    message.textContent = 'Memeriksa status pembayaran sebelum melanjutkan...';
    try {
      const response = await fetch(statusEndpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({ invoice: currentOrder.invoice })
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true) {
        const errors = {
          payment_gateway_not_configured: 'Kredensial pembayaran belum tersedia. Hubungi hotel.',
          payment_gateway_unavailable: 'Layanan pembayaran sedang tidak tersedia. Coba lagi beberapa saat.',
          payment_status_provider_error: 'Status belum dapat diperiksa. Coba lagi beberapa saat.',
          status_check_rate_limited: 'Tunggu beberapa saat sebelum memeriksa status kembali.',
          manual_reconciliation_required: 'Status pembayaran perlu diperiksa oleh hotel.',
          sandbox_status_inquiry_only: 'Status pembayaran ini perlu diperiksa oleh hotel.',
          payment_schema_update_required: 'Layanan pembayaran sedang diperbarui. Coba lagi nanti.',
          status_reconciliation_failed: 'Status belum dapat disimpan. Coba lagi atau hubungi hotel.',
          invalid_request_token: 'Sesi halaman berakhir. Muat ulang halaman sebelum melanjutkan.',
          order_not_found: 'Pesanan tidak ditemukan. Periksa kembali status pesanan.'
        };
        throw new Error(errors[result.code] || 'Status pembayaran belum dapat diperiksa.');
      }

      if (result.payment_status === 'paid') {
        const receiptUrl = statusLink.href;
        closePanel();
        showNotice('Pembayaran restoran terkonfirmasi. Membuka struk pesanan.');
        window.location.assign(receiptUrl);
        return;
      }
      if (['failed', 'expired', 'voided', 'refunded'].includes(result.payment_status)
          || result.order_fulfillment_status === 'cancelled') {
        const statusMessage = result.payment_status === 'refunded'
          ? 'Status refund pesanan restoran tercatat.'
          : 'Pesanan restoran tidak lagi menunggu pembayaran.';
        closePanel();
        showNotice(statusMessage);
        void loadPendingOrder(true);
        return;
      }
      if (result.payment_status === 'pending'
          && result.order_fulfillment_status === 'pending'
          && Date.parse(currentOrder.payment_expires_at) > Date.now()
          && currentOrder.payment_url) {
        window.location.assign(currentOrder.payment_url);
        return;
      }

      message.textContent = 'Status pembayaran belum pasti. Periksa status pesanan sebelum mencoba pembayaran lagi.';
    } catch (error) {
      console.error('Unable to verify pending restaurant payment.', error);
      message.textContent = error instanceof Error
        ? error.message
        : 'Status pembayaran belum dapat diperiksa. Coba lagi beberapa saat.';
    } finally {
      requestInProgress = false;
      updateResumeButton();
    }
  });

  cancelButton.addEventListener('click', async () => {
    if (!currentOrder || requestInProgress) return;
    const confirmed = window.confirm(
      'Batalkan pesanan ini? Tautan pembayaran DOKU mungkin masih aktif sampai kedaluwarsa. Jika pembayaran masuk setelah pembatalan, hotel perlu memeriksanya dan mungkin memproses refund.'
    );
    if (!confirmed) return;

    requestInProgress = true;
    updateResumeButton();
    message.textContent = 'Membatalkan pesanan...';
    try {
      const response = await fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: {
          'Content-Type': 'application/json',
          Accept: 'application/json',
          'X-CSRF-Token': csrfToken
        },
        body: JSON.stringify({ invoice: currentOrder.invoice })
      });
      const result = await response.json();
      if (!response.ok || result.ok !== true || result.cancelled !== true) {
        throw new Error(result.code || 'restaurant_order_cancellation_failed');
      }

      closePanel();
      lastNotifiedInvoice = '';
      try {
        window.sessionStorage.removeItem('maxone.restaurant.checkout.idempotency');
      } catch (error) {
        console.warn('Restaurant checkout retry key could not be cleared.', error);
      }
      const checkoutStatus = document.getElementById('foodCheckoutStatus');
      if (checkoutStatus) {
        checkoutStatus.textContent = 'Pesanan dibatalkan. Riwayat dan status pembayarannya tetap tersimpan.';
        checkoutStatus.dataset.state = 'hint';
      }
      showNotice('Pesanan restoran berhasil dibatalkan.');
    } catch (error) {
      console.error('Unable to cancel pending restaurant order.', error);
      message.textContent = 'Pesanan belum dapat dibatalkan. Muat ulang halaman atau buka status pesanan.';
    } finally {
      requestInProgress = false;
      updateResumeButton();
    }
  });

  void loadPendingOrder();
  window.addEventListener('pageshow', event => {
    if (event.persisted) void loadPendingOrder(true);
  });
  window.addEventListener('focus', () => void loadPendingOrder());
})();
