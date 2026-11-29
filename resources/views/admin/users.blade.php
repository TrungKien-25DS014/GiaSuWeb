@extends('layouts.app')
@section('title', 'Quản lý người dùng | GiaSuKetNoi — Admin')
@section('content')
@include('components.flash')
<div class="container">
  <div class="layout-with-sidebar">
    @include('components.admin-sidebar')

    <div id="users-root" data-self-id="{{ auth()->id() }}" data-year="{{ date('Y') }}">
      <div class="page-header">
        <div>
          <h1 class="page-header__title">Quản lý người dùng</h1>
          <p class="page-header__desc">Quản lý chung học sinh, gia sư và quản trị viên: tìm kiếm, lọc, thêm, sửa, khóa / mở khóa và xóa tài khoản.</p>
        </div>
        <div class="page-header__actions">
          <button type="button" class="btn btn--primary" id="btn-add-user">Thêm tài khoản</button>
        </div>
      </div>

      <div id="user-alert-zone"></div>

      <div class="stat-grid" id="user-stats" aria-live="polite">
        <p class="text-secondary text-sm">Đang tải thống kê…</p>
      </div>

      <article class="card" id="user-form-card" hidden>
        <div class="card__body">
          <h2 class="tutor-detail__subheading tutor-detail__subheading--flush" id="user-form-title">Thêm tài khoản</h2>
          <form id="user-form" class="mt-4" novalidate>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label" for="u-full-name">Họ tên *</label>
                <input id="u-full-name" name="full_name" class="form-input" maxlength="255" required>
                <p class="ax-field-error" data-err="full_name" hidden></p>
              </div>
              <div class="form-group">
                <label class="form-label" for="u-email">Email *</label>
                <input id="u-email" name="email" type="email" class="form-input" maxlength="255" required>
                <p class="ax-field-error" data-err="email" hidden></p>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label" for="u-phone">Số điện thoại</label>
                <input id="u-phone" name="phone" class="form-input" maxlength="20">
                <p class="ax-field-error" data-err="phone" hidden></p>
              </div>
              <div class="form-group">
                <label class="form-label" for="u-birth-year">Năm sinh</label>
                <input id="u-birth-year" name="birth_year" type="number" class="form-input" min="1900" max="{{ date('Y') }}">
                <p class="ax-field-error" data-err="birth_year" hidden></p>
              </div>
            </div>
            <div class="form-row">
              <div class="form-group">
                <label class="form-label" for="u-role">Vai trò *</label>
                <select id="u-role" name="role" class="form-select">
                  <option value="student">Học sinh</option>
                  <option value="teacher">Gia sư</option>
                  <option value="admin">Quản trị viên (Admin)</option>
                </select>
                <p class="ax-field-error" data-err="role" hidden></p>
              </div>
              <div class="form-group">
                <label class="form-label" for="u-password" id="u-password-label">Mật khẩu * (tối thiểu 8 ký tự)</label>
                <input id="u-password" name="password" type="password" class="form-input" autocomplete="new-password">
                <p class="ax-field-error" data-err="password" hidden></p>
              </div>
            </div>

            <div id="teacher-fields" hidden>
              <div class="form-row">
                <div class="form-group">
                  <label class="form-label" for="u-subjects">Môn dạy</label>
                  <input id="u-subjects" name="subjects" class="form-input" maxlength="255" placeholder="Ví dụ: Toán, Vật lý">
                  <p class="ax-field-error" data-err="subjects" hidden></p>
                </div>
                <div class="form-group">
                  <label class="form-label" for="u-exp">Số năm kinh nghiệm</label>
                  <input id="u-exp" name="experience_years" type="number" class="form-input" min="0" max="60">
                  <p class="ax-field-error" data-err="experience_years" hidden></p>
                </div>
              </div>
              <div class="form-group">
                <label class="form-label" for="u-bio">Giới thiệu</label>
                <textarea id="u-bio" name="bio" class="form-input" rows="3" maxlength="5000"></textarea>
                <p class="ax-field-error" data-err="bio" hidden></p>
              </div>
              <div class="form-group" id="review-status-group">
                <label class="form-label" for="u-review">Hồ sơ gia sư</label>
                <select id="u-review" name="review_status" class="form-select">
                  <option value="approved">Duyệt sẵn (Admin tạo)</option>
                  <option value="pending">Để chờ duyệt theo quy trình xác minh</option>
                </select>
              </div>
            </div>

            <p class="form-error" id="user-form-error" hidden></p>
            <div class="form-actions form-actions--end">
              <button type="button" class="btn btn--secondary" id="btn-cancel-user">Hủy</button>
              <button type="submit" class="btn btn--primary" id="btn-save-user">Lưu</button>
            </div>
          </form>
        </div>
      </article>

      <div class="ax-toolbar">
        <input type="search" id="f-q" class="form-input" placeholder="Tìm theo tên hoặc email…" aria-label="Tìm kiếm người dùng">
        <select id="f-role" class="form-select" aria-label="Lọc theo vai trò">
          <option value="">Mọi vai trò</option>
          <option value="student">Học sinh</option>
          <option value="teacher">Gia sư</option>
          <option value="admin">Admin</option>
        </select>
        <select id="f-status" class="form-select" aria-label="Lọc theo trạng thái">
          <option value="">Mọi trạng thái</option>
          <option value="active">Hoạt động</option>
          <option value="suspended">Tạm khóa</option>
          <option value="banned">Bị cấm</option>
        </select>
        <button type="button" class="btn btn--secondary" id="btn-filter-user">Lọc</button>
      </div>

      <div class="table-wrap">
        <table class="table">
          <thead>
            <tr><th>ID</th><th>Họ tên</th><th>Email</th><th>Vai trò</th><th>Trạng thái</th><th>Thông tin gia sư</th><th>Ngày tạo</th><th>Thao tác</th></tr>
          </thead>
          <tbody id="users-tbody">
            <tr><td colspan="8" class="text-sm text-secondary">Đang tải…</td></tr>
          </tbody>
        </table>
      </div>
      <div class="ax-pager">
        <span class="text-sm text-secondary" id="users-total"></span>
        <div class="flex gap-2">
          <button type="button" class="btn btn--outline btn--sm" id="btn-prev-user">← Trước</button>
          <button type="button" class="btn btn--outline btn--sm" id="btn-next-user">Sau →</button>
        </div>
      </div>
    </div>
  </div>
