{{-- Modal "Đăng ký môn dạy" — thay thế hoàn toàn trang /teacher/courses/create cũ (mục 3). Chỉ role teacher. --}}
<div class="auth-modal-overlay" data-course-register-modal hidden>
  <div class="auth-modal__dialog course-register-modal__dialog" role="dialog" aria-modal="true" aria-labelledby="course-register-title">
    <button type="button" class="auth-modal__close" data-course-register-close aria-label="Đóng">&times;</button>
    <h2 id="course-register-title" class="auth-card__title">Đăng ký môn dạy</h2>

    {{-- Gate: hiện khi can_teach = false (mục 3.1) --}}
    <div data-course-register-gate hidden class="alert warning">
      <span class="alert__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      </span>
      <div>
        <p class="alert__title" data-gate-message>Bạn cần hoàn tất hồ sơ và được Admin duyệt trước khi đăng ký môn dạy.</p>
        <button type="button" class="btn btn--primary btn--sm mt-2" data-gate-open-profile>Hoàn tất hồ sơ ngay</button>
      </div>
    </div>

    <div data-course-register-loading class="text-secondary text-sm">Đang kiểm tra điều kiện…</div>

    <form class="auth-form" data-course-register-form hidden>
      <div class="form-group">
        <label class="form-label">Môn học</label>
        <input type="text" name="subject" class="form-input" list="subject-suggestions" maxlength="255" required placeholder="VD: Toán lớp 10, IELTS, Lập trình Python...">
        <datalist id="subject-suggestions">
          <option value="Toán"><option value="Tiếng Anh"><option value="Vật lý"><option value="Hóa học">
          <option value="Sinh học"><option value="Ngữ văn"><option value="Tin học"><option value="Lập trình">
        </datalist>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">Số học sinh tối đa (để trống = không giới hạn)</label>
          <input type="number" name="max_students" class="form-input" min="1" max="10000">
        </div>
        <div class="form-group">
          <label class="form-label">Số buổi live <span aria-hidden="true">*</span></label>
          <input type="number" name="num_live_sessions" class="form-input" min="1" max="100" required>
        </div>
      </div>

      <div class="form-group">
        <label class="form-label">Buổi live đầu tiên vào lúc <span aria-hidden="true">*</span></label>
        <input type="datetime-local" name="first_session_at" class="form-input" required>
        <p class="text-secondary text-sm">Các buổi tiếp theo tự xếp cách nhau 1 tuần — có thể đổi giờ từng buổi sau trong trang chi tiết khóa học.</p>
      </div>

      <div class="form-group">
        <label class="form-label">Mô tả khóa học</label>
        <textarea name="description" class="form-textarea" rows="3" maxlength="5000"></textarea>
      </div>

      <div class="form-row">
        <div class="form-group">
          <label class="form-label">File tài liệu (không bắt buộc)</label>
          <input type="file" name="document_file" class="form-input" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.rar,.png,.jpg,.jpeg">
        </div>
        <div class="form-group">
          <label class="form-label">Video bài giảng (không bắt buộc)</label>
          <input type="file" name="video_file" class="form-input" accept=".mp4,.webm,.mov,.mkv">
          <input type="url" name="video_url" class="form-input mt-2" placeholder="...hoặc dán link video ngoài (YouTube unlisted, Drive...)">
        </div>
      </div>

      <p class="form-error" data-course-register-error hidden></p>

      <div class="form-actions form-actions--end">
        <button type="button" class="btn btn--secondary" data-course-register-close-btn>Hủy</button>
        <button type="submit" class="btn btn--primary" data-course-register-submit>Đăng ký &amp; gửi duyệt</button>
      </div>
    </form>
  </div>
</div>
