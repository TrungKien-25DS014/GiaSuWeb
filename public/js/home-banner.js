// Banner trang chủ: tự chuyển slide mỗi 6 giây (tạm dừng khi rê chuột / tab ẩn), bấm chấm để chọn. Không có banner thì không làm gì.
(function () {
  const root = document.getElementById('home-banners');
  if (!root) return;
  const slides = root.querySelectorAll('[data-hb-slide]');
  const dots = root.querySelectorAll('[data-hb-dot]');
  if (slides.length < 2) return;
  let i = 0;
  let timer = null;

  function show(n) {
    i = (n + slides.length) % slides.length;
    slides.forEach((s, k) => { s.classList.toggle('is-active', k === i); s.setAttribute('aria-hidden', k === i ? 'false' : 'true'); });
    dots.forEach((d, k) => d.classList.toggle('is-active', k === i));
  }
  function start() { stop(); timer = setInterval(() => show(i + 1), 6000); }
  function stop() { if (timer) { clearInterval(timer); timer = null; } }

  dots.forEach((d) => d.addEventListener('click', () => { show(Number(d.dataset.hbDot)); start(); }));
  root.addEventListener('mouseenter', stop);
  root.addEventListener('mouseleave', start);
  document.addEventListener('visibilitychange', () => { if (document.hidden) stop(); else start(); });
  start();
})();
