@extends('layouts.app')
@section('title', 'Quản lý người dùng | GiaSuKetNoi — Admin')
@section('body-class', 'admin-users-page')
@section('main-class', 'admin-users-main')
@push('styles')
<link rel="stylesheet" href="{{ asset('css/admin-users.css') }}?v={{ filemtime(public_path('css/admin-users.css')) }}">
<link rel="stylesheet" href="{{ asset('css/admin-page-shell.css') }}?v={{ filemtime(public_path('css/admin-page-shell.css')) }}">
@endpush
@section('content')
<div class="admin-users">
  @include('components.flash')

  <x-admin-page-shell
    theme="admin-users"
    eyebrow="TRUNG TÂM QUẢN TRỊ"
    title="Quản lý người dùng"
    description="Quản lý tài khoản học sinh, gia sư và quản trị viên trên hệ thống."
    sidebar-title="Quản lý người dùng"
    sidebar-note="Thông tin tài khoản được cập nhật trực tiếp"
    id="users-root"
    data-self-id="{{ auth()->id() }}"
    data-year="{{ date('Y') }}"
  >
    <x-slot:hero-actions>
          <span class="admin-users__total-pill"><strong id="totalUsers">—</strong> tài khoản</span>
          <button type="button" class="admin-users__button admin-users__button--gold" id="btn-add-user">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M12 5v14M5 12h14"/></svg>
            Thêm tài khoản
          </button>
    </x-slot:hero-actions>

      <div class="admin-users__dashboard">
        <div id="user-alert-zone" aria-live="polite"></div>

        <section class="admin-users__stats" id="user-stats" aria-label="Thống kê người dùng" aria-live="polite">
          <p class="admin-users__loading">Đang tải thống kê…</p>
        </section>

        <section class="admin-users__form-card" id="user-form-card" hidden aria-labelledby="user-form-title">
          <div class="admin-users__section-heading">
            <div>
              <p class="admin-users__section-eyebrow">HỒ SƠ TÀI KHOẢN</p>
              <h2 id="user-form-title">Thêm tài khoản</h2>
            </div>
            <span class="admin-users__section-mark" aria-hidden="true">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M16 11h6"/></svg>
            </span>
          </div>
          <form id="user-form" class="admin-users__form" novalidate>
            <div class="admin-users__form-grid">
              <div class="admin-users__field">
                <label for="u-full-name">Họ tên <span>*</span></label>
                <input id="u-full-name" name="full_name" class="form-input" maxlength="255" autocomplete="name" required>
                <p class="ax-field-error" data-err="full_name" hidden></p>
              </div>
              <div class="admin-users__field">
                <label for="u-email">Email <span>*</span></label>
                <input id="u-email" name="email" type="email" class="form-input" maxlength="255" autocomplete="email" required>
                <p class="ax-field-error" data-err="email" hidden></p>
              </div>
              <div class="admin-users__field">
                <label for="u-phone">Số điện thoại</label>
                <input id="u-phone" name="phone" class="form-input" maxlength="20" autocomplete="tel">
                <p class="ax-field-error" data-err="phone" hidden></p>
              </div>
              <div class="admin-users__field">
                <label for="u-birth-year">Năm sinh</label>
                <input id="u-birth-year" name="birth_year" type="number" class="form-input" min="1900" max="{{ date('Y') }}" inputmode="numeric">
                <p class="ax-field-error" data-err="birth_year" hidden></p>
              </div>
              <div class="admin-users__field">
                <label for="u-role">Vai trò <span>*</span></label>
                <select id="u-role" name="role" class="form-select">
                  <option value="student">Học sinh</option>
                  <option value="teacher">Gia sư</option>
                  <option value="admin">Quản trị viên (Admin)</option>
                </select>
                <p class="ax-field-error" data-err="role" hidden></p>
              </div>
              <div class="admin-users__field">
                <label for="u-password" id="u-password-label">Mật khẩu * (tối thiểu 8 ký tự)</label>
                <input id="u-password" name="password" type="password" class="form-input" autocomplete="new-password">
                <p class="ax-field-error" data-err="password" hidden></p>
              </div>
            </div>

            <div class="admin-users__teacher-fields" id="teacher-fields" hidden>
              <div class="admin-users__teacher-heading">
                <h3>Thông tin hồ sơ gia sư</h3>
                <p>Chỉ áp dụng khi tạo tài khoản gia sư.</p>
              </div>
              <div class="admin-users__form-grid">
                <div class="admin-users__field">
                  <label for="u-subjects">Môn dạy</label>
                  <input id="u-subjects" name="subjects" class="form-input" maxlength="255" placeholder="Ví dụ: Toán, Vật lý">
                  <p class="ax-field-error" data-err="subjects" hidden></p>
                </div>
                <div class="admin-users__field">
                  <label for="u-exp">Số năm kinh nghiệm</label>
                  <input id="u-exp" name="experience_years" type="number" class="form-input" min="0" max="60" inputmode="numeric">
                  <p class="ax-field-error" data-err="experience_years" hidden></p>
                </div>
                <div class="admin-users__field admin-users__field--wide">
                  <label for="u-bio">Giới thiệu</label>
                  <textarea id="u-bio" name="bio" class="form-input" rows="3" maxlength="5000"></textarea>
                  <p class="ax-field-error" data-err="bio" hidden></p>
                </div>
                <div class="admin-users__field admin-users__field--wide" id="review-status-group">
                  <label for="u-review">Trạng thái hồ sơ gia sư</label>
                  <select id="u-review" name="review_status" class="form-select">
                    <option value="approved">Duyệt sẵn (Admin tạo)</option>
                    <option value="pending">Để chờ duyệt theo quy trình xác minh</option>
                  </select>
                </div>
              </div>
            </div>

            <p class="admin-users__form-error" id="user-form-error" role="alert" hidden></p>
            <div class="admin-users__form-actions">
              <button type="button" class="admin-users__button admin-users__button--secondary" id="btn-cancel-user">Hủy</button>
              <button type="submit" class="admin-users__button admin-users__button--gold" id="btn-save-user">Lưu tài khoản</button>
            </div>
          </form>
        </section>

        <section class="admin-users__list-card" aria-labelledby="users-list-title">
          <div class="admin-users__section-heading admin-users__section-heading--list">
            <div>
              <p class="admin-users__section-eyebrow">DANH SÁCH HỆ THỐNG</p>
              <h2 id="users-list-title">Tài khoản người dùng</h2>
              <p class="admin-users__section-desc">Tìm kiếm, lọc và quản lý trạng thái tài khoản.</p>
            </div>
            <span class="admin-users__count" id="users-total" aria-live="polite">Đang tải…</span>
          </div>

          <div class="admin-users__filters">
            <label class="admin-users__search">
              <span class="sr-only">Tìm kiếm người dùng</span>
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/></svg>
              <input type="search" id="f-q" class="form-input" placeholder="Tìm theo tên hoặc email…" aria-label="Tìm kiếm người dùng">
            </label>
            <label class="admin-users__select">
              <span class="sr-only">Lọc theo vai trò</span>
              <select id="f-role" class="form-select" aria-label="Lọc theo vai trò">
                <option value="">Mọi vai trò</option>
                <option value="student">Học sinh</option>
                <option value="teacher">Gia sư</option>
                <option value="admin">Admin</option>
              </select>
            </label>
            <label class="admin-users__select">
              <span class="sr-only">Lọc theo trạng thái</span>
              <select id="f-status" class="form-select" aria-label="Lọc theo trạng thái">
                <option value="">Mọi trạng thái</option>
                <option value="active">Hoạt động</option>
                <option value="suspended">Tạm khóa</option>
                <option value="banned">Bị cấm</option>
              </select>
            </label>
            <button type="button" class="admin-users__button admin-users__button--filter" id="btn-filter-user">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M7 12h10m-7 6h4"/></svg>
              Lọc danh sách
            </button>
          </div>

          <div class="admin-users__table-scroll">
            <table class="admin-users__table">
              <thead>
                <tr>
                  <th class="admin-users__hide-small">ID</th>
                  <th>Người dùng</th>
                  <th>Vai trò</th>
                  <th>Trạng thái</th>
                  <th>Thông tin gia sư</th>
                  <th class="admin-users__hide-small">Ngày tạo</th>
                  <th class="admin-users__actions-heading">Thao tác</th>
                </tr>
              </thead>
              <tbody id="users-tbody">
                <tr><td colspan="7" class="admin-users__table-message">Đang tải danh sách…</td></tr>
              </tbody>
            </table>
          </div>

          <div class="admin-users__pager">
            <span class="admin-users__pager-note">Dữ liệu được tải trực tiếp từ hệ thống.</span>
            <div class="admin-users__pager-actions">
              <button type="button" class="admin-users__button admin-users__button--pager" id="btn-prev-user">← Trước</button>
              <button type="button" class="admin-users__button admin-users__button--pager" id="btn-next-user">Sau →</button>
            </div>
          </div>
        </section>
      </div>
</x-admin-page-shell>
</div>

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

<div class="ax-modal" id="detail-modal-user" hidden role="dialog" aria-modal="true" aria-labelledby="detail-user-title">
  <div class="ax-modal__box">
    <h2 class="ax-modal__title" id="detail-user-title">Chi tiết tài khoản</h2>
    <div id="detail-user-body"><p class="text-secondary text-sm">Đang tải…</p></div>
    <div class="ax-modal__foot"><button type="button" class="btn btn--secondary" id="detail-user-close">Đóng</button></div>
  </div>
</div>
@endsection

@push('scripts')
<script src="{{ asset('js/admin-users.js') }}?v={{ filemtime(public_path('js/admin-users.js')) }}"></script>
@endpush
