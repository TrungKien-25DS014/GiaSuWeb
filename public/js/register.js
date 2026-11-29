// Giao diện đăng ký (chỉ UX phía trình duyệt): đổi kiểu chọn vai trò + kiểm tra khớp mật khẩu / điều khoản trước khi gửi.
// Validation THẬT nằm ở Laravel (AuthController@register); JS chỉ giúp người dùng phát hiện lỗi sớm.
(function () {
  const form = document.getElementById('form-register');
  if (!form) return;

  const roleInputs = document.querySelectorAll('input[name="role"]');
  const teacherNote = document.getElementById('teacher-note');

  function updateRoleUI() {
    const checked = document.querySelector('input[name="role"]:checked');
    const selected = checked ? checked.value : 'student';
    document.getElementById('role-option-student').classList.toggle('role-option--selected', selected === 'student');
    document.getElementById('role-option-teacher').classList.toggle('role-option--selected', selected === 'teacher');
    teacherNote.hidden = selected !== 'teacher';
  }
  roleInputs.forEach((input) => input.addEventListener('change', updateRoleUI));
  updateRoleUI();
  if (window.GsTeacherFields) GsTeacherFields.init(form);

  form.addEventListener('submit', (e) => {
    const pass = form.elements['password'].value;
    const confirm = form.elements['password_confirmation'].value;
    const termsOk = document.getElementById('reg-terms').checked;
    const confirmErr = document.getElementById('reg-pass-confirm-error');
    const termsErr = document.getElementById('reg-terms-error');
    let ok = true;

    confirmErr.hidden = true;
    if (pass !== confirm) {
      confirmErr.hidden = false;
      confirmErr.innerHTML = '<span class="form-error__icon" aria-hidden="true">⚠</span> Mật khẩu nhập lại chưa khớp';
      ok = false;
    }
    if (!termsOk) {
      termsErr.hidden = false;
      ok = false;
    } else {
      termsErr.hidden = true;
    }
    // Phần hồ sơ gia sư (chỉ kiểm tra khi chọn Gia sư): lỗi hiện cạnh từng ô, giữ nguyên dữ liệu đã nhập.
    if (window.GsTeacherFields) {
      const teacherErrors = GsTeacherFields.validate(form);
      const firstBad = GsTeacherFields.showErrors(form, teacherErrors);
      if (firstBad) { ok = false; if (confirmErr.hidden && termsOk) firstBad.focus(); }
    }
    if (!ok) e.preventDefault();
  });
})();
