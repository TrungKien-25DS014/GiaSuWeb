(function () {
  const listEl = document.getElementById('approval-list');
  const alertEl = document.getElementById('approval-alert');
  const totalEl = document.getElementById('total-pending');
  const titleEl = document.getElementById('list-title');
  const listCountEl = document.getElementById('list-count');
  const tabsEl = document.getElementById('approval-tabs');
  if (!listEl || !alertEl || !totalEl || !titleEl || !listCountEl || !tabsEl) return;

  const icons = {
    clock: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
    book: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"/><path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2z"/></svg>',
    file: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/></svg>',
    cap: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10 12 5 2 10l10 5 10-5Z"/><path d="M6 12.5v4.2c0 1.4 2.7 2.8 6 2.8s6-1.4 6-2.8v-4.2"/></svg>',
    video: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="14" height="12" rx="2"/><path d="m22 8-6 4 6 4z"/></svg>',
    alert: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/><path d="M12 9v4M12 17h.01"/></svg>',
    link: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>',
    image: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="m21 15-5-5L5 21"/></svg>',
    check: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>',
    eye: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>',
    inbox: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-6l-2 3h-4l-2-3H2"/><path d="M5.5 5.1 2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.7 4H7.3a2 2 0 0 0-1.8 1.1z"/></svg>',
  };
  const escape = (value) => GsUi.escapeHtml(value == null ? '' : String(value));
  const numberFormat = new Intl.NumberFormat('vi-VN');
  const badge = '<span class="ap-badge">Chờ duyệt</span>';
  const emptyCounts = { teachers: null, posts: null, courses: null, achievements: null };
  const counts = { ...emptyCounts };
  const tabs = {
    teachers: {
      title: 'Hồ sơ gia sư',
      empty: 'Không có hồ sơ nào đang chờ duyệt.',
      path: '/admin/teacher-approvals',
      params: { status: 'pending', per_page: 20 },
      render: renderTeacher,
    },
    posts: {
      title: 'Bài đăng cộng đồng',
      empty: 'Không có bài đăng nào đang chờ duyệt.',
      path: '/admin/posts',
      params: { status: 'pending', per_page: 20 },
      render: renderPost,
    },
    courses: {
      title: 'Khóa học',
      empty: 'Không có khóa học nào đang chờ duyệt.',
      path: '/admin/courses',
      params: { status: 'pending_approval' },
      render: renderCourse,
    },
    achievements: {
      title: 'Yêu cầu thành tích',
      empty: 'Không có yêu cầu thành tích nào đang chờ duyệt.',
      path: '/admin/achievements',
      params: { status: 'pending', per_page: 20 },
      render: renderAchievement,
    },
  };

  const requestedTab = new URLSearchParams(window.location.search).get('tab');
  let currentTab = Object.prototype.hasOwnProperty.call(tabs, requestedTab) ? requestedTab : 'teachers';
  let coursePage = 1;
  let listRequest = 0;
  let countsRequest = 0;
  let alertTimer;
  let currentItems = [];

  function initials(name) {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    return parts.length ? parts.slice(-2).map((part) => part[0]).join('').toUpperCase() : '?';
  }

  function safeHttpUrl(value) {
    if (!value) return '';
    try {
      const url = new URL(String(value), window.location.origin);
      return url.protocol === 'http:' || url.protocol === 'https:' ? url.href : '';
    } catch (error) {
      return '';
    }
  }

  function avatar(user, tone) {
    const name = user.full_name || '';
    const url = safeHttpUrl(user.avatar_url);
    if (url) return `<img class="ap-avatar${tone ? ` ${tone}` : ''}" src="${escape(url)}" alt="" loading="lazy">`;
    return `<span class="ap-avatar${tone ? ` ${tone}` : ''}" aria-hidden="true">${escape(initials(name))}</span>`;
  }

  function timeRow(value) {
    return `<span class="ap-time">${icons.clock}${escape(GsUi.formatDateTime(value))}</span>`;
  }

  function renderTeacher(teacher) {
    const user = teacher.user || {};
    const documents = Array.isArray(teacher.documents) ? teacher.documents.length : 0;
    return `
      <article class="ap-item" data-open-teacher="${escape(teacher.id)}" tabindex="0" aria-label="Mở hồ sơ gia sư ${escape(user.full_name || '')}">
        <div class="ap-item__body">
          <div class="ap-item__top">
            ${avatar(user)}
            <div class="ap-item__who">
              <h3 class="ap-item__name">${escape(user.full_name || 'Chưa có tên')}</h3>
              <p class="ap-item__sub">${escape(teacher.subjects || 'Chưa khai báo môn dạy')}</p>
            </div>
            ${badge}
          </div>
          <div class="ap-chips">
            ${teacher.experience_years ? `<span class="ap-chip">${icons.cap}${escape(teacher.experience_years)} năm kinh nghiệm</span>` : ''}
            <span class="ap-chip ap-chip--blue">${icons.file}${numberFormat.format(documents)} giấy tờ</span>
            ${teacher.review_note ? `<span class="ap-chip ap-chip--warn">${icons.alert}Từng bị từ chối</span>` : ''}
          </div>
        </div>
        <div class="ap-item__foot">
          ${timeRow(teacher.created_at)}
          <div class="ap-actions"><button type="button" class="ap-btn ap-btn--primary" data-open-teacher-btn="${escape(teacher.id)}" aria-label="Xem hồ sơ của ${escape(user.full_name || '')}">${icons.eye}Xem hồ sơ</button></div>
        </div>
      </article>`;
  }

  function renderCourse(course) {
    const teacher = (course.teacher || {}).user || {};
    return `
      <article class="ap-item">
        <div class="ap-item__body">
          <div class="ap-item__top">
            <span class="ap-avatar ap-avatar--course" aria-hidden="true">${icons.book}</span>
            <div class="ap-item__who">
              <h3 class="ap-item__name ap-item__name--wrap" title="${escape(course.subject)}">${escape(course.subject || 'Khóa học chưa có tên')}</h3>
              <p class="ap-item__sub">${escape(teacher.full_name || '—')}</p>
            </div>
            ${badge}
          </div>
          <div class="ap-chips">
            <span class="ap-chip ap-chip--blue">${icons.video}${escape(course.num_live_sessions || 0)} buổi live</span>
            ${timeRow(course.submitted_at || course.created_at)}
          </div>
        </div>
        <div class="ap-item__foot ap-item__foot--end">
          <div class="ap-actions">
            <button type="button" class="ap-btn ap-btn--ghost" data-view-course="${escape(course.id)}">Chi tiết</button>
            <button type="button" class="ap-btn ap-btn--danger" data-reject-course="${escape(course.id)}" data-name="${escape(course.subject)}">Từ chối</button>
            <button type="button" class="ap-btn ap-btn--primary" data-approve-course="${escape(course.id)}" data-name="${escape(course.subject)}">${icons.check}Duyệt</button>
          </div>
        </div>
      </article>`;
  }

  function renderPost(post) {
    const author = post.author || {};
    return `
      <article class="ap-item">
        <div class="ap-item__body">
          <div class="ap-item__top">
            ${avatar(author, 'ap-avatar--teal')}
            <div class="ap-item__who">
              <h3 class="ap-item__name">${escape(author.full_name || 'Người dùng')}</h3>
              <p class="ap-item__sub">Bài đăng cộng đồng</p>
            </div>
            ${badge}
          </div>
          <p class="ap-quote">${escape(post.content || '')}</p>
          ${(post.attachments || []).length ? `<div class="ap-post-media">${post.attachments.map((file) => file.is_image
            ? `<a href="${escape(file.url)}" target="_blank" rel="noopener"><img src="${escape(file.url)}" alt="${escape(file.original_name)}" loading="lazy"></a>`
            : `<a href="${escape(file.url)}">${escape(file.original_name)}</a>`).join('')}</div>` : ''}
        </div>
        <div class="ap-item__foot">
          ${timeRow(post.created_at)}
          <div class="ap-actions">
            <button type="button" class="ap-btn ap-btn--danger" data-reject-post="${escape(post.id)}">Từ chối</button>
            <button type="button" class="ap-btn ap-btn--primary" data-approve-post="${escape(post.id)}">${icons.check}Duyệt hiển thị</button>
          </div>
        </div>
      </article>`;
  }

  function evidenceImageUrl(id) {
    const base = window.GS_CONFIG && window.GS_CONFIG.API_BASE_URL
      ? String(window.GS_CONFIG.API_BASE_URL).replace(/\/$/, '')
      : '/api';
    return `${base}/admin/achievements/${encodeURIComponent(String(id))}/evidence-image`;
  }

  function renderAchievement(achievement) {
    const student = achievement.student || {};
    const links = [];
    const evidenceUrl = safeHttpUrl(achievement.evidence_url);
    if (evidenceUrl) links.push(`<a href="${escape(evidenceUrl)}" target="_blank" rel="noopener">${icons.link}Link minh chứng</a>`);
    if (achievement.has_evidence_image) {
      links.push(`<a href="${escape(evidenceImageUrl(achievement.id))}" target="_blank" rel="noopener">${icons.image}Ảnh minh chứng</a>`);
    }

    return `
      <article class="ap-item">
        <div class="ap-item__body">
          <div class="ap-item__top">
            ${avatar(student, 'ap-avatar--indigo')}
            <div class="ap-item__who">
              <h3 class="ap-item__name">${escape(student.full_name || 'Học sinh')}</h3>
              <p class="ap-item__sub">Học sinh</p>
            </div>
            ${badge}
          </div>
          <div class="ap-chips"><span class="ap-chip ap-chip--gold">${icons.cap}${escape(achievement.level || 'Thành tích')}</span></div>
          ${achievement.description ? `<p class="ap-quote">${escape(achievement.description)}</p>` : ''}
          ${links.length ? `<div class="ap-links">${links.join('')}</div>` : ''}
        </div>
        <div class="ap-item__foot ap-item__foot--end">
          <div class="ap-actions">
            <button type="button" class="ap-btn ap-btn--danger" data-reject-ach="${escape(achievement.id)}">Từ chối</button>
            <button type="button" class="ap-btn ap-btn--primary" data-approve-ach="${escape(achievement.id)}">${icons.check}Cấp huy hiệu</button>
          </div>
        </div>
      </article>`;
  }

  function showAlert(message, type) {
    alertEl.hidden = false;
    alertEl.innerHTML = `<div class="admin-approvals__alert${type === 'error' ? ' admin-approvals__alert--error' : ''}" role="${type === 'error' ? 'alert' : 'status'}">${type === 'error' ? icons.alert : icons.check}${escape(message)}</div>`;
    window.clearTimeout(alertTimer);
    alertTimer = window.setTimeout(() => {
      alertEl.hidden = true;
      alertEl.textContent = '';
    }, 5000);
  }

  function showLoading() {
    listEl.innerHTML = `<div class="admin-approvals__grid" aria-label="Đang tải">${'<div class="ap-skel" aria-hidden="true"></div>'.repeat(6)}</div>`;
  }

  function showError(message) {
    listEl.innerHTML = `
      <div class="ap-state ap-state--error">
        <span class="ap-state__icon" aria-hidden="true">${icons.alert}</span>
        <strong>Không tải được dữ liệu</strong>
        <span>${escape(message)}</span>
        <button type="button" class="ap-btn ap-btn--ghost ap-state__retry" data-retry>Tải lại</button>
      </div>`;
  }

  function setCount(tab, count) {
    counts[tab] = count;
    const countEl = tabsEl.querySelector(`[data-count="${tab}"]`);
    if (countEl) {
      countEl.textContent = count === null ? '—' : numberFormat.format(count);
      countEl.removeAttribute('title');
    }
    totalEl.textContent = Object.values(counts).every((value) => Number.isInteger(value))
      ? numberFormat.format(Object.values(counts).reduce((sum, value) => sum + value, 0))
      : '—';
  }

  function showListCount(total) {
    listCountEl.textContent = `${numberFormat.format(total)} chờ duyệt`;
  }

  function pageControls(page) {
    if (currentTab !== 'courses') return '';
    return `
      <div class="admin-approvals__pager">
        <span class="admin-approvals__pager-note">${numberFormat.format(page.total)} khóa chờ duyệt · trang ${page.current_page}/${page.last_page}</span>
        <div class="admin-approvals__pager-actions">
          <button type="button" class="ap-btn ap-btn--ghost" id="cp-prev" ${page.current_page <= 1 ? 'disabled' : ''}>← Trước</button>
          <button type="button" class="ap-btn ap-btn--ghost" id="cp-next" ${page.current_page >= page.last_page ? 'disabled' : ''}>Sau →</button>
        </div>
      </div>`;
  }

  function renderPage(page) {
    if (!page || !Array.isArray(page.data) || !Number.isInteger(Number(page.total))) {
      throw new Error('Dữ liệu trả về từ máy chủ không đúng định dạng.');
    }
    const total = Number(page.total);
    const items = page.data;
    if (currentTab === 'courses' && items.length === 0 && coursePage > 1 && total > 0) {
      coursePage = Math.max(1, Number(page.last_page) || 1);
      return load();
    }
    currentItems = items;
    setCount(currentTab, total);
    showListCount(total);

    if (!items.length) {
      listEl.innerHTML = `
        <div class="ap-state">
          <span class="ap-state__icon" aria-hidden="true">${icons.inbox}</span>
          <strong>Đã xử lý hết</strong>
          <span>${escape(tabs[currentTab].empty)}</span>
        </div>`;
    } else {
      listEl.innerHTML = `<div class="admin-approvals__grid">${items.map(tabs[currentTab].render).join('')}</div>${pageControls(page)}`;
    }

    const previous = document.getElementById('cp-prev');
    const next = document.getElementById('cp-next');
    if (previous) previous.addEventListener('click', () => { coursePage = Math.max(1, coursePage - 1); load(); });
    if (next) next.addEventListener('click', () => { coursePage += 1; load(); });
  }

  async function load() {
    const requestId = ++listRequest;
    const config = tabs[currentTab];
    titleEl.textContent = config.title;
    listCountEl.textContent = 'Đang tải…';
    showLoading();
    const params = { ...config.params };
    if (currentTab === 'courses') params.page = coursePage;

    try {
      const page = await GsApi.get(config.path, params);
      if (requestId !== listRequest) return;
      renderPage(page);
    } catch (error) {
      if (requestId !== listRequest) return;
      listCountEl.textContent = 'Không tải được';
      showError(GsUi.firstErrorMessage(error));
    }
  }

  async function refreshCounts() {
    const requestId = ++countsRequest;
    const entries = Object.keys(tabs);
    const results = await Promise.all(entries.map(async (key) => {
      const config = tabs[key];
      const params = { ...config.params, per_page: 1 };
      delete params.page;
      try {
        const page = await GsApi.get(config.path, params);
        const count = Number(page && page.total);
        if (!Number.isInteger(count) || count < 0) throw new Error('Dữ liệu đếm không hợp lệ.');
        return { key, count };
      } catch (error) {
        return { key, error };
      }
    }));

    if (requestId !== countsRequest) return;
    const errors = [];
    results.forEach((result) => {
      if (result.error) {
        setCount(result.key, null);
        errors.push(`${tabs[result.key].title}: ${GsUi.firstErrorMessage(result.error)}`);
      } else {
        setCount(result.key, result.count);
      }
    });
    if (errors.length) showAlert(`Không tải được đầy đủ số liệu chờ duyệt. ${errors.join(' · ')}`, 'error');
  }

  function updateTabs(tab) {
    tabsEl.querySelectorAll('[data-tab]').forEach((button) => {
      const active = button.dataset.tab === tab;
      button.classList.toggle('is-active', active);
      button.setAttribute('aria-selected', active ? 'true' : 'false');
      if (active) listEl.setAttribute('aria-labelledby', button.id);
      button.tabIndex = active ? 0 : -1;
    });
  }

  function onDone(message, type) {
    if (!message) return;
    showAlert(message, type === 'danger' || type === 'error' ? 'error' : 'success');
    refreshCounts();
    load();
  }

  function runMutation(button, path, successMessage) {
    button.disabled = true;
    GsApi.post(path).then(() => {
      showAlert(successMessage, 'success');
      refreshCounts();
      load();
    }).catch((error) => {
      button.disabled = false;
      showAlert(GsUi.firstErrorMessage(error), 'error');
    });
  }

  tabsEl.addEventListener('click', (event) => {
    const button = event.target.closest('[data-tab]');
    if (!button || !tabs[button.dataset.tab] || button.dataset.tab === currentTab) return;
    currentTab = button.dataset.tab;
    if (currentTab === 'courses') coursePage = 1;
    updateTabs(currentTab);
    const url = new URL(window.location.href);
    url.searchParams.set('tab', currentTab);
    window.history.replaceState(null, '', url.pathname + url.search + url.hash);
    load();
  });

  tabsEl.addEventListener('keydown', (event) => {
    if (event.key !== 'ArrowLeft' && event.key !== 'ArrowRight') return;
    const buttons = Array.from(tabsEl.querySelectorAll('[data-tab]'));
    const index = buttons.findIndex((button) => button.dataset.tab === currentTab);
    const offset = event.key === 'ArrowRight' ? 1 : -1;
    const next = buttons[(index + offset + buttons.length) % buttons.length];
    next.focus();
    next.click();
    event.preventDefault();
  });

  listEl.addEventListener('click', (event) => {
    const button = event.target.closest('button');
    if (button && button.hasAttribute('data-retry')) {
      load();
      refreshCounts();
      return;
    }

    if (button && button.hasAttribute('data-open-teacher-btn')) {
      event.stopPropagation();
      const teacher = currentItems.find((item) => String(item.id) === button.dataset.openTeacherBtn);
      if (teacher) {
        AdminTeacherReview.open(teacher, onDone);
      }
      return;
    }

    const card = event.target.closest('[data-open-teacher]');
    if (card && !button) {
      const teacher = currentItems.find((item) => String(item.id) === card.dataset.openTeacher);
      if (teacher) AdminTeacherReview.open(teacher, onDone);
      return;
    }

    if (button && button.hasAttribute('data-view-course')) {
      AdminCourses.openDetail(button.dataset.viewCourse, onDone);
      return;
    }
    if (button && button.hasAttribute('data-approve-course')) {
      AdminCourses.openApprove(button.dataset.approveCourse, button.dataset.name, onDone);
      return;
    }
    if (button && button.hasAttribute('data-reject-course')) {
      AdminCourses.openReject(button.dataset.rejectCourse, button.dataset.name, onDone);
      return;
    }
    if (button && button.hasAttribute('data-approve-post')) {
      runMutation(button, `/admin/posts/${encodeURIComponent(button.dataset.approvePost)}/approve`, 'Đã duyệt bài đăng.');
      return;
    }
    if (button && button.hasAttribute('data-reject-post')) {
      if (window.confirm('Từ chối bài đăng này? Bài sẽ không được hiển thị.')) {
        runMutation(button, `/admin/posts/${encodeURIComponent(button.dataset.rejectPost)}/reject`, 'Đã từ chối bài đăng.');
      }
      return;
    }
    if (button && button.hasAttribute('data-approve-ach')) {
      runMutation(button, `/admin/achievements/${encodeURIComponent(button.dataset.approveAch)}/approve`, 'Đã cấp huy hiệu.');
      return;
    }
    if (button && button.hasAttribute('data-reject-ach')) {
      runMutation(button, `/admin/achievements/${encodeURIComponent(button.dataset.rejectAch)}/reject`, 'Đã từ chối yêu cầu thành tích.');
    }
  });

  listEl.addEventListener('keydown', (event) => {
    if (event.target.matches('[data-open-teacher]') && (event.key === 'Enter' || event.key === ' ')) {
      event.preventDefault();
      const teacher = currentItems.find((item) => String(item.id) === event.target.dataset.openTeacher);
      if (teacher) AdminTeacherReview.open(teacher, onDone);
    }
  });

  updateTabs(currentTab);
  load();
  refreshCounts();
})();
