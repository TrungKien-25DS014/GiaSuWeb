// Nội dung hồ sơ gia sư DÙNG CHUNG cho mọi khung hiển thị:
//   - tutor-directory.js (trang chủ khách, trang chủ học sinh, /tutors)
//   - tutor-panel.js     (dashboard gia sư)
// Mỗi khung chỉ lo phần vỏ (vị trí, mở/đóng, focus, bản đồ); markup bên trong chỉ viết ở đây để không bị lệch nhau.
// Chỉ nhận dữ liệu công khai của API (GET /api/teachers/{id}, .../reviews, /courses): không có email, điện thoại, năm sinh.
const GsTutorProfile = (function () {
  'use strict';

  const esc = GsUi.escapeHtml;
  const num = (v) => (Number.isFinite(Number(v)) ? Number(v) : 0);
  const initial = (name) => (String(name || '?').trim().charAt(0) || '?').toUpperCase();
  const splitList = (s) => String(s || '').split(/[,;|]+/).map((x) => x.trim()).filter(Boolean);
  const stars = (n) => { const r = Math.max(0, Math.min(5, Math.round(num(n)))); return '★'.repeat(r) + '☆'.repeat(5 - r); };
  const safeUrl = (u) => (/^(https?:)?\/\//i.test(u || '') || /^\//.test(u || '') ? u : '');

  function avatarHtml(name, url) {
    const u = safeUrl(url);
    return `<span class="tp-avatar" aria-hidden="true">${esc(initial(name))}${u ? `<img src="${esc(u)}" alt="" loading="lazy" onerror="this.remove()">` : ''}</span>`;
  }

  function head({ name, avatar, subjects, ratingHtml, statusHtml, mineHtml }) {
    const chips = splitList(subjects);
    return `<header class="tp-head">${avatarHtml(name, avatar)}
      <div class="tp-head__body">
        <h3 class="tp-name" id="tp-title">${esc(name)}</h3>
        ${ratingHtml ? `<div class="tp-rating">${ratingHtml}</div>` : ''}
        ${statusHtml || mineHtml ? `<div class="tp-badges">${statusHtml || ''}${mineHtml || ''}</div>` : ''}
        ${chips.length ? `<ul class="tp-chips" aria-label="Môn dạy">${chips.map((s) => `<li>${esc(s)}</li>`).join('')}</ul>` : ''}
      </div></header>`;
  }

  /** Trạng thái đang tải: phần đầu (tên, ảnh, môn lấy từ card) + khung xương. */
  function skeleton({ name, avatar, subjects }) {
    return head({ name: name || 'Gia sư', avatar, subjects })
      + '<div class="tp-skel" aria-hidden="true"><i></i><i></i><i></i><i></i></div>'
      + '<p class="sr-only" role="status">Đang tải hồ sơ…</p>';
  }

  /** Trạng thái lỗi (có nút thử lại khi không phải 404). */
  function errorHtml(message, { retry = true } = {}) {
    return `<div class="tp-error" role="alert"><p>${esc(message)}</p>${retry ? '<button type="button" class="btn btn--secondary btn--sm" data-tp-retry>Thử lại</button>' : ''}</div>`;
  }

  function seatsBadge(left) {
    if (left === null || left === undefined) return '<span class="badge badge--success">Còn chỗ</span>';
    if (left <= 0) return '<span class="badge badge--danger">Hết chỗ</span>';
    return `<span class="badge ${left <= 2 ? 'badge--warning' : 'badge--success'}">Còn ${left} chỗ</span>`;
  }

  const isFull = (c) => c.seats_left !== null && c.seats_left !== undefined && c.seats_left <= 0;

  function courseAction(c, viewer) {
    if (isFull(c)) return '<span class="tp-muted">Hết chỗ</span>';
    if (viewer.role === 'student') return `<button type="button" class="btn btn--primary btn--sm" data-enroll-course="${esc(c.id)}">Đăng ký</button>`;
    if (viewer.role === 'guest' && viewer.loginUrl) return `<a href="${esc(viewer.loginUrl)}" class="btn btn--primary btn--sm" data-auth-modal="login">Đăng ký</a>`;
    return '';
  }

  function courseHtml(c, viewer) {
    return `<article class="tp-course">
      <div class="tp-course__info"><p class="tp-course__title">${esc(c.subject)}</p>
        <p class="tp-course__meta"><span>${num(c.num_live_sessions)} buổi livestream</span>${seatsBadge(c.seats_left)}</p></div>
      ${courseAction(c, viewer)}
    </article>`;
  }

  function card(title, inner, attrs = '') {
    return `<section class="tp-card" ${attrs}><h4 class="tp-sec__title">${esc(title)}</h4>${inner}</section>`;
  }

  /**
   * @param {{teacher:object, courses:Array|null, reviews:Array|null, viewer:{role:'guest'|'student'|'teacher'|'admin'|'other', mine?:boolean,
   *          loginUrl?:string, coursesUrl?:string, myCoursesUrl?:string}}} d
   * courses/reviews = null nghĩa là "không tải được" (khác mảng rỗng = "chưa có").
   * @returns {{html:string, cta:string}} html: nội dung cuộn; cta: vùng nút hành động chính (dính ở đáy khung)
   */
  function build({ teacher: t, courses, reviews, viewer }) {
    const u = t.user || {};
    const name = u.full_name || 'Gia sư';
    const ratingCount = num(t.rating_count);
    const rated = ratingCount > 0;
    const exp = num(t.experience_years);
    const taught = num(t.students_taught);
    const achievements = num(t.achievements_count);
    const certs = Array.isArray(t.certificates) ? t.certificates : []; // API chỉ trả chứng chỉ đã duyệt + công khai
    const openCourses = courses === null ? null : courses;
    const statusHtml = t.is_live ? '<span class="tp-status tp-status--live"><span class="tp-status__dot" aria-hidden="true"></span>Đang livestream</span>'
      : t.is_online ? '<span class="tp-status"><span class="tp-status__dot" aria-hidden="true"></span>Đang online</span>' : '';

    const ratingHtml = rated
      ? `<span class="tp-review__stars" aria-hidden="true">${stars(t.rating_avg_month)}</span><strong>${num(t.rating_avg_month).toFixed(1)}</strong><span>(${ratingCount} đánh giá)</span>`
      : '<span>Chưa có đánh giá</span>';

    const stats = [];
    if (exp > 0) stats.push([`${exp} năm`, 'Kinh nghiệm']);
    if (taught > 0) stats.push([taught, 'Học viên đã dạy']);
    const openCount = openCourses ? openCourses.length : num((t.courses || []).length);
    if (openCount > 0) stats.push([openCount, 'Khóa học đang mở']);
    if (achievements > 0) stats.push([achievements, 'Thành tích học sinh']);

    // Kinh nghiệm + chứng chỉ
    const certItems = certs.map((c) => `<li>${esc(c)}</li>`);
    if (achievements > 0) certItems.push(`<li>Học sinh của gia sư có ${achievements} thành tích đã được xét duyệt</li>`);
    const expInner = (exp > 0 ? `<p class="tp-text">${exp} năm kinh nghiệm giảng dạy${taught > 0 ? `, đã đồng hành cùng ${taught} học viên` : ''}.</p>` : '')
      + (certItems.length ? `<p class="tp-subtitle">Chứng chỉ &amp; thành tích đã xác minh</p><ul class="tp-list">${certItems.join('')}</ul>` : '');

    // Khóa học
    let coursesInner;
    if (openCourses === null) coursesInner = '<p class="tp-muted">Không tải được danh sách khóa học.</p>';
    else if (!openCourses.length) coursesInner = '<p class="tp-muted">Gia sư chưa mở khóa học nào. Hãy quay lại sau nhé.</p>';
    else {
      coursesInner = `<div class="tp-courses">${openCourses.map((c) => courseHtml(c, viewer)).join('')}</div>`
        + (viewer.coursesUrl ? `<a class="tp-allcourses" href="${esc(viewer.coursesUrl)}">Xem tất cả khóa học →</a>` : '');
    }

    // Đánh giá
    let reviewsInner;
    if (reviews === null) reviewsInner = '<p class="tp-muted">Không tải được nhận xét.</p>';
    else if (!rated) reviewsInner = '<p class="tp-muted">Chưa có đánh giá. Hãy là người đầu tiên sau khi học xong khóa.</p>';
    else if (!reviews.length) reviewsInner = '<p class="tp-muted">Chưa có nhận xét bằng văn bản từ học viên.</p>';
    else {
      reviewsInner = `<ul class="tp-reviews">${reviews.map((r) => `<li class="tp-review">
        <div class="tp-review__meta"><span class="tp-review__stars" aria-label="${num(r.stars)} trên 5 sao">${stars(r.stars)}</span><span>${esc(GsUi.formatDate(r.created_at))}</span></div>
        <p>${esc(r.comment)}</p></li>`).join('')}</ul>`;
    }

    const html = head({ name, avatar: u.avatar_url, subjects: t.subjects, ratingHtml, statusHtml, mineHtml: viewer.mine ? '<span class="tp-status tp-status--mine">Hồ sơ của bạn</span>' : '' })
      + (stats.length ? `<ul class="tp-stats">${stats.map(([v, l]) => `<li><strong>${esc(v)}</strong><span>${esc(l)}</span></li>`).join('')}</ul>` : '')
      + card('Giới thiệu', t.bio ? `<p class="tp-text">${esc(t.bio)}</p>` : '<p class="tp-muted">Gia sư chưa cập nhật phần giới thiệu.</p>')
      + card('Kinh nghiệm & chứng chỉ', expInner || '<p class="tp-muted">Gia sư chưa cập nhật kinh nghiệm và chứng chỉ.</p>')
      + card('Khóa học đang mở', coursesInner, 'id="tp-courses-sec"')
      + card('Đánh giá từ học viên', reviewsInner);

    return { html, cta: ctaHtml(openCourses, viewer) };
  }

  /** Nút hành động chính, đúng theo vai trò (khách / học sinh / gia sư xem hồ sơ của chính mình). */
  function ctaHtml(courses, viewer) {
    if (viewer.mine) {
      return viewer.myCoursesUrl ? `<a class="btn btn--primary btn--block" href="${esc(viewer.myCoursesUrl)}">Quản lý lớp của tôi</a>` : '';
    }
    if (viewer.role === 'guest') {
      return `<a class="btn btn--primary btn--block" href="${esc(viewer.loginUrl || '#')}" data-auth-modal="login">Đăng nhập để đăng ký khóa học</a>`;
    }
    if (viewer.role === 'student') {
      const open = (courses || []).filter((c) => !isFull(c));
      if (open.length === 1) return `<button type="button" class="btn btn--primary btn--block" data-enroll-course="${esc(open[0].id)}">Đăng ký khóa học</button>`;
      if (open.length > 1) return '<button type="button" class="btn btn--primary btn--block" data-tp-goto="tp-courses-sec">Chọn khóa học để đăng ký</button>';
      return viewer.coursesUrl ? `<a class="btn btn--secondary btn--block" href="${esc(viewer.coursesUrl)}">Xem khóa học khác</a>` : '';
    }
    return '';
  }

  /** Bấm nút "Chọn khóa học…": cuộn tới khối khóa học trong khung (dùng chung cho mọi khung). */
  document.addEventListener('click', (e) => {
    const go = e.target instanceof Element && e.target.closest('[data-tp-goto]');
    if (!go) return;
    const target = document.getElementById(go.dataset.tpGoto);
    if (target) target.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start' });
  });

  return { build, skeleton, errorHtml, head, splitList, esc };
})();
