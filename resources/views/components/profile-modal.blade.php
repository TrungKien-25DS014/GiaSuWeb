<div class="auth-modal-overlay" data-profile-modal data-role="{{ auth()->user()->role }}" hidden>
  <div class="auth-modal__dialog profile-modal__dialog pm" role="dialog" aria-modal="true" aria-labelledby="profile-modal-title" tabindex="-1">
    <div class="pm__top">
      <h2 id="profile-modal-title" class="pm__title">Thông tin cá nhân</h2>
      <button type="button" class="pm__close" data-profile-close aria-label="Đóng">&times;</button>
    </div>

    <p data-profile-loading class="pm__loading" role="status">Đang tải…</p>

    <form class="pm__form" data-profile-form hidden>
      <div class="pm__scroll">
        <header class="pm__head">
          <div class="pm__portrait">
            <span class="pm__initial" data-profile-initial aria-hidden="true"></span>
            <img data-profile-avatar class="pm__avatar" alt="" hidden>
            <button type="button" class="pm__avatar-edit" data-profile-view-hide data-profile-avatar-edit aria-label="Sửa ảnh đại diện">✎</button>
          </div>
          <div class="pm__id">
            <p class="pm__name" data-profile-heading></p>
            <p class="pm__chips">
              <span class="pm__chip" data-profile-role></span>
              <span class="pm__chip" data-profile-status hidden></span>
            </p>
            <p class="pm__email" data-profile-email></p>
          </div>
        </header>

        <section class="pm__card" aria-labelledby="pm-basic-title">
          <h3 class="pm__card-title" id="pm-basic-title">Thông tin cơ bản</h3>
          <div class="pm__grid">
            <div class="pm__field">
              <label for="pm-name">Họ và tên</label>
              <input id="pm-name" type="text" name="full_name" maxlength="255" autocomplete="name" data-profile-view-hide>
              <p data-profile-field-view data-field="full_name" class="profile-modal__view-value"></p>
            </div>
            <div class="pm__field">
              <label for="pm-birth-year">Năm sinh</label>
              <input id="pm-birth-year" type="number" name="birth_year" min="1900" max="{{ now()->year }}" data-profile-view-hide>
              <p data-profile-field-view data-field="birth_year" class="profile-modal__view-value"></p>
            </div>
            <div class="pm__field">
              <label for="pm-phone">Số điện thoại</label>
              <input id="pm-phone" type="tel" name="phone" maxlength="20" autocomplete="tel" data-profile-view-hide>
              <p data-profile-field-view data-field="phone" class="profile-modal__view-value"></p>
            </div>
            <div class="pm__field pm__field--wide" data-profile-view-hide>
              <label for="pm-avatar-url">Đường dẫn ảnh đại diện (URL)</label>
              <input id="pm-avatar-url" type="url" name="avatar_url" maxlength="2048" placeholder="https://...">
            </div>
          </div>
        </section>

        @if(auth()->user()->role === 'teacher')
          <div class="pm__teacher" data-profile-teacher-only hidden>
            <section class="pm__card" aria-labelledby="pm-exp-title">
              <h3 class="pm__card-title" id="pm-exp-title">Giới thiệu và kinh nghiệm</h3>
              <div class="pm__grid">
                <div class="pm__field pm__field--wide">
                  <label for="pm-bio">Giới thiệu bản thân</label>
                  <textarea id="pm-bio" name="bio" rows="3" maxlength="5000" data-profile-view-hide></textarea>
                  <p data-profile-field-view data-field="bio" class="profile-modal__view-value"></p>
                </div>
                <div class="pm__field">
                  <label for="pm-experience">Số năm kinh nghiệm</label>
                  <input id="pm-experience" type="number" name="experience_years" min="0" max="60" data-profile-view-hide>
                  <p data-profile-field-view data-field="experience_years" class="profile-modal__view-value"></p>
                </div>
              </div>
            </section>

            <section class="pm__card" aria-labelledby="pm-location-title">
              <h3 class="pm__card-title" id="pm-location-title">Vị trí giảng dạy</h3>
              <p class="pm__hint" id="pm-location-help">Vị trí bạn chia sẻ có thể hiển thị công khai trên bản đồ trong hồ sơ của bạn.</p>
              <p class="pm__hint" data-profile-location-unavailable hidden>Hồ sơ cần được duyệt trước khi bạn có thể cập nhật vị trí.</p>
              <button type="button" class="btn btn--secondary btn--sm" data-profile-location-update aria-describedby="pm-location-help" disabled>Cập nhật vị trí</button>
              <p class="pm__status" data-profile-location-status role="status"></p>
            </section>

            <section class="pm__card" aria-labelledby="pm-docs-title">
              <h3 class="pm__card-title" id="pm-docs-title">Giấy tờ xác minh</h3>
              <details class="pm__details">
                <summary>CCCD/CMND</summary>
                <div class="pm__details-body">
                  <p class="pm__hint">Quản trị viên dùng giấy tờ này để xác minh danh tính. Giấy tờ được giữ riêng tư.</p>
                  <div data-idcard-slot></div>
                  <p class="pm__status" data-idcard-upload-msg role="status"></p>
                </div>
              </details>

              <details class="pm__details" open>
                <summary>Chứng chỉ / bằng cấp</summary>
                <div class="pm__details-body">
                  <p class="pm__hint">Hệ thống gợi ý nội dung từ chứng chỉ. Chứng chỉ hiển thị công khai sau khi quản trị viên duyệt.</p>
                  <label class="pm__picker">
                    <strong>Chọn tệp chứng chỉ</strong>
                    <span data-profile-filename>PNG, JPG hoặc PDF</span>
                    <input type="file" accept="image/*,.pdf" data-certificate-file>
                  </label>
                  <div data-certificate-list></div>
                  <button type="button" class="btn btn--secondary btn--sm" data-certificate-upload>Tải lên chứng chỉ mới</button>
                  <p class="pm__status" data-certificate-upload-msg role="status"></p>
                </div>
              </details>
            </section>
          </div>
        @endif
      </div>

      <div class="pm__footer">
        <p class="pm__feedback pm__feedback--error" data-profile-error hidden role="alert"></p>
        <p class="pm__feedback pm__feedback--success" data-profile-success role="status"></p>
        <div class="pm__actions">
          <button type="button" class="btn btn--primary" data-profile-edit>Sửa</button>
          <button type="button" class="btn btn--secondary" data-profile-cancel hidden>Hủy</button>
          <button type="submit" class="btn btn--primary" data-profile-save hidden>Lưu thay đổi</button>
        </div>
      </div>
    </form>
  </div>
</div>
