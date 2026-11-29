// Trang chủ Học viên: tab/Xem tất cả ở khu vực Khóa học + thao tác trên khu vực "Thông báo mới nhất".
// Không đụng tới map.js / navbar.js; chỉ dùng GsApi có sẵn (cùng endpoint /api/notifications mà chuông thông báo dùng).
(function () {
  const root = document.getElementById('student-home');
  if (!root) return;

  // Hiệu ứng xuất hiện khi cuộn dùng cơ chế chung data-reveal (public/js/reveal.js, giống trang chủ khách); không có observer riêng ở đây.
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // ---------- Khóa học của tôi: tab + Xem tất cả / Thu gọn ----------
  // Mọi card đã được Blade render sẵn (không nhân bản DOM): chuyển tab / mở rộng chỉ bật-tắt class nên không thể trùng card.
  // Mỗi panel nhớ trạng thái mở rộng riêng; đổi tab không làm mất trạng thái của tab còn lại.
  (function initCourseTabs() {
    const section = document.getElementById('my-courses');
    if (!section) return;
    const tabs = Array.from(section.querySelectorAll('[data-sh-tab]'));
    const panels = Array.from(section.querySelectorAll('[data-sh-panel]'));
    const toggle = section.querySelector('[data-sh-toggle-all]');
    if (!tabs.length || !panels.length || !toggle) return;

    const panelOf = (key) => panels.find((p) => p.dataset.shPanel === key);
    const activePanel = () => panels.find((p) => p.classList.contains('is-active'));
    const cardsOf = (panel) => panel.querySelectorAll('.sh-cc');

    function syncToggle() {
      const panel = activePanel();
      const total = panel ? cardsOf(panel).length : 0;
      const initial = panel ? parseInt(panel.dataset.initial, 10) || 4 : 4;
      const expanded = !!panel && panel.classList.contains('is-expanded');
      toggle.hidden = total <= initial;
      toggle.textContent = expanded ? 'Thu gọn' : 'Xem tất cả';
      toggle.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      if (panel) toggle.setAttribute('aria-controls', panel.id);
    }

    function selectTab(key) {
      const target = panelOf(key);
      if (!target) return;
      tabs.forEach((t) => {
        const on = t.dataset.shTab === key;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
        t.tabIndex = on ? 0 : -1;
      });
      panels.forEach((p) => p.classList.toggle('is-active', p === target));
      syncToggle();
      // Card chưa từng hiện (đang ở panel display:none) -> đăng ký lại vào observer chung để chạy fade-up.
      window.GsReveal && window.GsReveal.refresh(target);
    }

    tabs.forEach((t, i) => {
      t.addEventListener('click', () => selectTab(t.dataset.shTab));
      t.addEventListener('keydown', (e) => {
        if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
        const next = tabs[(i + (e.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length];
        next.focus();
        selectTab(next.dataset.shTab);
      });
    });

    toggle.addEventListener('click', () => {
      const panel = activePanel();
      if (!panel) return;
      const expanded = panel.classList.toggle('is-expanded');
      syncToggle();
      if (expanded) {
        window.GsReveal && window.GsReveal.refresh(panel);
      } else if (section.getBoundingClientRect().top < 0) {
        section.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' }); // thu gọn xong không bị "lạc" khỏi khu vực
      }
    });

    // Bật chế độ có JS (CSS chỉ ẩn panel/card thừa khi class này có mặt => lỗi JS vẫn thấy đủ nội dung).
    section.classList.add('sh-cjs');
    const current = tabs.find((t) => t.classList.contains('is-active')) || tabs[0];
    tabs.forEach((t) => { t.tabIndex = t === current ? 0 : -1; });
    syncToggle();
    window.GsReveal && window.GsReveal.refresh(activePanel());
  })();

  // ---------- Thông báo ----------
  const list = document.getElementById('sh-notif-list');
  const unreadLabel = document.getElementById('sh-unread-count');
  const markAllBtn = root.querySelector('[data-sh-mark-all]');

  function syncUnread() {
    const unread = root.querySelectorAll('[data-sh-notif][data-unread="1"]').length;
    if (unreadLabel) {
      if (unread > 0) unreadLabel.textContent = unread;
      else if (unreadLabel.parentElement) unreadLabel.parentElement.textContent = 'Bạn đã xem hết thông báo.';
    }
    if (markAllBtn) markAllBtn.hidden = unread === 0;
  }

  function setRead(li) {
    li.dataset.unread = '0';
    li.classList.remove('is-unread');
    const state = li.querySelector('.sh-notif__state');
    if (state) state.textContent = 'Đã đọc';
  }

  // Chỉ đánh dấu đã đọc khi người dùng CHỦ ĐỘNG bấm vào thông báo — mở trang chủ không đánh dấu gì.
  async function markRead(li) {
    if (li.dataset.unread !== '1' || !window.GsApi) return;
    try {
      await window.GsApi.post('/notifications/' + li.dataset.id + '/read');
      setRead(li);
      syncUnread();
    } catch (e) { /* im lặng, không chặn điều hướng */ }
  }

  if (list) {
    list.addEventListener('click', async (e) => {
      const li = e.target.closest('[data-sh-notif]');
      if (!li) return;
      const link = e.target.closest('[data-sh-notif-link]');
      if (link) {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.button === 1) { markRead(li); return; }
        e.preventDefault();
        await markRead(li);
        window.location.href = link.href;
      } else {
        markRead(li);
      }
    });
  }

  markAllBtn?.addEventListener('click', async () => {
    if (!window.GsApi) return;
    try {
      await window.GsApi.post('/notifications/read-all');
      root.querySelectorAll('[data-sh-notif]').forEach(setRead);
      syncUnread();
      const badge = document.querySelector('[data-notif-badge]');
      if (badge) badge.hidden = true; // chuông ở header sẽ tự đồng bộ lại ở lần poll kế tiếp
    } catch (e) { /* noop */ }
  });

  // "Xem tất cả thông báo": mở đúng dropdown chuông hiện có (không tạo hệ thống thông báo thứ hai).
  root.querySelector('[data-sh-open-bell]')?.addEventListener('click', () => {
    const bell = document.querySelector('[data-notif-toggle]');
    if (!bell) return;
    window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
    const dropdown = document.querySelector('[data-notif-dropdown]');
    if (dropdown && dropdown.hidden) bell.click();
  });
})();
