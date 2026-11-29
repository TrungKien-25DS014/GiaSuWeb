(function () {
  // ---------- Đánh dấu mục điều hướng "Bản đồ gia sư" khi cuộn tới section (IntersectionObserver) ----------
  // Chỉ áp dụng ở trang chủ, nơi mục này là anchor #teacher-map trong cùng trang.
  const navLinks = document.querySelectorAll('.main-nav__link');
  const mapSection = document.getElementById('teacher-map');
  const homeLink = document.querySelector('[data-nav-home]');
  const mapLink = document.querySelector('[data-nav-map]');
  const mapIsAnchor = mapLink && (mapLink.getAttribute('href') || '').startsWith('#');

  function setActive(link) {
    navLinks.forEach((item) => item.classList.remove('main-nav__link--active'));
    if (link) link.classList.add('main-nav__link--active');
  }

  if (mapIsAnchor) {
    mapLink.addEventListener('click', () => setActive(mapLink));
    if (mapSection) {
      new IntersectionObserver(
        (entries) => entries.forEach((entry) => setActive(entry.isIntersecting ? mapLink : homeLink)),
        { threshold: 0.3 }
      ).observe(mapSection);
    }
  }

  const cfg = window.teacherMapConfig || {};

  const DEFAULT_CENTER = [16.0544, 108.2022]; // Trung tâm Việt Nam (Đà Nẵng) — chỉ dùng khi chưa có marker nào và trình duyệt không cho vị trí
  // Zoom-out: nhìn được phạm vi phân bố gia sư (cấp vùng/tỉnh), nhưng không xa tới mức mất ý nghĩa.
  const DEFAULT_ZOOM = 5;   // toàn quốc (khi chưa có dữ liệu)
  const MIN_FIT_ZOOM = 5;
  const MAX_FIT_ZOOM = 11;  // trần zoom khi tự căn theo marker (trước đây 14–15 = cấp phố)
  const map = L.map('leaflet-map', { minZoom: 3 }).setView(DEFAULT_CENTER, DEFAULT_ZOOM);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
    attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
    maxZoom: 19,
  }).addTo(map);

  let markersLayer = L.layerGroup().addTo(map);
  let hasFittedToData = false; // tránh giật bản đồ về vị trí gia sư mỗi lần chọn 1 gia sư (marker.click) hoặc load lại filter y hệt

  // Bản đồ phải bám theo vị trí THẬT của các marker gia sư trả về, không được cố định ở 1 vùng mặc định
  // (bug cũ: luôn setView Đà Nẵng dù dữ liệu seed/thực tế nằm ở TP.HCM hay bất kỳ đâu khác).
  function fitToMarkers(locations) {
    if (!locations.length) return; // giữ nguyên khung nhìn hiện tại nếu bộ lọc không ra kết quả nào
    const bounds = L.latLngBounds(locations.map((loc) => [loc.lat, loc.lng]));
    // Căn vừa khít rồi lùi thêm 1 mức để thấy rõ khu vực xung quanh; kẹp trong [MIN_FIT_ZOOM, MAX_FIT_ZOOM].
    const fitZoom = map.getBoundsZoom(bounds, false, L.point(48, 48)) - 1;
    const zoom = Math.max(MIN_FIT_ZOOM, Math.min(MAX_FIT_ZOOM, fitZoom));
    map.setView(bounds.getCenter(), zoom);
    hasFittedToData = true;
  }

  const filters = { subject: '', live_now: false, min_rating: null };

  // ---------- Bộ lọc dạng tag ----------
  const filterBar = document.getElementById('map-filters');
  const subjectTags = Array.from(filterBar.querySelectorAll('[data-subject]'));
  const liveTag = filterBar.querySelector('[data-live-now]');
  const ratingTag = filterBar.querySelector('[data-min-rating]');

  subjectTags.forEach((tag) => {
    tag.addEventListener('click', () => {
      subjectTags.forEach((t) => t.classList.remove('tag--active'));
      tag.classList.add('tag--active');
      filters.subject = tag.dataset.subject || '';
      loadLocations();
    });
  });
  liveTag.addEventListener('click', () => {
    filters.live_now = !filters.live_now;
    liveTag.classList.toggle('tag--active', filters.live_now);
    loadLocations();
  });
  ratingTag.addEventListener('click', () => {
    filters.min_rating = filters.min_rating ? null : Number(ratingTag.dataset.minRating);
    ratingTag.classList.toggle('tag--active', !!filters.min_rating);
    loadLocations();
  });

  // ---------- Tải danh sách gia sư đang online ----------
  function loadLocations() {
    // include_offline: bản đồ vẽ cả gia sư ngoại tuyến (marker đỏ). Server có thể tắt qua config giasu.map_show_offline.
    const params = { include_offline: 1 };
    if (filters.subject) params.subject = filters.subject;
    if (filters.live_now) params.live_now = 1;
    if (filters.min_rating) params.min_rating = filters.min_rating;

    GsApi.get('/teacher-locations', params)
      .then(renderMarkers)
      .catch(() => renderMarkers([]));
  }

  function renderMarkers(locations, { fit = false } = {}) {
    markersLayer.clearLayers();
    locations.forEach((loc) => {
      const teacher = loc.teacher || {};
      const tUser = teacher.user || {};
      const avatarUrl = tUser.avatar_url || 'https://i.pravatar.cc/64?u=' + teacher.id;
      // Trạng thái lấy từ server (is_online_now = is_online + vị trí còn "tươi", hoặc đang livestream). Không mặc định online.
      // Xanh = online, đỏ = ngoại tuyến. Không chỉ dựa vào màu: có chấm trạng thái, nhãn LIVE và tooltip chữ.
      const online = loc.is_online_now !== undefined ? !!loc.is_online_now : true; // bản ghi cũ từ API không có cờ => chỉ gồm gia sư online
      const statusText = loc.is_live ? 'Đang livestream' : online ? 'Đang online' : 'Ngoại tuyến';
      const icon = L.divIcon({
        className: 'gs-map-marker',
        html: `<span class="gs-pin ${online ? 'gs-pin--on' : 'gs-pin--off'}">`
          + `<img class="gs-pin__img" src="${GsUi.escapeHtml(avatarUrl)}" alt="">`
          + `<i class="gs-pin__pulse"></i><i class="gs-pin__dot"></i>`
          + (loc.is_live ? '<b class="gs-pin__live">LIVE</b>' : '')
          + `</span>`,
        iconSize: [40, 40],
        iconAnchor: [20, 40],
      });
      const marker = L.marker([loc.lat, loc.lng], { icon, alt: `${tUser.full_name || 'Gia sư'} — ${statusText}`, keyboard: true }).addTo(markersLayer);
      marker.on('click', () => selectTeacher(teacher.id));
      marker.bindTooltip(`${GsUi.escapeHtml(tUser.full_name || 'Gia sư')} · ${statusText}`);
    });
    if (fit) fitToMarkers(locations);
  }

  // ---------- Modal chi tiết gia sư đã chọn (mục 6: dùng modal dùng chung thay vì bung inline section) ----------
  function selectTeacher(teacherId) {
    const contentPromise = GsApi.get(`/teachers/${teacherId}`)
      .then(async (teacher) => {
        const tUser = teacher.user || {};

        const courses = teacher.courses || [];
        // Lấy seats_left chính xác từ chi tiết từng khóa (endpoint public /courses/{id})
        const detailed = await Promise.all(
          courses.map((c) => GsApi.get(`/courses/${c.id}`).catch(() => c))
        );

        return `
          <article class="card">
            <div class="card__body">
              <div class="tutor-card__top">
                <img class="avatar avatar--lg" src="${tUser.avatar_url || 'https://i.pravatar.cc/128?u=' + teacher.id}" alt="Ảnh đại diện gia sư ${GsUi.escapeHtml(tUser.full_name || '')}">
                <div>
                  <h3 class="tutor-card__name">${GsUi.escapeHtml(tUser.full_name || '')}</h3>
                  <p class="tutor-card__subject">${GsUi.escapeHtml(teacher.subjects || '')}${teacher.is_live ? ' · Đang livestream' : teacher.is_online ? ' · Đang online' : ''}</p>
                  <div class="rating mt-2">
                    ${GsUi.starsHtml(teacher.rating_avg_month)}
                    <span class="rating__count">${teacher.rating_avg_month ? teacher.rating_avg_month.toFixed(1) : '0'} (${teacher.rating_count || 0} đánh giá)</span>
                  </div>
                </div>
              </div>
              <h4 class="tutor-detail__subheading">Khóa học đang mở</h4>
            </div>
            <div class="grid grid--2 tutor-detail__courses">
              ${detailed.length ? detailed.map(courseCardHtml).join('') : '<p class="text-secondary text-sm">Gia sư chưa mở khóa học nào.</p>'}
            </div>
          </article>`;
      })
      .catch((err) => `<p class="text-secondary text-sm">Không tải được thông tin gia sư: ${GsUi.escapeHtml(GsUi.firstErrorMessage(err))}</p>`);

    window.openDetailModal('Gia sư đã chọn', contentPromise);
  }

  // Học sinh -> nút đăng ký (enroll.js gọi API); khách -> đăng nhập trước; gia sư/admin: không có nút đăng ký
  function enrollButtonHtml(courseId) {
    if (cfg.canEnroll) return `<button type="button" class="btn btn--primary btn--sm" data-enroll-course="${courseId}">Đăng ký ngay</button>`;
    if (cfg.loginUrl) return `<a href="${cfg.loginUrl}" class="btn btn--primary btn--sm" data-auth-modal="login">Đăng ký ngay</a>`;
    return '';
  }

  function courseCardHtml(c) {
    const seatsLeft = c.seats_left;
    const seatsBadge = seatsLeft === null || seatsLeft === undefined
      ? '<span class="badge badge--success">Còn chỗ</span>'
      : seatsLeft > 0
        ? `<span class="badge ${seatsLeft <= 2 ? 'badge--warning' : 'badge--success'}">Còn ${seatsLeft} chỗ</span>`
        : '<span class="badge badge--danger">Hết chỗ</span>';
    const full = seatsLeft !== null && seatsLeft !== undefined && seatsLeft <= 0;
    return `
      <article class="card course-card">
        <div class="course-card__thumb"><span>Tài liệu + Video</span></div>
        <div class="card__body">
          <h3 class="course-card__title">${GsUi.escapeHtml(c.subject)}</h3>
          <p class="course-card__teacher">${c.num_live_sessions} buổi livestream</p>
        </div>
        <div class="card__footer">
          ${seatsBadge}
          ${full
            ? '<button class="btn btn--secondary btn--sm" disabled>Hết chỗ</button>'
            : enrollButtonHtml(c.id)}
        </div>
      </article>`;
  }

  // ---------- Khởi tạo ----------
  // Dữ liệu ban đầu do Laravel truyền qua window.teacherLocations (Controller -> Blade); bộ lọc mới gọi AJAX.
  const initialLocations = Array.isArray(window.teacherLocations) ? window.teacherLocations : [];
  renderMarkers(initialLocations, { fit: true });

  const teacherIdFromUrl = cfg.selectedTeacherId || GsUi.qs('teacher_id');
  if (teacherIdFromUrl) selectTeacher(teacherIdFromUrl);

  // Chỉ dùng vị trí trình duyệt làm fallback khi CHƯA có marker gia sư thật nào để bám theo
  // (fitToMarkers ở trên đã ưu tiên dữ liệu thật; geolocation không được ghi đè lên khung nhìn đó).
  if (!hasFittedToData && navigator.geolocation) {
    navigator.geolocation.getCurrentPosition(
      (pos) => { if (!hasFittedToData) map.setView([pos.coords.latitude, pos.coords.longitude], MAX_FIT_ZOOM); },
      () => {} // giữ nguyên vị trí mặc định nếu người dùng từ chối chia sẻ
    );
  }
})();