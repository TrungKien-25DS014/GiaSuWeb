(function () {
  if (!window.GsApi) return;

  // ---------- Gửi duyệt khóa học (POST /courses/{id}/publish = gửi Admin duyệt, không tự công khai) ----------
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-submit-course]');
    if (!btn) return;
    GsUi.setLoading(btn, true, 'Đang gửi…');
    try {
      await window.GsApi.post(`/courses/${btn.dataset.submitCourse}/publish`);
      window.location.reload();
    } catch (err) {
      alert(GsUi.firstErrorMessage(err));
      GsUi.setLoading(btn, false);
    }
  });

  // ---------- Khu A/B: xác nhận / từ chối học sinh chờ duyệt ----------
  document.addEventListener('click', async (e) => {
    const confirmBtn = e.target.closest('[data-confirm-enrollment]');
    const rejectBtn = e.target.closest('[data-reject-enrollment]');
    if (!confirmBtn && !rejectBtn) return;

    const id = (confirmBtn || rejectBtn).dataset.confirmEnrollment || (confirmBtn || rejectBtn).dataset.rejectEnrollment;
    const action = confirmBtn ? 'confirm' : 'reject';
    if (action === 'reject' && !window.confirm('Từ chối đăng ký này?')) return;

    const btn = confirmBtn || rejectBtn;
    GsUi.setLoading(btn, true);
    try {
      await window.GsApi.post(`/enrollments/${id}/${action}`);
      document.querySelector(`[data-enrollment-row="${id}"]`)?.remove();
    } catch (err) {
      alert(GsUi.firstErrorMessage(err));
      GsUi.setLoading(btn, false);
    }
  });

  // ---------- Khu C: sửa tên phiên (chỉ khi scheduled — backend tự chặn, FE chỉ hiện nút đúng điều kiện) ----------
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-edit-session]');
    if (!btn) return;
    const id = btn.dataset.editSession;
    const row = btn.closest('[data-session-id]');
    const title = window.prompt('Tên buổi học mới:', row.querySelector('.course-card__title')?.textContent.trim() || '');
    if (title === null) return;
    try {
      await window.GsApi.patch(`/course-sessions/${id}`, { title });
      window.location.reload();
    } catch (err) { alert(GsUi.firstErrorMessage(err)); }
  });

  // ---------- Khu C: xem lại bản ghi ----------
  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-view-recording]');
    if (!btn) return;
    e.preventDefault();
    try {
      const res = await window.GsApi.get(`/course-sessions/${btn.dataset.viewRecording}/recording`);
      window.open(res.recording_url, '_blank');
    } catch (err) { alert(GsUi.firstErrorMessage(err)); }
  });

  // ---------- Nút Live 3 trạng thái (mục 5.2) ----------
  let liveTimingCfg = { openBeforeMinutes: 30, missedBufferMinutes: 180 };
  let activeRoom = null; // { sessionId, disconnect }

  window.GsApi.get('/config/public').then((cfg) => {
    liveTimingCfg = { openBeforeMinutes: cfg.live_open_before_minutes, missedBufferMinutes: cfg.live_missed_buffer_minutes };
    refreshAllLiveButtons();
  }).catch(() => refreshAllLiveButtons());

  function refreshAllLiveButtons() {
    document.querySelectorAll('[data-session-id]').forEach(refreshLiveButton);
  }

  function refreshLiveButton(row) {
    const btn = row.querySelector('[data-live-btn]');
    if (!btn) return;
    const status = row.dataset.status;

    if (status !== 'scheduled') {
      btn.disabled = true;
      btn.textContent = status === 'completed' ? 'Đã live' : 'Đã bỏ lỡ';
      return;
    }

    const scheduledAt = new Date(row.dataset.scheduledAt).getTime();
    const opensAt = scheduledAt - liveTimingCfg.openBeforeMinutes * 60000;
    const closesAt = scheduledAt + liveTimingCfg.missedBufferMinutes * 60000;
    const now = Date.now();

    if (activeRoom && activeRoom.sessionId === row.dataset.sessionId) {
      btn.disabled = false;
      btn.textContent = 'Kết thúc Live';
      btn.classList.add('btn--danger');
    } else if (now < opensAt) {
      btn.disabled = true;
      btn.textContent = `Chưa tới giờ (mở trước ${liveTimingCfg.openBeforeMinutes} phút)`;
    } else if (now <= closesAt) {
      btn.disabled = false;
      btn.textContent = 'Live';
      btn.classList.remove('btn--danger');
    } else {
      btn.disabled = true;
      btn.textContent = 'Đã khóa — quá giờ quy định';
    }
  }

  setInterval(refreshAllLiveButtons, 15000);

  document.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-live-btn]');
    if (!btn || btn.disabled) return;
    const row = btn.closest('[data-session-id]');
    const sessionId = row.dataset.sessionId;

    if (activeRoom && activeRoom.sessionId === sessionId) {
      if (!window.confirm('Kết thúc buổi live này?')) return;
      GsUi.setLoading(btn, true);
      try {
        await window.GsApi.post(`/course-sessions/${sessionId}/end-live`);
        activeRoom.disconnect();
        activeRoom = null;
        row.dataset.status = 'completed';
      } catch (err) { alert(GsUi.firstErrorMessage(err)); }
      GsUi.setLoading(btn, false);
      refreshAllLiveButtons();
      return;
    }

    // Hộp thoại xác nhận trước khi vào phòng — tránh bấm nhầm (mục 5.2)
    if (!window.confirm('Bắt đầu buổi live ngay bây giờ?')) return;

    GsUi.setLoading(btn, true, 'Đang kết nối…');
    try {
      const res = await window.GsApi.post(`/course-sessions/${sessionId}/start-live`);
      const container = row.querySelector('[data-live-room]');
      const { disconnect } = await window.GsLiveRoom.connect({
        host: res.livekit_host,
        token: res.livekit_token,
        container,
        onDisconnected: () => { activeRoom = null; refreshAllLiveButtons(); },
      });
      activeRoom = { sessionId, disconnect };
    } catch (err) {
      alert(GsUi.firstErrorMessage(err));
    }
    GsUi.setLoading(btn, false);
    refreshAllLiveButtons();
  });

  window.addEventListener('beforeunload', () => { activeRoom?.disconnect(); });
})();
