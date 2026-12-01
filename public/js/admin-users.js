// Trang Quản lý người dùng (Admin): thống kê, danh sách, thêm / sửa / xem / khóa / xóa. Mọi kiểm tra quyền & ràng buộc nằm ở backend.
(function () {
  const root = document.getElementById('users-root');
  const selfId = root.dataset.selfId;
  const zone = document.getElementById('user-alert-zone');
  const tbody = document.getElementById('users-tbody');
  const formCard = document.getElementById('user-form-card');
  const form = document.getElementById('user-form');
  const formError = document.getElementById('user-form-error');
  const saveBtn = document.getElementById('btn-save-user');
  const roleSel = document.getElementById('u-role');
  const teacherFields = document.getElementById('teacher-fields');
  let page = 1;
  let lastPage = 1;
  let editing = null; // user đang sửa (null = thêm mới)
  const esc = (v) => GsUi.escapeHtml(v);

  const ROLE = { student: 'Học sinh', teacher: 'Gia sư', admin: 'Admin' };
  const STATUS = { active: ['badge--success', 'Hoạt động'], suspended: ['badge--warning', 'Tạm khóa'], banned: ['badge--danger', 'Bị cấm'] };
  const REVIEW = { pending: 'Chờ duyệt', approved: 'Đã duyệt', rejected: 'Bị từ chối' };
  const STAT_ICONS = {
    student: '<path d="M22 10 12 5 2 10l10 5 10-5Z"/><path d="M6 12.5v4.2c0 1.4 2.7 2.8 6 2.8s6-1.4 6-2.8v-4.2"/>',
    online: '<circle cx="12" cy="12" r="3"/><path d="M7.76 16.24a6 6 0 0 1 0-8.48M16.24 7.76a6 6 0 0 1 0 8.48M4.93 19.07a10 10 0 0 1 0-14.14M19.07 4.93a10 10 0 0 1 0 14.14"/>',
    teacher: '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/>',
    live: '<polygon points="23 7 16 12 23 17 23 7"/><rect x="1" y="5" width="15" height="14" rx="2"/>',
    lock: '<rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
  };
  const statIcon = (name) => `<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">${STAT_ICONS[name]}</svg>`;
  const number = (value) => Number(value || 0).toLocaleString('vi-VN');

  // ------------------------------------------------------------ Thống kê
  function loadStats() {
    GsApi.get('/admin/users/stats').then((s) => {
      document.getElementById('totalUsers').textContent = number(s.total_students + s.total_teachers + s.total_admins);
      const cards = [
        ['blue', 'student', 'Tổng số học sinh', s.total_students, ''],
        ['sky', 'online', 'Học sinh đang online', s.online_students, `Hoạt động trong ${s.presence_minutes} phút gần đây`],
        ['indigo', 'teacher', 'Tổng số gia sư', s.total_teachers, ''],
        ['teal', 'live', 'Gia sư đang dạy', s.teaching_teachers, 'Đang có buổi live diễn ra'],
        ['amber', 'lock', 'Tài khoản bị khóa tạm thời', s.suspended_accounts, `${number(s.banned_accounts)} tài khoản bị cấm`],
      ];
      document.getElementById('user-stats').innerHTML = cards.map(([tone, icon, label, value, note]) => `
        <article class="admin-users__stat admin-users__stat--${tone}${Number(value || 0) === 0 ? ' is-zero' : ''}">
          <span class="admin-users__stat-icon">${statIcon(icon)}</span>
          <span class="admin-users__stat-value">${number(value)}</span>
          <span class="admin-users__stat-label">${esc(label)}</span>
          <span class="admin-users__stat-note">${note ? esc(note) : '&nbsp;'}</span>
        </article>`).join('');
    }).catch((err) => {
      document.getElementById('totalUsers').textContent = '—';
      document.getElementById('user-stats').innerHTML = `
        <div class="admin-users__load-error" role="alert">
          <span>${esc(GsUi.firstErrorMessage(err))}</span>
          <button type="button" class="admin-users__retry" data-retry-stats>Thử lại</button>
        </div>`;
    });
  }
  document.getElementById('user-stats').addEventListener('click', (e) => {
    if (e.target.closest('[data-retry-stats]')) loadStats();
  });

  // ------------------------------------------------------------ Danh sách
  function filters() {
    return {
      q: document.getElementById('f-q').value.trim(),
      role: document.getElementById('f-role').value,
      status: document.getElementById('f-status').value,
      page,
      per_page: 15,
    };
  }

  function load() {
    tbody.innerHTML = '<tr><td colspan="7" class="admin-users__table-message">Đang tải danh sách…</td></tr>';
    GsApi.get('/admin/users', filters())
      .then((res) => {
        lastPage = res.last_page || 1;
        document.getElementById('users-total').textContent = `${number(res.total)} tài khoản · trang ${res.current_page}/${lastPage}`;
        document.getElementById('btn-prev-user').disabled = page <= 1;
        document.getElementById('btn-next-user').disabled = page >= lastPage;
        const items = res.data || [];
        tbody.innerHTML = items.length
          ? items.map(rowHtml).join('')
          : '<tr><td colspan="7" class="admin-users__table-message">Không có tài khoản phù hợp.</td></tr>';
      })
      .catch((err) => {
        tbody.innerHTML = `<tr><td colspan="7" class="admin-users__table-message" role="alert">
          ${esc(GsUi.firstErrorMessage(err))}
          <button type="button" class="admin-users__retry" data-retry-users>Thử tải lại</button>
        </td></tr>`;
      });
  }

  function teacherInfo(u) {
    const t = u.teacher_profile;
    if (u.role !== 'teacher' || !t) return '<span class="admin-users__muted">—</span>';
    return `<div class="admin-users__teacher-info">
      <span>${esc(REVIEW[t.review_status] || t.review_status)}${t.subjects ? ' · ' + esc(t.subjects) : ''}</span>
      <small>${number(t.courses_count)} khóa học${u.is_teaching_now ? ' · <strong>đang dạy</strong>' : ''}</small>
    </div>`;
  }

  const pad = (n) => String(n).padStart(2, '0');
  const fmtTime = (iso) => { const d = new Date(iso); return isNaN(d) ? '—' : `${pad(d.getHours())}:${pad(d.getMinutes())} ngày ${pad(d.getDate())}/${pad(d.getMonth() + 1)}/${d.getFullYear()}`; };
  const initials = (name) => String(name || '').trim().split(/\s+/).slice(-2).map((part) => part.charAt(0)).join('').toLocaleUpperCase('vi');

  /** Nhãn trạng thái: khóa của admin hiện "Tạm khóa đến …" hoặc "Khóa vĩnh viễn"; còn lại giữ nhãn cũ. */
  function statusLabel(u) {
    const s = u.suspension;
    if (u.status === 'suspended' && s && !s.permanent && s.suspended_until) return ['badge--warning', 'Tạm khóa', 'đến ' + fmtTime(s.suspended_until)];
    if (u.status === 'banned' && s && s.permanent) return ['badge--danger', 'Khóa vĩnh viễn', ''];
    const [cls, text] = STATUS[u.status] || ['badge--info', u.status];
    return [cls, text, ''];
  }

  function rowHtml(u) {
    const [, text, sub] = statusLabel(u);
    const isAdmin = u.role === 'admin';
    const isSelf = u.id === selfId;
    const statusTone = u.status === 'active' ? 'active' : u.status === 'suspended' ? 'suspended' : 'banned';
    const toggle = !isAdmin && u.status === 'active'
      ? `<button class="admin-users__action admin-users__action--lock" data-lock="${esc(u.id)}" data-name="${esc(u.full_name)}">Khóa</button>`
      : (!isAdmin ? `<button class="admin-users__action admin-users__action--unlock" data-unlock="${esc(u.id)}" data-name="${esc(u.full_name)}">Mở khóa</button>` : '');
    const canEdit = !isAdmin || isSelf;
    const del = isAdmin ? '' : `<button class="admin-users__action admin-users__action--delete" data-delete="${esc(u.id)}" data-name="${esc(u.full_name)}">Xóa</button>`;
    const roleClass = u.role === 'student' ? 'student' : u.role === 'teacher' ? 'teacher' : 'admin';
    return `
      <tr data-user='${esc(JSON.stringify(u))}'>
        <td class="admin-users__hide-small admin-users__id" title="${esc(u.id)}">${esc(String(u.id).slice(0, 8))}</td>
        <td class="admin-users__user-cell"><div class="admin-users__who">
          <span class="admin-users__avatar admin-users__avatar--${roleClass}" aria-hidden="true">${esc(initials(u.full_name))}</span>
          <span class="admin-users__who-copy"><strong>${esc(u.full_name)}${isSelf ? ' <span class="admin-users__you">Bạn</span>' : ''}</strong><small>${esc(u.email || '')}</small></span>
        </div></td>
        <td><span class="admin-users__role admin-users__role--${roleClass}">${esc(ROLE[u.role] || u.role)}</span></td>
        <td><span class="admin-users__status admin-users__status--${statusTone}">${esc(text)}</span>${sub ? `<span class="admin-users__status-sub">${esc(sub)}</span>` : ''}<span class="admin-users__presence"><i class="${u.is_online ? 'is-online' : ''}" aria-hidden="true"></i>${u.is_online ? 'Online' : 'Offline'}</span></td>
        <td>${teacherInfo(u)}</td>
        <td class="admin-users__hide-small">${esc(GsUi.formatDate(u.created_at))}</td>
        <td><div class="admin-users__actions">
          <button class="admin-users__action" data-view="${esc(u.id)}">Xem</button>
          ${canEdit ? `<button class="admin-users__action" data-edit="${esc(u.id)}">Sửa</button>` : ''}
          ${toggle}${del}
        </div></td>
      </tr>`;
  }

  // ------------------------------------------------------------ Hộp thoại
  function confirmDialog(title, text, okLabel) {
    return new Promise((resolve) => {
      const m = document.getElementById('confirm-modal');
      document.getElementById('confirm-title').textContent = title;
      document.getElementById('confirm-text').textContent = text;
      const ok = document.getElementById('confirm-ok');
      const cancel = document.getElementById('confirm-cancel');
      ok.textContent = okLabel || 'Đồng ý';
      const done = (v) => { m.hidden = true; ok.onclick = cancel.onclick = null; resolve(v); };
      ok.onclick = () => done(true);
      cancel.onclick = () => done(false);
      m.hidden = false;
      cancel.focus();
    });
  }

  function showDetail(id) {
    const m = document.getElementById('detail-modal-user');
    const body = document.getElementById('detail-user-body');
    body.innerHTML = '<p class="text-secondary text-sm">Đang tải…</p>';
    m.hidden = false;
    GsApi.get(`/admin/users/${id}`).then((u) => {
      const t = u.teacher_profile;
      const rows = [
        ['ID', u.id], ['Họ tên', u.full_name], ['Email', u.email], ['Số điện thoại', u.phone || '—'], ['Năm sinh', u.birth_year || '—'],
        ['Vai trò', ROLE[u.role] || u.role], ['Trạng thái', statusLabel(u).slice(1).filter(Boolean).join(' ')],
        ['Online', u.is_online ? 'Đang online' : 'Không online'], ['Hoạt động gần nhất', GsUi.formatDateTime(u.last_seen_at)],
        ['Ngày tạo', GsUi.formatDateTime(u.created_at)],
      ];
      if (u.suspension) {
        const sp = u.suspension;
        rows.push(['Thời hạn khóa', sp.permanent ? 'Khóa vĩnh viễn' : 'Đến ' + fmtTime(sp.suspended_until)], ['Lý do khóa', sp.reason || '—'],
          ['Khóa lúc', GsUi.formatDateTime(sp.suspended_from)], ['Người khóa', sp.suspended_by_name || '—']);
      }
      if (u.role === 'student') rows.push(['Số đăng ký khóa học', u.enrollments_count ?? 0]);
      if (u.role === 'teacher' && t) {
        rows.push(['Hồ sơ gia sư', REVIEW[t.review_status] || t.review_status], ['Môn dạy', t.subjects || '—'],
          ['Kinh nghiệm', t.experience_years != null ? t.experience_years + ' năm' : '—'], ['Số khóa học', t.courses_count ?? 0],
          ['Đang dạy', u.is_teaching_now ? 'Có (buổi live đang diễn ra)' : 'Không'], ['Giới thiệu', t.bio || '—']);
        if (t.review_note) rows.push(['Ghi chú duyệt', t.review_note]);
      }
      body.innerHTML = '<dl class="ax-dl">' + rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${esc(v)}</dd>`).join('') + '</dl>';
    }).catch((err) => { body.innerHTML = `<p class="text-secondary text-sm">${esc(GsUi.firstErrorMessage(err))}</p>`; });
  }
  document.getElementById('detail-user-close').addEventListener('click', () => { document.getElementById('detail-modal-user').hidden = true; });

  // ------------------------------------------------------------ Form
  function clearErrors() {
    formError.hidden = true;
    form.querySelectorAll('[data-err]').forEach((p) => { p.hidden = true; p.textContent = ''; });
  }
  function showErrors(err) {
    const fields = err.errors || {};
    let any = false;
    Object.keys(fields).forEach((k) => {
      const p = form.querySelector(`[data-err="${k}"]`);
      if (p) { p.textContent = fields[k][0]; p.hidden = false; any = true; }
    });
    if (!any || err.status !== 422) { formError.textContent = GsUi.firstErrorMessage(err); formError.hidden = false; }
  }
  function syncTeacherFields() {
    teacherFields.hidden = roleSel.value !== 'teacher';
    document.getElementById('review-status-group').hidden = !!editing; // duyệt hồ sơ khi sửa làm ở trang Duyệt nội dung
  }
  roleSel.addEventListener('change', syncTeacherFields);

  function openForm(user) {
    editing = user || null;
    form.reset();
    clearErrors();
    document.getElementById('user-form-title').textContent = user ? 'Sửa tài khoản' : 'Thêm tài khoản';
    document.getElementById('u-password-label').textContent = user ? 'Mật khẩu mới (để trống = giữ nguyên)' : 'Mật khẩu * (tối thiểu 8 ký tự)';
    roleSel.disabled = !!user; // không đổi vai trò khi sửa (chống tự nâng quyền)
    if (user) {
      const t = user.teacher_profile || {};
      form.full_name.value = user.full_name || '';
      form.email.value = user.email || '';
      form.phone.value = user.phone || '';
      form.birth_year.value = user.birth_year || '';
      roleSel.value = user.role;
      form.subjects.value = t.subjects || '';
      form.experience_years.value = t.experience_years ?? '';
      form.bio.value = t.bio || '';
    }
    syncTeacherFields();
    formCard.hidden = false;
    formCard.scrollIntoView({ behavior: 'smooth', block: 'start' });
  }
  function closeForm() { formCard.hidden = true; editing = null; }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    clearErrors();
    const body = {
      full_name: form.full_name.value.trim(),
      email: form.email.value.trim(),
      phone: form.phone.value.trim() || null,
      birth_year: form.birth_year.value ? Number(form.birth_year.value) : null,
    };
    if (form.password.value) body.password = form.password.value;
    const role = editing ? editing.role : roleSel.value;
    if (!editing) body.role = role;
    if (role === 'teacher') {
      body.subjects = form.subjects.value.trim() || null;
      body.experience_years = form.experience_years.value !== '' ? Number(form.experience_years.value) : null;
      body.bio = form.bio.value.trim() || null;
      if (!editing) body.review_status = form.review_status.value;
    }

    GsUi.setLoading(saveBtn, true, 'Đang lưu…');
    const req = editing ? GsApi.put(`/admin/users/${editing.id}`, body) : GsApi.post('/admin/users', body);
    req.then(() => {
      GsUi.showAlert(zone, editing ? 'Đã cập nhật tài khoản.' : 'Đã thêm tài khoản.', 'success');
      closeForm();
      load();
      loadStats();
    }).catch(showErrors).finally(() => GsUi.setLoading(saveBtn, false));
  });

  // ------------------------------------------------------------ Khóa tài khoản (chọn thời gian / vĩnh viễn + lý do)
  const lockModal = document.getElementById('lock-modal');
  const lockReason = document.getElementById('lock-reason');
  const lockErr = document.getElementById('lock-error');
  const lockUntil = document.getElementById('lock-until');
  const lockOk = document.getElementById('lock-ok');
  const lockSummary = document.getElementById('lock-summary');
  const MAX_DAYS = 365;
  let lockTarget = null;
  let lockBusy = false;
  let lockOpener = null;

  const lockMode = () => (lockModal.querySelector('input[name="lock-mode"]:checked') || {}).value;
  const toLocalInput = (d) => `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;

  /** @returns {{ok:boolean, body?:object, text:string, forever?:boolean, error?:string}} */
  function lockPlan() {
    const mode = lockMode();
    if (mode === 'forever') return { ok: true, forever: true, body: { status: 'banned' }, text: 'Khóa vĩnh viễn. Chỉ admin mới mở lại được. Người dùng sẽ nhận email và thông báo kèm lý do.' };
    if (mode === 'custom') {
      if (!lockUntil.value) return { ok: false, text: 'Chọn ngày giờ mở khóa.', error: 'Chọn ngày giờ mở khóa.' };
      const d = new Date(lockUntil.value);
      if (isNaN(d) || d <= new Date()) return { ok: false, text: 'Thời điểm mở khóa phải ở tương lai.', error: 'Thời điểm mở khóa phải ở tương lai.' };
      if (d > new Date(Date.now() + MAX_DAYS * 86400000 + 60000)) return { ok: false, text: '', error: `Tối đa ${MAX_DAYS} ngày. Muốn lâu hơn hãy chọn khóa vĩnh viễn.` };
      return { ok: true, body: { status: 'suspended', until: d.toISOString() }, text: `Khóa đến ${fmtTime(d)}. Người dùng sẽ nhận email và thông báo kèm lý do.` };
    }
    const days = Number(String(mode || 'd7').slice(1));
    const d = new Date(Date.now() + days * 86400000);
    return { ok: true, body: { status: 'suspended', duration_days: days }, text: `Khóa đến ${fmtTime(d)} (${days} ngày). Người dùng sẽ nhận email và thông báo kèm lý do.` };
  }

  function refreshLock(showEmpty) {
    document.getElementById('lock-custom-group').hidden = lockMode() !== 'custom';
    const plan = lockPlan();
    lockSummary.textContent = plan.text || '';
    lockSummary.classList.toggle('lk-summary--forever', !!plan.forever);
    const len = lockReason.value.trim().length;
    document.getElementById('lock-count').textContent = `${lockReason.value.length}/1000 (tối thiểu 5)`;
    let msg = '';
    if (len === 0) msg = showEmpty ? 'Vui lòng nhập lý do khóa.' : '';
    else if (len < 5) msg = `Lý do cần tối thiểu 5 ký tự (hiện có ${len}).`;
    if (!msg && plan.error && (showEmpty || lockMode() === 'custom' && lockUntil.value)) msg = plan.error;
    lockErr.textContent = msg;
    lockErr.hidden = !msg;
    lockReason.setAttribute('aria-invalid', msg ? 'true' : 'false');
    return plan.ok && len >= 5;
  }

  function openLock(id, name, opener) {
    lockTarget = id;
    lockOpener = opener || document.activeElement;
    document.getElementById('lock-name').textContent = `Tài khoản: ${name}`;
    lockReason.value = '';
    lockModal.querySelector('input[value="d7"]').checked = true;
    const min = new Date(Date.now() + 3600000);
    lockUntil.min = toLocalInput(new Date());
    lockUntil.max = toLocalInput(new Date(Date.now() + MAX_DAYS * 86400000));
    lockUntil.value = toLocalInput(min);
    lockErr.hidden = true;
    refreshLock(false);
    lockModal.hidden = false;
    document.body.style.overflow = 'hidden';
    lockModal.querySelector('input[name="lock-mode"]:checked').focus();
  }
  function closeLock() {
    if (lockBusy) return;
    lockModal.hidden = true;
    document.body.style.overflow = '';
    if (lockOpener && document.contains(lockOpener)) lockOpener.focus();
  }
  lockModal.addEventListener('change', () => refreshLock(false));
  lockReason.addEventListener('input', () => refreshLock(false));
  lockUntil.addEventListener('input', () => refreshLock(false));
  document.getElementById('lock-cancel').addEventListener('click', closeLock);
  lockModal.addEventListener('mousedown', (e) => { if (e.target === lockModal) closeLock(); });
  document.addEventListener('keydown', (e) => {
    if (lockModal.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); closeLock(); return; }
    if (e.key === 'Tab') { // giữ focus trong hộp thoại
      const f = Array.from(lockModal.querySelectorAll('input:not([disabled]), textarea, button:not([disabled])')).filter((n) => n.offsetParent !== null);
      if (!f.length) return;
      if (e.shiftKey && document.activeElement === f[0]) { e.preventDefault(); f[f.length - 1].focus(); }
      else if (!e.shiftKey && document.activeElement === f[f.length - 1]) { e.preventDefault(); f[0].focus(); }
    }
  });
  lockOk.addEventListener('click', () => {
    if (lockBusy) return;
    if (!refreshLock(true)) { (lockReason.value.trim().length < 5 ? lockReason : lockUntil).focus(); return; }
    const plan = lockPlan();
    lockBusy = true;
    GsUi.setLoading(lockOk, true, 'Đang khóa…');
    GsApi.patch(`/admin/users/${lockTarget}/status`, { ...plan.body, reason: lockReason.value.trim() })
      .then(() => {
        lockBusy = false;
        closeLock();
        GsUi.showAlert(zone, 'Đã khóa tài khoản và gửi thông báo cho người dùng.', 'success');
        load();
        loadStats();
      })
      .catch((err) => {
        const f = err.errors || {};
        lockErr.textContent = (f.reason && f.reason[0]) || (f.until && f.until[0]) || (f.duration_days && f.duration_days[0]) || GsUi.firstErrorMessage(err);
        lockErr.hidden = false;
      })
      .finally(() => { lockBusy = false; GsUi.setLoading(lockOk, false); });
  });

  // ------------------------------------------------------------ Thao tác trong bảng
  function unlock(id) {
    GsApi.patch(`/admin/users/${id}/status`, { status: 'active' })
      .then(() => { GsUi.showAlert(zone, 'Đã mở khóa tài khoản và gửi thông báo cho người dùng.', 'success'); load(); loadStats(); })
      .catch((err) => GsUi.showAlert(zone, GsUi.firstErrorMessage(err)));
  }

  tbody.addEventListener('click', async (e) => {
    const b = e.target.closest('button');
    if (!b) return;
    if (b.dataset.retryUsers !== undefined) return load();
    if (b.dataset.view) return showDetail(b.dataset.view);
    if (b.dataset.edit) return openForm(JSON.parse(b.closest('tr').dataset.user));
    if (b.dataset.lock) return openLock(b.dataset.lock, b.dataset.name, b);
    if (b.dataset.unlock) return unlock(b.dataset.unlock);
    if (b.dataset.delete && await confirmDialog('Xóa tài khoản', `Xóa vĩnh viễn tài khoản "${b.dataset.name}" cùng dữ liệu liên quan? Không thể hoàn tác. Nếu tài khoản còn tham gia khóa học, hãy dùng chức năng khóa thay thế.`, 'Xóa vĩnh viễn')) {
      GsApi.del(`/admin/users/${b.dataset.delete}`)
        .then(() => { GsUi.showAlert(zone, 'Đã xóa tài khoản.', 'success'); load(); loadStats(); })
        .catch((err) => GsUi.showAlert(zone, GsUi.firstErrorMessage(err)));
    }
  });

  document.getElementById('btn-add-user').addEventListener('click', () => openForm(null));
  document.getElementById('btn-cancel-user').addEventListener('click', closeForm);
  document.getElementById('btn-filter-user').addEventListener('click', () => { page = 1; load(); });
  ['f-role', 'f-status'].forEach((id) => document.getElementById(id).addEventListener('change', () => { page = 1; load(); }));
  document.getElementById('f-q').addEventListener('keydown', (e) => { if (e.key === 'Enter') { page = 1; load(); } });
  document.getElementById('btn-prev-user').addEventListener('click', () => { if (page > 1) { page--; load(); } });
  document.getElementById('btn-next-user').addEventListener('click', () => { if (page < lastPage) { page++; load(); } });

  // /admin/teachers chuyển về đây với ?role=teacher
  const qs = new URLSearchParams(window.location.search);
  if (['student', 'teacher', 'admin'].includes(qs.get('role'))) document.getElementById('f-role').value = qs.get('role');

  loadStats();
  load();
})();
