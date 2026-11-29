// Module dùng chung (Admin): trạng thái khóa học, xem chi tiết, duyệt, từ chối kèm lý do. Quyền & quy tắc chuyển trạng thái do backend kiểm tra.
window.AdminCourses = (function () {
  const esc = (v) => GsUi.escapeHtml(v);
  const STATE = {
    draft: ['badge--info', 'Bản nháp'],
    pending_approval: ['badge--warning', 'Chờ duyệt'],
    rejected: ['badge--danger', 'Bị từ chối'],
    published: ['badge--success', 'Đang mở'],
    closed: ['badge--info', 'Đã đóng'],
  };
  const SESSION = { scheduled: 'Đã lên lịch', completed: 'Hoàn thành', missed: 'Bỏ lỡ', cancelled: 'Đã hủy' };
  const $ = (id) => document.getElementById(id);

  function badge(state) {
    const [cls, text] = STATE[state] || ['badge--info', state || '—'];
    return `<span class="badge ${cls}">${esc(text)}</span>`;
  }

  function openApprove(id, name, done) {
    const m = $('course-approve-modal');
    const err = $('course-approve-error');
    const ok = $('course-approve-ok');
    $('course-approve-text').textContent = `Duyệt khóa "${name}"? Khóa học sẽ được công khai cho học sinh đăng ký.`;
    err.hidden = true;
    m.hidden = false;
    $('course-approve-cancel').onclick = () => { m.hidden = true; };
    ok.onclick = () => {
      GsUi.setLoading(ok, true, 'Đang duyệt…');
      GsApi.post(`/admin/courses/${id}/approve`)
        .then(() => { m.hidden = true; done('Đã duyệt khóa học.'); })
        .catch((e) => { err.textContent = GsUi.firstErrorMessage(e); err.hidden = false; })
        .finally(() => GsUi.setLoading(ok, false));
    };
  }

  function openReject(id, name, done) {
    const m = $('course-reject-modal');
    const reason = $('course-reject-reason');
    const err = $('course-reject-error');
    const ok = $('course-reject-ok');
    $('course-reject-name').textContent = `Khóa học: ${name}`;
    reason.value = '';
    err.hidden = true;
    m.hidden = false;
    reason.focus();
    $('course-reject-cancel').onclick = () => { m.hidden = true; };
    ok.onclick = () => {
      const text = reason.value.trim();
      if (text.length < 5) { err.textContent = 'Vui lòng nhập lý do từ chối (tối thiểu 5 ký tự).'; err.hidden = false; return; }
      GsUi.setLoading(ok, true, 'Đang gửi…');
      GsApi.post(`/admin/courses/${id}/reject`, { reason: text })
        .then(() => { m.hidden = true; done('Đã từ chối khóa học.'); })
        .catch((e) => { err.textContent = (e.errors && e.errors.reason && e.errors.reason[0]) || GsUi.firstErrorMessage(e); err.hidden = false; })
        .finally(() => GsUi.setLoading(ok, false));
    };
  }

  /** @param {function(string):void} done gọi sau khi duyệt/từ chối thành công (truyền thông điệp) để trang tải lại danh sách */
  function openDetail(id, done) {
    const m = $('course-detail-modal');
    const body = $('course-detail-body');
    const foot = $('course-detail-foot');
    body.innerHTML = '<p class="text-secondary text-sm">Đang tải…</p>';
    foot.innerHTML = '<button type="button" class="btn btn--secondary" id="course-detail-close">Đóng</button>';
    $('course-detail-close').onclick = () => { m.hidden = true; };
    m.hidden = false;

    GsApi.get(`/admin/courses/${id}`).then((c) => {
      const t = c.teacher || {};
      const u = t.user || {};
      const state = c.review_state;
      const sessions = (c.sessions || []).map((s) => `<li>Buổi ${s.session_no}${s.title ? ' — ' + esc(s.title) : ''} · ${esc(GsUi.formatDateTime(s.scheduled_at))} · ${esc(SESSION[s.status] || s.status)}</li>`).join('');
      const students = (c.enrollments || []).map((e) => `<li>${esc((e.student || {}).full_name || '—')} <span class="text-secondary">(${esc(e.status)})</span></li>`).join('');
      const rows = [
        ['ID', c.id], ['Tên khóa học', c.subject], ['Trạng thái', null], ['Mô tả', c.description || '—'],
        ['Số buổi live', c.num_live_sessions], ['Số học sinh tối đa', c.max_students == null ? 'Không giới hạn' : c.max_students],
        ['Gia sư', `${u.full_name || '—'}${u.email ? ' · ' + u.email : ''}`], ['Môn dạy / kinh nghiệm', `${t.subjects || '—'}${t.experience_years != null ? ' · ' + t.experience_years + ' năm' : ''}`],
        ['Hồ sơ gia sư', t.review_status || '—'], ['Ngày tạo', GsUi.formatDateTime(c.created_at)],
      ];
      if (c.submitted_at) rows.push(['Gửi duyệt lúc', GsUi.formatDateTime(c.submitted_at)]);
      if (c.reviewed_at) rows.push(['Xử lý lúc', `${GsUi.formatDateTime(c.reviewed_at)}${c.reviewer ? ' bởi ' + c.reviewer.full_name : ''}`]);
      if (c.rejection_reason) rows.push(['Lý do từ chối', c.rejection_reason]);
      body.innerHTML = '<dl class="ax-dl">' + rows.map(([k, v]) => `<dt>${esc(k)}</dt><dd>${v === null ? badge(state) : esc(v)}</dd>`).join('') + '</dl>'
        + `<h3 class="tutor-detail__subheading">Buổi học (${(c.sessions || []).length})</h3><ul class="text-sm">${sessions || '<li class="text-secondary">Chưa có buổi học.</li>'}</ul>`
        + `<h3 class="tutor-detail__subheading">Học sinh đăng ký (${(c.enrollments || []).length})</h3><ul class="text-sm">${students || '<li class="text-secondary">Chưa có học sinh đăng ký.</li>'}</ul>`;

      if (state === 'pending_approval') {
        foot.insertAdjacentHTML('afterbegin',
          '<button type="button" class="btn btn--outline" id="course-detail-reject">Từ chối</button><button type="button" class="btn btn--primary" id="course-detail-approve">Duyệt</button>');
        $('course-detail-reject').onclick = () => { m.hidden = true; openReject(c.id, c.subject, done); };
        $('course-detail-approve').onclick = () => { m.hidden = true; openApprove(c.id, c.subject, done); };
      }
    }).catch((e) => { body.innerHTML = `<p class="text-secondary text-sm">${esc(GsUi.firstErrorMessage(e))}</p>`; });
  }

  return { badge, openDetail, openApprove, openReject, STATE };
})();
