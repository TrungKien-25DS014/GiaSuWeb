// Trang quên mật khẩu: nút "Gửi lại" đếm ngược để khớp giới hạn của máy chủ (auth.passwords.users.throttle).
(function () {
  const btn = document.querySelector('[data-resend-btn]');
  if (!btn) return;
  let left = parseInt(btn.dataset.seconds, 10) || 0;
  const label = btn.dataset.label || 'Gửi lại';
  if (left <= 0) return;

  btn.disabled = true;
  function tick() {
    if (left <= 0) {
      btn.disabled = false;
      btn.textContent = label;
      return;
    }
    btn.textContent = label + ' (' + left + 's)';
    left -= 1;
    window.setTimeout(tick, 1000);
  }
  tick();
})();
