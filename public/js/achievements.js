// Trang Bảng thành tích: chuyển bộ lọc Gia sư/Học sinh, mở modal chi tiết, và hành vi của form vinh danh.
// Mọi dữ liệu xếp hạng do server render (cả 2 bảng); JS chỉ chuyển bảng đang hiển thị — không tự tạo dữ liệu.
(function () {
  'use strict';

  // ------------------------------------------------------------------ Bộ lọc Gia sư / Học sinh
  var tabs = Array.prototype.slice.call(document.querySelectorAll('[data-tab]'));
  var hint = document.getElementById('ach-hint');

  function selectTab(key, opts) {
    var focus = opts && opts.focus;
    tabs.forEach(function (t) {
      var on = t.getAttribute('data-tab') === key;
      t.setAttribute('aria-selected', on ? 'true' : 'false');
      t.setAttribute('tabindex', on ? '0' : '-1');
      var panel = document.getElementById('panel-' + t.getAttribute('data-tab'));
      if (panel) panel.hidden = !on;
      if (on) {
        if (hint) hint.textContent = t.getAttribute('data-hint') || '';
        if (focus) t.focus();
      }
    });
    // Giữ URL đúng với bảng đang xem (chia sẻ/làm mới được) mà không tải lại trang
    try {
      var url = new URL(window.location.href);
      url.searchParams.set('tab', key);
      window.history.replaceState(null, '', url.pathname + url.search + '#ach-board');
    } catch (e) { /* bỏ qua */ }
    revealNow();
  }

  // Phần tử vừa được bỏ [hidden] không được kẹt ở trạng thái chờ reveal (IntersectionObserver đã hiểu hidden = không giao nhau)
  function revealNow() {
    document.querySelectorAll('.ach-panel:not([hidden]) [data-reveal]').forEach(function (el) {
      el.classList.add('is-revealed');
      setTimeout(function () { el.removeAttribute('data-reveal'); }, 900);
    });
  }

  tabs.forEach(function (t, i) {
    t.addEventListener('click', function (e) { e.preventDefault(); selectTab(t.getAttribute('data-tab')); });
    t.addEventListener('keydown', function (e) {
      var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
      if (!d) return;
      e.preventDefault();
      var next = tabs[(i + d + tabs.length) % tabs.length];
      selectTab(next.getAttribute('data-tab'), { focus: true });
    });
    t.setAttribute('tabindex', t.getAttribute('aria-selected') === 'true' ? '0' : '-1');
  });

  // ------------------------------------------------------------------ Modal chi tiết học sinh / gia sư (giữ nguyên chức năng cũ)
  function errorHtml(err) {
    return '<p class="text-secondary text-sm">Không tải được, vui lòng thử lại: ' + GsUi.escapeHtml(GsUi.firstErrorMessage(err)) + '</p>';
  }

  function safeUrl(u) { return /^https?:\/\//i.test(u || '') ? u : ''; }

  function renderStudentDetail(data) {
    var items = data.achievements || [];
    var rows = items.length
      ? items.map(function (a) {
          var link = safeUrl(a.evidence_url);
          return '<li class="alert">'
            + '<span class="alert__icon alert__icon--success" aria-hidden="true">🏅</span>'
            + '<div>'
            + '<p class="alert__title">' + GsUi.escapeHtml(a.level || '') + '</p>'
            + '<p class="alert__desc">' + GsUi.escapeHtml(a.description || '') + '</p>'
            + '<p class="alert__time">'
            + (a.teacher_name ? 'Gia sư hướng dẫn: ' + GsUi.escapeHtml(a.teacher_name) + ' · ' : '')
            + 'Duyệt lúc ' + GsUi.formatDateTime(a.reviewed_at)
            + (link ? ' · <a href="' + GsUi.escapeHtml(link) + '" target="_blank" rel="noopener noreferrer">Xem minh chứng</a>' : '')
            + '</p></div></li>';
        }).join('')
      : '<li class="text-sm text-secondary">Học sinh này chưa có thành tích nào được duyệt.</li>';

    return '<div class="tutor-card__top">'
      + '<img class="avatar avatar--lg" src="' + GsUi.escapeHtml(data.avatar_url || 'https://i.pravatar.cc/128?u=' + data.id) + '" alt="Ảnh đại diện ' + GsUi.escapeHtml(data.full_name || '') + '">'
      + '<div><h3 class="tutor-card__name">' + GsUi.escapeHtml(data.full_name || '') + '</h3>'
      + '<p class="tutor-card__subject">' + items.length + ' thành tích đã duyệt</p></div></div>'
      + '<ul class="alert-list mt-6">' + rows + '</ul>';
  }

  function courseCardHtml(c) {
    return '<article class="card course-card">'
      + '<div class="course-card__thumb"><span>Tài liệu + Video</span></div>'
      + '<div class="card__body"><h3 class="course-card__title">' + GsUi.escapeHtml(c.subject) + '</h3>'
      + '<p class="course-card__teacher">' + c.num_live_sessions + ' buổi livestream</p></div></article>';
  }

  function renderTeacherDetail(teacher) {
    var tUser = teacher.user || {};
    var courses = teacher.courses || [];
    return '<div class="tutor-card__top">'
      + '<img class="avatar avatar--lg" src="' + GsUi.escapeHtml(tUser.avatar_url || 'https://i.pravatar.cc/128?u=' + teacher.id) + '" alt="Ảnh đại diện gia sư ' + GsUi.escapeHtml(tUser.full_name || '') + '">'
      + '<div><h3 class="tutor-card__name">' + GsUi.escapeHtml(tUser.full_name || '') + '</h3>'
      + '<p class="tutor-card__subject">' + GsUi.escapeHtml(teacher.subjects || '') + '</p>'
      + '<div class="rating mt-2">' + GsUi.starsHtml(teacher.rating_avg_month)
      + '<span class="rating__count">' + (teacher.rating_avg_month ? teacher.rating_avg_month.toFixed(1) : '0') + ' (' + (teacher.rating_count || 0) + ' đánh giá)</span></div></div></div>'
      + '<h4 class="tutor-detail__subheading">Khóa học đang mở</h4>'
      + '<div class="grid grid--2 tutor-detail__courses" style="padding:0">'
      + (courses.length ? courses.map(courseCardHtml).join('') : '<p class="text-secondary text-sm">Gia sư chưa mở khóa học nào.</p>')
      + '</div>';
  }

  function bindRankClicks(attr, apiPath, title, renderer) {
    document.querySelectorAll('[' + attr + ']').forEach(function (el) {
      el.addEventListener('click', function () {
        var id = el.getAttribute(attr);
        var promise = GsApi.get(apiPath + '/' + id).then(renderer).catch(errorHtml);
        window.openDetailModal(title, promise);
      });
    });
  }
  bindRankClicks('data-rank-student', '/achievements/students', 'Chi tiết thành tích', renderStudentDetail);
  bindRankClicks('data-rank-teacher', '/teachers', 'Chi tiết gia sư', renderTeacherDetail);
})();
