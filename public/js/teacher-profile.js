// Dùng chung cho mọi trang gia sư: tải hồ sơ (GET /teacher/profile) và render khối quản lý
// hồ sơ/giấy tờ đầy đủ (dùng ở teacher/dashboard.blade.php). Các trang khác chỉ cần GsTeacherProfile.load()
// để kiểm tra can_teach trước khi cho thao tác.

const GsTeacherProfile = {
  load() {
    return GsApi.get('/teacher/profile');
  },

  renderCard(container, profile) {
    const statusBadge = {
      pending: ['badge--warning', 'Chờ Admin duyệt'],
      approved: ['badge--success', 'Đã duyệt'],
      rejected: ['badge--danger', 'Bị từ chối'],
    }[profile.review_status] || ['badge--info', profile.review_status];

    container.innerHTML = `
      <article class="card">
        <div class="card__body" id="profile-alert-zone">
          <div class="flex-between">
            <div>
              <span class="badge ${statusBadge[0]}">${statusBadge[1]}</span>
              ${profile.can_teach
                ? '<span class="badge badge--success">Đủ điều kiện dạy</span>'
                : '<span class="badge badge--danger">Chưa thể tạo khóa học</span>'}
            </div>
          </div>
          ${profile.review_status === 'rejected' && profile.review_note ? `<p class="text-secondary text-sm mt-2">Lý do từ chối: ${GsUi.escapeHtml(profile.review_note)}</p>` : ''}

          <form id="form-teacher-profile" class="mt-6">
            <h3 class="tutor-detail__subheading tutor-detail__subheading--flush">Thông tin hồ sơ</h3>
            <div class="form-group mt-4">
              <label class="form-label" for="p-subjects">Môn dạy</label>
              <input id="p-subjects" name="subjects" class="form-input" value="${GsUi.escapeHtml(profile.subjects || '')}" placeholder="Toán, Lý, Tiếng Anh...">
            </div>
            <div class="form-group">
              <label class="form-label" for="p-experience">Số năm kinh nghiệm</label>
              <input id="p-experience" name="experience_years" type="number" min="0" max="60" class="form-input" value="${profile.experience_years ?? ''}">
            </div>
            <div class="form-group">
              <label class="form-label" for="p-bio">Giới thiệu bản thân</label>
              <textarea id="p-bio" name="bio" class="form-textarea">${GsUi.escapeHtml(profile.bio || '')}</textarea>
            </div>

            <div class="form-actions form-actions--end">
              <button type="submit" class="btn btn--primary" id="btn-save-profile">Lưu hồ sơ</button>
            </div>
          </form>

          <h3 class="tutor-detail__subheading">Giấy tờ xác minh (CCCD, bằng cấp)</h3>
          <ul class="material-list mt-4" id="documents-list"><li class="text-sm text-secondary">Đang tải…</li></ul>
          <div class="form-row mt-4">
            <div class="form-group">
              <label class="form-label" for="doc-type">Loại giấy tờ</label>
              <select id="doc-type" class="form-select">
                <option value="id_card">CCCD/CMND</option>
                <option value="degree">Bằng cấp</option>
                <option value="other">Khác</option>
              </select>
            </div>
            <div class="form-group">
              <label class="form-label" for="doc-file">Tệp (pdf/jpg/png, tối đa 10MB)</label>
              <input id="doc-file" type="file" class="form-input" accept=".pdf,.jpg,.jpeg,.png">
            </div>
          </div>
          <button class="btn btn--secondary btn--sm" id="btn-upload-doc">Tải lên giấy tờ</button>
        </div>
      </article>`;

    document.getElementById('form-teacher-profile').addEventListener('submit', (e) => saveProfile(e, container));
    document.getElementById('btn-upload-doc').addEventListener('click', () => uploadDocument(container));
    loadDocuments();
  },

  refreshInto(container) {
    return this.load().then((profile) => this.renderCard(container, profile));
  },
};

function saveProfile(e, container) {
  e.preventDefault();
  const form = e.target;
  const btn = document.getElementById('btn-save-profile');
  const zone = document.getElementById('profile-alert-zone');
  GsUi.setLoading(btn, true, 'Đang lưu…');

  GsApi.put('/teacher/profile', {
    subjects: form.subjects.value.trim() || null,
    experience_years: form.experience_years.value ? Number(form.experience_years.value) : null,
    bio: form.bio.value.trim() || null,
  })
    .then(() => GsTeacherProfile.refreshInto(container))
    .then(() => GsUi.showAlert(document.getElementById('profile-alert-zone'), 'Đã lưu hồ sơ.', 'success'))
    .catch((err) => GsUi.showAlert(zone, GsUi.firstErrorMessage(err)))
    .finally(() => GsUi.setLoading(btn, false));
}

function loadDocuments() {
  const list = document.getElementById('documents-list');
  GsApi.get('/teacher/documents')
    .then((docs) => {
      if (!docs.length) {
        list.innerHTML = '<li class="text-sm text-secondary">Chưa có giấy tờ nào.</li>';
        return;
      }
      const typeLabel = { id_card: 'CCCD/CMND', degree: 'Bằng cấp', certificate: 'Chứng chỉ', cv: 'Ảnh CV', other: 'Khác' };
      list.innerHTML = docs.map((d) => `
        <li class="material-item">
          <span class="material-item__icon" aria-hidden="true">📄</span>
          <div>
            <p class="material-item__name">${GsUi.escapeHtml(d.original_name || '')}</p>
            <p class="material-item__meta">${typeLabel[d.type] || d.type}</p>
          </div>
          <a href="${d.url}" target="_blank" rel="noopener" class="btn btn--secondary btn--sm">Xem</a>
          <button class="btn btn--outline btn--sm" data-delete-doc="${d.id}">Xóa</button>
        </li>`).join('');
      list.querySelectorAll('[data-delete-doc]').forEach((btn) => {
        btn.addEventListener('click', () => {
          if (!confirm('Xóa giấy tờ này?')) return;
          GsApi.del(`/teacher/documents/${btn.dataset.deleteDoc}`).then(loadDocuments).catch((err) => alert(GsUi.firstErrorMessage(err)));
        });
      });
    })
    .catch(() => { list.innerHTML = '<li class="text-sm text-secondary">Không tải được danh sách giấy tờ.</li>'; });
}

function uploadDocument(container) {
  const type = document.getElementById('doc-type').value;
  const fileInput = document.getElementById('doc-file');
  const zone = document.getElementById('profile-alert-zone');
  if (!fileInput.files.length) {
    GsUi.showAlert(zone, 'Hãy chọn tệp trước khi tải lên.');
    return;
  }
  const fd = new FormData();
  fd.append('type', type);
  fd.append('file', fileInput.files[0]);

  const btn = document.getElementById('btn-upload-doc');
  GsUi.setLoading(btn, true, 'Đang tải lên…');
  GsApi.upload('/teacher/documents', fd)
    .then(() => {
      fileInput.value = '';
      loadDocuments();
      GsUi.showAlert(zone, 'Đã tải lên giấy tờ.', 'success');
    })
    .catch((err) => GsUi.showAlert(zone, GsUi.firstErrorMessage(err)))
    .finally(() => GsUi.setLoading(btn, false));
}
window.GsTeacherProfile = GsTeacherProfile;