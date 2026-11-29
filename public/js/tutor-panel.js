// Khung thông tin gia sư dạng nổi: mở khi bấm card gia sư (.tdc[data-tutor-card]) ở /tutors và trang chủ gia sư.
// - Dữ liệu lấy từ API công khai có sẵn: /teachers/{id}, /teachers/{id}/reviews, /courses?teacher_id= (không lộ email/SĐT).
// - Không điều hướng, không đụng DOM của danh sách => đóng khung vẫn ở đúng trang/bộ lọc/vị trí cuộn.
// - Bản đồ nhỏ chỉ dựng khi card có tọa độ hợp lệ (server đã kiểm tra); Leaflet nạp lười, chỉ khi cần.
(function () {
  const overlay = document.getElementById('tutor-panel-overlay');
  const panel = document.getElementById('tutor-panel');
  const bodyEl = document.getElementById('tp-body');
  if (!overlay || !panel || !bodyEl || !window.GsApi) return;

  const cfg = window.TutorPanelConfig || {};
  const esc = (s) => GsUi.escapeHtml(s);
  const isMobile = () => window.matchMedia('(max-width: 639px)').matches;
  const GAP = 12, MARGIN = 16;

  let anchor = null;      // card đang mở khung
  let trigger = null;     // phần tử để trả focus khi đóng
  let seq = 0;            // chống race khi bấm card khác lúc đang tải
  let map = null;

  function place() {
    if (isMobile()) { panel.style.left = panel.style.top = ''; return; }
    const vw = document.documentElement.clientWidth, vh = window.innerHeight;
    const w = panel.offsetWidth, h = panel.offsetHeight;
    // Luôn căn giữa màn hình (không neo theo card)
    let left = (vw - w) / 2;
    let top = (vh - h) / 2;
    left = Math.max(MARGIN, Math.min(left, vw - w - MARGIN));
    top = Math.max(MARGIN, Math.min(top, vh - h - MARGIN));
    panel.style.left = Math.round(left) + 'px';
    panel.style.top = Math.round(top) + 'px';
  }

  // ---------- Khóa cuộn nền mà không làm trang bị giật ngang (bù đúng bề rộng thanh cuộn) ----------
  function lockScroll(on) {
    const b = document.body;
    if (on) {
      const sb = window.innerWidth - document.documentElement.clientWidth;
      b.classList.add('tp-lock');
      if (sb > 0) b.style.paddingRight = sb + 'px';
    } else { b.classList.remove('tp-lock'); b.style.paddingRight = ''; }
  }

  const ctaEl = document.getElementById('tp-cta');
  function setCta(html) { if (ctaEl) { ctaEl.innerHTML = html || ''; ctaEl.hidden = !html; } }

  function open(card, openerEl) {
    anchor = card;
    trigger = openerEl || card.querySelector('[data-tutor-open]') || card;
    const d = card.dataset;
    const name = d.name || 'Gia sư';
    const subjects = (d.subjects || '').split('|').filter(Boolean);
    const mine = !!(cfg.ownTeacherId && cfg.ownTeacherId === d.teacherId);
    const loc = d.lat && d.lng ? { lat: parseFloat(d.lat), lng: parseFloat(d.lng) } : null;
    const mySeq = ++seq;

    // Nội dung do GsTutorProfile (public/js/tutor-profile-view.js) dựng: giống hệt khung ở trang chủ / trang gia sư.
    bodyEl.innerHTML = GsTutorProfile.skeleton({ name, avatar: d.avatar, subjects: subjects.join(', ') });
    setCta('');

    overlay.hidden = false;
    lockScroll(true);
    place();
    requestAnimationFrame(() => { overlay.classList.add('is-open'); place(); panel.focus({ preventScroll: true }); });

    const id = encodeURIComponent(d.teacherId);
    Promise.allSettled([
      GsApi.get('/teachers/' + id),
      GsApi.get('/teachers/' + id + '/reviews', { per_page: 3 }),
      GsApi.get('/courses', { teacher_id: d.teacherId, per_page: 6 }),
    ]).then(([p, r, c]) => {
      if (mySeq !== seq) return;
      if (p.status !== 'fulfilled') {
        bodyEl.innerHTML = GsTutorProfile.errorHtml('Không tải được thông tin gia sư.');
        setCta('');
        place();
        return;
      }
      render(p.value, r.status === 'fulfilled' ? (r.value.data || []) : null, c.status === 'fulfilled' ? (c.value.data || []) : null, loc, mine);
      place();
    });
  }

  function render(t, reviews, courses, loc, mine) {
    const viewer = {
      role: cfg.role || 'guest', mine,
      loginUrl: cfg.loginUrl, myCoursesUrl: cfg.myCoursesUrl,
    };
    const out = GsTutorProfile.build({ teacher: t, courses, reviews, viewer });
    const mapHtml = loc
      ? '<section class="tp-card"><h4 class="tp-sec__title">Vị trí giảng dạy</h4><div class="tp-map__canvas" id="tp-map" role="img" aria-label="Bản đồ vị trí gia sư"></div><p class="tp-map__note">Vị trí gia sư tự chia sẻ trên bản đồ (OpenStreetMap).</p></section>'
      : '<section class="tp-card"><h4 class="tp-sec__title">Vị trí giảng dạy</h4><p class="tp-muted">Gia sư chưa chia sẻ vị trí.</p></section>';
    bodyEl.innerHTML = out.html + mapHtml;
    setCta(out.cta);
    if (loc) loadMap(loc);
  }

  let leafletPromise = null;
  function loadLeaflet() {
    if (window.L) return Promise.resolve();
    if (leafletPromise) return leafletPromise;
    leafletPromise = new Promise((resolve, reject) => {
      const css = document.createElement('link');
      css.rel = 'stylesheet';
      css.href = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.css';
      document.head.appendChild(css);
      const js = document.createElement('script');
      js.src = 'https://cdnjs.cloudflare.com/ajax/libs/leaflet/1.9.4/leaflet.min.js';
      js.onload = resolve;
      js.onerror = () => { leafletPromise = null; reject(new Error('leaflet')); };
      document.head.appendChild(js);
    });
    return leafletPromise;
  }
  function destroyMap() { if (map) { map.remove(); map = null; } }
  function loadMap(loc) {
    const mySeq = seq;
    loadLeaflet().then(() => {
      const el = document.getElementById('tp-map');
      if (mySeq !== seq || !el) return;
      destroyMap();
      map = L.map(el, { zoomControl: true, scrollWheelZoom: false }).setView([loc.lat, loc.lng], 14);
      L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>' }).addTo(map);
      L.circleMarker([loc.lat, loc.lng], { radius: 9, color: '#fff', weight: 3, fillColor: '#2563EB', fillOpacity: 1 }).addTo(map);
      setTimeout(() => map && map.invalidateSize(), 250);
    }).catch(() => {
      const el = document.getElementById('tp-map');
      if (el) el.outerHTML = '<p class="tp-muted">Không tải được bản đồ.</p>';
    });
  }

  function close() {
    if (overlay.hidden) return;
    seq++;
    overlay.classList.remove('is-open');
    lockScroll(false);
    destroyMap();
    window.setTimeout(() => { if (!overlay.classList.contains('is-open')) { overlay.hidden = true; bodyEl.innerHTML = ''; setCta(''); } }, 220);
    if (trigger && trigger.isConnected && typeof trigger.focus === 'function') trigger.focus({ preventScroll: true });
    anchor = trigger = null;
  }

  // ---------- Sự kiện ----------
  document.addEventListener('click', (e) => {
    if (overlay.contains(e.target)) return;
    const card = e.target.closest('[data-tutor-card]');
    if (!card || e.target.closest('a')) return;
    open(card, e.target.closest('[data-tutor-open]'));
  });
  overlay.addEventListener('click', (e) => {
    if (e.target === overlay || e.target.closest('[data-tp-close]')) close();
    else if (e.target.closest('[data-tp-retry]') && anchor) open(anchor, trigger);
    else if (e.target.closest('[data-auth-modal]')) close();
  });
  document.addEventListener('keydown', (e) => {
    if (overlay.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); close(); return; }
    if (e.key === 'Tab') { // giữ focus trong khung
      const f = Array.from(panel.querySelectorAll('a[href], button:not([disabled]), [tabindex]:not([tabindex="-1"])')).filter((el) => el.offsetParent !== null);
      if (!f.length) { e.preventDefault(); return; }
      const first = f[0], last = f[f.length - 1];
      if (e.shiftKey && (document.activeElement === first || document.activeElement === panel)) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
  window.addEventListener('resize', () => { if (!overlay.hidden) place(); });
})();
