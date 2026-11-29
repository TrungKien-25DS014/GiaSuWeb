{{--
  Modal Điều khoản dịch vụ / Chính sách bảo mật dùng chung (2 thẻ). Nội dung KHÔNG nằm ở đây: JS nạp từ /terms?fragment=1
  và /privacy?fragment=1 (cùng nguồn với trang riêng). Mọi liên kết có data-legal-open vẫn là href thật nên không cần JS vẫn xem được.
  Mở modal không điều hướng => dữ liệu form đăng ký đang nhập không bị mất (R2.3). Xem public/js/legal-modal.js.
--}}
<div class="legal-overlay" id="legal-overlay" hidden data-terms-url="{{ route('legal.terms') }}" data-privacy-url="{{ route('legal.privacy') }}">
  <div class="legal-dialog" role="dialog" aria-modal="true" aria-labelledby="legal-title" tabindex="-1">
    <div class="legal-dialog__head">
      <h2 class="legal-dialog__title" id="legal-title">Điều khoản dịch vụ</h2>
      <button type="button" class="legal-dialog__close" data-legal-close aria-label="Đóng">&times;</button>
    </div>
    <div class="legal-tabs" role="tablist" aria-label="Văn bản pháp lý">
      <button type="button" role="tab" class="legal-tab" id="legal-tab-terms" data-legal-tab="terms" aria-selected="true" aria-controls="legal-body">Điều khoản dịch vụ</button>
      <button type="button" role="tab" class="legal-tab" id="legal-tab-privacy" data-legal-tab="privacy" aria-selected="false" aria-controls="legal-body" tabindex="-1">Chính sách bảo mật</button>
    </div>
    <div class="legal-dialog__body legal-doc" id="legal-body" role="tabpanel" tabindex="0" aria-live="polite"></div>
    <div class="legal-dialog__foot">
      <button type="button" class="btn btn--primary" data-legal-close>Đóng</button>
    </div>
  </div>
</div>
