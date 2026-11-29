{{-- Modal "Xem/Sửa thông tin cá nhân" — dùng chung cho cả 3 role (mục 2). Đè lên trang, làm mờ nền,
     dùng lại đúng pattern auth-modal-overlay đã có trong components.css. Mặc định mở ở chế độ XEM (read-only). --}}
<div class="auth-modal-overlay" data-profile-modal hidden>
  <div class="auth-modal__dialog profile-modal__dialog pm" role="dialog" aria-modal="true" aria-labelledby="profile-modal-title" tabindex="-1">
    <button type="button" class="auth-modal__close" data-profile-close aria-label="Đóng">&times;</button>
    <h2 id="profile-modal-title" class="pm__title">Thông tin cá nhân</h2>

    <div data-profile-loading class="text-secondary text-sm">Đang tải…</div>

    <form class="auth-form pm__form" data-profile-form hidden>
      {{-- Thẻ đầu: ảnh đại diện nổi, tên, vai trò và trạng thái hồ sơ (gia sư) --}}
      <header class="pm__head">
        <img data-profile-avatar class="pm__avatar" src="" alt="Ảnh đại diện">
        <div class="pm__id">
          <p class="pm__name" data-profile-heading></p>
          <p class="pm__chips">
            <span class="pm__chip" data-profile-role hidden></span>
            <span class="pm__chip" data-profile-status hidden></span>
          </p>
          <p class="pm__email" data-profile-email></p>
        </div>
      </header>

      <section class="pm__card" aria-labelledby="pm-basic-title">
        <h3 class="pm__card-title" id="pm-basic-title">Thông tin cơ bản</h3>
        <div class="form-group">
          <label class="form-label">Đường dẫn ảnh đại diện (URL)</label>
          <input type="url" name="avatar_url" class="form-input" data-profile-view-hide placeholder="https://...">
          <p data-profile-field-view data-field="avatar_url" class="profile-modal__view-value"></p>
        </div>
        <div class="form-row">
          <div class="form-group">
            <label class="form-label">Họ và tên</label>
            <input type="text" name="full_name" class="form-input" maxlength="255" data-profile-view-hide>
            <p data-profile-field-view data-field="full_name" class="profile-modal__view-value"></p>
          </div>
          <div class="form-group">
            <label class="form-label">Năm sinh</label>
            {{-- Đã chốt: DB chỉ lưu năm sinh (birth_year, integer) — KHÔNG hỏi ngày/tháng (mục 2.2, 9.1) --}}
            <input type="number" name="birth_year" class="form-input" min="1900" max="{{ now()->year }}" data-profile-view-hide>
            <p data-profile-field-view data-field="birth_year" class="profile-modal__view-value"></p>
          </div>
        </div>
        <div class="form-group">
          <label class="form-label">Số điện thoại</label>
          <input type="tel" name="phone" class="form-input" maxlength="20" data-profile-view-hide>
          <p data-profile-field-view data-field="phone" class="profile-modal__view-value"></p>
        </div>
      </section>

      {{-- Nhóm trường CHỈ hiện với teacher (mục 2.2) --}}
      <div data-profile-teacher-only hidden>
        <section class="pm__card" aria-labelledby="pm-exp-title">
          <h3 class="pm__card-title" id="pm-exp-title">Giới thiệu &amp; kinh nghiệm</h3>
          <div class="form-group">
            <label class="form-label">Giới thiệu bản thân</label>
            <textarea name="bio" class="form-textarea" rows="3" maxlength="5000" data-profile-view-hide></textarea>
            <p data-profile-field-view data-field="bio" class="profile-modal__view-value"></p>
          </div>
          <div class="form-group">
            <label class="form-label">Số năm kinh nghiệm</label>
            <input type="number" name="experience_years" class="form-input" min="0" max="60" data-profile-view-hide>
            <p data-profile-field-view data-field="experience_years" class="profile-modal__view-value"></p>
          </div>
        </section>

        <section class="pm__card" aria-labelledby="pm-docs-title">
          <h3 class="pm__card-title" id="pm-docs-title">Giấy tờ xác minh</h3>
          {{-- CCCD/CMND — thu gọn dạng expand/collapse (mục 2.4) --}}
          <details class="profile-modal__collapse">
            <summary>CCCD/CMND</summary>
            <p class="text-secondary text-sm">Thông tin này chỉ dùng để Admin xác minh danh tính, không hiển thị công khai cho bất kỳ ai khác.</p>
            <div data-idcard-slot></div>
          </details>

          {{-- Chứng chỉ/bằng cấp riêng — OCR Gemini gợi ý, chỉ Admin duyệt mới public (mục 2.5) --}}
          <details class="profile-modal__collapse" open>
            <summary>Chứng chỉ / bằng cấp</summary>
            <p class="text-secondary text-sm">Tải ảnh chứng chỉ — hệ thống sẽ gợi ý đọc nội dung, Admin xác nhận rồi mới hiển thị công khai trên hồ sơ của bạn.</p>
            <div data-certificate-list></div>
            <div class="profile-modal__upload-row">
              <input type="file" accept="image/*,.pdf" data-certificate-file>
              <button type="button" class="btn btn--secondary btn--sm" data-certificate-upload>Tải lên chứng chỉ mới</button>
            </div>
            <p class="text-sm" data-certificate-upload-msg></p>
          </details>
        </section>
      </div>

      <p class="form-error" data-profile-error hidden role="alert"></p>

      <div class="form-actions form-actions--end pm__actions">
        <button type="button" class="btn btn--secondary" data-profile-edit>Sửa</button>
        <button type="button" class="btn btn--secondary" data-profile-cancel hidden>Hủy</button>
        <button type="submit" class="btn btn--primary" data-profile-save hidden>Lưu</button>
      </div>
    </form>
  </div>
</div>
