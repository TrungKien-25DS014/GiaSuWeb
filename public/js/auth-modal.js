
(function () {
  const overlay = document.getElementById('auth-modal-overlay');

  // Trang không có modal (vd chính /login, /register) -> để các link hoạt động điều hướng bình thường.
  if (!overlay) {
    window.openAuthModal = function (mode) {
      window.location.href = mode === 'register' ? (window.GS_CONFIG?.REGISTER_URL || '/register') : (window.GS_CONFIG?.LOGIN_URL || '/login');
    };
    return;
  }

  const dialog = overlay.querySelector('.auth-modal__dialog');
  const panels = {
    login: overlay.querySelector('[data-auth-panel="login"]'),
    register: overlay.querySelector('[data-auth-panel="register"]'),
  };
  const forms = {
    login: document.getElementById('auth-modal-login-form'),
    register: document.getElementById('auth-modal-register-form'),
  };
  const titleIds = { login: 'auth-modal-title-login', register: 'auth-modal-title-register' };
  let lastFocused = null;

  function esc(str) {
    return window.GsUi ? GsUi.escapeHtml(str) : String(str);
  }

  function clearFieldErrors(form) {
    if (!form) return;
    form.querySelectorAll('.form-input--error').forEach((el) => el.classList.remove('form-input--error'));
    form.querySelectorAll('[data-error-for]').forEach((el) => { el.innerHTML = ''; el.hidden = true; });
    const summary = form.querySelector('[data-error-summary]');
    if (summary) { summary.hidden = true; summary.querySelector('.error-summary__list').innerHTML = ''; }
  }

  function showFieldErrors(form, errors) {
    if (!form) return;
    clearFieldErrors(form);
    const leftover = [];
    Object.keys(errors).forEach((field) => {
      const msg = Array.isArray(errors[field]) ? errors[field][0] : errors[field];
      // Lỗi mảng từ server có dạng "credentials.0": gom về ô "credentials[]" / vùng lỗi "credentials".
      const base = field.replace(/\.\d+$/, '');
      const input = form.querySelector(`[name="${base}"], [name="${base}[]"]`);
      const errEl = form.querySelector(`[data-error-for="${base}"]`);
      if (input) input.classList.add('form-input--error');
      if (errEl) {
        errEl.innerHTML = `<span class="form-error__icon" aria-hidden="true">⚠</span> ${esc(msg)}`;
        errEl.hidden = false;
      } else {
        leftover.push(msg);
      }
    });
    if (leftover.length) {
      const summary = form.querySelector('[data-error-summary]');
      if (summary) {
        summary.hidden = false;
        const list = summary.querySelector('.error-summary__list');
        leftover.forEach((msg) => {
          const li = document.createElement('li');
          li.textContent = msg;
          list.appendChild(li);
        });
      }
    }
    const firstInvalid = form.querySelector('.form-input--error');
    if (firstInvalid) firstInvalid.focus();
  }

  // ------------------------------------------------------------------ Role picker (panel Đăng ký)
  // Tương đương register.js nhưng chỉ query bên trong form của modal (tránh đụng form trang /register gốc).
  function updateRoleUI() {
    const form = forms.register;
    if (!form) return;
    const checked = form.querySelector('input[name="role"]:checked');
    const selected = checked ? checked.value : 'student';
    const studentOpt = form.querySelector('[data-role-option="student"]');
    const teacherOpt = form.querySelector('[data-role-option="teacher"]');
    const note = form.querySelector('[data-teacher-note]');
    if (studentOpt) studentOpt.classList.toggle('role-option--selected', selected === 'student');
    if (teacherOpt) teacherOpt.classList.toggle('role-option--selected', selected === 'teacher');
    if (note) note.hidden = selected !== 'teacher';
    if (window.GsTeacherFields) GsTeacherFields.sync(form); // ẩn/hiện + vô hiệu hóa phần hồ sơ gia sư
  }
  if (forms.register) {
    forms.register.querySelectorAll('input[name="role"]').forEach((input) => input.addEventListener('change', updateRoleUI));
    updateRoleUI();
    if (window.GsTeacherFields) GsTeacherFields.init(forms.register);
  }

  // ------------------------------------------------------------------ Mở / đóng / chuyển panel
  function setMode(mode, opts) {
    opts = opts || {};
    mode = mode === 'register' ? 'register' : 'login';
    Object.keys(panels).forEach((key) => {
      if (panels[key]) panels[key].hidden = key !== mode;
    });
    if (dialog) dialog.setAttribute('aria-labelledby', titleIds[mode]);
    if (mode === 'register' && opts.role && forms.register) {
      const target = forms.register.querySelector(`input[name="role"][value="${opts.role}"]`);
      if (target) {
        target.checked = true;
        updateRoleUI();
      }
    }
    clearFieldErrors(forms[mode]);
    return mode;
  }

  window.openAuthModal = function (mode, opts) {
    mode = setMode(mode, opts);
    lastFocused = document.activeElement;
    overlay.hidden = false;
    document.body.classList.add('no-scroll');
    // requestAnimationFrame để transition CSS chạy đúng (tránh nhảy khung hình khi bỏ [hidden] và thêm class cùng lúc)
    requestAnimationFrame(() => {
      overlay.classList.add('is-open');
      const firstInput = forms[mode] && forms[mode].querySelector('input:not([type="hidden"]):not([type="radio"])');
      if (firstInput) firstInput.focus();
    });
  };

  function closeAuthModal() {
    if (overlay.hidden) return;
    overlay.classList.remove('is-open');
    document.body.classList.remove('no-scroll');
    window.setTimeout(() => { overlay.hidden = true; }, 200);
    if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
  }
  window.closeAuthModal = closeAuthModal;

  overlay.addEventListener('click', (e) => {
    if (e.target === overlay) closeAuthModal();
  });
  overlay.querySelectorAll('[data-auth-close]').forEach((btn) => btn.addEventListener('click', closeAuthModal));
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && !overlay.hidden) closeAuthModal();
  });
  overlay.querySelectorAll('[data-auth-switch]').forEach((link) => {
    link.addEventListener('click', (e) => {
      e.preventDefault();
      const mode = setMode(link.dataset.authSwitch);
      const firstInput = forms[mode] && forms[mode].querySelector('input:not([type="hidden"]):not([type="radio"])');
      if (firstInput) firstInput.focus();
    });
  });

  // Bắt mọi link/nút "Đăng nhập"/"Đăng ký" trên toàn site có gắn data-auth-modal, thay vì chuyển trang.
  // (không cần sửa từng file: chỉ cần thêm data-auth-modal="login|register" vào thẻ <a> hiện có)
  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-auth-modal]');
    if (!trigger) return;
    e.preventDefault();
    window.openAuthModal(trigger.getAttribute('data-auth-modal'), { role: trigger.getAttribute('data-auth-role') });
  });

  // ------------------------------------------------------------------ Submit AJAX (giữ nguyên API/validation/redirect)
  Object.keys(forms).forEach((mode) => {
    const form = forms[mode];
    if (!form) return;

    form.addEventListener('submit', async (e) => {
      e.preventDefault();

      // Kiểm tra nhanh phía trình duyệt cho Đăng ký (như register.js), KHÔNG thay logic server.
      if (mode === 'register') {
        const pass = form.elements['password'].value;
        const confirm = form.elements['password_confirmation'].value;
        const termsOk = form.elements['terms'] && form.elements['terms'].checked;
        const clientErrors = {};
        if (pass !== confirm) clientErrors.password_confirmation = 'Mật khẩu nhập lại chưa khớp';
        if (!termsOk) clientErrors.terms = 'Bạn cần đồng ý điều khoản để tiếp tục';
        if (window.GsTeacherFields) Object.assign(clientErrors, GsTeacherFields.validate(form));
        if (Object.keys(clientErrors).length) {
          showFieldErrors(form, clientErrors);
          return;
        }
      }

      clearFieldErrors(form);
      const btn = form.querySelector('button[type="submit"]');
      if (window.GsUi) GsUi.setLoading(btn, true);
      else if (btn) btn.disabled = true;

      try {
        const res = await fetch(form.action, {
          method: 'POST',
          headers: { Accept: 'application/json' },
          credentials: 'same-origin',
          body: new FormData(form),
        });

        if (res.ok) {
          if (res.status === 201) {
            const data = await res.json();
            window.location.href = data.redirect;
            return;
          }
          // Giữ nguyên logic redirect sau khi đăng nhập/đăng ký hiện có của project
          // (AuthController@login dùng redirect()->intended(...), @register dùng redirect()->route(...)).
          // fetch tự follow redirect nên res.url chính là URL đích cuối cùng.
          window.location.href = res.url;
          return;
        }

        if (res.status === 422) {
          const data = await res.json();
          showFieldErrors(form, data.errors || {});
        } else {
          const data = await res.json().catch(() => null);
          showFieldErrors(form, { _general: (data && data.message) || 'Đã xảy ra lỗi, vui lòng thử lại.' });
        }
      } catch (networkErr) {
        showFieldErrors(form, { _general: 'Không kết nối được máy chủ, vui lòng thử lại.' });
      } finally {
        if (window.GsUi) GsUi.setLoading(btn, false);
        else if (btn) btn.disabled = false;
      }
    });
  });
})();
