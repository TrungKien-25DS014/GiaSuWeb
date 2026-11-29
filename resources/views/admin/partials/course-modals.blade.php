{{-- Hộp thoại dùng chung cho khóa học (Admin): chi tiết, xác nhận duyệt, nhập lý do từ chối. Điều khiển bởi public/js/admin-courses.js --}}
<div class="ax-modal" id="course-detail-modal" hidden role="dialog" aria-modal="true" aria-labelledby="course-detail-title">
  <div class="ax-modal__box">
    <h2 class="ax-modal__title" id="course-detail-title">Chi tiết khóa học</h2>
    <div id="course-detail-body"><p class="text-secondary text-sm">Đang tải…</p></div>
    <div class="ax-modal__foot" id="course-detail-foot"></div>
  </div>
</div>
<div class="ax-modal" id="course-reject-modal" hidden role="dialog" aria-modal="true" aria-labelledby="course-reject-title">
  <div class="ax-modal__box">
    <h2 class="ax-modal__title" id="course-reject-title">Từ chối khóa học</h2>
    <p class="text-secondary text-sm" id="course-reject-name"></p>
    <div class="form-group">
      <label class="form-label" for="course-reject-reason">Lý do từ chối * (hiển thị cho gia sư, tối thiểu 5 ký tự)</label>
      <textarea id="course-reject-reason" class="form-input" rows="4" maxlength="1000"></textarea>
      <p class="ax-field-error" id="course-reject-error" hidden></p>
    </div>
    <div class="ax-modal__foot">
      <button type="button" class="btn btn--secondary" id="course-reject-cancel">Hủy</button>
      <button type="button" class="btn btn--danger" id="course-reject-ok">Từ chối khóa học</button>
    </div>
  </div>
</div>
<div class="ax-modal" id="course-approve-modal" hidden role="dialog" aria-modal="true" aria-labelledby="course-approve-title">
  <div class="ax-modal__box">
    <h2 class="ax-modal__title" id="course-approve-title">Duyệt khóa học</h2>
    <p class="text-secondary" id="course-approve-text"></p>
    <p class="ax-field-error" id="course-approve-error" hidden></p>
    <div class="ax-modal__foot">
      <button type="button" class="btn btn--secondary" id="course-approve-cancel">Hủy</button>
      <button type="button" class="btn btn--primary" id="course-approve-ok">Duyệt và công khai</button>
    </div>
  </div>
</div>
