(function () {

  const listEl = document.getElementById('approval-list');
  const alertZone = document.getElementById('approval-alert-zone');
  let currentTab = 'teachers';

  document.querySelectorAll('#approval-tabs [data-tab]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('#approval-tabs [data-tab]').forEach((b) => b.classList.remove('tabs__tab--active'));
      btn.classList.add('tabs__tab--active');
      currentTab = btn.dataset.tab;
      load();
    });
  });

  function load() {
    listEl.innerHTML = '<p class="text-secondary text-sm">Đang tải…</p>';
    if (currentTab === 'teachers') loadTeachers();
    else if (currentTab === 'posts') loadPosts();
    else if (currentTab === 'courses') loadCourses();
    else loadAchievements();
  }

  // ---------- Hồ sơ gia sư ----------
  // Bấm vào hồ sơ => hộp thoại chi tiết (admin-teacher-review.js) có đủ thông tin, xem giấy tờ, Chấp nhận / Từ chối.
  function loadTeachers() {
    GsApi.get('/admin/teacher-approvals', { status: 'pending', per_page: 20 })
      .then((page) => {
        const items = page.data || [];
        if (!items.length) {
          listEl.innerHTML = '<p class="text-secondary text-sm">Không có hồ sơ nào đang chờ duyệt.</p>';
          return;
        }
        listEl.innerHTML = `<p class="text-secondary text-sm">${page.total || items.length} hồ sơ đang chờ duyệt. Bấm vào một hồ sơ để xem đầy đủ và xử lý.</p>` + items.map((t, idx) => {
          const u = t.user || {};
          const docCount = (t.documents || []).length;
          return `
            <article class="card tr-item mt-4" data-open-teacher="${GsUi.escapeHtml(t.id)}">
              <div class="card__body flex gap-4">
                <img class="avatar avatar--lg" src="${GsUi.escapeHtml(u.avatar_url || 'https://i.pravatar.cc/128?u=' + u.id)}" alt="" loading="lazy">
                <div class="w-full">
                  <div class="flex-between">
                    <div>
                      <h3 class="tutor-card__name">${GsUi.escapeHtml(u.full_name || '')}</h3>
                      <p class="tutor-card__subject">${GsUi.escapeHtml(t.subjects || 'Chưa khai báo môn dạy')}${t.experience_years ? ' · ' + t.experience_years + ' năm kinh nghiệm' : ''}</p>
                      <p class="text-sm text-secondary">${docCount} giấy tờ đã nộp${t.review_note ? ' · từng bị từ chối trước đó' : ''}</p>
                    </div>
                    <span class="badge badge--warning">Chờ duyệt</span>
                  </div>
                </div>
              </div>
              <div class="card__footer">
                <span class="text-tertiary text-sm">Gửi lúc ${GsUi.formatDateTime(t.created_at)}</span>
                <button type="button" class="btn btn--primary btn--sm" data-open-teacher-btn="${GsUi.escapeHtml(t.id)}" aria-label="Xem hồ sơ của ${GsUi.escapeHtml(u.full_name || '')}">Xem hồ sơ</button>
              </div>
            </article>`;
        }).join('');

        const byId = new Map(items.map((t) => [t.id, t]));
        const open = (id) => {
          const t = byId.get(id);
          if (!t) return;
          AdminTeacherReview.open(t, (msg, type) => {
            if (!msg) return; // chỉ đóng hộp thoại, chưa xử lý gì
            GsUi.showAlert(alertZone, msg, type || 'success');
            load();
          });
        };
        listEl.querySelectorAll('[data-open-teacher-btn]').forEach((b) => b.addEventListener('click', (e) => { e.stopPropagation(); open(b.dataset.openTeacherBtn); }));
        listEl.querySelectorAll('[data-open-teacher]').forEach((c) => c.addEventListener('click', () => open(c.dataset.openTeacher)));
      })
      .catch((err) => { listEl.innerHTML = `<p class="text-secondary text-sm">Không tải được: ${GsUi.escapeHtml(GsUi.firstErrorMessage(err))}</p>`; });
  }

  // ---------- Khóa học chờ duyệt ----------
  let coursePage = 1;
  function loadCourses() {
    GsApi.get('/admin/courses', { status: 'pending_approval', page: coursePage })
      .then((res) => {
        const items = res.data || [];
        if (!items.length && coursePage > 1) { coursePage = 1; return loadCourses(); }
        if (!items.length) {
          listEl.innerHTML = '<p class="text-secondary text-sm">Không có khóa học nào đang chờ duyệt.</p>';
          return;
        }
        const done = (msg) => { GsUi.showAlert(alertZone, msg, 'success'); load(); };
        listEl.innerHTML = items.map((c, idx) => `
          <article class="card ${idx > 0 ? 'mt-4' : ''}">
            <div class="card__body flex-between">
              <div>
                <h3 class="tutor-card__name">${GsUi.escapeHtml(c.subject)}</h3>
                <p class="tutor-card__subject">Gia sư: ${GsUi.escapeHtml(((c.teacher || {}).user || {}).full_name || '—')} · ${c.num_live_sessions} buổi live</p>
              </div>
              <span class="badge badge--warning">Chờ duyệt</span>
            </div>
            <div class="card__footer">
              <span class="text-tertiary text-sm">Gửi lúc ${GsUi.formatDateTime(c.submitted_at || c.created_at)}</span>
              <div class="flex gap-2">
                <button class="btn btn--outline btn--sm" data-view-course="${c.id}">Xem chi tiết</button>
                <button class="btn btn--outline btn--sm" data-reject-course="${c.id}" data-name="${GsUi.escapeHtml(c.subject)}">Từ chối</button>
                <button class="btn btn--primary btn--sm" data-approve-course="${c.id}" data-name="${GsUi.escapeHtml(c.subject)}">Duyệt</button>
              </div>
            </div>
          </article>`).join('') + `
          <div class="ax-pager">
            <span class="text-sm text-secondary">${res.total} khóa chờ duyệt · trang ${res.current_page}/${res.last_page}</span>
            <div class="flex gap-2">
              <button class="btn btn--outline btn--sm" id="cp-prev" ${res.current_page <= 1 ? 'disabled' : ''}>← Trước</button>
              <button class="btn btn--outline btn--sm" id="cp-next" ${res.current_page >= res.last_page ? 'disabled' : ''}>Sau →</button>
            </div>
          </div>`;
        listEl.querySelectorAll('[data-view-course]').forEach((b) => b.addEventListener('click', () => AdminCourses.openDetail(b.dataset.viewCourse, done)));
        listEl.querySelectorAll('[data-approve-course]').forEach((b) => b.addEventListener('click', () => AdminCourses.openApprove(b.dataset.approveCourse, b.dataset.name, done)));
        listEl.querySelectorAll('[data-reject-course]').forEach((b) => b.addEventListener('click', () => AdminCourses.openReject(b.dataset.rejectCourse, b.dataset.name, done)));
        const prev = document.getElementById('cp-prev'); const next = document.getElementById('cp-next');
        if (prev) prev.addEventListener('click', () => { coursePage--; load(); });
        if (next) next.addEventListener('click', () => { coursePage++; load(); });
      })
      .catch((err) => { listEl.innerHTML = `<p class="text-secondary text-sm">Không tải được: ${GsUi.escapeHtml(GsUi.firstErrorMessage(err))}</p>`; });
  }

  // ---------- Bài đăng cộng đồng ----------
  function loadPosts() {
    GsApi.get('/admin/posts', { status: 'pending', per_page: 20 })
      .then((page) => {
        const items = page.data || [];
        if (!items.length) {
          listEl.innerHTML = '<p class="text-secondary text-sm">Không có bài đăng nào đang chờ duyệt.</p>';
          return;
        }
        listEl.innerHTML = items.map((p, idx) => {
          const author = p.author || {};
          return `
            <article class="card ${idx > 0 ? 'mt-4' : ''}">
              <div class="post-card__body">
                <header class="post-card__header">
                  <img class="avatar avatar--sm" src="${author.avatar_url || 'https://i.pravatar.cc/64?u=' + author.id}" alt="Ảnh đại diện ${GsUi.escapeHtml(author.full_name || '')}">
                  <div>
                    <p class="post-card__author">${GsUi.escapeHtml(author.full_name || '')}</p>
                    <time class="post-card__time">${GsUi.formatDateTime(p.created_at)}</time>
                  </div>
                </header>
                <p class="post-card__content">${GsUi.escapeHtml(p.content)}</p>
              </div>
              <div class="card__footer">
                <span class="badge badge--warning">Chờ duyệt</span>
                <div class="flex gap-2">
                  <button class="btn btn--outline btn--sm" data-reject-post="${p.id}">Từ chối</button>
                  <button class="btn btn--primary btn--sm" data-approve-post="${p.id}">Duyệt hiển thị</button>
                </div>
              </div>
            </article>`;
        }).join('');

        listEl.querySelectorAll('[data-approve-post]').forEach((b) => b.addEventListener('click', () => {
          GsApi.post(`/admin/posts/${b.dataset.approvePost}/approve`).then(() => { GsUi.showAlert(alertZone, 'Đã duyệt bài đăng.', 'success'); load(); }).catch((err) => GsUi.showAlert(alertZone, GsUi.firstErrorMessage(err)));
        }));
        listEl.querySelectorAll('[data-reject-post]').forEach((b) => b.addEventListener('click', () => {
          if (!window.confirm('Từ chối bài đăng này? Bài sẽ không được hiển thị.')) return;
          GsApi.post(`/admin/posts/${b.dataset.rejectPost}/reject`).then(() => { GsUi.showAlert(alertZone, 'Đã từ chối bài đăng.', 'success'); load(); }).catch((err) => GsUi.showAlert(alertZone, GsUi.firstErrorMessage(err)));
        }));
      })
      .catch((err) => { listEl.innerHTML = `<p class="text-secondary text-sm">Không tải được: ${GsUi.escapeHtml(GsUi.firstErrorMessage(err))}</p>`; });
  }

  // ---------- Yêu cầu thành tích ----------
  // Link ảnh minh chứng cố ý KHÔNG dùng rel=noreferrer: API cần Referer cùng host để nhận session (Sanctum stateful).
  function loadAchievements() {
    GsApi.get('/admin/achievements', { status: 'pending', per_page: 20 })
      .then((page) => {
        const items = page.data || [];
        if (!items.length) {
          listEl.innerHTML = '<p class="text-secondary text-sm">Không có yêu cầu thành tích nào đang chờ duyệt.</p>';
          return;
        }
        listEl.innerHTML = items.map((a, idx) => {
          const student = a.student || {};
          return `
            <article class="card ${idx > 0 ? 'mt-4' : ''}">
              <div class="card__body flex-between">
                <div class="flex gap-4">
                  <img class="avatar avatar--md" src="${student.avatar_url || 'https://i.pravatar.cc/64?u=' + student.id}" alt="Ảnh đại diện ${GsUi.escapeHtml(student.full_name || '')}">
                  <div>
                    <p class="tutor-card__name">${GsUi.escapeHtml(student.full_name || '')}</p>
                    <p class="tutor-card__subject">Yêu cầu: ${GsUi.escapeHtml(a.level)}</p>
                  </div>
                </div>
                <span class="badge badge--warning">Chờ duyệt</span>
              </div>
              <div class="card__footer">
                <span class="text-tertiary text-sm">${GsUi.escapeHtml(a.description || 'Không có mô tả')}${a.evidence_url ? ` · <a href="${GsUi.escapeHtml(a.evidence_url)}" target="_blank" rel="noopener noreferrer">Xem link minh chứng</a>` : ''}${a.has_evidence_image ? ` · <a href="${GsUi.escapeHtml((window.GS_CONFIG.API_BASE_URL || '/api') + '/admin/achievements/' + a.id + '/evidence-image')}" target="_blank" rel="noopener">Xem ảnh minh chứng</a>` : ''}</span>
                <div class="flex gap-2">
                  <button class="btn btn--outline btn--sm" data-reject-ach="${a.id}">Từ chối</button>
                  <button class="btn btn--primary btn--sm" data-approve-ach="${a.id}">Cấp huy hiệu</button>
                </div>
              </div>
            </article>`;
        }).join('');

        listEl.querySelectorAll('[data-approve-ach]').forEach((b) => b.addEventListener('click', () => {
          GsApi.post(`/admin/achievements/${b.dataset.approveAch}/approve`).then(() => { GsUi.showAlert(alertZone, 'Đã cấp huy hiệu.', 'success'); load(); }).catch((err) => GsUi.showAlert(alertZone, GsUi.firstErrorMessage(err)));
        }));
        listEl.querySelectorAll('[data-reject-ach]').forEach((b) => b.addEventListener('click', () => {
          GsApi.post(`/admin/achievements/${b.dataset.rejectAch}/reject`).then(() => { GsUi.showAlert(alertZone, 'Đã từ chối yêu cầu.', 'success'); load(); }).catch((err) => GsUi.showAlert(alertZone, GsUi.firstErrorMessage(err)));
        }));
      })
      .catch((err) => { listEl.innerHTML = `<p class="text-secondary text-sm">Không tải được: ${GsUi.escapeHtml(GsUi.firstErrorMessage(err))}</p>`; });
  }

  load();
})();
