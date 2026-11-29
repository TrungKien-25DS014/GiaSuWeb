// Trang chủ Gia sư: calendar (đánh dấu ngày dạy, bấm ngày xem giờ + môn) + thao tác trên khối "Thông báo gần đây".
// Mọi khối khác (Hero, lớp dạy, gia sư) do Blade render sẵn. Script chỉ dùng GsApi/GsUi có sẵn và an toàn khi
// một phần tử không tồn tại (không còn truy cập các section đã bị loại khỏi trang).
(function () {
  const root = document.getElementById('teacher-home');
  if (!root) return;
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const esc = (s) => (window.GsUi ? GsUi.escapeHtml(s) : String(s == null ? '' : s));
  const pad = (n) => String(n).padStart(2, '0');

  // ---------- Video nền hero: không chạy khi tắt chuyển động hoặc khi cuộn khỏi hero (đỡ tốn CPU/pin) ----------
  root.querySelectorAll('video.hero-video__media').forEach((v) => {
    if (reduceMotion) { v.pause(); v.removeAttribute('autoplay'); return; }
    if ('IntersectionObserver' in window) {
      new IntersectionObserver((entries) => {
        entries.forEach((en) => { if (en.isIntersecting) { v.play().catch(() => {}); } else { v.pause(); } });
      }, { threshold: 0.05 }).observe(v);
    }
  });

  // ---------- Calendar: đánh dấu ngày có buổi dạy, bấm ngày xem chi tiết ngay bên dưới ----------
  (function initCalendar() {
    const cal = document.getElementById('th-cal');
    const dataEl = document.getElementById('th-calendar-data');
    if (!cal || !dataEl) return;

    let initial;
    try { initial = JSON.parse(dataEl.textContent); } catch (e) { return; }

    const grid = cal.querySelector('[data-cal-grid]');
    const label = cal.querySelector('[data-cal-label]');
    const errorEl = cal.querySelector('[data-cal-error]');
    const detail = cal.querySelector('[data-cal-detail]');
    const today = initial.today; // theo múi giờ ứng dụng, không dựa đồng hồ trình duyệt
    const hint = '<p class="th-muted">Chọn một ngày trên lịch để xem giờ dạy và môn học.</p>';
    const courseUrl = (id) => ((window.GS_CONFIG && GS_CONFIG.URL_TEMPLATES && GS_CONFIG.URL_TEMPLATES.teacherCourse) || '').replace('{id}', id);

    const cache = { [initial.month]: initial.sessions || [] };
    let [year, month] = initial.month.split('-').map(Number); // month: 1..12
    let selected = null;
    let requestSeq = 0;

    const key = (y, m) => y + '-' + pad(m);
    const sessionsOfMonth = () => cache[key(year, month)] || [];
    const stateOf = (s) => s.state || s.status;
    const TONE = { upcoming: 'info', overdue: 'warning', live: 'danger', completed: 'success', missed: 'warning', cancelled: 'neutral' };
    const LABEL = { upcoming: 'Chưa diễn ra', overdue: 'Quá giờ, chưa bắt đầu', live: 'Đang diễn ra', completed: 'Đã hoàn tất', missed: 'Bỏ lỡ', scheduled: 'Chưa diễn ra' };

    // Màu đánh dấu của một ngày: đang live > còn buổi sắp diễn ra > có buổi hoàn tất > chỉ có buổi bỏ lỡ.
    function dayMark(list) {
      const st = list.map(stateOf);
      if (st.includes('live')) return 'is-live';
      if (st.some((x) => x === 'upcoming' || x === 'overdue' || x === 'scheduled')) return 'is-upcoming';
      if (st.includes('completed')) return 'is-done';
      return 'is-missed';
    }

    function render() {
      const first = new Date(year, month - 1, 1);
      const offset = (first.getDay() + 6) % 7; // Thứ Hai là cột đầu
      const total = new Date(year, month, 0).getDate();
      const cells = Math.ceil((offset + total) / 7) * 7;
      label.textContent = first.toLocaleDateString('vi-VN', { month: 'long', year: 'numeric' });

      const days = {};
      sessionsOfMonth().forEach((s) => { (days[s.day] = days[s.day] || []).push(s); });
      const focusDay = selected || (today.slice(0, 7) === key(year, month) ? today : key(year, month) + '-01');

      let html = '';
      for (let i = 0; i < cells; i++) {
        const d = i - offset + 1;
        if (d < 1 || d > total) { html += '<span aria-hidden="true"></span>'; continue; }
        const day = key(year, month) + '-' + pad(d);
        const list = days[day] || [];
        const cls = ['th-cal__day'];
        if (day === today) cls.push('is-today');
        if (day === selected) cls.push('is-selected');
        if (list.length) cls.push('has-session', dayMark(list));
        const aria = d + ' tháng ' + month + (list.length ? ', có ' + list.length + ' buổi dạy' : ', không có buổi dạy') + (day === today ? ', hôm nay' : '');
        html += '<button type="button" role="gridcell" class="' + cls.join(' ') + '" data-day="' + day + '" aria-pressed="' + (day === selected) + '" aria-label="' + aria + '" tabindex="' + (day === focusDay ? 0 : -1) + '">' +
          d + (list.length ? '<i class="th-cal__count" aria-hidden="true">' + list.length + '</i>' : '') + '</button>';
      }
      grid.innerHTML = html;
    }

    function itemHtml(s) {
      const st = stateOf(s);
      const range = esc(s.time) + (s.end_time ? '<small>–' + esc(s.end_time) + (s.end_estimated && st !== 'completed' ? ' (dự kiến)' : '') + '</small>' : '');
      return '<li><a class="th-day__item is-' + esc(st) + '" href="' + esc(courseUrl(s.course_id)) + '">' +
        '<span class="th-day__time">' + range + '</span>' +
        '<span class="th-day__subject">' + esc(s.subject || 'Khóa học') + '</span>' +
        '<span class="th-day__sub">Buổi ' + esc(s.session_no) + (s.title ? ': ' + esc(s.title) : '') + '</span>' +
        '<span class="th-pill th-pill--' + (TONE[st] || 'neutral') + '">' + esc(s.state_label || LABEL[st] || st) + '</span></a></li>';
    }

    function renderDetail() {
      if (!selected) { detail.innerHTML = hint; return; }
      const [y, m, d] = selected.split('-').map(Number);
      const list = sessionsOfMonth().filter((s) => s.day === selected).sort((a, b) => (a.time < b.time ? -1 : 1));
      const title = new Date(y, m - 1, d).toLocaleDateString('vi-VN', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' });
      detail.innerHTML = '<h3 class="th-day__title">' + esc(title) + (list.length ? ' · ' + list.length + ' buổi' : '') + (selected === today ? ' (hôm nay)' : '') + '</h3>' +
        (list.length
          ? '<ul class="th-day__list">' + list.map(itemHtml).join('') + '</ul>'
          : '<p class="th-muted" style="margin-top:var(--space-2)">Không có buổi dạy nào trong ngày này.</p>');
    }

    async function goto(y, m) {
      const k = key(y, m);
      const seq = ++requestSeq;
      errorEl.hidden = true;
      if (!cache[k]) {
        cal.classList.add('is-loading');
        try {
          const res = await GsApi.get('/teacher/sessions/calendar', { month: k });
          if (seq !== requestSeq) return; // người dùng đã chuyển tháng khác trong lúc chờ
          cache[k] = res.sessions || [];
        } catch (e) {
          if (seq !== requestSeq) return;
          cal.classList.remove('is-loading');
          errorEl.hidden = false;
          errorEl.dataset.retry = k;
          return;
        }
        cal.classList.remove('is-loading');
      }
      year = y; month = m;
      if (selected && selected.slice(0, 7) !== k) selected = null;
      render();
      renderDetail();
    }

    const shift = (delta) => { const d = new Date(year, month - 1 + delta, 1); goto(d.getFullYear(), d.getMonth() + 1); };
    cal.querySelector('[data-cal-prev]').addEventListener('click', () => shift(-1));
    cal.querySelector('[data-cal-next]').addEventListener('click', () => shift(1));
    cal.querySelector('[data-cal-today]').addEventListener('click', async () => {
      const [ty, tm] = today.split('-').map(Number);
      await goto(ty, tm);
      if (year === ty && month === tm) { selected = today; render(); renderDetail(); }
    });
    cal.querySelector('[data-cal-retry]').addEventListener('click', () => {
      const [y, m] = (errorEl.dataset.retry || key(year, month)).split('-').map(Number);
      goto(y, m);
    });

    grid.addEventListener('click', (e) => {
      const btn = e.target.closest('[data-day]');
      if (!btn) return;
      selected = selected === btn.dataset.day ? null : btn.dataset.day;
      render();
      renderDetail();
      const again = grid.querySelector('[data-day="' + btn.dataset.day + '"]');
      if (again) again.focus();
    });
    grid.addEventListener('keydown', (e) => {
      const step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
      const btn = e.target.closest('[data-day]');
      if (!step || !btn) return;
      const buttons = Array.from(grid.querySelectorAll('[data-day]'));
      const next = buttons[buttons.indexOf(btn) + step];
      if (!next) return;
      e.preventDefault();
      buttons.forEach((b) => { b.tabIndex = -1; });
      next.tabIndex = 0;
      next.focus();
    });

    render();
    renderDetail();
  })();

  // ---------- Thông báo: chỉ đánh dấu đã đọc khi người dùng chủ động bấm ----------
  const list = document.getElementById('th-notif-list');
  const unreadLabel = document.getElementById('th-unread-count');
  const markAllBtn = root.querySelector('[data-th-mark-all]');

  function syncUnread() {
    const unread = root.querySelectorAll('[data-th-notif][data-unread="1"]').length;
    if (unreadLabel) {
      if (unread > 0) unreadLabel.textContent = unread;
      else if (unreadLabel.parentElement) unreadLabel.parentElement.textContent = 'Bạn đã xem hết thông báo.';
    }
    if (markAllBtn) markAllBtn.hidden = unread === 0;
  }
  function setRead(li) {
    li.dataset.unread = '0';
    li.classList.remove('is-unread');
    const state = li.querySelector('.th-notif__state');
    if (state) state.textContent = 'Đã đọc';
  }
  async function markRead(li) {
    if (li.dataset.unread !== '1' || !window.GsApi) return;
    try {
      await GsApi.post('/notifications/' + li.dataset.id + '/read');
      setRead(li);
      syncUnread();
    } catch (e) { /* im lặng, không chặn điều hướng */ }
  }
  if (list) {
    list.addEventListener('click', async (e) => {
      const li = e.target.closest('[data-th-notif]');
      if (!li) return;
      const link = e.target.closest('[data-th-notif-link]');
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
      await GsApi.post('/notifications/read-all');
      root.querySelectorAll('[data-th-notif]').forEach(setRead);
      syncUnread();
      const badge = document.querySelector('[data-notif-badge]');
      if (badge) badge.hidden = true;
    } catch (e) { /* noop */ }
  });
  // "Xem tất cả thông báo": mở đúng dropdown chuông hiện có (không tạo hệ thống thông báo thứ hai).
  root.querySelector('[data-th-open-bell]')?.addEventListener('click', () => {
    const bell = document.querySelector('[data-notif-toggle]');
    if (!bell) return;
    window.scrollTo({ top: 0, behavior: reduceMotion ? 'auto' : 'smooth' });
    const dropdown = document.querySelector('[data-notif-dropdown]');
    if (dropdown && dropdown.hidden) bell.click();
  });
})();
