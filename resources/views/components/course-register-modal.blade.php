<div class="auth-modal-overlay" data-course-register-modal hidden>
  <div class="auth-modal__dialog course-register-modal__dialog crm" role="dialog" aria-modal="true" aria-labelledby="course-register-title" aria-describedby="course-register-intro" tabindex="-1">
    <header class="crm__header">
      <h2 id="course-register-title" class="crm__title">Đăng ký môn dạy</h2>
      <button type="button" class="crm__button crm__close" data-course-register-close aria-label="Đóng">&times;</button>
    </header>

    <div data-course-register-gate hidden class="alert warning crm__status" role="status">
      <span class="alert__icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m21.73 18-8-14a2 2 0 0 0-3.48 0l-8 14A2 2 0 0 0 4 21h16a2 2 0 0 0 1.73-3Z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/></svg>
      </span>
      <div>
        <p class="alert__title" data-gate-message>Bạn cần hoàn tất hồ sơ và được Admin duyệt trước khi đăng ký môn dạy.</p>
        <button type="button" class="btn btn--primary btn--sm mt-2" data-gate-open-profile>Hoàn tất hồ sơ ngay</button>
      </div>
    </div>

    <div data-course-register-loading class="crm__status" role="status">Đang kiểm tra điều kiện…</div>

    <form class="crm__form" data-course-register-form hidden>
      <div class="crm__body">
        <div class="crm__hero">
          <strong>Mở khóa học mới</strong>
          <span id="course-register-intro">Điền thông tin lớp, lịch live và tài liệu. Mục có dấu * là bắt buộc.</span>
        </div>

        <section class="crm__card" aria-labelledby="course-register-info-title">
          <h3 id="course-register-info-title" class="crm__section-title"><i aria-hidden="true"></i>Thông tin khóa học<b aria-hidden="true"></b></h3>
          <div class="crm__grid">
            <div class="crm__field crm__full">
              <label for="course-register-subject">Môn học</label>
              <input id="course-register-subject" type="text" name="subject" list="subject-suggestions" maxlength="255" required placeholder="VD: Toán lớp 10, IELTS, Lập trình Python…">
              <datalist id="subject-suggestions">
                <option value="Toán"><option value="Tiếng Anh"><option value="Vật lý"><option value="Hóa học">
                <option value="Sinh học"><option value="Ngữ văn"><option value="Tin học"><option value="Lập trình">
              </datalist>
            </div>
            <div class="crm__field">
              <label for="course-register-max">Số học sinh tối đa</label>
              <input id="course-register-max" type="number" name="max_students" min="1" max="10000" placeholder="Để trống = không giới hạn">
            </div>
            <div class="crm__field crm__full">
              <label for="course-register-description">Mô tả khóa học</label>
              <textarea id="course-register-description" name="description" rows="3" maxlength="5000" placeholder="Mục tiêu, nội dung chính, đối tượng phù hợp…"></textarea>
            </div>
          </div>
        </section>

        <section class="crm__card" aria-labelledby="course-register-live-title">
          <h3 id="course-register-live-title" class="crm__section-title"><i aria-hidden="true"></i>Lịch học live<b aria-hidden="true"></b></h3>
          <div class="crm__grid">
            <div class="crm__field">
              <label for="course-register-sessions">Số buổi live <em aria-hidden="true">*</em></label>
              <input id="course-register-sessions" type="number" name="num_live_sessions" min="1" max="100" required placeholder="VD: 12">
            </div>
            <div class="crm__field">
              <label for="course-register-first-session">Buổi live đầu tiên vào lúc <em aria-hidden="true">*</em></label>
              <input id="course-register-first-session" type="datetime-local" name="first_session_at" required aria-describedby="course-register-schedule-note">
            </div>
          </div>
          <p id="course-register-schedule-note" class="crm__note">Các buổi tiếp theo tự xếp cách nhau 1 tuần. Bạn có thể đổi giờ từng buổi sau trong trang chi tiết khóa học.</p>
        </section>

        <section class="crm__card" aria-labelledby="course-register-material-title">
          <h3 id="course-register-material-title" class="crm__section-title"><i aria-hidden="true"></i>Tài liệu và bài giảng<b aria-hidden="true"></b></h3>
          <p class="crm__note crm__note--top">Không bắt buộc. Bạn có thể bỏ qua mục này.</p>
          <div class="crm__grid">
            <label class="crm__drop" for="course-register-document">
              <input id="course-register-document" type="file" name="document_file" accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.zip,.rar,.png,.jpg,.jpeg" aria-describedby="course-register-document-hint">
              <strong>Chọn tệp tài liệu</strong>
              <span id="course-register-document-hint">PDF, Word hoặc PowerPoint</span>
            </label>
            <label class="crm__drop" for="course-register-video">
              <input id="course-register-video" type="file" name="video_file" accept=".mp4,.webm,.mov,.mkv" aria-describedby="course-register-video-hint">
              <strong>Chọn video bài giảng</strong>
              <span id="course-register-video-hint">MP4 hoặc MOV</span>
            </label>
            <div class="crm__field crm__full">
              <label for="course-register-video-url">Hoặc dán link video</label>
              <input id="course-register-video-url" type="url" name="video_url" placeholder="https://…">
            </div>
          </div>
        </section>

        <p class="crm__error" data-course-register-error role="alert" hidden></p>
      </div>

      <footer class="crm__footer">
        <button type="button" class="crm__button" data-course-register-close-btn>Hủy</button>
        <button type="submit" class="crm__button crm__button--submit" data-course-register-submit>Đăng ký môn dạy</button>
      </footer>
    </form>
  </div>
</div>
