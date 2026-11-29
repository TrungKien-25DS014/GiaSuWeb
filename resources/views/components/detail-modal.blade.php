{{--
  Modal chi tiết dùng chung (KHÔNG dùng chung với auth-modal — nội dung khác nhau,
  nhưng style/hành vi tương tự, xem public/css/components.css khối .detail-modal-*).

  Mở bằng window.openDetailModal(title, contentHtmlOrPromise) (xem public/js/detail-modal.js):
    - contentHtmlOrPromise là chuỗi HTML  -> đổ thẳng vào nội dung modal.
    - contentHtmlOrPromise là 1 Promise<string> -> hiện "Đang tải…" trong lúc chờ, rồi đổ HTML khi resolve.

  Dùng cho:
    - Bấm avatar gia sư trên bản đồ (public/js/map.js, hàm selectTeacher()).
    - Bấm 1 học sinh/gia sư trong bảng xếp hạng thành tích (resources/views/achievement/index.blade.php).
    - Form gửi yêu cầu vinh danh (nội dung tĩnh lấy từ <template> trong achievement/index.blade.php).

  Đóng khi: bấm nút X, bấm ESC, click ra ngoài overlay (giống hệt auth-modal-overlay).
--}}
<div class="detail-modal-overlay" id="detail-modal-overlay" hidden>
  <div class="detail-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="detail-modal-title">
    <button type="button" class="detail-modal__close" data-detail-close aria-label="Đóng">&times;</button>
    <h2 class="auth-card__title" id="detail-modal-title"></h2>
    <div id="detail-modal-content"></div>
  </div>
</div>