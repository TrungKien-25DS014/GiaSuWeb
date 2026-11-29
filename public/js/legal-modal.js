// Modal Điều khoản / Chính sách dùng chung. Liên kết `a[data-legal-open="terms|privacy"]` vẫn là href thật (không JS vẫn xem được).
// Có JS: chặn điều hướng, nạp nội dung từ cùng nguồn với trang riêng (?fragment=1) rồi hiện trong dialog.
(function () {
  const overlay = document.getElementById('legal-overlay');
  if (!overlay) return;
  const dialog = overlay.querySelector('.legal-dialog');
  const titleEl = document.getElementById('legal-title');
  const body = document.getElementById('legal-body');
  const tabs = Array.from(overlay.querySelectorAll('[data-legal-tab]'));
  const titles = { terms: 'Điều khoản dịch vụ', privacy: 'Chính sách bảo mật' };
  const urls = { terms: overlay.dataset.termsUrl, privacy: overlay.dataset.privacyUrl };
  const cache = {};
  let current = 'terms';
  let lastFocused = null;
  let hadNoScroll = false;
  let token = 0;

  function setTabs(kind) {
    tabs.forEach((t) => {
      const on = t.dataset.legalTab === kind;
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.tabIndex = on ? 0 : -1;
      t.classList.toggle('is-active', on);
    });
    body.setAttribute('aria-labelledby', 'legal-tab-' + kind);
    titleEl.textContent = titles[kind];
  }

  async function load(kind) {
    current = kind;
    setTabs(kind);
    const my = ++token;
    if (cache[kind]) { body.innerHTML = cache[kind]; body.scrollTop = 0; return; }
    body.textContent = 'Đang tải nội dung…';
    try {
      const res = await fetch(urls[kind] + '?fragment=1', { credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest' } });
      if (!res.ok) throw new Error('http ' + res.status);
      cache[kind] = await res.text();
      if (my !== token) return; // người dùng đã đổi thẻ khác trong lúc tải
      body.innerHTML = cache[kind];
      body.scrollTop = 0;
    } catch (e) {
      if (my !== token) return;
      body.innerHTML = '';
      const p = document.createElement('p');
      p.appendChild(document.createTextNode('Không tải được nội dung. '));
      const a = document.createElement('a');
      a.href = urls[kind]; a.target = '_blank'; a.rel = 'noopener'; a.className = 'link-underline';
      a.textContent = 'Mở trang đầy đủ';
      p.appendChild(a);
      body.appendChild(p);
    }
  }

  function open(kind, trigger) {
    if (!overlay.hidden) { load(kind); return; }
    lastFocused = trigger || document.activeElement;
    hadNoScroll = document.body.classList.contains('no-scroll');
    overlay.hidden = false;
    document.body.classList.add('no-scroll');
    load(kind);
    requestAnimationFrame(() => { overlay.classList.add('is-open'); dialog.focus(); });
  }

  function close() {
    if (overlay.hidden) return;
    overlay.classList.remove('is-open');
    if (!hadNoScroll) document.body.classList.remove('no-scroll'); // giữ khóa cuộn nếu modal đăng nhập/đăng ký còn mở bên dưới
    window.setTimeout(() => { overlay.hidden = true; }, 150);
    if (lastFocused && typeof lastFocused.focus === 'function') lastFocused.focus();
  }

  window.openLegalModal = open;

  // Mở từ mọi liên kết data-legal-open (trang đăng ký, modal đăng ký, footer). Ctrl/Cmd/Shift+click vẫn mở tab mới như thường.
  document.addEventListener('click', (e) => {
    const trigger = e.target.closest('[data-legal-open]');
    if (!trigger) return;
    if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
    e.preventDefault();
    open(trigger.dataset.legalOpen === 'privacy' ? 'privacy' : 'terms', trigger);
  });

  overlay.addEventListener('click', (e) => { if (e.target === overlay) close(); });
  overlay.querySelectorAll('[data-legal-close]').forEach((b) => b.addEventListener('click', close));
  tabs.forEach((t, i) => {
    t.addEventListener('click', () => load(t.dataset.legalTab));
    t.addEventListener('keydown', (e) => {
      if (e.key !== 'ArrowRight' && e.key !== 'ArrowLeft') return;
      const next = tabs[(i + (e.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length];
      next.focus(); load(next.dataset.legalTab);
    });
  });

  // Mục lục: cuộn trong khung nội dung thay vì đổi URL (không làm mất trạng thái trang phía sau).
  body.addEventListener('click', (e) => {
    const a = e.target.closest('a[href^="#"]');
    if (!a) return;
    e.preventDefault();
    const target = body.querySelector('#' + CSS.escape(a.getAttribute('href').slice(1)));
    if (target) { target.scrollIntoView({ block: 'start' }); target.focus({ preventScroll: true }); }
  });

  // ESC (pha capture để không đóng luôn modal đăng ký nằm bên dưới) + giữ focus trong dialog.
  document.addEventListener('keydown', (e) => {
    if (overlay.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopImmediatePropagation(); close(); return; }
    if (e.key !== 'Tab') return;
    const focusable = Array.from(dialog.querySelectorAll('button, a[href], [tabindex]:not([tabindex="-1"])')).filter((el) => !el.disabled && el.offsetParent !== null);
    if (!focusable.length) return;
    const first = focusable[0], last = focusable[focusable.length - 1];
    if (e.shiftKey && (document.activeElement === first || document.activeElement === dialog)) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  }, true);
})();
