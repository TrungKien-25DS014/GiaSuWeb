// Hồ sơ gia sư nổi (floating panel) neo theo card — dùng ở trang chủ khách, trang chủ học sinh và /tutors.
// Markup: resources/views/partials/tutor-profile-panel.blade.php · Card: partials/tutor-grid-card.blade.php
//
// Cách hoạt động:
//  - Chỉ có 1 panel. Bấm card -> panel mở cạnh card đó; bấm card khác -> cập nhật nội dung + trượt tới card mới.
//  - Chế độ "anchored" (màn hình >= 768px): panel là position:absolute theo TOẠ ĐỘ TRANG, được chèn vào <body>. Vì vậy khi cuộn
//    trang panel đi cùng card, không cần bắt sự kiện scroll (không giật/lệch). Vị trí được tính lại khi đổi cỡ cửa sổ, khi nội dung
//    panel đổi chiều cao, hoặc khi bố cục trang dịch chuyển (ResizeObserver). Ưu tiên bên phải -> bên trái -> dưới -> trên card,
//    luôn kẹp trong viewport và dưới header.
//  - Chế độ "sheet" (< 768px): bottom sheet có nền mờ, khóa cuộn nền.
//  - Chế độ "center": deep-link ?teacher_id=... mà gia sư không nằm trong lưới đang hiển thị -> hộp thoại giữa màn hình.
//  - Dữ liệu từ API công khai có sẵn (/api/teachers/{id}, /reviews, /api/courses/{id}). Bản đồ mini: 1 instance Leaflet duy nhất.
//  - Đăng ký khóa học: nút data-enroll-course dùng nguyên enroll.js (POST /api/enrollments); khách: mở modal đăng nhập.
(function () {
  'use strict';

  const panel = document.getElementById('tutor-profile');
  const backdrop = document.getElementById('tutor-profile-backdrop');
  // GsApi / GsUi là biến toàn cục khai báo bằng const (không nằm trên window) nên phải kiểm tra bằng typeof
  if (!panel || !backdrop || typeof GsApi === 'undefined' || typeof GsUi === 'undefined') return;

  // Panel nằm ngay dưới <body> để position:absolute dùng đúng toạ độ trang (không bị ảnh hưởng bởi cha có transform/relative).
  document.body.appendChild(backdrop);
  document.body.appendChild(panel);

  const cfg = window.tutorDirectoryConfig || {};
  const esc = GsUi.escapeHtml;
  const mainEl = document.getElementById('tp-main');
  const scrollEl = panel.querySelector('.tp__scroll');
  const mapSec = document.getElementById('tp-mapsec');
  const mapWrap = document.getElementById('tp-mapwrap');
  const mapEl = document.getElementById('tp-minimap');
  const mapNote = document.getElementById('tp-map-note');
  const noMap = document.getElementById('tp-nomap');
  const NO_MAP_TEXT = noMap.textContent;

  const MARGIN = 12;   // khoảng cách tối thiểu tới mép viewport
  const GAP = 14;      // khoảng cách panel <-> card (chừa chỗ cho mũi tên)
  const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i;
  const CACHE_TTL = 60 * 1000;
  const sheetMq = window.matchMedia('(max-width: 767px)');

  let state = null;          // { id, anchor, opener, mode, token }
  let seq = 0;               // token chống "kết quả về muộn" ghi đè gia sư đang xem
  let hideTimer = null;
  let rafPlace = 0;
  let scrollLocked = false;
  const cache = new Map();   // id -> { at, promise }

  let map = null;            // Leaflet: khởi tạo đúng 1 lần
  let marker = null;

  // ------------------------------------------------------------------ tiện ích
  const clamp = (v, lo, hi) => Math.max(lo, Math.min(v, hi)); // hi < lo -> lo (ưu tiên giữ phía trên trong viewport)
  const num = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0);

  // ------------------------------------------------------------------ dữ liệu
  function fetchProfile(id) {
    const hit = cache.get(id);
    if (hit && Date.now() - hit.at < CACHE_TTL) return hit.promise;

    const promise = (async () => {
      const teacher = await GsApi.get(`/teachers/${id}`);
      const list = (teacher.courses || []).slice(0, 6);
      const rated = num(teacher.rating_count) > 0;
      const [courses, reviews] = await Promise.all([
        // seats_left chính xác lấy từ chi tiết từng khóa (endpoint công khai /courses/{id}), lỗi 1 khóa thì dùng dữ liệu rút gọn
        Promise.all(list.map((c) => GsApi.get(`/courses/${c.id}`).catch(() => c))),
        rated ? GsApi.get(`/teachers/${id}/reviews`, { per_page: 3 }).then((r) => r.data || []).catch(() => []) : Promise.resolve([]),
      ]);
      return { teacher, courses, reviews };
    })();

    cache.set(id, { at: Date.now(), promise });
    promise.catch(() => cache.delete(id));
    return promise;
  }

  // ------------------------------------------------------------------ render
  // Nội dung hồ sơ do GsTutorProfile (public/js/tutor-profile-view.js) dựng, dùng chung với khung ở dashboard gia sư.
  const ctaEl = document.getElementById('tp-cta');
  const viewer = {
    role: cfg.isGuest ? 'guest' : (cfg.canEnroll ? 'student' : 'other'),
    loginUrl: cfg.loginUrl, coursesUrl: cfg.coursesUrl,
  };

  function setCta(html) {
    if (!ctaEl) return;
    ctaEl.innerHTML = html || '';
    ctaEl.hidden = !html;
  }

  function renderLoading(anchor) {
    const name = anchor ? (anchor.querySelector('.tc__name') || {}).textContent : 'Hồ sơ gia sư';
    const img = anchor && anchor.querySelector('.tc__avatar img');
    const subjects = anchor ? Array.from(anchor.querySelectorAll('.tc__subjects li')).map((li) => li.textContent).join(', ') : '';
    mainEl.innerHTML = GsTutorProfile.skeleton({ name, avatar: img ? img.getAttribute('src') : '', subjects });
    mapSec.hidden = true;
    setCta('');
  }

  function renderFull(data) {
    const out = GsTutorProfile.build({ teacher: data.teacher, courses: data.courses, reviews: data.reviews, viewer });
    mainEl.innerHTML = out.html;
    setCta(out.cta);
  }

  // ------------------------------------------------------------------ bản đồ mini (1 instance, chỉ cập nhật marker)
  function validLoc(l) {
    return !!l && Number.isFinite(Number(l.lat)) && Number.isFinite(Number(l.lng))
      && Math.abs(l.lat) <= 90 && Math.abs(l.lng) <= 180 && !(Number(l.lat) === 0 && Number(l.lng) === 0);
  }

  function updateMap(loc) {
    mapSec.hidden = false;

    if (!validLoc(loc)) {
      mapWrap.hidden = true; noMap.hidden = false; noMap.textContent = NO_MAP_TEXT;
      return;
    }
    if (typeof window.L === 'undefined') {
      mapWrap.hidden = true; noMap.hidden = false; noMap.textContent = 'Không tải được bản đồ. Vui lòng kiểm tra kết nối mạng.';
      return;
    }

    noMap.hidden = true; mapWrap.hidden = false;
    const ll = [Number(loc.lat), Number(loc.lng)];
    const icon = L.divIcon({
      className: 'tp-pin', iconSize: [28, 28], iconAnchor: [14, 28],
      html: `<span class="tp-pin__shape${loc.is_online ? ' is-online' : ''}"></span>`,
    });

    if (!map) {
      map = L.map(mapEl, { zoomControl: true, scrollWheelZoom: false, dragging: !L.Browser.mobile, minZoom: 3 });
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>', maxZoom: 19,
      }).addTo(map);
    }
    if (!marker) marker = L.marker(ll, { icon, keyboard: false }).addTo(map);
    else marker.setLatLng(ll).setIcon(icon);

    mapNote.textContent = loc.is_online
      ? 'Vị trí hiện tại của gia sư (đang online).'
      : `Vị trí gần nhất gia sư chia sẻ${loc.updated_at ? ' · ' + GsUi.formatDate(loc.updated_at) : ''}.`;

    map.setView(ll, 14, { animate: false });
    // Bản đồ vừa hiện ra / panel đang chạy animation -> Leaflet cần đo lại kích thước, nếu không sẽ lệch/xám.
    map.invalidateSize();
    requestAnimationFrame(() => map && map.invalidateSize());
    window.setTimeout(() => { if (map && state) { map.invalidateSize(); map.setView(ll, 14, { animate: false }); } }, 280);
  }

  // ------------------------------------------------------------------ định vị panel
  function place() {
    rafPlace = 0;
    if (!state || state.mode !== 'anchored' || panel.hidden || !state.anchor.isConnected) return;

    const r = state.anchor.getBoundingClientRect();
    const vw = document.documentElement.clientWidth;
    const vh = window.innerHeight;
    const header = document.querySelector('.site-header');
    const topInset = Math.max(MARGIN, header ? header.getBoundingClientRect().bottom + 8 : MARGIN);

    panel.style.maxHeight = Math.max(260, vh - topInset - MARGIN) + 'px';
    const pw = panel.offsetWidth;
    let ph = panel.offsetHeight;

    const spaceRight = vw - r.right - GAP - MARGIN;
    const spaceLeft = r.left - GAP - MARGIN;
    const spaceBelow = vh - r.bottom - GAP - MARGIN;
    const spaceAbove = r.top - topInset - GAP;

    let placement;
    if (spaceRight >= pw) placement = 'right';
    else if (spaceLeft >= pw) placement = 'left';
    else {
      // Không đủ chỗ hai bên: đặt dưới card, hoặc trên card nếu card gần cạnh dưới màn hình
      placement = (spaceBelow >= Math.min(ph, 320) || spaceBelow >= spaceAbove) ? 'bottom' : 'top';
      const room = placement === 'bottom' ? spaceBelow : spaceAbove;
      if (ph > room) { panel.style.maxHeight = Math.max(220, room) + 'px'; ph = panel.offsetHeight; } // không đè lên card
    }

    let x; let y;
    if (placement === 'right') { x = r.right + GAP; y = r.top; }
    else if (placement === 'left') { x = r.left - GAP - pw; y = r.top; }
    else { x = r.left + r.width / 2 - pw / 2; y = placement === 'bottom' ? r.bottom + GAP : r.top - GAP - ph; }

    x = clamp(x, MARGIN, vw - MARGIN - pw);
    y = clamp(y, topInset, vh - MARGIN - ph);

    const side = placement === 'right' || placement === 'left';
    const arrow = side
      ? clamp(r.top + r.height / 2 - y, 28, ph - 28)
      : clamp(r.left + r.width / 2 - x, 28, pw - 28);

    panel.dataset.placement = placement;
    panel.style.setProperty('--tp-arrow', Math.round(arrow) + 'px');
    // Toạ độ TRANG (viewport + scroll) -> cuộn trang thì panel đi cùng card
    panel.style.left = Math.round(x + window.scrollX) + 'px';
    panel.style.top = Math.round(y + window.scrollY) + 'px';
  }

  function schedulePlace() {
    if (!rafPlace) rafPlace = requestAnimationFrame(place);
  }

  // ------------------------------------------------------------------ chế độ hiển thị
  // Hồ sơ luôn nổi giữa màn hình (desktop) hoặc bottom sheet (mobile), có nền mờ phía sau; không neo theo card.
  function modeFor() {
    return sheetMq.matches ? 'sheet' : 'center';
  }

  function applyMode() {
    const m = state.mode;
    const modal = m !== 'anchored';
    panel.classList.toggle('is-sheet', m === 'sheet');
    panel.classList.toggle('is-center', m === 'center');
    panel.setAttribute('aria-modal', modal ? 'true' : 'false');

    backdrop.hidden = !modal;
    if (modal) requestAnimationFrame(() => backdrop.classList.add('is-open'));
    else backdrop.classList.remove('is-open');

    if (modal && !scrollLocked) { document.body.classList.add('no-scroll'); scrollLocked = true; }
    if (!modal && scrollLocked) { document.body.classList.remove('no-scroll'); scrollLocked = false; }

    if (modal) {
      panel.style.left = ''; panel.style.top = ''; panel.style.maxHeight = '';
      delete panel.dataset.placement;
    } else {
      place();
    }
  }

  function setSelected(anchor) {
    document.querySelectorAll('[data-tutor-card].is-selected').forEach((el) => {
      el.classList.remove('is-selected');
      const b = el.querySelector('[data-tutor-open]');
      if (b) b.setAttribute('aria-expanded', 'false');
    });
    if (anchor) {
      anchor.classList.add('is-selected');
      const b = anchor.querySelector('[data-tutor-open]');
      if (b) b.setAttribute('aria-expanded', 'true');
    }
  }

  // ------------------------------------------------------------------ mở / đóng
  function open(id, anchor) {
    if (!UUID.test(id)) return;
    clearTimeout(hideTimer);

    const wasOpen = !!state;
    const opener = anchor ? anchor.querySelector('[data-tutor-open]') : (wasOpen ? state.opener : document.activeElement);
    const token = ++seq;
    state = { id, anchor: anchor || null, opener, mode: modeFor(), token };

    setSelected(anchor);
    panel.hidden = false;
    if (wasOpen) {
      panel.classList.add('is-switching'); // chỉ khi chuyển card: trượt mượt tới vị trí mới
      window.setTimeout(() => panel.classList.remove('is-switching'), 320);
    }

    renderLoading(anchor);
    scrollEl.scrollTop = 0;
    applyMode();
    requestAnimationFrame(() => panel.classList.add('is-open'));
    panel.focus({ preventScroll: true });

    fetchProfile(id)
      .then((data) => {
        if (!state || state.token !== token) return; // đã đóng / đã chuyển sang gia sư khác
        renderFull(data);
        updateMap(data.teacher.public_location);
        schedulePlace();
      })
      .catch((err) => {
        if (!state || state.token !== token) return;
        const notFound = err && err.status === 404;
        mainEl.innerHTML = GsTutorProfile.errorHtml(notFound ? 'Không tìm thấy hồ sơ gia sư này hoặc hồ sơ không còn được hiển thị.' : (GsUi.firstErrorMessage(err) || 'Không tải được hồ sơ. Vui lòng thử lại.'), { retry: !notFound });
        setCta('');
        mapSec.hidden = true;
        schedulePlace();
      });
  }

  function close({ restoreFocus = true } = {}) {
    if (!state) return;
    const s = state;
    state = null;
    seq++;

    panel.classList.remove('is-open');
    backdrop.classList.remove('is-open');
    setSelected(null);
    if (scrollLocked) { document.body.classList.remove('no-scroll'); scrollLocked = false; }

    clearTimeout(hideTimer);
    hideTimer = window.setTimeout(() => {
      if (state) return;
      panel.hidden = true; backdrop.hidden = true;
      panel.classList.remove('is-sheet', 'is-center');
      mainEl.innerHTML = '';
    }, 240);

    if (restoreFocus && s.opener && typeof s.opener.focus === 'function' && s.opener.isConnected) s.opener.focus({ preventScroll: true });
  }

  window.closeTutorProfile = close;

  // ------------------------------------------------------------------ sự kiện
  // capture: nút "Đăng nhập để đăng ký" trong panel cần đóng panel TRƯỚC khi auth-modal mở (tránh tranh khóa cuộn / z-index)
  document.addEventListener('click', (e) => {
    if (!(e.target instanceof Element)) return;
    const btn = e.target.closest('[data-tutor-open]');
    if (btn) {
      const card = btn.closest('[data-tutor-card]');
      if (!card) return;
      e.preventDefault();
      if (state && state.id === card.dataset.teacherId) close(); else open(card.dataset.teacherId, card);
      return;
    }
    if (!state) return;

    if (panel.contains(e.target)) {
      if (e.target.closest('[data-tp-close]')) close();
      else if (e.target.closest('[data-tp-retry]')) open(state.id, state.anchor);
      else if (e.target.closest('[data-auth-modal]')) close({ restoreFocus: false });
      return;
    }
    if (e.target === backdrop) { close(); return; }
    close({ restoreFocus: false }); // click ra ngoài
  }, true);

  document.addEventListener('keydown', (e) => {
    if (!state) return;
    if (e.key === 'Escape') { e.preventDefault(); close(); return; }

    // Chế độ modal (sheet / center): giữ focus trong panel
    if (e.key === 'Tab' && state.mode !== 'anchored') {
      const f = Array.from(panel.querySelectorAll('a[href], button:not([disabled]), input, select, textarea, [tabindex]:not([tabindex="-1"])'))
        .filter((el) => el.offsetParent !== null);
      if (!f.length) return;
      const first = f[0]; const last = f[f.length - 1];
      if (e.shiftKey && (document.activeElement === first || document.activeElement === panel)) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });

  window.addEventListener('resize', schedulePlace);
  window.addEventListener('orientationchange', schedulePlace);
  if (window.visualViewport) window.visualViewport.addEventListener('resize', schedulePlace);

  // Nội dung panel đổi chiều cao (tải xong dữ liệu, hiện bản đồ) hoặc bố cục trang dịch chuyển (ảnh/font tải xong, lưới đổi cột)
  if ('ResizeObserver' in window) {
    const ro = new ResizeObserver(schedulePlace);
    ro.observe(panel);
    ro.observe(document.body);
  }

  // Đổi giữa desktop <-> mobile khi panel đang mở (xoay máy, đổi cỡ cửa sổ)
  const onMq = () => {
    if (!state) return;
    state.mode = modeFor();
    applyMode();
    schedulePlace();
  };
  if (sheetMq.addEventListener) sheetMq.addEventListener('change', onMq); else if (sheetMq.addListener) sheetMq.addListener(onMq);

  // ------------------------------------------------------------------ deep-link ?teacher_id=...
  const deepId = cfg.selectedTeacherId || (GsUi.qs ? GsUi.qs('teacher_id') : null);
  if (deepId && UUID.test(deepId)) {
    const card = Array.from(document.querySelectorAll('[data-tutor-card]')).find((c) => c.dataset.teacherId === deepId) || null;
    const start = () => {
      if (card) card.scrollIntoView({ block: 'center', behavior: 'instant' });
      open(deepId, card);
    };
    if (document.readyState === 'complete') start(); else window.addEventListener('load', start, { once: true });
  }
})();