</div>

{{-- Hộp thoại khóa tài khoản (R3): chọn thời gian hoặc vĩnh viễn + lý do bắt buộc --}}
<div class="ax-modal" id="lock-modal" hidden role="dialog" aria-modal="true" aria-labelledby="lock-title">
  <div class="ax-modal__box lk-box" tabindex="-1">
    <h2 class="ax-modal__title" id="lock-title">Khóa tài khoản</h2>
    <p class="text-secondary text-sm" id="lock-name"></p>

    <fieldset class="lk-fieldset">
      <legend class="form-label">Thời gian khóa *</legend>
      <div class="lk-options" id="lock-options" role="radiogroup" aria-label="Thời gian khóa">
        <label class="lk-opt"><input type="radio" name="lock-mode" value="d1"><span>1 ngày</span></label>
        <label class="lk-opt"><input type="radio" name="lock-mode" value="d3"><span>3 ngày</span></label>
        <label class="lk-opt"><input type="radio" name="lock-mode" value="d7" checked><span>7 ngày</span></label>
        <label class="lk-opt"><input type="radio" name="lock-mode" value="d14"><span>14 ngày</span></label>
        <label class="lk-opt"><input type="radio" name="lock-mode" value="d30"><span>30 ngày</span></label>
        <label class="lk-opt"><input type="radio" name="lock-mode" value="d90"><span>90 ngày</span></label>
        <label class="lk-opt"><input type="radio" name="lock-mode" value="custom"><span>Chọn ngày giờ</span></label>
        <label class="lk-opt lk-opt--danger"><input type="radio" name="lock-mode" value="forever"><span>Vĩnh viễn</span></label>
      </div>
    </fieldset>

    <div class="form-group" id="lock-custom-group" hidden>
      <label class="form-label" for="lock-until">Khóa đến (tối đa 365 ngày kể từ bây giờ)</label>
      <input type="datetime-local" id="lock-until" class="form-input">
    </div>

    <div class="form-group">
      <label class="form-label" for="lock-reason">Lý do khóa * (người dùng sẽ thấy lý do này)</label>
      <textarea id="lock-reason" class="form-input" rows="4" maxlength="1000" aria-describedby="lock-count lock-error" aria-invalid="false"></textarea>
      <div class="tr-count-row">
        <p class="ax-field-error" id="lock-error" role="alert" hidden></p>
        <p class="text-sm text-secondary tr-count" id="lock-count" aria-live="polite">0/1000 (tối thiểu 5)</p>
      </div>
    </div>

    <p class="lk-summary" id="lock-summary" aria-live="polite"></p>

    <div class="ax-modal__foot">
      <button type="button" class="btn btn--secondary" id="lock-cancel">Hủy</button>
      <button type="button" class="btn btn--danger" id="lock-ok">Khóa tài khoản</button>
    </div>
  </div>
</div>
{{-- Hộp thoại xác nhận (xóa) --}}
<div class="ax-modal" id="confirm-modal" hidden role="dialog" aria-modal="true" aria-labelledby="confirm-title">
  <div class="ax-modal__box">
    <h2 class="ax-modal__title" id="confirm-title">Xác nhận</h2>
    <p id="confirm-text" class="text-secondary"></p>
    <div class="ax-modal__foot">
      <button type="button" class="btn btn--secondary" id="confirm-cancel">Hủy</button>
      <button type="button" class="btn btn--danger" id="confirm-ok">Đồng ý</button>
    </div>
  </div>
</div>
{{-- Chi tiết người dùng --}}
<div class="ax-modal" id="detail-modal-user" hidden role="dialog" aria-modal="true" aria-labelledby="detail-user-title">
  <div class="ax-modal__box">
    <h2 class="ax-modal__title" id="detail-user-title">Chi tiết tài khoản</h2>
    <div id="detail-user-body"><p class="text-secondary text-sm">Đang tải…</p></div>
    <div class="ax-modal__foot"><button type="button" class="btn btn--secondary" id="detail-user-close">Đóng</button></div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-users.js') }}"></script>
@endpush
