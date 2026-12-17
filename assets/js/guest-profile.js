(() => {
  const form = document.getElementById('guestProfileEditForm');
  const fileInput = document.getElementById('guestAvatar');
  const croppedInput = document.getElementById('guestAvatarCropped');
  const preview = document.getElementById('guestAvatarPreview');
  const dialog = document.getElementById('guestAvatarCropDialog');
  const cropImage = document.getElementById('guestAvatarCropImage');
  const cancelButton = document.getElementById('guestAvatarCropCancel');
  const applyButton = document.getElementById('guestAvatarCropApply');
  const passwordConfirmDialog = document.getElementById('guestPasswordChangeConfirmDialog');
  const openPasswordConfirmButton = document.querySelector('[data-profile-password-change-open]');
  const cancelPasswordConfirmButton = document.querySelector('[data-profile-password-change-cancel]');
  openPasswordConfirmButton?.addEventListener('click', () => passwordConfirmDialog?.showModal());
  cancelPasswordConfirmButton?.addEventListener('click', () => passwordConfirmDialog?.close());
  passwordConfirmDialog?.addEventListener('click', event => {
    if (event.target === passwordConfirmDialog) passwordConfirmDialog.close();
  });
  const profilePanel = document.getElementById('guest-profile');
  profilePanel?.addEventListener('submit', event => {
    const passwordForm = event.target;
    if (!(passwordForm instanceof HTMLFormElement)
      || !passwordForm.matches('[data-profile-password-change-form]')) return;
    event.preventDefault();

    const action = passwordForm.querySelector('input[name="action"]')?.value || '';
    const flow = document.getElementById('guestProfilePasswordChangeFlow');
    const otpStage = flow?.querySelector('[data-profile-password-otp-stage]');
    const newPasswordStage = flow?.querySelector('[data-profile-password-new-stage]');
    const status = flow?.querySelector('[data-profile-password-change-status]');
    const submitButton = passwordForm.querySelector('button[type="submit"]');
    if (!flow || !otpStage || !newPasswordStage || !status || !submitButton) return;

    const showStatus = (message, isError = false) => {
      status.hidden = !message;
      status.textContent = message;
      status.className = isError
        ? 'guest-account-message guest-profile-password-change-status'
        : 'guest-account-message guest-account-success guest-profile-password-change-status';
      status.setAttribute('role', isError ? 'alert' : 'status');
    };

    if (action === 'request_profile_password_change_otp') {
      passwordConfirmDialog?.close();
      flow.hidden = false;
      otpStage.hidden = false;
      newPasswordStage.hidden = true;
      document.querySelector('[data-profile-password-change-open]')?.setAttribute('hidden', '');
      showStatus(flow.dataset.sendingOtp || '', false);
      flow.querySelector('input[name="code"]')?.focus();
    } else if (action === 'verify_profile_password_change_otp') {
      showStatus(flow.dataset.verifyingOtp || '', false);
    } else if (action === 'resend_profile_password_change_otp') {
      showStatus(flow.dataset.sendingOtp || '', false);
    } else if (action === 'complete_profile_password_change') {
      showStatus(flow.dataset.savingPassword || '', false);
    }

    submitButton.disabled = true;
    passwordForm.setAttribute('aria-busy', 'true');
    const requestId = Number(flow.dataset.passwordChangeRequestId || 0) + 1;
    flow.dataset.passwordChangeRequestId = String(requestId);

    void (async () => {
      try {
        const actionUrl = passwordForm.getAttribute('action');
        if (!actionUrl) throw new Error('Password-change form action is missing.');
        const response = await fetch(actionUrl, {
          method: 'POST',
          body: new FormData(passwordForm),
          credentials: 'same-origin',
          headers: { Accept: 'text/html' },
        });
        const html = await response.text();
        if (Number(flow.dataset.passwordChangeRequestId) !== requestId) return;
        const responseDocument = new DOMParser().parseFromString(html, 'text/html');
        const responseFlow = responseDocument.getElementById('guestProfilePasswordChangeFlow');
        if (!responseFlow) {
          throw new Error(responseDocument.body?.textContent.trim().slice(0, 400) || 'Password-change response did not contain its form.');
        }

        const updatedFlow = document.importNode(responseFlow, true);
        flow.replaceWith(updatedFlow);
        const responseButton = responseDocument.querySelector('[data-profile-password-change-open]');
        const changePasswordButton = profilePanel.querySelector('[data-profile-password-change-open]');
        if (responseButton && changePasswordButton) changePasswordButton.hidden = responseButton.hidden;
        window.maxoneInitializeEmailOtpResend?.(updatedFlow);
        const newPasswordInput = updatedFlow.querySelector('[data-profile-password-new-stage]:not([hidden]) input[type="password"]');
        if (newPasswordInput) requestAnimationFrame(() => newPasswordInput.focus());

        if (updatedFlow.hidden) {
          const message = responseDocument.querySelector('.guest-account-message');
          if (message) window.showAppToast?.(message.textContent.trim());
        }
      } catch (error) {
        console.error('Guest profile password change could not be completed.', error);
        const currentFlow = document.getElementById('guestProfilePasswordChangeFlow');
        const currentStatus = currentFlow?.querySelector('[data-profile-password-change-status]');
        if (currentStatus) {
          currentStatus.hidden = false;
          currentStatus.className = 'guest-account-message guest-profile-password-change-status';
          currentStatus.setAttribute('role', 'alert');
          currentStatus.textContent = currentFlow.dataset.requestError || '';
        }
      } finally {
        passwordForm.removeAttribute('aria-busy');
        if (submitButton.isConnected) submitButton.disabled = false;
      }
    })();
  });
  if (!form || !fileInput || !croppedInput || !preview || !dialog || !cropImage || !cancelButton || !applyButton) return;

  let cropper = null;
  let sourceUrl = '';
  let previewUrl = '';
  let stagedFile = null;
  let fileBeforeCrop = null;

  const showMessage = message => window.showAppToast?.(message);
  const replaceInputFile = file => {
    const transfer = new DataTransfer();
    if (file) transfer.items.add(file);
    fileInput.files = transfer.files;
  };
  const closeCropper = () => {
    cropper?.destroy();
    cropper = null;
    cropImage.removeAttribute('src');
    if (sourceUrl) URL.revokeObjectURL(sourceUrl);
    sourceUrl = '';
  };
  const restorePreviousFile = () => {
    replaceInputFile(fileBeforeCrop);
    croppedInput.value = fileBeforeCrop ? '1' : '0';
    stagedFile = fileBeforeCrop;
    fileBeforeCrop = null;
  };
  const updatePreview = blob => {
    let image = preview.querySelector('img');
    if (!image) {
      preview.querySelector('svg[aria-hidden="true"]')?.remove();
      image = document.createElement('img');
      image.alt = document.getElementById('guestName')?.value || '';
      preview.insertBefore(image, preview.querySelector('.guest-profile-avatar-camera'));
    }
    if (previewUrl) URL.revokeObjectURL(previewUrl);
    previewUrl = URL.createObjectURL(blob);
    image.src = previewUrl;
  };

  fileInput.addEventListener('change', () => {
    const selectedFile = fileInput.files?.[0];
    if (!selectedFile) return;
    fileBeforeCrop = stagedFile;
    croppedInput.value = '0';

    if (selectedFile.size > 5 * 1024 * 1024) {
      restorePreviousFile();
      showMessage(form.dataset.avatarSizeError);
      return;
    }
    if (selectedFile.type && !['image/jpeg', 'image/png', 'image/webp'].includes(selectedFile.type)) {
      restorePreviousFile();
      showMessage(form.dataset.avatarInvalidError);
      return;
    }
    if (typeof Cropper !== 'function') {
      restorePreviousFile();
      showMessage(form.dataset.cropLibraryError);
      return;
    }

    closeCropper();
    sourceUrl = URL.createObjectURL(selectedFile);
    cropImage.onload = () => {
      cropper = new Cropper(cropImage, {
        aspectRatio: 1,
        autoCropArea: 0.9,
        background: false,
        responsive: true,
        viewMode: 1,
      });
      dialog.showModal();
    };
    cropImage.onerror = () => {
      restorePreviousFile();
      closeCropper();
      showMessage(form.dataset.avatarInvalidError);
    };
    cropImage.src = sourceUrl;
  });

  cancelButton.addEventListener('click', () => {
    restorePreviousFile();
    dialog.close();
  });
  dialog.addEventListener('cancel', () => restorePreviousFile());
  dialog.addEventListener('click', event => {
    if (event.target === dialog) {
      restorePreviousFile();
      dialog.close();
    }
  });
  dialog.addEventListener('close', closeCropper);

  applyButton.addEventListener('click', () => {
    if (!cropper) return;
    const canvas = cropper.getCroppedCanvas({
      width: 512,
      height: 512,
      imageSmoothingEnabled: true,
      imageSmoothingQuality: 'high',
    });
    if (!canvas) {
      showMessage(form.dataset.avatarCropError);
      return;
    }

    const sourceFile = fileInput.files?.[0];
    const mimeType = ['image/jpeg', 'image/png', 'image/webp'].includes(sourceFile?.type)
      ? sourceFile.type
      : 'image/jpeg';
    const extension = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }[mimeType];
    applyButton.disabled = true;
    canvas.toBlob(blob => {
      applyButton.disabled = false;
      if (!blob) {
        showMessage(form.dataset.avatarCropError);
        return;
      }

      const croppedFile = new File([blob], `profile-photo.${extension}`, { type: mimeType });
      replaceInputFile(croppedFile);
      croppedInput.value = '1';
      stagedFile = croppedFile;
      fileBeforeCrop = null;
      updatePreview(blob);
      dialog.close();
      showMessage(form.dataset.avatarReadyMessage);
    }, mimeType, mimeType === 'image/jpeg' ? 0.92 : undefined);
  });
})();
