// Modal "Đăng ký môn dạy". Chỉ teacher. Một lần gửi = một request nguyên tử (khóa, buổi học, tài liệu, gửi duyệt).
(function () {
  if (!window.GsApi || !window.GsTeacherProfile) return;

  const overlay = document.querySelector('[data-course-register-modal]');
  if (!overlay) return;

  const dialog = overlay.querySelector('[role="dialog"]');
  const gate = overlay.querySelector('[data-course-register-gate]');
  const gateMsg = overlay.querySelector('[data-gate-message]');
  const loading = overlay.querySelector('[data-course-register-loading]');
  const form = overlay.querySelector('[data-course-register-form]');
  const errorBox = overlay.querySelector('[data-course-register-error]');
  const submitBtn = overlay.querySelector('[data-course-register-submit]');
  const MAX_DOC_BYTES = 50 * 1024 * 1024;   // khớp rule `max:51200` (KB) ở server
  const MAX_VIDEO_BYTES = 1024 * 1024 * 1024; // khớp rule `max:1048576` (KB) ở server
  let submitting = false; // chống bấm hai lần: không có request thứ hai khi request đầu chưa xong
  let lastFocus = null;
  let bodyOverflow = '';
  let closeTimer = null;

  function open() {
    if (!overlay.hidden && overlay.classList.contains('is-open')) return;
    clearTimeout(closeTimer);
    lastFocus = document.activeElement;
    bodyOverflow = document.body.style.overflow;
    overlay.hidden = false;
    overlay.classList.add('is-open');
    document.body.style.overflow = 'hidden';
    dialog.focus({ preventScroll: true });
    checkGate();
  }

  function close() {
    if (submitting) return; // đang tạo khóa: không đóng modal giữa chừng để người dùng thấy kết quả/lỗi
    overlay.classList.remove('is-open');
    document.body.style.overflow = bodyOverflow;
    lastFocus?.focus({ preventScroll: true });
    closeTimer = setTimeout(() => { overlay.hidden = true; }, 150);
  }

  // Giữ điều hướng bàn phím trong hộp thoại đang mở.
  overlay.addEventListener('keydown', (e) => {
    if (e.key !== 'Tab') return;
    const items = Array.from(dialog.querySelectorAll('button:not([disabled]), input:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])'))
      .filter((el) => el.getClientRects().length > 0);
    if (!items.length) return;
    const first = items[0];
    const last = items[items.length - 1];
    if (e.shiftKey && (document.activeElement === first || document.activeElement === dialog)) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && (document.activeElement === last || document.activeElement === dialog)) {
      e.preventDefault();
      first.focus();
    }
  });

  overlay.querySelector('[data-course-register-close]')?.addEventListener('click', close);
  overlay.querySelector('[data-course-register-close-btn]')?.addEventListener('click', close);
  overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !overlay.hidden) close(); });
  document.addEventListener('gs:open-course-register-modal', open);
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-open-course-register-modal]')) {
      e.preventDefault();
      open();
    }
  });
  overlay.querySelector('[data-gate-open-profile]')?.addEventListener('click', () => {
    close();
    document.dispatchEvent(new CustomEvent('gs:open-profile-modal'));
  });

  // ---------- Gate: gọi GsTeacherProfile.load() kiểm tra can_teach trước khi hiện form (mục 3.1) ----------
  function checkGate() {
    gate.hidden = true;
    form.hidden = true;
    loading.hidden = false;

    GsTeacherProfile.load().then((profile) => {
      loading.hidden = true;
      if (!profile.can_teach) {
        gate.hidden = false;
        gateMsg.textContent = profile.review_status !== 'approved'
          ? 'Hồ sơ của bạn chưa được Admin duyệt, chưa thể đăng ký môn dạy.'
          : 'Tài khoản hiện chưa đủ điều kiện để đăng ký môn dạy.';
      } else {
        form.hidden = false;
      }
    }).catch(() => {
      loading.hidden = true;
      gate.hidden = false;
      gateMsg.textContent = 'Không kiểm tra được điều kiện đăng ký, vui lòng thử lại.';
    });
  }

  // ---------- Submit: MỘT request duy nhất (khóa + buổi học + tài liệu + gửi duyệt) — thất bại thì server không lưu gì ----------
  function showError(message) {
    errorBox.textContent = message;
    errorBox.hidden = false;
    errorBox.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
  }

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (submitting) return;
    errorBox.hidden = true;

    const documentFile = form.querySelector('[name="document_file"]').files[0];
    const videoFile = form.querySelector('[name="video_file"]').files[0];
    const videoUrl = (form.querySelector('[name="video_url"]').value || '').trim();

    // Kiểm tra sớm ở trình duyệt để người dùng sửa ngay, không phải chờ tải file lên rồi mới báo lỗi.
    if (documentFile && documentFile.size > MAX_DOC_BYTES) { showError('File tài liệu quá lớn (tối đa 50 MB). Hãy chọn file nhỏ hơn.'); return; }
    if (videoFile && videoFile.size > MAX_VIDEO_BYTES) { showError('File video quá lớn (tối đa 1 GB). Hãy chọn file nhỏ hơn hoặc dán link video.'); return; }
    const firstAt = form.querySelector('[name="first_session_at"]').value;
    if (firstAt && new Date(firstAt).getTime() <= Date.now()) { showError('Giờ buổi live đầu tiên đã qua. Hãy chọn một thời điểm trong tương lai.'); return; }

    const fd = new FormData();
    fd.append('subject', form.querySelector('[name="subject"]').value);
    fd.append('num_live_sessions', form.querySelector('[name="num_live_sessions"]').value);
    fd.append('first_session_at', toIsoLocal(firstAt) || '');
    const maxStudents = form.querySelector('[name="max_students"]').value;
    if (maxStudents) fd.append('max_students', maxStudents);
    const description = form.querySelector('[name="description"]').value;
    if (description) fd.append('description', description);
    if (documentFile) fd.append('document_file', documentFile);
    if (videoFile) fd.append('video_file', videoFile); else if (videoUrl) fd.append('video_url', videoUrl);
    fd.append('submit', '1');

    submitting = true;
    GsUi.setLoading(submitBtn, true, 'Đang tạo khóa học…');
    try {
      const course = await window.GsApi.upload('/courses', fd);
      submitting = false;
      GsUi.setLoading(submitBtn, false);
      close();
      form.reset();
      document.dispatchEvent(new CustomEvent('gs:courses-updated', { detail: { courseId: course.id } }));
      window.location.href = (GS_CONFIG.URL_TEMPLATES.teacherCourse || '').replace('{id}', course.id);
    } catch (err) {
      // Lỗi: modal giữ nguyên, dữ liệu và file đã chọn còn đó; server không lưu gì nên có thể sửa rồi bấm lại.
      submitting = false;
      GsUi.setLoading(submitBtn, false);
      showError(GsUi.firstErrorMessage(err));
    }
  });

  function toIsoLocal(datetimeLocalValue) {
    if (!datetimeLocalValue) return null;
    return new Date(datetimeLocalValue).toISOString();
  }
})();
