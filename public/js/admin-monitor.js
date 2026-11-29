// Giám sát hệ thống (Admin): thẻ thống kê, danh sách khóa học phân trang ở backend (10/trang), khóa nghỉ ngang.
(function () {
  const esc = (v) => GsUi.escapeHtml(v);
  const zone = document.getElementById('monitor-alert-zone');
  const tbody = document.getElementById('courses-tbody');
  let page = 1;
  let lastPage = 1;

  function loadSummary() {
    GsApi.get('/admin/monitor/summary').then((s) => {
      const cards = [
        ['Tổng số khóa học', s.total_courses, ''],
        ['Khóa học đang mở', s.open_courses, 'Đã duyệt và đang công khai'],
        ['Khóa học chờ duyệt', s.pending_courses, 'Xử lý tại Duyệt nội dung'],
        ['Hồ sơ gia sư chờ duyệt', s.pending_teachers, ''],
        ['Bài cộng đồng chờ duyệt', s.pending_posts, `${s.pending_achievements} yêu cầu thành tích đang chờ`],
        ['Khóa học đã nghỉ ngang', s.abandoned_courses, 'Vượt ngưỡng buổi bỏ lỡ'],
        ['Buổi học bị bỏ lỡ', s.missed_sessions, ''],
        ['Đăng ký bị bỏ dở', s.abandoned_enrollments, ''],
      ];
      document.getElementById('monitor-summary-grid').innerHTML = cards.map(([l, v, n]) => `
        <article class="card stat-card"><p class="stat-card__label">${esc(l)}</p><p class="stat-card__value">${Number(v || 0)}</p>${n ? `<p class="stat-card__delta">${esc(n)}</p>` : ''}</article>`).join('');
    }).catch(() => { document.getElementById('monitor-summary-grid').innerHTML = '<p class="text-secondary text-sm">Không tải được số liệu.</p>'; });
  }

  function loadCourses() {
    tbody.innerHTML = '<tr><td colspan="7" class="text-sm text-secondary">Đang tải…</td></tr>';
    GsApi.get('/admin/courses', {
      q: document.getElementById('c-q').value.trim(),
      status: document.getElementById('c-status').value,
      page,
    }).then((res) => {
      lastPage = res.last_page || 1;
      document.getElementById('courses-total').textContent = `${res.total} khóa học · trang ${res.current_page}/${lastPage}`;
      document.getElementById('c-prev').disabled = page <= 1;
      document.getElementById('c-next').disabled = page >= lastPage;
      const items = res.data || [];
      if (!items.length) { tbody.innerHTML = '<tr><td colspan="7" class="ax-empty">Không có khóa học phù hợp.</td></tr>'; return; }
      tbody.innerHTML = items.map((c) => `
        <tr>
          <td title="${esc(c.id)}">${esc(String(c.id).slice(0, 8))}</td>
          <td>${esc(c.subject)}</td>
          <td>${esc(((c.teacher || {}).user || {}).full_name || '—')}</td>
          <td>${Number(c.students_count || 0)} đang học${c.pending_enrollments ? ` · ${Number(c.pending_enrollments)} chờ` : ''}</td>
          <td>${AdminCourses.badge(c.review_state)}</td>
          <td>${esc(GsUi.formatDate(c.created_at))}</td>
          <td><button class="btn btn--outline btn--sm" data-course="${esc(c.id)}">Xem chi tiết</button></td>
        </tr>`).join('');
    }).catch((err) => { tbody.innerHTML = `<tr><td colspan="7" class="text-sm text-secondary">${esc(GsUi.firstErrorMessage(err))}</td></tr>`; });
  }

  function changed(msg) { GsUi.showAlert(zone, msg, 'success'); loadSummary(); loadCourses(); }

  tbody.addEventListener('click', (e) => {
    const b = e.target.closest('[data-course]');
    if (b) AdminCourses.openDetail(b.dataset.course, changed);
  });
  document.getElementById('c-filter').addEventListener('click', () => { page = 1; loadCourses(); });
  document.getElementById('c-status').addEventListener('change', () => { page = 1; loadCourses(); });
  document.getElementById('c-q').addEventListener('keydown', (e) => { if (e.key === 'Enter') { page = 1; loadCourses(); } });
  document.getElementById('c-prev').addEventListener('click', () => { if (page > 1) { page--; loadCourses(); } });
  document.getElementById('c-next').addEventListener('click', () => { if (page < lastPage) { page++; loadCourses(); } });

  GsApi.get('/admin/monitor/abandoned-courses').then((courses) => {
    const ab = document.getElementById('abandoned-tbody');
    if (!courses.length) { ab.innerHTML = '<tr><td colspan="4" class="text-sm text-secondary">Không có khóa học nào có dấu hiệu nghỉ ngang.</td></tr>'; return; }
    const statusBadge = {
      abandoned: ['badge--danger', 'Nghỉ ngang — đã đóng khóa'],
      warning: ['badge--warning', 'Cảnh báo — sắp nghỉ ngang'],
      watching: ['badge--info', 'Đang theo dõi'],
    };
    ab.innerHTML = courses.map((c) => {
      const [cls, text] = statusBadge[c.monitor_status] || ['badge--info', c.monitor_status];
      return `<tr><td>${esc(c.subject)}</td><td>${esc(((c.teacher || {}).user || {}).full_name || '')}</td><td>${c.missed_sessions}/${c.total_sessions} buổi</td><td><span class="badge ${cls}">${text}</span></td></tr>`;
    }).join('');
  }).catch(() => { document.getElementById('abandoned-tbody').innerHTML = '<tr><td colspan="4" class="text-sm text-secondary">Không tải được danh sách.</td></tr>'; });

  loadSummary();
  loadCourses();
})();
