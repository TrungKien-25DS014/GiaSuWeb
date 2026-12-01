// Giám sát Admin: số liệu, biểu đồ và danh sách dùng dữ liệu thật từ các API quản trị.
(function () {
  const $ = (id) => document.getElementById(id);
  const esc = (value) => GsUi.escapeHtml(value == null ? '' : String(value));
  const num = (value) => Number(value) || 0;
  const formatNum = (value) => new Intl.NumberFormat('vi-VN').format(num(value));
  const summaryGrid = $('monitor-summary-grid');
  const coursesBody = $('courses-tbody');
  const abandonedBody = $('abandoned-tbody');
  const refreshButton = $('refresh');
  let page = 1;
  let lastPage = 1;

  const ICONS = {
    book: '<path d="M2 3h6a4 4 0 0 1 4 4v14a3 3 0 0 0-3-3H2z"/><path d="M22 3h-6a4 4 0 0 0-4 4v14a3 3 0 0 1 3-3h7z"/>',
    check: '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
    clock: '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    teacher: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/>',
    post: '<path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"/>',
    warn: '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
    calendar: '<rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/><line x1="10" y1="14" x2="14" y2="18"/><line x1="14" y1="14" x2="10" y2="18"/>',
    user: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="17" y1="11" x2="23" y2="11"/>',
  };
  const icon = (name) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${ICONS[name] || ''}</svg>`;

  function errorMessage(err) {
    return GsUi.firstErrorMessage(err);
  }

  function retryMarkup(target) {
    return `<button type="button" class="admin-monitor__retry" data-retry="${target}">Thử lại</button>`;
  }

  function renderSummary(s) {
    const cards = [
      ['blue', 'book', s.total_courses, 'Tổng số khóa học', 'Toàn bộ trạng thái'],
      ['teal', 'check', s.open_courses, 'Khóa học đang mở', 'Đã duyệt và đang công khai'],
      ['amber', 'clock', s.pending_courses, 'Khóa học chờ duyệt', 'Xử lý tại Duyệt nội dung'],
      ['indigo', 'teacher', s.pending_teachers, 'Hồ sơ gia sư chờ duyệt', ''],
      ['sky', 'post', s.pending_posts, 'Bài cộng đồng chờ duyệt', `${formatNum(s.pending_achievements)} yêu cầu thành tích đang chờ`],
      ['rose', 'warn', s.abandoned_courses, 'Khóa học đã nghỉ ngang', 'Đã vượt ngưỡng buổi bỏ lỡ'],
      ['navy', 'calendar', s.missed_sessions, 'Buổi học bị bỏ lỡ', 'Tổng số buổi đã ghi nhận'],
      ['slate', 'user', s.abandoned_enrollments, 'Đăng ký bị bỏ dở', 'Học sinh đã rời khóa học'],
    ];
    summaryGrid.innerHTML = cards.map(([color, image, value, label, note]) => `<article class="admin-monitor__stat admin-monitor__stat--${color}${num(value) ? '' : ' is-zero'}">
      <span class="admin-monitor__stat-icon">${icon(image)}</span>
      <strong class="admin-monitor__stat-value">${formatNum(value)}</strong>
      <span class="admin-monitor__stat-label">${label}</span>
      <span class="admin-monitor__stat-note">${note || '&nbsp;'}</span>
    </article>`).join('');
    renderBars(s.missed_sessions_by_week || []);
    renderDonut(s);
  }

  function renderBars(weeks) {
    const values = Array.isArray(weeks) ? weeks : [];
    if (!values.length) {
      $('barChart').innerHTML = '<text x="320" y="120" text-anchor="middle">Chưa có dữ liệu theo tuần</text>';
      return;
    }

    const width = 640, height = 240, left = 34, right = 12, top = 24, bottom = 32;
    const slot = (width - left - right) / values.length;
    const barWidth = Math.min(46, slot * .58);
    const maximum = Math.max(2, ...values.map((item) => num(item.count)));
    const step = Math.max(1, Math.ceil(maximum / 4));
    const chartMax = step * 4;
    const y = (value) => top + (1 - num(value) / chartMax) * (height - top - bottom);
    const highest = Math.max(...values.map((item) => num(item.count)));
    let markup = `<defs>
      <linearGradient id="monitor-bar-blue" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#3b82f6"/><stop offset="1" stop-color="#1d4ed8"/></linearGradient>
      <linearGradient id="monitor-bar-gold" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#e9d8a6"/><stop offset="1" stop-color="#c8a24a"/></linearGradient>
    </defs>`;
    for (let tick = 0; tick <= 4; tick += 1) {
      const value = step * tick;
      markup += `<line x1="${left}" x2="${width - right}" y1="${y(value)}" y2="${y(value)}" stroke="#e8effc"/><text x="${left - 8}" y="${y(value) + 4}" text-anchor="end">${value}</text>`;
    }
    values.forEach((week, index) => {
      const value = num(week.count);
      const x = left + index * slot + (slot - barWidth) / 2;
      const barY = y(value);
      const label = String(week.label || '');
      markup += `<rect x="${x}" y="${barY}" width="${barWidth}" height="${Math.max(0, y(0) - barY)}" rx="7" fill="url(#${value === highest && value > 0 ? 'monitor-bar-gold' : 'monitor-bar-blue'})"/>`;
      markup += `<text class="admin-monitor__chart-value" x="${x + barWidth / 2}" y="${barY - 7}" text-anchor="middle">${value}</text>`;
      markup += `<text x="${x + barWidth / 2}" y="${height - 8}" text-anchor="middle">${esc(label)}</text>`;
    });
    $('barChart').innerHTML = markup;
  }

  function renderDonut(s) {
    const parts = [
      ['Đang mở', num(s.open_courses), '#1d4ed8'],
      ['Chờ duyệt', num(s.pending_courses), '#c8a24a'],
      ['Bản nháp', num(s.draft_courses), '#93c5fd'],
      ['Bị từ chối', num(s.rejected_courses), '#e11d48'],
      ['Đã đóng', num(s.closed_courses), '#94a3b8'],
    ];
    const radius = 52;
    const circumference = 2 * Math.PI * radius;
    const total = parts.reduce((sum, part) => sum + part[1], 0);
    let offset = 0;
    let rings = `<circle cx="70" cy="70" r="${radius}" fill="none" stroke="#eef3fd" stroke-width="16"/>`;
    parts.forEach((part) => {
      const length = total ? (part[1] / total) * circumference : 0;
      const visible = Math.max(length - 3, 0);
      if (part[1]) {
        rings += `<circle cx="70" cy="70" r="${radius}" fill="none" stroke="${part[2]}" stroke-width="16" stroke-dasharray="${visible} ${circumference - visible}" stroke-dashoffset="${-offset}" transform="rotate(-90 70 70)"/>`;
      }
      offset += length;
    });
    $('donut').innerHTML = `${rings}<text class="admin-monitor__donut-total" x="70" y="72" text-anchor="middle">${formatNum(total)}</text><text class="admin-monitor__donut-label" x="70" y="90" text-anchor="middle">khóa học</text>`;
    $('donutLegend').innerHTML = parts.map(([label, count, color]) => `<li><i style="background:${color}"></i>${label}<strong>${formatNum(count)}</strong></li>`).join('');
  }

  function renderHealth(courses) {
    const attention = courses.filter((course) => course.monitor_status === 'abandoned' || course.monitor_status === 'warning').length;
    const dot = document.querySelector('.admin-monitor__live');
    dot.classList.toggle('is-warn', attention > 0);
    $('liveText').textContent = attention ? `${formatNum(attention)} khóa cần chú ý` : 'Hoạt động bình thường';
  }

  function loadSummary() {
    summaryGrid.innerHTML = '<p class="admin-monitor__loading">Đang cập nhật số liệu…</p>';
    GsApi.get('/admin/monitor/summary')
      .then((summary) => {
        renderSummary(summary || {});
        const now = new Date();
        $('updated').textContent = `Cập nhật lúc ${now.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' })} · ${now.toLocaleDateString('vi-VN')}`;
      })
      .catch((err) => {
        summaryGrid.innerHTML = `<div class="admin-monitor__error" role="alert"><p>Không tải được số liệu: ${esc(errorMessage(err))}</p>${retryMarkup('summary')}</div>`;
        $('barChart').innerHTML = '';
        $('donut').innerHTML = '';
        $('donutLegend').innerHTML = '<li class="admin-monitor__empty">Không tải được số liệu.</li>';
      });
  }

  function loadAbandoned() {
    abandonedBody.innerHTML = '<tr><td colspan="4" class="admin-monitor__empty">Đang tải danh sách…</td></tr>';
    GsApi.get('/admin/monitor/abandoned-courses')
      .then((courses) => {
        const items = Array.isArray(courses) ? courses : [];
        $('abCount').textContent = `${formatNum(items.length)} khóa đang theo dõi`;
        renderHealth(items);
        if (!items.length) {
          abandonedBody.innerHTML = '<tr><td colspan="4" class="admin-monitor__empty">Không có khóa học nào có dấu hiệu nghỉ ngang.</td></tr>';
          return;
        }
        const statusBadge = {
          abandoned: ['bad', 'Nghỉ ngang — đã đóng khóa', '#e11d48'],
          warning: ['warn', 'Cảnh báo — sắp nghỉ ngang', '#f59e0b'],
          watching: ['info', 'Đang theo dõi', '#2563eb'],
        };
        abandonedBody.innerHTML = items.map((course) => {
          const [tone, label, color] = statusBadge[course.monitor_status] || ['info', course.monitor_status, '#2563eb'];
          const missed = num(course.missed_sessions);
          const sessions = num(course.total_sessions);
          const percentage = sessions ? Math.min(100, Math.round(missed / sessions * 100)) : 0;
          const teacher = ((course.teacher || {}).user || {}).full_name || '—';
          return `<tr>
            <td class="admin-monitor__course-name"><strong>${esc(course.subject)}</strong></td>
            <td>${esc(teacher)}</td>
            <td><div class="admin-monitor__missed" style="--missed-color:${color}"><span class="admin-monitor__bar"><i style="width:${percentage}%"></i></span><strong>${missed}/${sessions} buổi</strong></div></td>
            <td><span class="admin-monitor__badge admin-monitor__badge--${tone}">${esc(label)}</span></td>
          </tr>`;
        }).join('');
      })
      .catch((err) => {
        $('abCount').textContent = 'Chưa tải được';
        abandonedBody.innerHTML = `<tr><td colspan="4" class="admin-monitor__empty">${esc(errorMessage(err))} ${retryMarkup('abandoned')}</td></tr>`;
      });
  }

  function loadCourses() {
    coursesBody.innerHTML = '<tr><td colspan="7" class="admin-monitor__empty">Đang tải khóa học…</td></tr>';
    GsApi.get('/admin/courses', {
      q: $('c-q').value.trim(),
      status: $('c-status').value,
      page,
    }).then((response) => {
      lastPage = response.last_page || 1;
      page = response.current_page || 1;
      $('courses-total').textContent = `${formatNum(response.total)} khóa học · trang ${formatNum(page)}/${formatNum(lastPage)}`;
      $('c-prev').disabled = page <= 1;
      $('c-next').disabled = page >= lastPage;
      const items = response.data || [];
      if (!items.length) {
        coursesBody.innerHTML = '<tr><td colspan="7" class="admin-monitor__empty">Không có khóa học phù hợp.</td></tr>';
        return;
      }
      coursesBody.innerHTML = items.map((course) => `
        <tr>
          <td class="admin-monitor__hide-small admin-monitor__mono" title="${esc(course.id)}">${esc(String(course.id).slice(0, 8))}</td>
          <td class="admin-monitor__course-name"><strong>${esc(course.subject)}</strong></td>
          <td>${esc(((course.teacher || {}).user || {}).full_name || '—')}</td>
          <td>${formatNum(course.students_count)} đang học${num(course.pending_enrollments) ? ` · ${formatNum(course.pending_enrollments)} chờ` : ''}</td>
          <td>${AdminCourses.badge(course.review_state)}</td>
          <td class="admin-monitor__hide-small">${esc(GsUi.formatDate(course.created_at))}</td>
          <td class="admin-monitor__align-right"><button type="button" class="admin-monitor__button admin-monitor__button--soft" data-course="${esc(course.id)}">Xem chi tiết</button></td>
        </tr>`).join('');
    }).catch((err) => {
      $('courses-total').textContent = '';
      coursesBody.innerHTML = `<tr><td colspan="7" class="admin-monitor__empty">${esc(errorMessage(err))} ${retryMarkup('courses')}</td></tr>`;
    });
  }

  function changed(message) {
    GsUi.showAlert($('monitor-alert-zone'), message, 'success');
    loadSummary();
    loadCourses();
    loadAbandoned();
  }

  $('refresh').addEventListener('click', () => {
    refreshButton.disabled = true;
    loadSummary();
    loadCourses();
    loadAbandoned();
    window.setTimeout(() => { refreshButton.disabled = false; }, 500);
  });
  coursesBody.addEventListener('click', (event) => {
    const button = event.target.closest('[data-course]');
    if (button) AdminCourses.openDetail(button.dataset.course, changed);
  });
  $('c-filter').addEventListener('click', () => { page = 1; loadCourses(); });
  $('c-status').addEventListener('change', () => { page = 1; loadCourses(); });
  $('c-q').addEventListener('keydown', (event) => {
    if (event.key === 'Enter') { page = 1; loadCourses(); }
  });
  $('c-prev').addEventListener('click', () => { if (page > 1) { page -= 1; loadCourses(); } });
  $('c-next').addEventListener('click', () => { if (page < lastPage) { page += 1; loadCourses(); } });
  document.addEventListener('click', (event) => {
    const retry = event.target.closest('[data-retry]');
    if (!retry) return;
    if (retry.dataset.retry === 'summary') loadSummary();
    if (retry.dataset.retry === 'abandoned') loadAbandoned();
    if (retry.dataset.retry === 'courses') loadCourses();
  });

  loadSummary();
  loadCourses();
  loadAbandoned();
})();
