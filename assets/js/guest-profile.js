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
      preview.replaceChildren();
      image = document.createElement('img');
      image.alt = document.getElementById('guestName')?.value || '';
      preview.append(image);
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
