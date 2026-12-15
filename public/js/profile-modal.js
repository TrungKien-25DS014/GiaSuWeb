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
  const successBox = overlay.querySelector('[data-profile-success]');
  const teacherOnly = overlay.querySelector('[data-profile-teacher-only]');
  const btnEdit = overlay.querySelector('[data-profile-edit]');
  const btnCancel = overlay.querySelector('[data-profile-cancel]');
  const btnSave = overlay.querySelector('[data-profile-save]');
  const btnLocation = overlay.querySelector('[data-profile-location-update]');
  const locationStatus = overlay.querySelector('[data-profile-location-status]');
  const locationUnavailable = overlay.querySelector('[data-profile-location-unavailable]');
  const emailEl = overlay.querySelector('[data-profile-email]');
  const avatarImg = overlay.querySelector('[data-profile-avatar]');
  const avatarInitial = overlay.querySelector('[data-profile-initial]');
  const headingEl = overlay.querySelector('[data-profile-heading]');
  const roleChip = overlay.querySelector('[data-profile-role]');
  const statusChip = overlay.querySelector('[data-profile-status]');
  const ROLE_LABEL = { student: 'Học viên', teacher: 'Gia sư', admin: 'Quản trị viên' };
  const REVIEW_CHIP = { pending: ['warning', 'Hồ sơ đang chờ duyệt'], approved: ['success', '✓ Hồ sơ đã được duyệt'], rejected: ['danger', 'Hồ sơ bị từ chối'] };
  let lastFocus = null;
  let bodyOverflow = '';
  const isTeacher = overlay.dataset.role === 'teacher';

  let loaded = false;
  let currentUser = null;
  let currentProfile = null;
  let updatingLocation = false;
  let loadingData = false;
  let saving = false;
  let documents = [];

  function showAvatar(loaded) {
    avatarImg.hidden = !loaded;
    avatarInitial.hidden = loaded;
  }

  avatarImg.addEventListener('load', () => showAvatar(true));
  avatarImg.addEventListener('error', () => showAvatar(false));

  function open() {
    if (!overlay.hidden) return;
    lastFocus = document.activeElement;
    if (lastFocus?.matches('[data-open-profile-modal]')) {
      lastFocus = document.querySelector('[data-avatar-toggle]');
    }
    bodyOverflow = document.body.style.overflow;
    overlay.hidden = false;
    overlay.classList.add('is-open');
    dialog.focus({ preventScroll: true });
    document.body.style.overflow = 'hidden';
    if (!loaded) loadData();
  }

  function close() {
    if (saving) return;
    overlay.classList.remove('is-open');
    overlay.hidden = true;
    document.body.style.overflow = bodyOverflow;
    if (loaded) fillView(currentUser, currentProfile);
    setEditing(false);
    successBox.textContent = '';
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
    else if (!e.shiftKey && (document.activeElement === last || document.activeElement === dialog)) { e.preventDefault(); first.focus(); }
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

  btnEdit.addEventListener('click', () => {
    successBox.textContent = '';
    setEditing(true);
    form.elements.full_name.focus();
  });
  overlay.querySelector('[data-profile-avatar-edit]').addEventListener('click', () => {
    form.elements.avatar_url.focus();
  });
  btnCancel.addEventListener('click', () => {
    if (saving) return;
    fillView(currentUser, currentProfile);
    setEditing(false);
    btnEdit.focus();
  });

  btnLocation?.addEventListener('click', async () => {
    if (updatingLocation || currentProfile?.review_status !== 'approved') return;
    if (!window.isSecureContext) {
      locationStatus.textContent = 'Hãy mở trang qua HTTPS hoặc localhost để dùng tính năng định vị.';
      return;
    }
    if (!navigator.geolocation) {
      locationStatus.textContent = 'Trình duyệt không hỗ trợ định vị.';
      return;
    }

    updatingLocation = true;
    btnLocation.disabled = true;
    locationStatus.textContent = 'Đang lấy vị trí…';

    try {
      const { coords } = await new Promise((resolve, reject) => {
        navigator.geolocation.getCurrentPosition(resolve, ({ code }) => {
          const messages = {
            1: 'Quyền định vị bị từ chối. Hãy cho phép trang web truy cập vị trí rồi thử lại.',
            2: 'Thiết bị chưa xác định được vị trí. Vui lòng thử lại.',
            3: 'Đã hết thời gian lấy vị trí. Vui lòng thử lại.',
          };
          reject(new Error(messages[code] || 'Không lấy được vị trí. Vui lòng thử lại.'));
        }, { timeout: 15000 });
      });

      locationStatus.textContent = 'Đang lưu vị trí…';
      await window.GsApi.put('/teacher-locations', {
        lat: coords.latitude,
        lng: coords.longitude,
        is_online: true,
      });
      locationStatus.textContent = 'Đã cập nhật vị trí giảng dạy.';
    } catch (err) {
      locationStatus.textContent = err?.message || 'Cập nhật vị trí thất bại. Vui lòng thử lại.';
    } finally {
      updatingLocation = false;
      btnLocation.disabled = currentProfile?.review_status !== 'approved';
    }
  });

  function setViewField(field, value) {
    const el = form.querySelector(`[data-profile-field-view][data-field="${field}"]`);
    if (el) el.textContent = value == null || value === '' ? '—' : value;
    const input = form.querySelector(`[name="${field}"]`);
    if (input) input.value = value ?? '';
  }

  function fillView(user, profile) {
    const name = user.full_name || ROLE_LABEL[overlay.dataset.role];
    avatarInitial.textContent = Array.from(name.trim())[0]?.toLocaleUpperCase('vi') || '•';
    if (user.avatar_url && avatarImg.getAttribute('src') !== user.avatar_url) {
      showAvatar(false);
      avatarImg.src = user.avatar_url;
    } else if (!user.avatar_url) {
      avatarImg.removeAttribute('src');
      showAvatar(false);
    }
    emailEl.textContent = user.email || '—';
    headingEl.textContent = name;
    roleChip.textContent = ROLE_LABEL[user.role] || ROLE_LABEL[overlay.dataset.role];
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
      const approved = profile.review_status === 'approved';
      btnLocation.disabled = updatingLocation || !approved;
      locationUnavailable.hidden = approved;
      setViewField('bio', profile.bio);
      setViewField('experience_years', profile.experience_years);
    }
  }

  function documentList(items, isIdCard) {
    const statusLabel = { pending: 'Chờ duyệt', approved: 'Đã duyệt', rejected: 'Bị từ chối' };
    return `<ul class="pm__documents">${items.map((doc) => {
      const name = GsUi.escapeHtml(doc.original_name);
      const title = GsUi.escapeHtml(doc.display_text || doc.original_name);
      const status = !isIdCard && Object.hasOwn(statusLabel, doc.review_status) ? doc.review_status : null;
      return `<li class="pm__document">
        <span class="pm__document-icon${isIdCard ? ' pm__document-icon--id' : ''}" aria-hidden="true">${isIdCard ? '▤' : '◇'}</span>
        <span class="pm__document-meta">
          <strong>${isIdCard ? 'CCCD/CMND' : title}</strong>
          ${isIdCard || doc.display_text ? `<span>${name}</span>` : ''}
        </span>
        ${status ? `<span class="pm__document-status pm__document-status--${status}">${statusLabel[status]}</span>` : ''}
        <a href="${GsUi.escapeHtml(doc.url)}" target="_blank" rel="noopener" class="btn btn--secondary btn--sm">Xem</a>
      </li>`;
    }).join('')}</ul>`;
  }

  function renderDocuments() {
    const idSlot = overlay.querySelector('[data-idcard-slot]');
    const idCards = documents.filter((doc) => doc.type === 'id_card');
    idSlot.innerHTML = idCards.length ? documentList(idCards, true) : `
      <p class="pm__hint">Chưa tải lên CCCD/CMND.</p>
      <label class="pm__picker">
        <strong>Chọn tệp CCCD/CMND</strong>
        <span data-profile-filename>PNG, JPG hoặc PDF</span>
        <input type="file" accept="image/*,.pdf">
      </label>
      <button type="button" class="btn btn--secondary btn--sm">Tải lên</button>`;

    idSlot.querySelector('button')?.addEventListener('click', (e) => {
      uploadDocument('id_card', idSlot.querySelector('input'), e.currentTarget, overlay.querySelector('[data-idcard-upload-msg]'));
    });
    renderCertificates();
  }

  function renderCertificates() {
    const certificateList = overlay.querySelector('[data-certificate-list]');
    const certificates = documents.filter((doc) => doc.type === 'certificate');
    certificateList.innerHTML = certificates.length
      ? documentList(certificates, false)
      : '<p class="pm__hint">Chưa có chứng chỉ nào.</p>';
  }

  overlay.querySelector('[data-certificate-upload]')?.addEventListener('click', (e) => {
    uploadDocument('certificate', overlay.querySelector('[data-certificate-file]'), e.currentTarget, overlay.querySelector('[data-certificate-upload-msg]'));
  });
  teacherOnly?.addEventListener('change', (e) => {
    if (e.target.type === 'file') showFileName(e.target);
  });

  function showFileName(input) {
    input.closest('.pm__picker').querySelector('[data-profile-filename]').textContent = input.files[0]?.name || 'PNG, JPG hoặc PDF';
  }

  async function uploadDocument(type, fileInput, button, message) {
    const file = fileInput.files[0];
    if (!file) {
      message.textContent = 'Vui lòng chọn tệp trước khi tải lên.';
      return;
    }
    const data = new FormData();
    data.append('type', type);
    data.append('file', file);
    button.disabled = true;
    fileInput.disabled = true;
    message.textContent = 'Đang tải lên…';
    try {
      const uploadedDocument = await window.GsApi.upload('/teacher/documents', data);
      documents.unshift(uploadedDocument);
      fileInput.value = '';
      showFileName(fileInput);
      if (type === 'id_card') {
        renderDocuments();
        message.textContent = 'Đã tải lên CCCD/CMND.';
      } else {
        renderCertificates();
        message.textContent = 'Đã tải lên, chờ quản trị viên duyệt.';
      }
    } catch (err) {
      message.textContent = err?.message || 'Tải lên thất bại.';
    } finally {
      button.disabled = false;
      fileInput.disabled = false;
    }
  }

  async function loadData() {
    if (loadingData) return;
    loadingData = true;
    loading.hidden = false;
    loading.textContent = 'Đang tải…';

    const calls = [window.GsApi.get('/auth/me')];
    if (isTeacher) calls.push(window.GsApi.get('/teacher/profile'), window.GsApi.get('/teacher/documents'));

    try {
      const [user, profile, teacherDocuments] = await Promise.all(calls);
      currentUser = user;
      currentProfile = profile;
      documents = teacherDocuments || [];
      fillView(currentUser, currentProfile);
      if (isTeacher) renderDocuments();
      loading.hidden = true;
      form.hidden = false;
      loaded = true;
    } catch {
      loading.textContent = 'Không tải được thông tin cá nhân.';
    } finally {
      loadingData = false;
    }
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (saving || !form.classList.contains('is-editing')) return;
    errorBox.hidden = true;
    const payload = Object.fromEntries(new FormData(form));
    const endpoint = isTeacher ? '/teacher/profile-full' : '/auth/me';
    saving = true;
    btnSave.disabled = true;
    btnCancel.disabled = true;
    try {
      const response = await window.GsApi.patch(endpoint, payload);
      currentUser = isTeacher ? response.user : response;
      if (isTeacher) currentProfile = response.profile;
      fillView(currentUser, currentProfile);
      setEditing(false);
      successBox.textContent = 'Đã lưu thông tin cá nhân.';
      btnEdit.focus();
    } catch (err) {
      errorBox.textContent = err?.message || 'Lưu thất bại, vui lòng thử lại.';
      errorBox.hidden = false;
    } finally {
      saving = false;
      btnSave.disabled = false;
      btnCancel.disabled = false;
    }
  });
})();
