{{-- Hộp thoại duyệt hồ sơ gia sư (Admin): chi tiết đầy đủ, xem giấy tờ, chấp nhận, từ chối kèm lý do. Điều khiển bởi public/js/admin-teacher-review.js --}}
<div class="ax-modal tr-modal" id="tr-modal" hidden role="dialog" aria-modal="true" aria-labelledby="tr-title" aria-describedby="tr-sub">
  <div class="ax-modal__box tr-box" tabindex="-1">
    <header class="tr-head">
      <img class="avatar avatar--lg" id="tr-avatar" alt="" width="56" height="56">
      <div class="tr-head__text">
        <h2 class="ax-modal__title tr-head__title" id="tr-title">Hồ sơ gia sư</h2>
        <p class="tr-head__sub" id="tr-sub"></p>
      </div>
      <button type="button" class="tr-close" id="tr-close" aria-label="Đóng hộp thoại">&times;</button>
    </header>
    <div class="tr-body" id="tr-body"></div>
    <p class="ax-field-error tr-alert" id="tr-alert" role="alert" hidden></p>
    <footer class="tr-foot">
      <button type="button" class="btn btn--secondary" id="tr-cancel">Đóng</button>
      <button type="button" class="btn btn--outline tr-btn-reject" id="tr-reject">Từ chối</button>
      <button type="button" class="btn btn--primary" id="tr-approve">Chấp nhận</button>
    </footer>
  </div>
</div>

<div class="ax-modal tr-modal tr-modal--top" id="tr-reject-modal" hidden role="dialog" aria-modal="true" aria-labelledby="tr-reject-title">
  <div class="ax-modal__box" tabindex="-1">
    <h2 class="ax-modal__title" id="tr-reject-title">Từ chối hồ sơ gia sư</h2>
    <p class="text-secondary text-sm" id="tr-reject-name"></p>
    <div class="form-group">
      <span class="form-label" id="tr-chips-label">Lý do gợi ý (bấm để điền, vẫn sửa được)</span>
      <div class="tr-chips" id="tr-chips" role="group" aria-labelledby="tr-chips-label"></div>
    </div>
    <div class="form-group">
      <label class="form-label" for="tr-reject-reason">Lý do từ chối * (gửi cho gia sư qua thông báo và email)</label>
      <textarea id="tr-reject-reason" class="form-input" rows="5" maxlength="1000" aria-describedby="tr-reject-count tr-reject-error" aria-invalid="false"></textarea>
      <div class="tr-count-row">
        <p class="ax-field-error" id="tr-reject-error" role="alert" hidden></p>
        <p class="text-sm text-secondary tr-count" id="tr-reject-count" aria-live="polite">0/1000 (tối thiểu 10)</p>
      </div>
    </div>
    <div class="ax-modal__foot">
      <button type="button" class="btn btn--secondary" id="tr-reject-cancel">Quay lại</button>
      <button type="button" class="btn btn--danger" id="tr-reject-send">Gửi và từ chối</button>
    </div>
  </div>
</div>

<div class="ax-modal tr-modal tr-modal--top" id="tr-approve-modal" hidden role="dialog" aria-modal="true" aria-labelledby="tr-approve-title">
  <div class="ax-modal__box" tabindex="-1">
    <h2 class="ax-modal__title" id="tr-approve-title">Chấp nhận hồ sơ</h2>
    <p class="text-secondary" id="tr-approve-text"></p>
    <p class="ax-field-error" id="tr-approve-error" role="alert" hidden></p>
    <div class="ax-modal__foot">
      <button type="button" class="btn btn--secondary" id="tr-approve-cancel">Quay lại</button>
      <button type="button" class="btn btn--primary" id="tr-approve-ok">Chấp nhận và gửi email</button>
    </div>
  </div>
</div>

<div class="ax-modal tr-modal tr-modal--top tr-viewer" id="tr-viewer" hidden role="dialog" aria-modal="true" aria-labelledby="tr-viewer-title">
  <div class="ax-modal__box tr-viewer__box" tabindex="-1">
    <div class="tr-viewer__bar">
      <h2 class="tr-viewer__title" id="tr-viewer-title">Giấy tờ</h2>
      <div class="tr-viewer__tools">
        <button type="button" class="btn btn--outline btn--sm" id="tr-zoom-out" aria-label="Thu nhỏ">−</button>
        <button type="button" class="btn btn--outline btn--sm" id="tr-zoom-reset" aria-label="Về kích thước vừa khung">Vừa khung</button>
        <button type="button" class="btn btn--outline btn--sm" id="tr-zoom-in" aria-label="Phóng to">+</button>
        <button type="button" class="btn btn--secondary btn--sm" id="tr-viewer-close">Đóng</button>
      </div>
    </div>
    <div class="tr-viewer__stage" id="tr-viewer-stage"></div>
  </div>
</div>
