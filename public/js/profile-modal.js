// Modal "Xem/Sửa thông tin cá nhân" — mở từ dropdown avatar (navbar.js phát CustomEvent gs:open-profile-modal).
// Dùng chung cho cả 3 role: student/admin chỉ có nhóm trường User, teacher có thêm TeacherProfile + CCCD + chứng chỉ (mục 2).
(function () {
  if (!window.GsApi) return;

  const overlay = document.querySelector('[data-profile-modal]');
  if (!overlay) return;

  const dialog = overlay.querySelector('.profile-modal__dialog');
  const loading = overlay.querySelector('[data-profile-loading]');
  const form = overlay.querySelector('[data-profile-form]');
  const errorBox = overlay.querySelector('[data-profile-error]');
  const teacherOnly = overlay.querySelector('[data-profile-teacher-only]');
  const btnEdit = overlay.querySelector('[data-profile-edit]');
  const btnCancel = overlay.querySelector('[data-profile-cancel]');
  const btnSave = overlay.querySelector('[data-profile-save]');
  const emailEl = overlay.querySelector('[data-profile-email]');
  const avatarImg = overlay.querySelector('[data-profile-avatar]');
  const headingEl = overlay.querySelector('[data-profile-heading]');
  const roleChip = overlay.querySelector('[data-profile-role]');
  const statusChip = overlay.querySelector('[data-profile-status]');
  const ROLE_LABEL = { student: 'Học sinh', teacher: 'Gia sư', admin: 'Quản trị viên' };
  const REVIEW_CHIP = { pending: ['warning', 'Hồ sơ đang chờ duyệt'], approved: ['success', 'Hồ sơ đã được duyệt'], rejected: ['danger', 'Hồ sơ bị từ chối'] };
  let lastFocus = null;

  // Modal "Đăng ký môn dạy" chỉ được render cho role teacher (layouts/app.blade.php) -> dùng làm cờ nhận biết role.
  const isTeacher = document.querySelector('[data-course-register-modal]') !== null;

  let loaded = false;
  let currentUser = null;
  let currentProfile = null;

  function open() {
    lastFocus = document.activeElement;
    overlay.hidden = false;
    requestAnimationFrame(() => { overlay.classList.add('is-open'); dialog.focus({ preventScroll: true }); });
    document.body.style.overflow = 'hidden';
    if (!loaded) loadData();
  }

  function close() {
    overlay.classList.remove('is-open');
    document.body.style.overflow = '';
    setTimeout(() => { overlay.hidden = true; }, 150);
    setEditing(false);
    if (lastFocus && typeof lastFocus.focus === 'function') lastFocus.focus({ preventScroll: true });
  }

  // Giữ phím Tab trong hộp thoại khi đang mở (aria-modal).
  overlay.addEventListener('keydown', (e) => {
    if (e.key !== 'Tab') return;
    const items = Array.from(dialog.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), textarea, select, summary, [tabindex]:not([tabindex="-1"])'))
      .filter((el) => el.offsetParent !== null);
    if (!items.length) return;
    const first = items[0];
    const last = items[items.length - 1];
    if (e.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  });

  function setEditing(on) {
    form.classList.toggle('is-editing', on);
    btnEdit.hidden = on;
    btnCancel.hidden = !on;
    btnSave.hidden = !on;
    errorBox.hidden = true;
  }

  overlay.querySelector('[data-profile-close]')?.addEventListener('click', close);
  overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !overlay.hidden) close(); });
  document.addEventListener('gs:open-profile-modal', open);

  btnEdit.addEventListener('click', () => setEditing(true));
  btnCancel.addEventListener('click', () => { fillView(currentUser, currentProfile); setEditing(false); });

  function setViewField(field, value) {
    const el = form.querySelector(`[data-profile-field-view][data-field="${field}"]`);
    if (el) el.textContent = value || '—';
    const input = form.querySelector(`[name="${field}"]`);
    if (input) input.value = value ?? '';
  }

  function fillView(user, profile) {
    avatarImg.src = user.avatar_url || `https://i.pravatar.cc/96?u=${user.id}`;
    emailEl.textContent = user.email || '—';
    if (headingEl) headingEl.textContent = user.full_name || '';
    if (roleChip) {
      const label = ROLE_LABEL[user.role] || (isTeacher ? ROLE_LABEL.teacher : '');
      roleChip.textContent = label;
      roleChip.hidden = !label;
    }
    if (statusChip) {
      const info = isTeacher && profile ? REVIEW_CHIP[profile.review_status] : null;
      statusChip.hidden = !info;
      statusChip.className = 'pm__chip' + (info ? ' pm__chip--' + info[0] : '');
      if (info) statusChip.textContent = info[1];
    }
    setViewField('avatar_url', user.avatar_url);
    setViewField('full_name', user.full_name);
    setViewField('birth_year', user.birth_year);
    setViewField('phone', user.phone);

    if (isTeacher && profile) {
      teacherOnly.hidden = false;
      setViewField('bio', profile.bio);
      setViewField('experience_years', profile.experience_years);
      renderDocuments(profile.documents || []);
    } else {
      teacherOnly.hidden = true;
    }
  }

  function renderDocuments(documents) {
    const idSlot = overlay.querySelector('[data-idcard-slot]');
    const idDoc = documents.find((d) => d.type === 'id_card');
    idSlot.innerHTML = idDoc
      ? `<div class="cert-item"><span>${GsUi.escapeHtml(idDoc.original_name)}</span><a href="${idDoc.url}" target="_blank" rel="noopener" class="btn btn--secondary btn--sm">Xem</a></div>`
      : `<p class="text-secondary text-sm">Chưa tải lên CCCD/CMND.</p>
         <div class="profile-modal__upload-row"><input type="file" accept="image/*,.pdf" data-idcard-file><button type="button" class="btn btn--secondary btn--sm" data-idcard-upload>Tải lên</button></div>`;

    idSlot.querySelector('[data-idcard-upload]')?.addEventListener('click', () => uploadDocument('id_card', idSlot.querySelector('[data-idcard-file]'), idSlot));

    const certList = overlay.querySelector('[data-certificate-list]');
    const certs = documents.filter((d) => d.type === 'certificate');
    const statusLabel = { pending: 'Đang chờ Admin duyệt', approved: 'Đã duyệt — hiển thị công khai', rejected: 'Bị từ chối' };
    certList.innerHTML = certs.length
      ? certs.map((c) => `
          <div class="cert-item">
            <span>${GsUi.escapeHtml(c.original_name)} — <em>${statusLabel[c.review_status] || c.review_status}</em>${c.display_text ? ': ' + GsUi.escapeHtml(c.display_text) : ''}</span>
            <a href="${c.url}" target="_blank" rel="noopener" class="btn btn--secondary btn--sm">Xem</a>
          </div>`).join('')
      : '<p class="text-secondary text-sm">Chưa có chứng chỉ nào.</p>';
  }

  overlay.querySelector('[data-certificate-upload]')?.addEventListener('click', () => {
    uploadDocument('certificate', overlay.querySelector('[data-certificate-file]'), null, overlay.querySelector('[data-certificate-upload-msg]'));
  });

  function uploadDocument(type, fileInput, containerToRefresh, msgEl) {
    const file = fileInput?.files?.[0];
    if (!file) { if (msgEl) msgEl.textContent = 'Chọn 1 file trước đã.'; return; }
    const fd = new FormData();
    fd.append('type', type);
    fd.append('file', file);
    if (msgEl) msgEl.textContent = 'Đang tải lên…';

    window.GsApi.upload('/teacher/documents', fd)
      .then(() => { if (msgEl) msgEl.textContent = 'Đã tải lên, chờ Admin duyệt.'; return loadData(true); })
      .catch((err) => { if (msgEl) msgEl.textContent = err?.message || 'Tải lên thất bại.'; });
  }

  function loadData(force) {
    loading.hidden = false;
    form.hidden = true;

    const calls = [window.GsApi.get('/auth/me')];
    if (isTeacher) calls.push(window.GsApi.get('/teacher/profile'), window.GsApi.get('/teacher/documents'));

    return Promise.all(calls)
      .then(([user, profile, documents]) => {
        currentUser = user;
        currentProfile = profile ? { ...profile, documents: documents || [] } : null;
        fillView(currentUser, currentProfile);
        loading.hidden = true;
        form.hidden = false;
        loaded = true;
      })
      .catch(() => {
        loading.hidden = false;
        loading.textContent = 'Không tải được thông tin cá nhân.';
        if (!force) throw new Error('load failed');
      });
  }

  form.addEventListener('submit', (e) => {
    e.preventDefault();
    errorBox.hidden = true;

    const fd = new FormData(form);
    const payload = {};
    fd.forEach((value, key) => { payload[key] = value; });

    const endpoint = isTeacher ? '/teacher/profile-full' : '/auth/me';
    const method = isTeacher ? 'patch' : 'patch';

    window.GsApi[method](endpoint, payload)
      .then((res) => {
        if (isTeacher) {
          currentUser = res.user;
          currentProfile = { ...res.profile, documents: currentProfile?.documents || [] };
        } else {
          currentUser = res;
        }
        fillView(currentUser, currentProfile);
        setEditing(false);
        errorBox.hidden = false;
        errorBox.style.color = 'var(--color-success)';
        errorBox.textContent = 'Đã lưu thông tin cá nhân.';
        setTimeout(() => { errorBox.hidden = true; errorBox.style.color = ''; }, 2500);
      })
      .catch((err) => {
        errorBox.textContent = err?.message || 'Lưu thất bại, vui lòng thử lại.';
        errorBox.hidden = false;
      });
  });
})();
