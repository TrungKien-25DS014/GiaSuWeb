// Quản lý banner (Admin): xem trước ảnh ngay khi chọn file + kiểm tra nhanh phía trình duyệt.
// Đây chỉ là tiện ích UX; việc kiểm tra thật (MIME từ nội dung file, dung lượng, kích thước ảnh, quyền Admin, CSRF) do Laravel đảm nhiệm.
(function () {
  const ALLOWED = ['image/jpeg', 'image/png', 'image/webp'];

  document.querySelectorAll('[data-banner-form]').forEach((form) => {
    // Form của slot nhiều banner (trang chủ) không có khung xem trước/nút khóa: chỉ dựa vào kiểm tra phía server.
    if (!form.querySelector('[data-banner-submit]')) return;
    const input = form.querySelector('[data-banner-input]');
    const submit = form.querySelector('[data-banner-submit]');
    const errorEl = form.querySelector('[data-banner-error]');
    const card = form.closest('.ab-card');
    const frame = card.querySelector('[data-banner-frame]');
    const label = card.querySelector('[data-banner-preview-label]');
    const maxBytes = Number(form.dataset.maxBytes) || 5 * 1024 * 1024;
    const original = { img: frame.querySelector('img'), fallback: frame.classList.contains('pb--fallback'), label: label.textContent };
    let previewUrl = null;

    function showError(msg) {
      errorEl.textContent = msg;
      errorEl.hidden = !msg;
    }

    function restore() {
      if (previewUrl) { URL.revokeObjectURL(previewUrl); previewUrl = null; }
      frame.querySelectorAll('img[data-banner-preview]').forEach((i) => i.remove());
      if (original.img) original.img.hidden = false;
      frame.classList.toggle('pb--fallback', original.fallback);
      label.textContent = original.label;
    }

    input.addEventListener('change', () => {
      const file = input.files && input.files[0];
      submit.disabled = true;
      showError('');
      restore();
      if (!file) return;

      if (!ALLOWED.includes(file.type)) { showError('Chỉ chấp nhận ảnh JPG, JPEG, PNG hoặc WebP.'); input.value = ''; return; }
      if (file.size > maxBytes) { showError('Ảnh quá lớn. Dung lượng tối đa là ' + Math.round(maxBytes / 1048576) + ' MB.'); input.value = ''; return; }

      previewUrl = URL.createObjectURL(file);
      const img = new Image();
      img.className = 'pb__img';
      img.alt = 'Xem trước banner mới';
      img.setAttribute('data-banner-preview', '');
      img.onload = () => {
        if (img.naturalWidth < 800 || img.naturalHeight < 200) {
          showError('Kích thước ảnh tối thiểu là 800×200 điểm ảnh.');
          input.value = ''; restore(); return;
        }
        if (original.img) original.img.hidden = true;
        frame.classList.remove('pb--fallback');
        frame.appendChild(img);
        label.textContent = 'Xem trước (chưa lưu) — ' + img.naturalWidth + '×' + img.naturalHeight + ' px';
        submit.disabled = false;
      };
      img.onerror = () => { showError('Không đọc được ảnh này. Hãy chọn tệp ảnh khác.'); input.value = ''; restore(); };
      img.src = previewUrl;
    });

    form.addEventListener('submit', () => { submit.disabled = true; submit.textContent = 'Đang lưu…'; });
  });
})();
