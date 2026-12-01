// Tiện ích UI dùng chung: định dạng, escape HTML, hiển thị lỗi/loading, render sao đánh giá.

const GsUi = {
  formatDateTime(iso) {
    if (!iso) return '—';
    const d = new Date(iso);
    if (isNaN(d)) return '—';
    return d.toLocaleString('vi-VN', {
      day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit',
    });
  },

  formatDate(iso) {
    if (!iso) return '—';
    const d = new Date(iso);
    if (isNaN(d)) return '—';
    return d.toLocaleDateString('vi-VN');
  },

  escapeHtml(str) {
    if (str === null || str === undefined) return '';
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;')
      .replace(/'/g, '&#39;');
  },

  // Render chuỗi span sao (đầy/rỗng) theo điểm trung bình, dùng lại class .rating__star có sẵn trong CSS.
  starsHtml(score) {
    const rounded = Math.round(Number(score) || 0);
    let html = '';
    for (let i = 1; i <= 5; i++) {
      html += `<span class="rating__star${i <= rounded ? ' rating__star--filled' : ''}">★</span>`;
    }
    return html;
  },

  // Hiện 1 banner lỗi/thành công dùng class .alert có sẵn trong components.css.
  // container: phần tử DOM sẽ được chèn banner vào đầu.
  showAlert(container, message, type = 'danger') {
    if (!container) return;
    this.clearAlert(container);
    const div = document.createElement('div');
    div.className = 'alert';
    div.setAttribute('role', 'alert');
    div.setAttribute('data-gs-alert', '1');
    div.innerHTML = `<span class="alert__icon alert__icon--${type}" aria-hidden="true">${type === 'success' ? '✓' : '✕'}</span><div><p class="alert__title">${this.escapeHtml(message)}</p></div>`;
    container.prepend(div);
  },

  clearAlert(container) {
    if (!container) return;
    container.querySelectorAll('[data-gs-alert]').forEach((el) => el.remove());
  },

  showToast(message, type = 'success') {
    let stack = document.querySelector('[data-gs-toast-stack]');
    if (!stack) {
      stack = document.createElement('div');
      stack.className = 'gs-toast-stack';
      stack.setAttribute('data-gs-toast-stack', '');
      stack.setAttribute('aria-live', 'polite');
      stack.setAttribute('aria-relevant', 'additions');
      document.body.append(stack);
    }

    const toast = document.createElement('div');
    toast.className = `gs-toast gs-toast--${type}`;
    toast.setAttribute('role', type === 'danger' ? 'alert' : 'status');
    toast.textContent = message;
    stack.append(toast);
    window.setTimeout(() => toast.remove(), 5000);
  },

  // Chuyển lỗi 422 của Laravel ({errors: {field: [msg]}}) thành text 1 dòng để hiện gọn.
  firstErrorMessage(err) {
    if (err && err.errors) {
      const firstKey = Object.keys(err.errors)[0];
      if (firstKey) return err.errors[firstKey][0];
    }
    return (err && err.message) || 'Đã xảy ra lỗi, vui lòng thử lại.';
  },

  qs(name) {
    return new URLSearchParams(window.location.search).get(name);
  },

  setLoading(btn, loading, loadingText = 'Đang xử lý…') {
    if (!btn) return;
    if (loading) {
      btn.dataset.originalText = btn.dataset.originalText || btn.textContent;
      btn.textContent = loadingText;
      btn.disabled = true;
    } else {
      btn.textContent = btn.dataset.originalText || btn.textContent;
      btn.disabled = false;
    }
  },
};
