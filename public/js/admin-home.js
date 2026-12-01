// Trang chủ Admin: số liệu vận hành thật, cập nhật lại khi quay về tab.
(function () {
  const $ = (id) => document.getElementById(id);
  const esc = (value) => GsUi.escapeHtml(value == null ? '' : String(value));
  const num = (value) => Number(value) || 0;
  const formatNum = (value) => new Intl.NumberFormat('vi-VN').format(num(value));
  const ROUTES = (window.GS_CONFIG && window.GS_CONFIG.ROUTES) || {};
  const REFRESH_AFTER_MS = 15000;
  const COLORS = ['#1d4ed8', '#3b82f6', '#0ea5e9', '#6366f1', '#14b8a6', '#c8a24a'];
  const DAYS = ['CN', 'T2', 'T3', 'T4', 'T5', 'T6', 'T7'];
  const SLOTS = [
    'pending-grid', 'summary-grid', 'todo-grid', 'review-list', 'activity-list',
    'featured-teachers', 'performance-list', 'user-chart', 'subject-chart', 'subject-legend',
  ];
  let seq = 0;
  let lastLoadAt = 0;
  let hasData = false;

  const ICONS = {
    teacher: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    course: '<path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/>',
    post: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    award: '<circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/>',
    pulse: '<path d="M22 12h-4l-3 9L9 3l-3 9H2"/>',
    users: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
    teach: '<path d="M22 10 12 5 2 10l10 5 10-5Z"/><path d="M6 12.5v4.2c0 1.4 2.7 2.8 6 2.8s6-1.4 6-2.8v-4.2"/>',
    video: '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/>',
    star: '<polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/>',
    check: '<path d="m5 12 4 4L19 6"/>',
  };

  function icon(name, className) {
    return `<svg${className ? ` class="${className}"` : ''} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name] || ''}</svg>`;
  }

  function errorBlock(message) {
    return `<div class="admin-home__error" role="alert"><p>${esc(message)}</p><button type="button" class="admin-home__button admin-home__button--soft" data-retry>Thử lại</button></div>`;
  }

  function drawDate() {
    const now = new Date();
    const date = now.toLocaleDateString('vi-VN', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
    $('admin-home-date').textContent = date.charAt(0).toLocaleUpperCase('vi-VN') + date.slice(1);
  }

  function pendingItems(s) {
    return [
      { key: 'pending_teachers', title: 'Hồ sơ gia sư chờ duyệt', icon: 'teacher', color: 'blue', href: ROUTES.adminApprovals },
      { key: 'pending_courses', title: 'Khóa học chờ duyệt', icon: 'course', color: 'indigo', href: ROUTES.adminApprovals },
      { key: 'pending_posts', title: 'Bài đăng chờ duyệt', icon: 'post', color: 'sky', href: ROUTES.community },
      { key: 'pending_achievements', title: 'Thành tích chờ duyệt', icon: 'award', color: 'teal', href: ROUTES.achievements },
      { key: 'abandoned_courses', title: 'Khóa học nghỉ ngang', icon: 'pulse', color: 'rose', href: ROUTES.adminMonitor },
    ].map((item) => `<a class="admin-home__pending-card admin-home__pending-card--${item.color}" href="${esc(item.href || '#')}">
      <span class="admin-home__pending-icon">${icon(item.icon)}</span>
      <strong>${formatNum(s[item.key])}</strong>
      <span>${item.title}</span>
    </a>`).join('');
  }

  function sparkline(values) {
    const data = values.map(num);
    const max = Math.max(1, ...data);
    const points = data.map((value, index) => `${(index / Math.max(data.length - 1, 1)) * 100},${30 - (value / max) * 25}`).join(' ');
    return `<svg class="admin-home__spark" viewBox="0 0 100 34" preserveAspectRatio="none" aria-hidden="true"><polyline points="${points}" fill="none" stroke="#2563eb" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>`;
  }

  function renderSummary(s) {
    const trend = Array.isArray(s.registrations_by_day) ? s.registrations_by_day : [];
    const items = [
      { label: 'Tổng người dùng', value: s.users_total, note: `${formatNum(s.users_active)} tài khoản đang hoạt động`, icon: 'users', spark: trend.slice(7).map((day) => day.count) },
      { label: 'Gia sư đã duyệt', value: s.teachers_approved, note: `trên ${formatNum(s.teachers_total)} hồ sơ gia sư`, icon: 'teach' },
      { label: 'Khóa học đang mở', value: s.open_courses, note: `trên ${formatNum(s.total_courses)} khóa học`, icon: 'course' },
      { label: 'Buổi học hôm nay', value: s.sessions_today, note: 'Khóa học đang mở, theo lịch hôm nay', icon: 'video' },
    ];
    $('summary-grid').innerHTML = items.map((item) => `<article class="admin-home__card admin-home__kpi">
      <div class="admin-home__kpi-top"><span>${item.label}</span><span class="admin-home__kpi-icon">${icon(item.icon)}</span></div>
      <strong class="admin-home__kpi-value">${formatNum(item.value)}</strong>
      <div class="admin-home__kpi-foot"><span>${item.note}</span>${item.spark ? sparkline(item.spark) : ''}</div>
    </article>`).join('');
  }

  function linePath(values, x, y) {
    return values.map((value, index) => `${index ? 'L' : 'M'}${x(index)},${y(value)}`).join(' ');
  }

  function renderUserChart(s) {
    const trend = Array.isArray(s.registrations_by_day) ? s.registrations_by_day : [];
    const previous = trend.slice(0, 7).map((day) => num(day.count));
    const current = trend.slice(7).map((day) => num(day.count));
    const labels = trend.slice(7).map((day) => DAYS[num(day.day)] || '');
    const W = 640, H = 250, L = 38, R = 14, T = 18, B = 30;
    const max = Math.max(1, ...previous, ...current);
    const x = (index) => L + index * (W - L - R) / 6;
    const y = (value) => T + (1 - num(value) / max) * (H - T - B);
    const grid = [0, 0.25, 0.5, 0.75, 1].map((ratio) => {
      const value = Math.round(max * ratio);
      return `<line x1="${L}" x2="${W - R}" y1="${y(value)}" y2="${y(value)}" stroke="#e8effc"/><text x="${L - 8}" y="${y(value) + 4}" text-anchor="end">${value}</text>`;
    }).join('');
    const xLabels = labels.map((label, index) => `<text x="${x(index)}" y="${H - 7}" text-anchor="middle">${esc(label)}</text>`).join('');
    const currentPath = linePath(current, x, y);
    const previousPath = linePath(previous, x, y);
    const areaPath = `${currentPath} L${x(6)},${y(0)} L${x(0)},${y(0)} Z`;
    const dots = current.map((value, index) => `<circle cx="${x(index)}" cy="${y(value)}" r="3.5" fill="#fff" stroke="#2563eb" stroke-width="2"/>`).join('');
    $('user-chart').innerHTML = `<defs><linearGradient id="admin-user-area" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#2563eb" stop-opacity=".24"/><stop offset="1" stop-color="#2563eb" stop-opacity="0"/></linearGradient></defs>
      ${grid}${xLabels}<path d="${previousPath}" fill="none" stroke="#c8a24a" stroke-width="2" stroke-dasharray="5 5" stroke-linecap="round"/>
      <path d="${areaPath}" fill="url(#admin-user-area)"/><path d="${currentPath}" fill="none" stroke="#2563eb" stroke-width="3" stroke-linecap="round"/>${dots}`;
  }

  function renderSubjects(s) {
    const subjects = Array.isArray(s.open_courses_by_subject) ? s.open_courses_by_subject : [];
    const top = subjects.slice(0, 5);
    const rest = subjects.slice(5).reduce((sum, item) => sum + num(item.count), 0);
    if (rest) top.push({ subject: 'Khác', count: rest });
    const total = top.reduce((sum, item) => sum + num(item.count), 0);
    const radius = 52;
    const circumference = 2 * Math.PI * radius;
    let offset = 0;
    let rings = `<circle cx="70" cy="70" r="${radius}" fill="none" stroke="#eef3fd" stroke-width="16"/>`;
    top.forEach((item, index) => {
      const length = total ? (num(item.count) / total) * circumference : 0;
      const visible = Math.max(length - 3, 0);
      rings += `<circle cx="70" cy="70" r="${radius}" fill="none" stroke="${COLORS[index % COLORS.length]}" stroke-width="16" stroke-dasharray="${visible} ${circumference - visible}" stroke-dashoffset="${-offset}" transform="rotate(-90 70 70)"/>`;
      offset += length;
    });
    $('subject-chart').innerHTML = `${rings}<text class="admin-home__donut-total" x="70" y="72" text-anchor="middle">${formatNum(total)}</text><text class="admin-home__donut-label" x="70" y="90" text-anchor="middle">khóa học</text>`;
    $('subject-legend').innerHTML = top.length
      ? top.map((item, index) => `<li><i style="background:${COLORS[index % COLORS.length]}"></i>${esc(item.subject)}<strong>${formatNum(item.count)}</strong></li>`).join('')
      : '<li class="admin-home__legend-empty">Chưa có khóa học đang mở</li>';
  }

  function workItem(iconName, tone, title, status, detail, href, buttonLabel) {
    return `<div class="admin-home__work-item">
      <span class="admin-home__work-icon admin-home__work-icon--${tone}">${icon(iconName)}</span>
      <div class="admin-home__work-copy"><h3>${title}</h3><p class="${status === 'ok' ? 'is-ok' : status === 'bad' ? 'is-bad' : 'is-warn'}">${detail}</p></div>
      <a class="admin-home__button ${status === 'ok' ? 'admin-home__button--soft' : ''}" href="${esc(href || '#')}">${buttonLabel}</a>
    </div>`;
  }

  function renderTodo(s) {
    const total = num(s.pending_teachers) + num(s.pending_courses) + num(s.pending_posts) + num(s.pending_achievements);
    const approvals = ROUTES.adminApprovals || '#';
    const monitor = ROUTES.adminMonitor || '#';
    $('pending-total').textContent = formatNum(total);
    $('online-users').textContent = formatNum(s.online_users);
    $('pending-grid').innerHTML = pendingItems(s);
    $('todo-grid').innerHTML =
      workItem('check', 'blue', 'Duyệt hồ sơ &amp; nội dung', total ? 'warn' : 'ok', total ? `${formatNum(total)} mục đang chờ xử lý` : 'Đã xử lý hết', approvals, total ? 'Duyệt ngay' : 'Mở trang duyệt') +
      workItem('pulse', 'gold', 'Giám sát hệ thống', num(s.abandoned_courses) ? 'bad' : 'ok', num(s.abandoned_courses) ? `${formatNum(s.abandoned_courses)} khóa học nghỉ ngang` : 'Không có khóa học nghỉ ngang', monitor, 'Xem giám sát');
    $('review-list').innerHTML =
      workItem('award', 'gold', 'Thành tích', num(s.pending_achievements) ? 'warn' : 'ok', num(s.pending_achievements) ? `${formatNum(s.pending_achievements)} yêu cầu chờ duyệt` : 'Đã xử lý hết', ROUTES.achievements, 'Mở trang') +
      workItem('post', 'sky', 'Cộng đồng', num(s.pending_posts) ? 'warn' : 'ok', num(s.pending_posts) ? `${formatNum(s.pending_posts)} bài đăng chờ duyệt` : 'Đã xử lý hết', ROUTES.community, 'Mở trang');
  }

  function renderActivity(s) {
    const items = Array.isArray(s.recent_activity) ? s.recent_activity : [];
    $('activity-list').innerHTML = items.length
      ? items.map((item) => {
        const time = new Date(item.created_at);
        const timeText = Number.isNaN(time.getTime()) ? '' : time.toLocaleString('vi-VN', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' });
        return `<li class="admin-home__activity-item"><span class="admin-home__activity-dot"></span><div><p><strong>${esc(item.actor)}</strong> ${esc(item.action)}</p><time>${esc(timeText)}</time></div></li>`;
      }).join('')
      : '<li class="admin-home__empty">Chưa có hoạt động cần theo dõi.</li>';
  }

  function initials(name) {
    return String(name || '').trim().split(/\s+/).slice(-2).map((part) => part.charAt(0)).join('').toLocaleUpperCase('vi-VN') || 'GS';
  }

  function renderTeachers(s) {
    const teachers = Array.isArray(s.featured_teachers) ? s.featured_teachers : [];
    $('featured-teachers').innerHTML = teachers.length
      ? teachers.map((teacher, index) => `<tr>
          <td><div class="admin-home__teacher"><span class="admin-home__avatar admin-home__avatar--${index % 5}">${esc(initials(teacher.name))}</span><strong>${esc(teacher.name)}</strong></div></td>
          <td><span class="admin-home__subject-chip">${esc(teacher.subject)}</span></td>
          <td class="admin-home__hide-small">${formatNum(teacher.courses)}</td>
          <td class="admin-home__align-right"><span class="admin-home__rating">${icon('star')}${Number(teacher.rating || 0).toLocaleString('vi-VN', { minimumFractionDigits: 1, maximumFractionDigits: 1 })}</span></td>
        </tr>`).join('')
      : '<tr><td colspan="4" class="admin-home__empty">Chưa có gia sư đủ dữ liệu đánh giá.</td></tr>';
  }

  function renderPerformance(s) {
    const metrics = [
      { label: 'Tài khoản đang hoạt động', value: s.users_active, total: s.users_total },
      { label: 'Hồ sơ gia sư đã duyệt', value: s.teachers_approved, total: s.teachers_total },
      { label: 'Khóa học đang mở', value: s.open_courses, total: s.total_courses },
      { label: 'Buổi học hoàn tất', value: s.sessions_completed, total: s.sessions_total },
    ];
    $('performance-list').innerHTML = metrics.map((metric, index) => {
      const value = num(metric.value), total = num(metric.total);
      const ratio = total ? Math.min(100, Math.round(value / total * 100)) : 0;
      const text = total ? `${formatNum(value)} / ${formatNum(total)}` : 'Chưa có dữ liệu';
      return `<div class="admin-home__performance-item"><div class="admin-home__performance-label"><span>${metric.label}</span><strong>${text}</strong></div><div class="admin-home__bar${index === 3 ? ' admin-home__bar--gold' : ''}"><span style="width:${ratio}%"></span></div></div>`;
    }).join('');
  }

  function render(s) {
    const pending = num(s.pending_teachers) + num(s.pending_courses) + num(s.pending_posts) + num(s.pending_achievements);
    $('pending-total').textContent = formatNum(pending);
    $('online-users').textContent = formatNum(s.online_users);
    $('pending-grid').innerHTML = pendingItems(s);
    renderSummary(s);
    renderUserChart(s);
    renderSubjects(s);
    renderTodo(s);
    renderActivity(s);
    renderTeachers(s);
    renderPerformance(s);
  }

  function renderError(err) {
    const message = 'Không tải được số liệu: ' + GsUi.firstErrorMessage(err);
    const textTargets = ['pending-total', 'online-users'];
    const htmlTargets = {
      'pending-grid': errorBlock(message),
      'summary-grid': errorBlock(message),
      'todo-grid': errorBlock('Không tải được danh sách việc cần làm.'),
      'review-list': '<p class="admin-home__empty">Không tải được số liệu nghiệm thu.</p>',
      'activity-list': '<li class="admin-home__empty">Không tải được hoạt động.</li>',
      'featured-teachers': '<tr><td colspan="4" class="admin-home__empty">Không tải được dữ liệu gia sư.</td></tr>',
      'performance-list': '<p class="admin-home__empty">Không tải được số liệu hiệu suất.</p>',
      'user-chart': '',
      'subject-chart': '',
      'subject-legend': '<li class="admin-home__legend-empty">Không tải được số liệu.</li>',
    };

    textTargets.forEach((id) => {
      const element = $(id);
      if (element) element.textContent = '—';
      else console.error(`Admin dashboard is missing #${id}`);
    });
    Object.entries(htmlTargets).forEach(([id, html]) => {
      const element = $(id);
      if (element) element.innerHTML = html;
      else console.error(`Admin dashboard is missing #${id}`);
    });
  }

  function load() {
    const mine = ++seq;
    lastLoadAt = Date.now();
    GsApi.get('/admin/monitor/summary', { _t: Date.now() })
      .then((summary) => {
        if (mine !== seq) return;
        try {
          render(summary || {});
          hasData = true;
        } catch (error) {
          renderError(error);
        }
      })
      .catch((error) => {
        if (mine !== seq) return;
        if (!hasData) renderError(error);
      });
  }

  SLOTS.forEach((id) => {
    const element = $(id);
    if (element) element.addEventListener('click', (event) => {
      if (event.target.closest('[data-retry]')) {
        hasData = false;
        load();
      }
    });
  });

  window.addEventListener('pageshow', (event) => { if (event.persisted) load(); });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && Date.now() - lastLoadAt > REFRESH_AFTER_MS) load();
  });

  drawDate();
  load();
})();
