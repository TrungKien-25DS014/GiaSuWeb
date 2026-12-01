(function () {
  const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];
  const bannerSection = document.getElementById('banners');

  if (bannerSection && bannerSection.querySelector('.form-input--error, .is-invalid, .admin-config-banner__error:not([hidden])')) {
    window.location.hash = 'banners';
  }

  document.querySelectorAll('[data-banner-form]').forEach((form) => {
    const input = form.querySelector('[data-banner-input]');
    const scope = form.closest('[data-banner-preview-scope]');
    const frame = scope && scope.querySelector('[data-banner-frame]');
    if (!input || !frame) return;

    const submit = form.querySelector('[data-banner-submit]');
    const errorEl = form.querySelector('[data-banner-error]');
    const label = frame.querySelector('[data-banner-preview-label]');
    const maxBytes = Number(form.dataset.maxBytes) || 5 * 1024 * 1024;
    const requiresImage = form.hasAttribute('data-banner-requires-image');
    const original = {
      image: frame.querySelector('img'),
      fallback: frame.classList.contains('pb--fallback'),
      empty: frame.classList.contains('admin-config-banner__preview--empty'),
      labelText: label ? label.textContent.trim() : '',
      labelHidden: label ? label.hidden : true,
    };
    let previewUrl = null;
    let selectionVersion = 0;

    function showError(message) {
      if (!errorEl) return;
      errorEl.textContent = message;
      errorEl.hidden = !message;
    }

    function restorePreview() {
      selectionVersion += 1;
      if (previewUrl) {
        URL.revokeObjectURL(previewUrl);
        previewUrl = null;
      }
      frame.querySelectorAll('img[data-banner-preview]').forEach((image) => image.remove());
      if (original.image) original.image.hidden = false;
      frame.classList.toggle('pb--fallback', original.fallback);
      frame.classList.toggle('admin-config-banner__preview--empty', original.empty);
      if (label) {
        label.textContent = original.labelText;
        label.hidden = original.labelHidden;
      }
    }

    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      if (submit && requiresImage) submit.disabled = true;
      showError('');
      restorePreview();
      if (!file) return;

      if (!ALLOWED.includes(file.type)) {
        input.value = '';
        showError('Chỉ chấp nhận ảnh JPG, JPEG, PNG hoặc WebP.');
        return;
      }
      if (file.size > maxBytes) {
        input.value = '';
        showError('Ảnh quá lớn. Dung lượng tối đa là ' + Math.round(maxBytes / 1048576) + ' MB.');
        return;
      }

      const version = selectionVersion;
      previewUrl = URL.createObjectURL(file);
      const image = new Image();
      image.className = 'pb__img';
      image.alt = 'Xem trước banner mới';
      image.setAttribute('data-banner-preview', '');
      image.onload = () => {
        if (version !== selectionVersion) return;
        if (image.naturalWidth < 800 || image.naturalHeight < 200) {
          input.value = '';
          restorePreview();
          showError('Kích thước ảnh tối thiểu là 800 × 200 điểm ảnh.');
          return;
        }
        if (image.naturalWidth > 6000 || image.naturalHeight > 4000) {
          input.value = '';
          restorePreview();
          showError('Kích thước ảnh tối đa là 6000 × 4000 điểm ảnh.');
          return;
        }

        if (original.image) original.image.hidden = true;
        frame.classList.remove('pb--fallback', 'admin-config-banner__preview--empty');
        frame.appendChild(image);
        if (label) {
          label.hidden = false;
          label.textContent = `Xem trước (chưa lưu) · ${image.naturalWidth} × ${image.naturalHeight} px`;
        }
        if (submit && requiresImage) submit.disabled = false;
      };
      image.onerror = () => {
        if (version !== selectionVersion) return;
        input.value = '';
        restorePreview();
        showError('Không đọc được ảnh này. Hãy chọn tệp ảnh khác.');
      };
      image.src = previewUrl;
    });

    form.addEventListener('submit', () => {
      if (!submit) return;
      submit.disabled = true;
      submit.textContent = 'Đang lưu…';
    });
  });

  document.querySelectorAll('[data-banner-toggle]').forEach((input) => {
    input.addEventListener('change', () => {
      input.disabled = true;
      if (input.form && typeof input.form.requestSubmit === 'function') {
        input.form.requestSubmit();
      } else if (input.form) {
        input.form.submit();
      }
    });
  });
})();
