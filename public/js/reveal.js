// Scroll-reveal nhẹ (IntersectionObserver, không thư viện): <el data-reveal="fade-up|fade-right|fade-left"
//   data-reveal-delay="120" data-reveal-duration="700">.
// - Chỉ chạy 1 lần khi phần tử vào vùng nhìn thấy; xong thì gỡ thuộc tính để không đè hiệu ứng :hover của chính phần tử.
// - Không bao giờ làm nội dung ẩn vĩnh viễn: thiếu IntersectionObserver / bật "giảm chuyển động" => hiện ngay;
//   JS lỗi => script ở <head> tự bật class reveal-failsafe sau 4 giây.
// - window.GsReveal.refresh(container): dành cho nội dung đổi trạng thái ẩn/hiện sau khi tải trang (tab, "Xem tất cả").
//   Phần tử trong vùng display:none chưa từng được nhìn thấy nên chưa chạy hiệu ứng; refresh() đăng ký lại chúng
//   vào CHÍNH observer này (không tạo observer mới) để hiệu ứng chạy khi chúng thực sự hiện ra.
(function () {
  var root = document.documentElement;
  if (window.__gsRevealFailsafe) clearTimeout(window.__gsRevealFailsafe);

  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var supported = !reduce && 'IntersectionObserver' in window;
  var io = null;

  function done(el) {
    el.removeAttribute('data-reveal');
    el.style.removeProperty('--reveal-delay');
    el.style.removeProperty('--reveal-dur');
  }

  function prepare(el) {
    var d = parseInt(el.getAttribute('data-reveal-delay'), 10);
    var t = parseInt(el.getAttribute('data-reveal-duration'), 10);
    if (d) el.style.setProperty('--reveal-delay', d + 'ms');
    if (t) el.style.setProperty('--reveal-dur', t + 'ms');
  }

  function getObserver() {
    if (io) return io;
    io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        var el = entry.target;
        io.unobserve(el);
        el.classList.add('is-revealed');
        var total = (parseInt(el.getAttribute('data-reveal-delay'), 10) || 0) + (parseInt(el.getAttribute('data-reveal-duration'), 10) || 700) + 120;
        setTimeout(function () { done(el); }, total);
      });
    }, { threshold: 0.12, rootMargin: '0px 0px -6% 0px' });
    return io;
  }

  // renew = true: unobserve rồi observe lại để IntersectionObserver gửi lại thông báo đầu tiên cho trạng thái hiện tại.
  function arm(el, renew) {
    if (!el.hasAttribute('data-reveal') || el.classList.contains('is-revealed')) return;
    if (!supported) { done(el); return; }
    prepare(el);
    var obs = getObserver();
    if (renew) obs.unobserve(el);
    obs.observe(el);
  }

  window.GsReveal = {
    refresh: function (container) {
      Array.prototype.forEach.call((container || document).querySelectorAll('[data-reveal]'), function (el) { arm(el, true); });
    }
  };

  var els = Array.prototype.slice.call(document.querySelectorAll('[data-reveal]'));
  els.forEach(function (el) { arm(el, false); });
})();
