// Hộp thoại duyệt hồ sơ gia sư (Admin). Quyền & quy tắc chuyển trạng thái do backend kiểm tra; ở đây chỉ kiểm tra để dễ dùng.
// API: AdminTeacherReview.open(profile, done) — profile là một phần tử của GET /admin/teacher-approvals; done(msg, type) gọi sau khi xử lý xong.
window.AdminTeacherReview = (function () {
  const esc = (v) => GsUi.escapeHtml(v == null ? '' : String(v));
  const $ = (id) => document.getElementById(id);
  const TYPE = { id_card: 'CCCD/CMND', degree: 'Bằng cấp', certificate: 'Chứng chỉ', cv: 'Ảnh CV', other: 'Giấy tờ khác' };
  const CERT = { pending: ['badge--warning', 'Chờ duyệt'], approved: ['badge--success', 'Đã duyệt'], rejected: ['badge--danger', 'Đã từ chối'] };
  const REASONS = ['Ảnh CCCD/CMND không rõ hoặc bị che', 'Thiếu bằng cấp / chứng chỉ chứng minh chuyên môn', 'Thông tin hồ sơ không khớp với giấy tờ', 'Phần giới thiệu và kinh nghiệm chưa đầy đủ'];
  const MIN = 10;
  const MAX = 1000;
  const ZOOMS = [1, 1.5, 2, 3];

  let profile = null;
  let doneCb = null;
  let busy = false;
  let zoomIdx = 0;
  const stack = []; // [{ el, opener }] — hộp thoại đang mở, phần tử cuối là trên cùng

  // ------------------------------------------------------------ Quản lý hộp thoại: focus, ESC, bẫy Tab, bấm nền
  function focusables(el) {
    return Array.from(el.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), textarea:not([disabled]), select:not([disabled]), iframe, [tabindex]:not([tabindex="-1"])'))
      .filter((n) => n.offsetParent !== null);
  }
  function openModal(el, focusEl) {
    stack.push({ el, opener: document.activeElement });
    el.hidden = false;
    document.body.style.overflow = 'hidden';
    const target = focusEl || focusables(el)[0] || el.querySelector('[tabindex="-1"]');
    if (target) target.focus();
  }
  function closeModal(el) {
    const i = stack.findIndex((m) => m.el === el);
    if (i < 0) return;
    const { opener } = stack.splice(i, 1)[0];
    el.hidden = true;
    if (!stack.length) document.body.style.overflow = '';
    if (opener && document.contains(opener) && typeof opener.focus === 'function') opener.focus();
  }
  document.addEventListener('keydown', (e) => {
    if (!stack.length) return;
    const top = stack[stack.length - 1].el;
    if (e.key === 'Escape') {
      e.preventDefault();
      if (!busy) top.dispatchEvent(new CustomEvent('tr:dismiss'));
    } else if (e.key === 'Tab') {
      const f = focusables(top);
      if (!f.length) return;
      const first = f[0];
      const last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
    }
  });
  function wireDismiss(el, handler) {
    el.addEventListener('tr:dismiss', handler);
    el.addEventListener('mousedown', (e) => { if (e.target === el && !busy) handler(); }); // bấm nền
  }

  // ------------------------------------------------------------ Hiển thị chi tiết
  function fmtSize(n) {
    const b = Number(n) || 0;
    if (!b) return '';
    return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB';
  }
  function isImage(d) { return String(d.mime_type || '').startsWith('image/'); }

  function ocrHint(d) {
    if (!d.ocr_text) return null;
    try {
      const o = JSON.parse(d.ocr_text);
      if (o && typeof o === 'object') {
        const parts = [o.topic, o.score].filter((x) => x != null && String(x).trim() !== '');
        if (parts.length) return parts.join(' — ');
      }
    } catch (e) { /* không phải JSON: hiện chuỗi thô bên dưới */ }
    return String(d.ocr_text).slice(0, 200);
  }

  function row(label, value) {
    return `<dt>${esc(label)}</dt><dd>${value}</dd>`;
  }
  function textOrDash(v) {
    const s = v == null ? '' : String(v).trim();
    return s ? esc(s).replace(/\n/g, '<br>') : '<span class="text-tertiary">—</span>';
  }

  function docHtml(d) {
    const isCert = d.type === 'certificate';
    const thumb = isImage(d)
      ? `<button type="button" class="tr-doc__thumb" data-view-doc="${esc(d.id)}" aria-label="Xem lớn ${esc(d.original_name)}"><img src="${esc(d.url)}" alt="" loading="lazy"></button>`
      : `<button type="button" class="tr-doc__thumb tr-doc__thumb--file" data-view-doc="${esc(d.id)}" aria-label="Xem ${esc(d.original_name)}"><span aria-hidden="true">📄</span><small>${esc(String(d.mime_type || 'tệp').split('/').pop().toUpperCase())}</small></button>`;
    let cert = '';
    if (isCert) {
      const [cls, text] = CERT[d.review_status] || CERT.pending;
      const hint = ocrHint(d);
      const suggested = d.display_text || (hint ? hint.replace(' — ', ' ') : '');
      cert = `
        <div class="tr-cert">
          <p class="tr-cert__line"><span class="badge ${cls}">${esc(text)}</span>
            ${d.review_status === 'approved' && d.display_text ? `<span class="text-sm">Hiển thị công khai: <strong>${esc(d.display_text)}</strong></span>` : ''}</p>
          <p class="text-sm text-secondary">Gợi ý OCR: ${hint ? `<strong>${esc(hint)}</strong>` : 'chưa có (đang xử lý hoặc không đọc được ảnh)'}</p>
          <label class="form-label" for="tr-disp-${esc(d.id)}">Dòng hiển thị công khai (khi duyệt)</label>
          <input class="form-input" id="tr-disp-${esc(d.id)}" type="text" maxlength="255" value="${esc(suggested)}" placeholder="Ví dụ: IELTS 7.5">
          <label class="form-label" for="tr-note-${esc(d.id)}">Ghi chú khi từ chối chứng chỉ (không bắt buộc)</label>
          <input class="form-input" id="tr-note-${esc(d.id)}" type="text" maxlength="500">
          <p class="ax-field-error" id="tr-cerr-${esc(d.id)}" role="alert" hidden></p>
          <div class="tr-cert__actions">
            <button type="button" class="btn btn--outline btn--sm" data-cert-reject="${esc(d.id)}">Từ chối chứng chỉ</button>
            <button type="button" class="btn btn--primary btn--sm" data-cert-approve="${esc(d.id)}">Duyệt chứng chỉ</button>
          </div>
        </div>`;
    }
    return `
      <li class="tr-doc">
        ${thumb}
        <div class="tr-doc__main">
          <p class="tr-doc__name">${esc(d.original_name || 'Tệp không tên')}</p>
          <p class="text-sm text-secondary">${esc(TYPE[d.type] || d.type)}${fmtSize(d.size) ? ' · ' + esc(fmtSize(d.size)) : ''}${d.created_at ? ' · tải lên ' + esc(GsUi.formatDateTime(d.created_at)) : ''}</p>
          <button type="button" class="btn btn--outline btn--sm" data-view-doc="${esc(d.id)}">Xem lớn</button>
          ${cert}
        </div>
      </li>`;
  }

  function renderBody() {
    const t = profile;
    const u = t.user || {};
    $('tr-avatar').src = u.avatar_url || 'https://i.pravatar.cc/128?u=' + encodeURIComponent(u.id || '');
    $('tr-avatar').alt = 'Ảnh đại diện ' + (u.full_name || '');
    $('tr-title').textContent = u.full_name || 'Hồ sơ gia sư';
    $('tr-sub').textContent = `${t.subjects || 'Chưa khai báo môn dạy'} · Gửi lúc ${GsUi.formatDateTime(t.created_at)}`;

    const docs = t.documents || [];
    $('tr-body').innerHTML = `
      ${t.review_note ? `<div class="tr-note" role="note"><strong>Ghi chú từ chối lần trước:</strong><br>${esc(t.review_note).replace(/\n/g, '<br>')}</div>` : ''}
      <h3 class="tr-h">Thông tin tài khoản</h3>
      <dl class="ax-dl tr-dl">
        ${row('Họ tên', textOrDash(u.full_name))}
        ${row('Email', textOrDash(u.email))}
        ${row('Số điện thoại', textOrDash(u.phone))}
        ${row('Năm sinh', textOrDash(u.birth_year))}
        ${row('Ngày gửi hồ sơ', esc(GsUi.formatDateTime(t.created_at)))}
      </dl>
      <h3 class="tr-h">Hồ sơ gia sư</h3>
      <dl class="ax-dl tr-dl">
        ${row('Môn dạy', textOrDash(t.subjects))}
        ${row('Số năm kinh nghiệm', t.experience_years != null ? esc(t.experience_years) + ' năm' : '<span class="text-tertiary">—</span>')}
        ${row('Giới thiệu', textOrDash(t.bio))}
        ${row('Kinh nghiệm', textOrDash(t.experience))}
      </dl>
      <h3 class="tr-h">Giấy tờ đã nộp (${docs.length})</h3>
      ${docs.length ? `<ul class="tr-docs">${docs.map(docHtml).join('')}</ul>` : '<p class="text-secondary text-sm">Gia sư chưa tải lên giấy tờ nào.</p>'}`;
  }

  function setAlert(msg) {
    const el = $('tr-alert');
    el.textContent = msg || '';
    el.hidden = !msg;
  }
  function setBusy(v) {
    busy = v;
    ['tr-approve', 'tr-reject', 'tr-cancel', 'tr-close'].forEach((id) => { $(id).disabled = v; });
  }

  // ------------------------------------------------------------ Xem giấy tờ (đúng URL có chữ ký do server cấp, không lộ file công khai)
  function viewDoc(id) {
    const d = (profile.documents || []).find((x) => x.id === id);
    if (!d) return;
    const stage = $('tr-viewer-stage');
    $('tr-viewer-title').textContent = `${TYPE[d.type] || d.type}: ${d.original_name || ''}`;
    zoomIdx = 0;
    if (isImage(d)) {
      stage.innerHTML = `<img src="${esc(d.url)}" alt="${esc((TYPE[d.type] || 'Giấy tờ') + ' ' + (d.original_name || ''))}" id="tr-viewer-img" class="tr-viewer__img">`;
    } else {
      stage.innerHTML = `<iframe src="${esc(d.url)}" title="${esc(d.original_name || 'Giấy tờ')}" class="tr-viewer__frame"></iframe>`;
    }
    ['tr-zoom-in', 'tr-zoom-out', 'tr-zoom-reset'].forEach((x) => { $(x).hidden = !isImage(d); });
    openModal($('tr-viewer'), $('tr-viewer-close'));
  }
  function applyZoom() {
    const img = $('tr-viewer-img');
    if (img) img.style.width = ZOOMS[zoomIdx] * 100 + '%';
  }
  $('tr-zoom-in').addEventListener('click', () => { zoomIdx = Math.min(ZOOMS.length - 1, zoomIdx + 1); applyZoom(); });
  $('tr-zoom-out').addEventListener('click', () => { zoomIdx = Math.max(0, zoomIdx - 1); applyZoom(); });
  $('tr-zoom-reset').addEventListener('click', () => { zoomIdx = 0; applyZoom(); });
  $('tr-viewer-stage').addEventListener('click', (e) => { if (e.target.id === 'tr-viewer-img') { zoomIdx = (zoomIdx + 1) % ZOOMS.length; applyZoom(); } });
  const closeViewer = () => { closeModal($('tr-viewer')); $('tr-viewer-stage').innerHTML = ''; };
  $('tr-viewer-close').addEventListener('click', closeViewer);
  wireDismiss($('tr-viewer'), closeViewer);

  // ------------------------------------------------------------ Duyệt / từ chối từng chứng chỉ
  function certAction(btn, kind) {
    const id = kind === 'approve' ? btn.dataset.certApprove : btn.dataset.certReject;
    const err = $('tr-cerr-' + id);
    err.hidden = true;
    let req;
    if (kind === 'approve') {
      const text = $('tr-disp-' + id).value.trim();
      if (!text) { err.textContent = 'Nhập dòng hiển thị công khai trước khi duyệt chứng chỉ.'; err.hidden = false; return; }
      req = GsApi.post(`/admin/teacher-documents/${id}/approve`, { display_text: text });
    } else {
      const note = $('tr-note-' + id).value.trim();
      req = GsApi.post(`/admin/teacher-documents/${id}/reject`, { note: note || null });
    }
    GsUi.setLoading(btn, true, 'Đang xử lý…');
    req.then((updated) => {
      const d = (profile.documents || []).find((x) => x.id === id);
      if (d) Object.assign(d, updated); // giữ nguyên url có chữ ký, chỉ cập nhật trạng thái/văn bản
      renderBody();
      const again = document.querySelector(`[data-cert-${kind}="${id}"]`);
      if (again) again.focus();
    }).catch((e) => {
      err.textContent = GsUi.firstErrorMessage(e);
      err.hidden = false;
    }).finally(() => GsUi.setLoading(btn, false));
  }

  // ------------------------------------------------------------ Chấp nhận
  function openApprove() {
    const name = (profile.user || {}).full_name || 'gia sư này';
    $('tr-approve-text').textContent = `Chấp nhận hồ sơ của ${name}? Hồ sơ sẽ chuyển sang "Đã duyệt" và gia sư nhận email chúc mừng.`;
    $('tr-approve-error').hidden = true;
    openModal($('tr-approve-modal'), $('tr-approve-cancel'));
  }
  function doApprove() {
    const ok = $('tr-approve-ok');
    if (busy) return;
    setBusy(true);
    GsUi.setLoading(ok, true, 'Đang duyệt…');
    GsApi.post(`/admin/teacher-approvals/${profile.id}/approve`)
      .then(() => finish('Đã chấp nhận hồ sơ và gửi email cho gia sư.', 'success'))
      .catch((e) => handleFail(e, $('tr-approve-error'), $('tr-approve-modal')))
      .finally(() => { setBusy(false); GsUi.setLoading(ok, false); });
  }

  // ------------------------------------------------------------ Từ chối kèm lý do
  const reasonEl = $('tr-reject-reason');
  const reasonErr = $('tr-reject-error');
  function validateReason(showEmpty) {
    const len = reasonEl.value.trim().length;
    $('tr-reject-count').textContent = `${reasonEl.value.length}/${MAX} (tối thiểu ${MIN})`;
    let msg = '';
    if (len === 0) msg = showEmpty ? 'Vui lòng nhập lý do từ chối.' : '';
    else if (len < MIN) msg = `Lý do cần tối thiểu ${MIN} ký tự (hiện có ${len}).`;
    reasonErr.textContent = msg;
    reasonErr.hidden = !msg;
    reasonEl.setAttribute('aria-invalid', msg ? 'true' : 'false');
    return !msg && len >= MIN;
  }
  reasonEl.addEventListener('input', () => validateReason(false));
  $('tr-chips').innerHTML = REASONS.map((r, i) => `<button type="button" class="tr-chip" data-chip="${i}">${esc(r)}</button>`).join('');
  $('tr-chips').addEventListener('click', (e) => {
    const b = e.target.closest('[data-chip]');
    if (!b) return;
    const text = REASONS[Number(b.dataset.chip)];
    const cur = reasonEl.value.trim();
    if (cur.includes(text)) { reasonEl.focus(); return; }
    reasonEl.value = (cur ? cur + '\n' : '') + text + '. ';
    reasonEl.focus();
    validateReason(false);
  });
  function openReject() {
    $('tr-reject-name').textContent = `Gia sư: ${(profile.user || {}).full_name || ''}`;
    reasonEl.value = '';
    validateReason(false);
    openModal($('tr-reject-modal'), reasonEl);
  }
  function doReject() {
    if (busy) return;
    if (!validateReason(true)) { reasonEl.focus(); return; }
    const send = $('tr-reject-send');
    setBusy(true);
    GsUi.setLoading(send, true, 'Đang gửi…');
    GsApi.post(`/admin/teacher-approvals/${profile.id}/reject`, { note: reasonEl.value.trim() })
      .then(() => finish('Đã từ chối hồ sơ và gửi lý do cho gia sư.', 'success'))
      .catch((e) => {
        if (e.status === 422 && e.errors && e.errors.note) { reasonErr.textContent = e.errors.note[0]; reasonErr.hidden = false; reasonEl.setAttribute('aria-invalid', 'true'); reasonEl.focus(); }
        else handleFail(e, reasonErr, $('tr-reject-modal'));
      })
      .finally(() => { setBusy(false); GsUi.setLoading(send, false); });
  }

  // ------------------------------------------------------------ Kết thúc
  function closeAll() {
    while (stack.length) closeModal(stack[stack.length - 1].el);
  }
  function finish(msg, type) {
    const cb = doneCb;
    closeAll();
    profile = null;
    if (cb) cb(msg, type);
  }
  /** 409 = người khác đã xử lý trước: báo rõ rồi tải lại danh sách. Lỗi khác: hiện ngay trong hộp thoại. */
  function handleFail(e, errEl, modalEl) {
    if (e && e.status === 409) {
      finish((GsUi.firstErrorMessage(e) || 'Hồ sơ đã được xử lý.') + ' Danh sách đã được tải lại.', 'danger');
      return;
    }
    errEl.textContent = GsUi.firstErrorMessage(e);
    errEl.hidden = false;
  }

  // ------------------------------------------------------------ Gắn sự kiện một lần
  const main = $('tr-modal');
  wireDismiss(main, () => { if (stack.length === 1) finish(null); });
  $('tr-close').addEventListener('click', () => finish(null));
  $('tr-cancel').addEventListener('click', () => finish(null));
  $('tr-approve').addEventListener('click', openApprove);
  $('tr-reject').addEventListener('click', openReject);
  main.addEventListener('click', (e) => {
    const view = e.target.closest('[data-view-doc]');
    if (view) return viewDoc(view.dataset.viewDoc);
    const ca = e.target.closest('[data-cert-approve]');
    if (ca) return certAction(ca, 'approve');
    const cr = e.target.closest('[data-cert-reject]');
    if (cr) return certAction(cr, 'reject');
  });
  const rm = $('tr-reject-modal');
  wireDismiss(rm, () => closeModal(rm));
  $('tr-reject-cancel').addEventListener('click', () => closeModal(rm));
  $('tr-reject-send').addEventListener('click', doReject);
  const am = $('tr-approve-modal');
  wireDismiss(am, () => closeModal(am));
  $('tr-approve-cancel').addEventListener('click', () => closeModal(am));
  $('tr-approve-ok').addEventListener('click', doApprove);

  function open(p, done) {
    profile = JSON.parse(JSON.stringify(p)); // bản sao: không làm bẩn dữ liệu của danh sách
    doneCb = done;
    setAlert('');
    renderBody();
    $('tr-body').scrollTop = 0;
    openModal(main, $('tr-approve'));
  }

  return { open };
})();
