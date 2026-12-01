(function () {
  function syncPendingCount(section) {
    const total = Math.max(0, Number(section.dataset.pendingTotal) - 1);
    section.dataset.pendingTotal = String(total);

    document.querySelectorAll('[data-nav-pending-count]').forEach((badge) => {
      badge.textContent = String(total);
      badge.setAttribute('aria-label', `${total} đơn chờ xác nhận`);
      badge.hidden = total === 0;
    });

    document.querySelectorAll('[data-pending-order-count]').forEach((count) => {
      const label = count.querySelector('small');
      count.textContent = String(total) + ' ';
      if (label) {
        count.append(label);
      } else {
        count.append(document.createTextNode('đơn'));
      }
    });

    const hint = document.querySelector('[data-pending-order-hint]');
    if (hint && total === 0) hint.textContent = 'Chưa có đơn đăng ký nào cần xử lý.';

    const list = section.querySelector('[data-pending-order-list]');
    const remaining = list ? list.querySelectorAll('[data-pending-order]').length : 0;
    const more = section.querySelector('[data-pending-orders-more]');
    if (more) more.hidden = total <= remaining;

    if (remaining === 0) {
      if (list) list.hidden = true;
      const empty = section.querySelector('[data-pending-orders-empty]');
      if (empty) {
        empty.hidden = false;
        const text = empty.querySelector('.th-empty__text');
        if (text) {
          text.textContent = total === 0
            ? 'Chưa có đơn nào cần xác nhận'
            : `Bạn đã xử lý các đơn đang hiển thị. Còn ${total} đơn trong danh sách đầy đủ.`;
        }
      }
    }
  }

  document.addEventListener('click', async (event) => {
    if (!(event.target instanceof Element)) return;
    const button = event.target.closest('[data-pending-order-action]');
    if (!button || !window.GsApi) return;

    const action = button.dataset.pendingOrderAction;
    if (action === 'reject' && !window.confirm('Từ chối đơn đăng ký này?')) return;

    const card = button.closest('[data-pending-order]');
    const section = button.closest('[data-pending-orders]');
    if (!card || !section) return;

    const buttons = Array.from(card.querySelectorAll('[data-pending-order-action]'));
    buttons.forEach((item) => { item.disabled = true; });
    const oldText = button.textContent;
    button.textContent = action === 'confirm' ? 'Đang xác nhận…' : 'Đang từ chối…';

    try {
      await window.GsApi.post(`/enrollments/${button.dataset.enrollmentId}/${action}`);
      card.remove();
      syncPendingCount(section);
      GsUi.showToast(
        action === 'confirm'
          ? 'Đã xác nhận đơn. Học viên đã chuyển sang trạng thái Đang học.'
          : 'Đã từ chối đơn đăng ký.',
        'success'
      );
    } catch (error) {
      GsUi.showToast(GsUi.firstErrorMessage(error), 'danger');
      buttons.forEach((item) => { item.disabled = false; });
      button.textContent = oldText;
    }
  });
})();
