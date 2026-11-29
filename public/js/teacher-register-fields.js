// Phần "Hồ sơ gia sư" trong form đăng ký (trang /register và modal): ẩn/hiện theo vai trò, đếm ký tự, kiểm tra nhanh ở trình duyệt.
// Validation THẬT nằm ở server (AuthController@register); file này chỉ giúp phát hiện lỗi sớm. Giới hạn phải khớp server.
window.GsTeacherFields = (function () {
  const MAX_BYTES = 5 * 1024 * 1024;
  const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
  const MAX_CREDENTIALS = 5;
  const LIMITS = { bio: [50, 1000], experience: [20, 1000] };

  function isTeacher(form) {
    const checked = form.querySelector('input[name="role"]:checked');
    return !!checked && checked.value === 'teacher';
  }

  // Trình duyệt gửi xuống dòng là CRLF (2 ký tự) => đếm giống server để không báo "hợp lệ" rồi bị server từ chối.
  function len(value) {
    return value.trim().replace(/\r?\n/g, '\r\n').length;
  }

  function updateCounter(box, field) {
    const el = box.querySelector('[data-count-for="' + field + '"]');
    const input = box.querySelector('[name="' + field + '"]');
    if (!el || !input) return;
    const n = len(input.value);
    el.textContent = n + '/' + LIMITS[field][1] + ' ký tự (tối thiểu ' + LIMITS[field][0] + ')';
  }

  // Ẩn + vô hiệu hóa khi không phải gia sư: input disabled không được gửi lên server.
  function sync(form) {
    const box = form && form.querySelector('[data-teacher-fields]');
    if (!box) return;
    const on = isTeacher(form);
    box.hidden = !on;
    box.querySelectorAll('input, textarea').forEach((el) => { el.disabled = !on; });
  }

  function init(form) {
    const box = form && form.querySelector('[data-teacher-fields]');
    if (!box) return;
    form.querySelectorAll('input[name="role"]').forEach((r) => r.addEventListener('change', () => sync(form)));
    Object.keys(LIMITS).forEach((f) => {
      const input = box.querySelector('[name="' + f + '"]');
      if (input) input.addEventListener('input', () => updateCounter(box, f));
      updateCounter(box, f);
    });
    sync(form);
  }

  function checkFile(file) {
    if (TYPES.indexOf(file.type) === -1) return 'Chỉ chấp nhận ảnh JPG, PNG hoặc WebP.';
    if (file.size > MAX_BYTES) return 'Ảnh "' + file.name + '" lớn hơn 5 MB.';
    return null;
  }

  /** @returns {Object} { field: message } — rỗng nếu hợp lệ hoặc không phải gia sư */
  function validate(form) {
    const errors = {};
    if (!isTeacher(form)) return errors;

    Object.keys(LIMITS).forEach((f) => {
      const n = len(form.elements[f].value);
      if (n === 0) errors[f] = f === 'bio' ? 'Vui lòng nhập giới thiệu bản thân.' : 'Vui lòng nhập kinh nghiệm của bạn.';
      else if (n < LIMITS[f][0]) errors[f] = (f === 'bio' ? 'Giới thiệu' : 'Kinh nghiệm') + ' cần ít nhất ' + LIMITS[f][0] + ' ký tự.';
      else if (n > LIMITS[f][1]) errors[f] = (f === 'bio' ? 'Giới thiệu' : 'Kinh nghiệm') + ' tối đa ' + LIMITS[f][1] + ' ký tự.';
    });

    const cv = form.elements['cv'] && form.elements['cv'].files;
    if (!cv || cv.length === 0) errors.cv = 'Vui lòng tải lên ảnh CV.';
    else if (checkFile(cv[0])) errors.cv = checkFile(cv[0]);

    const creds = form.querySelector('input[name="credentials[]"]');
    const files = creds && creds.files ? Array.from(creds.files) : [];
    if (files.length > MAX_CREDENTIALS) errors.credentials = 'Tối đa ' + MAX_CREDENTIALS + ' ảnh bằng cấp, chứng chỉ.';
    else {
      const bad = files.map(checkFile).find(Boolean);
      if (bad) errors.credentials = bad;
    }
    return errors;
  }

  function clearErrors(form) {
    form.querySelectorAll('[data-teacher-fields] [data-error-for]').forEach((el) => { el.textContent = ''; el.hidden = true; });
    form.querySelectorAll('[data-teacher-fields] .form-input--error').forEach((el) => el.classList.remove('form-input--error'));
  }

  /** Hiện lỗi cạnh từng ô (dùng cho trang /register; modal dùng showFieldErrors riêng). Trả về ô lỗi đầu tiên. */
  function showErrors(form, errors) {
    clearErrors(form);
    let first = null;
    Object.keys(errors).forEach((f) => {
      const el = form.querySelector('[data-error-for="' + f + '"]');
      const input = form.querySelector('[name="' + f + '"], [name="' + f + '[]"]');
      if (el) { el.textContent = '⚠ ' + errors[f]; el.hidden = false; }
      if (input) { input.classList.add('form-input--error'); if (!first) first = input; }
    });
    return first;
  }

  return { init: init, sync: sync, validate: validate, showErrors: showErrors, clearErrors: clearErrors };
})();
