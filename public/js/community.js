// Trang Cộng đồng: chỉ tăng cường trải nghiệm — mọi chức năng (đăng bài, thích, bình luận, lọc, tìm kiếm, sắp xếp)
// vẫn chạy bằng form/link thường của server nếu JavaScript không hoạt động.
(function () {
  // Ô soạn bài tự giãn theo nội dung
  var input = document.getElementById('cm-composer-input');
  function grow() {
    if (!input) return;
    input.style.height = 'auto';
    input.style.height = Math.min(input.scrollHeight + 2, 224) + 'px';
  }
  if (input) {
    input.addEventListener('input', grow);
    grow();
  }

  document.querySelectorAll('input[type="file"][multiple]').forEach(function (picker) {
    picker.addEventListener('change', function () {
      var preview = picker.form && picker.form.querySelector('[data-attachment-preview]');
      if (!preview) return;
      preview.replaceChildren();
      Array.prototype.forEach.call(picker.files || [], function (file) {
        var item = document.createElement('span');
        item.className = 'cm-attachment-preview__item';
        item.textContent = file.name + ' (' + (file.size / 1048576).toFixed(1) + ' MB)';
        preview.appendChild(item);
      });
    });
  });

  // Nút "Chia sẻ bài viết" ở đầu trang: cuộn tới ô soạn và focus
  document.querySelectorAll('[data-focus-composer]').forEach(function (a) {
    a.addEventListener('click', function (e) {
      if (!input) return;
      e.preventDefault();
      var composer = document.getElementById('cm-composer') || input;
      composer.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' });
      input.focus({ preventScroll: true });
    });
  });

  // Chống bấm gửi nhiều lần: khóa nút sau khi submit (trình duyệt vẫn gửi form bình thường)
  document.querySelectorAll('form').forEach(function (form) {
    var btn = form.querySelector('button[data-loading-text]');
    if (!btn) return;
    form.addEventListener('submit', function () {
      if (btn.getAttribute('aria-busy') === 'true') return;
      // đợi 1 tick để dữ liệu form kịp được gửi rồi mới vô hiệu hóa nút
      setTimeout(function () {
        btn.setAttribute('data-original-text', btn.textContent);
        btn.setAttribute('aria-busy', 'true');
        btn.disabled = true;
        btn.textContent = btn.getAttribute('data-loading-text');
      }, 0);
    });
  });

  // Đổi sắp xếp là áp dụng ngay
  document.querySelectorAll('select[data-autosubmit]').forEach(function (sel) {
    sel.addEventListener('change', function () { sel.form.submit(); });
  });

  // Bình luận: thu gọn mặc định, mở khi bấm nút hoặc khi URL trỏ tới bài (#post-xxx sau khi thích/bình luận)
  document.querySelectorAll('.cm-post').forEach(function (post) {
    var btn = post.querySelector('[data-toggle-comments]');
    var panel = post.querySelector('[data-comments-panel]');
    if (!btn || !panel) return;
    function set(open) {
      panel.hidden = !open;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    }
    set(window.location.hash === '#' + post.id);
    btn.addEventListener('click', function () {
      var open = panel.hidden;
      set(open);
      if (open) { var f = panel.querySelector('input[name="content"]'); if (f) f.focus(); }
    });
  });

  // Bài dài: rút gọn 8 dòng + nút "Xem thêm"
  document.querySelectorAll('[data-post-body]').forEach(function (body) {
    body.classList.add('is-clamped');
    if (body.scrollHeight <= body.clientHeight + 1) { body.classList.remove('is-clamped'); return; }
    var more = document.createElement('button');
    more.type = 'button';
    more.className = 'cm-linkbtn cm-more';
    more.textContent = 'Xem thêm';
    more.setAttribute('aria-expanded', 'false');
    more.addEventListener('click', function () {
      var collapsed = body.classList.toggle('is-clamped');
      more.textContent = collapsed ? 'Xem thêm' : 'Thu gọn';
      more.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    });
    body.insertAdjacentElement('afterend', more);
  });
})();

// Quay lại bằng nút Back (bfcache): mở khóa các nút đang ở trạng thái "Đang gửi…"
window.addEventListener('pageshow', function (e) {
  if (!e.persisted) return;
  document.querySelectorAll('button[aria-busy="true"]').forEach(function (b) {
    b.removeAttribute('aria-busy');
    b.disabled = false;
    b.textContent = b.getAttribute('data-original-text') || b.textContent;
  });
});
