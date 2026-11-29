// Modal chi tiết dùng chung: gia sư trên bản đồ, học sinh/gia sư trong bảng xếp hạng thành tích,
// form gửi yêu cầu vinh danh. Xem resources/views/components/detail-modal.blade.php.
(function () {
  const overlay = document.getElementById('detail-modal-overlay');

  // Trang không include component này (không nên xảy ra vì layouts/app.blade.php luôn include) -> no-op an toàn.
  if (!overlay) {
    window.openDetailModal = function () {};
    window.closeDetailModal = function () {};
    return;
  }

  const titleEl = document.getElementById('detail-modal-title');
  const contentEl = document.getElementById('detail-modal-content');
  let lastFocused = null;

  /**
   * @param {string} title Tiêu đề hiện ở đầu modal.
   * @param {string|Promise<string>} content Chuỗi HTML đổ thẳng vào, hoặc 1 Promise<string> (hiện "Đang tải…" trong lúc chờ).
   */
  function openDetailModal(title, content) {
    titleEl.textContent = title || '';
    contentEl.innerHTML = '<p class="text-secondary text-sm">Đang tải…</p>';

    lastFocused = document.activeElement;
    overlay.hidden = false;
    document.body.classList.add('no-scroll');
    requestAnimationFrame(() => {
      overlay.classList.add('is-open');
      const closeBtn = overlay.querySelector('[data-detail-close]');
      if (closeBtn) closeBtn.focus();
    });

    if (content && typeof content.then === 'function') {
      content
        .then((html) => { contentEl.innerHTML = html; })
        .catch(() => { contentEl.innerHTML = '<p class="text-secondary text-sm">Đã xảy ra lỗi, vui lòng thử lại.</p>'; });
    } else {
      contentEl.innerHTML = content || '';
    }
  }
  window.openDetailModal = openDetailModal;

  function closeDetailModal() {
    if (overlay.hidden) return;
    overlay.classList.remove('is-open');
    document.body.classList.remove('no-scroll');
    window.setTimeout(() => { overlay.hidden = true; }, 200);
    if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
  }
  window.closeDetailModal = closeDetailModal;

  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) closeDetailModal();
  });
  overlay.querySelectorAll('[data-detail-close]').forEach((btn) => btn.addEventListener('click', closeDetailModal));
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !overlay.hidden) closeDetailModal();
  });
})();