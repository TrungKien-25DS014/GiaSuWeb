// Trang chủ Admin: số liệu tổng quan + khối "Việc cần làm".
// Nguyên tắc (Phần 4 / R2): khối luôn hiển thị; hết việc => "Đã xử lý hết ✓"; lỗi => thông báo + nút Thử lại
// (không bao giờ kẹt "Đang tải…"); tự làm mới khi quay lại trang (nút Back) hoặc khi mở lại tab.
(function () {
  const $ = (id) => document.getElementById(id);
  const esc = (v) => GsUi.escapeHtml(v);
  const num = (v) => Number(v) || 0;
  const ROUTES = (window.GS_CONFIG && window.GS_CONFIG.ROUTES) || {};
  const REFRESH_AFTER_MS = 15000; // quay lại tab sau ngần này thì tải lại
  let seq = 0; // bỏ qua phản hồi cũ nếu có lời gọi mới hơn
  let lastLoadAt = 0;
  let hasData = false;

  const SLOTS = ['summary-grid', 'todo-grid', 'achievements-preview-list', 'posts-preview-list'];

  function errorBlock(message) {
    return `<div class="card"><div class="card__body" role="alert">
      <p class="text-sm">${esc(message)}</p>
      <button type="button" class="btn btn--outline btn--sm mt-2" data-retry>Thử lại</button>
    </div></div>`;
  }

  function renderSummary(s) {
    const content = num(s.pending_posts) + num(s.pending_achievements) + num(s.pending_courses);
    $('summary-grid').innerHTML = `
      <article class="card stat-card">
        <p class="stat-card__label">Hồ sơ gia sư chờ duyệt</p>
        <p class="stat-card__value">${num(s.pending_teachers)}</p>
        <p class="stat-card__delta">${num(s.pending_teachers) ? 'Cần xử lý trong hôm nay' : 'Không còn hồ sơ chờ'}</p>
      </article>
      <article class="card stat-card">
        <p class="stat-card__label">Nội dung chờ duyệt</p>
        <p class="stat-card__value">${content}</p>
        <p class="stat-card__delta">${num(s.pending_courses)} khóa học · ${num(s.pending_posts)} bài cộng đồng · ${num(s.pending_achievements)} yêu cầu thành tích</p>
      </article>
      <article class="card stat-card">
        <p class="stat-card__label">Khóa học đã nghỉ ngang</p>
        <p class="stat-card__value">${num(s.abandoned_courses)}</p>
        <p class="stat-card__delta">Theo dõi tại trang giám sát khóa học</p>
      </article>`;
  }

  function renderTodo(s) {
    const pending = num(s.pending_teachers) + num(s.pending_courses) + num(s.pending_posts) + num(s.pending_achievements);
    const abandoned = num(s.abandoned_courses);
    const approvals = ROUTES.adminApprovals || '#';
    const monitor = ROUTES.adminMonitor || '#';

    const approveCard = pending > 0
      ? `<article class="card">
          <div class="card__body">
            <h3 class="tutor-detail__subheading tutor-detail__subheading--flush">✅ Duyệt hồ sơ &amp; nội dung</h3>
            <p class="text-secondary text-sm mt-2">${num(s.pending_teachers)} hồ sơ gia sư, ${num(s.pending_courses)} khóa học, ${num(s.pending_posts)} bài cộng đồng, ${num(s.pending_achievements)} yêu cầu vinh danh đang chờ.</p>
          </div>
          <div class="card__footer">
            <span class="badge badge--warning">${pending} mục chờ</span>
            <a href="${esc(approvals)}" class="btn btn--primary btn--sm">Duyệt ngay</a>
          </div>
        </article>`
      : `<article class="card">
          <div class="card__body">
            <h3 class="tutor-detail__subheading tutor-detail__subheading--flush">✅ Duyệt hồ sơ &amp; nội dung</h3>
            <p class="text-sm mt-2"><strong>Đã xử lý hết ✓</strong></p>
            <p class="text-secondary text-sm">Hiện không còn hồ sơ gia sư, khóa học, bài cộng đồng hay yêu cầu vinh danh nào đang chờ.</p>
          </div>
          <div class="card__footer">
            <span class="badge badge--success">Không còn mục chờ</span>
            <a href="${esc(approvals)}" class="btn btn--secondary btn--sm">Mở trang duyệt</a>
          </div>
        </article>`;

    const monitorCard = `<article class="card">
          <div class="card__body">
            <h3 class="tutor-detail__subheading tutor-detail__subheading--flush">📊 Giám sát hệ thống</h3>
            <p class="text-secondary text-sm mt-2">${abandoned > 0 ? `${abandoned} khóa học đã nghỉ ngang.` : 'Không có khóa học nào nghỉ ngang.'}</p>
          </div>
          <div class="card__footer">
            <span class="badge ${abandoned > 0 ? 'badge--danger' : 'badge--success'}">${abandoned > 0 ? 'Cần chú ý' : 'Ổn định'}</span>
            <a href="${esc(monitor)}" class="btn btn--secondary btn--sm">Xem giám sát</a>
          </div>
        </article>`;

    $('todo-grid').innerHTML = approveCard + monitorCard;
  }

  function renderPreviews(s) {
    const a = num(s.pending_achievements);
    const p = num(s.pending_posts);
    $('achievements-preview-list').innerHTML = `<li>${a ? a + ' yêu cầu vinh danh học sinh đang chờ' : 'Đã xử lý hết ✓ — không có yêu cầu vinh danh nào đang chờ'}</li>`;
    $('posts-preview-list').innerHTML = `<li>${p ? p + ' bài đăng mới đang chờ duyệt' : 'Đã xử lý hết ✓ — không có bài đăng nào đang chờ'}</li>`;
  }

  function renderError(err) {
    const msg = 'Không tải được số liệu: ' + GsUi.firstErrorMessage(err);
    // Lỗi: cập nhật MỌI khu vực để không khu nào kẹt ở "Đang tải…".
    $('summary-grid').innerHTML = errorBlock(msg);
    $('todo-grid').innerHTML = errorBlock('Không tải được danh sách việc cần làm.');
    $('achievements-preview-list').innerHTML = '<li>Không tải được số liệu.</li>';
    $('posts-preview-list').innerHTML = '<li>Không tải được số liệu.</li>';
  }

  function load() {
    const mine = ++seq;
    lastLoadAt = Date.now();
    GsApi.get('/admin/monitor/summary', { _t: Date.now() })
      .then((s) => {
        if (mine !== seq) return;
        try {
          renderSummary(s || {});
          renderTodo(s || {});
          renderPreviews(s || {});
          hasData = true;
        } catch (e) {
          renderError(e); // lỗi dựng giao diện cũng phải hiện thông báo, không để trống
        }
      })
      .catch((err) => {
        if (mine !== seq) return;
        // Đã có số liệu từ lần trước và chỉ là lần làm mới ngầm thất bại: giữ nguyên số cũ, không phá giao diện.
        if (!hasData) renderError(err);
      });
  }

  // Nút "Thử lại" (ủy quyền sự kiện vì nội dung được dựng lại bằng innerHTML)
  SLOTS.forEach((id) => {
    const el = $(id);
    if (el) el.addEventListener('click', (e) => { if (e.target.closest('[data-retry]')) { hasData = false; load(); } });
  });

  // Quay lại bằng Back/Forward (trang khôi phục từ bộ nhớ đệm) hoặc mở lại tab: tải số liệu mới.
  window.addEventListener('pageshow', (e) => { if (e.persisted) load(); });
  document.addEventListener('visibilitychange', () => {
    if (!document.hidden && Date.now() - lastLoadAt > REFRESH_AFTER_MS) load();
  });

  load();
})();
