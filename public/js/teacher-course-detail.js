(function () {
  const root = document.getElementById('teacher-course-detail');
  if (!root || !window.GsApi) return;

  const liveTimingCfg = {
    openBeforeMinutes: Number(window.GS_LIVE_CONFIG?.openBeforeMinutes ?? 30),
    missedBufferMinutes: Number(window.GS_LIVE_CONFIG?.missedBufferMinutes ?? 180),
  };
  let editingSession = null;
  let liveRequestInProgress = false;
  function toast(message, type = 'success') {
    if (window.GsUi?.showToast) window.GsUi.showToast(message, type);
  }

  function sessionRow(sessionId) {
    return Array.from(root.querySelectorAll('[data-session-row]'))
      .find((row) => row.dataset.sessionId === String(sessionId));
  }

  function setTab(name, focus = false) {
    root.querySelectorAll('[data-course-tab]').forEach((tab) => {
      const selected = tab.dataset.courseTab === name;
      tab.setAttribute('aria-selected', selected ? 'true' : 'false');
      tab.tabIndex = selected ? 0 : -1;
      if (selected && focus) tab.focus();
    });
    root.querySelectorAll('[data-course-panel]').forEach((panel) => {
      panel.hidden = panel.dataset.coursePanel !== name;
    });
  }

  root.addEventListener('click', (event) => {
    const tab = event.target.closest('[data-course-tab]');
    if (tab && root.contains(tab)) setTab(tab.dataset.courseTab);
  });

  root.querySelector('[role="tablist"]')?.addEventListener('keydown', (event) => {
    const tabs = Array.from(root.querySelectorAll('[data-course-tab]'));
    const current = tabs.indexOf(event.target.closest('[data-course-tab]'));
    if (current < 0 || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(event.key)) return;
    event.preventDefault();
    const next = event.key === 'Home' ? 0
      : event.key === 'End' ? tabs.length - 1
        : (current + (event.key === 'ArrowRight' ? 1 : tabs.length - 1)) % tabs.length;
    setTab(tabs[next].dataset.courseTab, true);
  });

  function updateCapacityControls() {
    const maxStudents = root.dataset.maxStudents === '' ? null : Number(root.dataset.maxStudents);
    const seatTaken = Number(root.dataset.seatTaken || 0);
    const full = maxStudents !== null && seatTaken >= maxStudents;
    root.querySelectorAll('[data-confirm-enrollment]').forEach((button) => {
      button.disabled = full;
    });
    const note = root.querySelector('[data-capacity-note]');
    if (note) note.hidden = !full;
  }

  function liveState(status, scheduledAt, liveOpen) {
    if (status === 'completed') return 'done';
    if (status === 'missed') return 'missed';
    if (status === 'cancelled') return 'cancelled';
    if (status !== 'scheduled') return 'locked';
    if (liveOpen === '1') return 'rejoin';

    const scheduledTime = new Date(scheduledAt).getTime();
    if (!Number.isFinite(scheduledTime)) return 'locked';
    const now = Date.now();
    const closesAt = scheduledTime + liveTimingCfg.missedBufferMinutes * 60000;
    const opensAt = scheduledTime - liveTimingCfg.openBeforeMinutes * 60000;
    if (liveTimingCfg.openBeforeMinutes >= 0 && now < opensAt) return 'wait';
    if (now <= closesAt) return 'ready';
    return 'expired';
  }

  function refreshLiveButton(button) {
    const state = liveState(
      button.dataset.sessionStatus,
      button.dataset.scheduledAt,
      button.dataset.liveOpen
    );
    const heroButton = button.hasAttribute('data-hero-live');
    const labels = {
      cancelled: 'Đã hủy',
      done: 'Đã live',
      expired: 'Đã khóa · quá giờ quy định',
      locked: 'Đã khóa · quá giờ quy định',
      missed: 'Đã bỏ lỡ',
      ready: 'Bắt đầu live',
      rejoin: 'Vào lại Live',
      wait: `Mở trước ${liveTimingCfg.openBeforeMinutes} phút`,
    };

    button.textContent = labels[state];
    button.disabled = ['cancelled', 'done', 'expired', 'locked', 'missed', 'wait'].includes(state);
    button.classList.remove(
      'course-detail__button--hero-live',
      'course-detail__button--hero-disabled',
      'course-detail__button--live',
      'course-detail__button--disabled'
    );
    if (heroButton) {
      button.classList.add(state === 'ready' || state === 'rejoin'
        ? 'course-detail__button--hero-live'
        : 'course-detail__button--hero-disabled');
    } else if (state === 'ready' || state === 'rejoin') {
      button.classList.add('course-detail__button--live');
    } else {
      button.classList.add('course-detail__button--disabled');
    }

    const row = sessionRow(button.dataset.sessionId);
    if (row && !heroButton) updateSessionStatusLabel(row, state);
  }

  function updateSessionStatusLabel(row, state) {
    const label = row.querySelector('[data-session-status-label]');
    const number = row.querySelector('.course-detail__session-number');
    if (!label || !number) return;

    let text = 'Sắp tới';
    let tone = '';
    let numberTone = '';
    if (state === 'done') {
      text = 'Đã live';
      tone = 'course-detail__session-status--done';
      numberTone = 'course-detail__session-number--done';
    } else if (state === 'rejoin') {
      text = 'Đang live';
      tone = 'course-detail__session-status--live';
      numberTone = 'course-detail__session-number--done';
    } else if (state === 'missed' || state === 'expired' || state === 'locked') {
      text = 'Đã bỏ lỡ';
      tone = 'course-detail__session-status--muted';
      numberTone = 'course-detail__session-number--muted';
    } else if (state === 'cancelled') {
      text = 'Đã hủy';
      tone = 'course-detail__session-status--muted';
      numberTone = 'course-detail__session-number--muted';
    }

    label.textContent = text;
    label.classList.remove(
      'course-detail__session-status--done',
      'course-detail__session-status--live',
      'course-detail__session-status--muted'
    );
    number.classList.remove(
      'course-detail__session-number--done',
      'course-detail__session-number--muted'
    );
    if (tone) label.classList.add(tone);
    if (numberTone) number.classList.add(numberTone);
  }

  function setHeroSession(row) {
    const hero = root.querySelector('[data-next-hero]');
    if (!hero) return;
    let content = hero.querySelector('[data-hero-content]');
    let empty = hero.querySelector('[data-hero-empty]');
    let action = hero.querySelector('[data-hero-action]');

    if (!row) {
      if (content) content.hidden = true;
      if (!empty) {
        empty = document.createElement('div');
        empty.className = 'course-detail__hero-content';
        empty.dataset.heroEmpty = '';
        empty.innerHTML = '<span class="course-detail__hero-label">Buổi live tiếp theo</span><strong class="course-detail__hero-title course-detail__hero-empty">Chưa có buổi nào sắp tới</strong>';
        hero.insertBefore(empty, action);
      }
      empty.hidden = false;
      if (action) action.hidden = true;
      return;
    }

    if (empty) empty.hidden = true;
    if (!content) {
      content = document.createElement('div');
      content.className = 'course-detail__hero-content';
      content.dataset.heroContent = '';
      content.innerHTML = '<span class="course-detail__hero-label" data-hero-label></span><strong class="course-detail__hero-title"><span data-hero-name></span> · <span data-hero-time></span> · <span data-hero-day></span></strong>';
      hero.insertBefore(content, action);
    }
    content.hidden = false;
    if (action) action.hidden = false;

    const date = new Date(row.dataset.scheduledAt);
    content.querySelector('[data-hero-name]').textContent = row.dataset.sessionName;
    content.querySelector('[data-hero-time]').textContent = date.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit', hour12: false });
    content.querySelector('[data-hero-day]').textContent = date.toLocaleDateString('vi-VN', { weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric' });

    let button = hero.querySelector('[data-hero-live]');
    if (!button && action) {
      button = document.createElement('button');
      button.type = 'button';
      button.className = 'course-detail__button course-detail__button--hero-disabled';
      button.dataset.liveBtn = '';
      button.dataset.heroLive = '';
      action.append(button);
    }
    if (!button) return;

    button.dataset.sessionId = row.dataset.sessionId;
    button.dataset.sessionStatus = row.dataset.status;
    button.dataset.scheduledAt = row.dataset.scheduledAt;
    button.dataset.liveOpen = row.dataset.liveOpen;
    button.dataset.liveUrl = row.dataset.liveUrl;
    button.setAttribute('aria-label', `Buổi live: ${row.dataset.sessionName}`);
    refreshLiveButton(button);
    updateHeroCountdown(row);
  }

  function nextEligibleSession() {
    return Array.from(root.querySelectorAll('[data-session-row]')).find((row) => {
      if (row.dataset.status !== 'scheduled' || row.dataset.liveOpen === '1') return false;
      return !['expired', 'locked'].includes(liveState(
        row.dataset.status,
        row.dataset.scheduledAt,
        row.dataset.liveOpen
      ));
    });
  }

  function updateHeroCountdown(row) {
    const label = root.querySelector('[data-hero-label]');
    if (!label || !row) return;
    const seconds = new Date(row.dataset.scheduledAt).getTime() / 1000 - Date.now() / 1000;
    const countdown = seconds <= 0
      ? 'đang diễn ra'
      : seconds < 86400
        ? `còn ${Math.max(1, Math.ceil(seconds / 3600))} giờ`
        : `còn ${Math.floor(seconds / 86400)} ngày`;
    label.textContent = `Buổi live tiếp theo · ${countdown}`;
  }

  function refreshAllLiveButtons() {
    if (liveRequestInProgress) return;
    root.querySelectorAll('[data-live-btn]').forEach(refreshLiveButton);
    const next = nextEligibleSession();
    setHeroSession(next || null);
    if (next) updateHeroCountdown(next);
  }

  function updateEnrollmentCounts() {
    const pendingCount = Number(root.dataset.pendingStudents || 0);
    const activeCount = Number(root.dataset.activeStudents || 0);
    const activeTotal = Number(root.dataset.activeTotal || 0);
    const pendingCountEl = root.querySelector('[data-pending-count]');
    const activeCountEl = root.querySelector('[data-active-count]');
    const activeSectionCountEl = root.querySelector('[data-active-section-count]');
    const pendingBadge = root.querySelector('[data-pending-badge]');
    const pendingEmpty = root.querySelector('[data-pending-empty]');
    const activeEmpty = root.querySelector('[data-active-empty]');

    if (pendingCountEl) pendingCountEl.textContent = pendingCount;
    if (activeCountEl) activeCountEl.textContent = activeCount;
    if (activeSectionCountEl) activeSectionCountEl.textContent = activeTotal;
    if (pendingBadge) {
      pendingBadge.textContent = `${pendingCount} chờ`;
      pendingBadge.hidden = pendingCount === 0;
    }
    if (pendingEmpty) pendingEmpty.hidden = pendingCount > 0;
    if (activeEmpty) activeEmpty.hidden = activeTotal > 0;
    updateCapacityControls();
  }

  async function handleEnrollment(button, action) {
    const row = button.closest('[data-enrollment-row]');
    if (!row) return;
    if (action === 'confirm' && button.disabled) return;
    if (action === 'reject' && !window.confirm('Từ chối đăng ký này?')) return;

    const name = row.querySelector('[data-student-name]')?.textContent.trim() || 'học sinh';
    const id = button.dataset[`${action}Enrollment`];
    window.GsUi.setLoading(button, true);
    try {
      await window.GsApi.post(`/enrollments/${id}/${action}`);
      const pendingCount = Math.max(0, Number(root.dataset.pendingStudents || 0) - 1);
      root.dataset.pendingStudents = pendingCount;

      if (action === 'confirm') {
        const activeCount = Number(root.dataset.activeStudents || 0) + 1;
        const activeTotal = Number(root.dataset.activeTotal || 0) + 1;
        root.dataset.activeStudents = activeCount;
        root.dataset.activeTotal = activeTotal;
        row.removeAttribute('data-enrollment-row');
        row.setAttribute('data-active-enrollment-row', '');
        row.querySelector('.course-detail__actions')?.remove();
        const status = document.createElement('span');
        status.className = 'course-detail__pill';
        status.dataset.enrollmentStatus = 'active';
        status.textContent = 'Đang học';
        row.append(status);
        root.querySelector('#active-list')?.prepend(row);
        toast(`Đã xác nhận ${name}`);
      } else {
        root.dataset.seatTaken = Math.max(0, Number(root.dataset.seatTaken || 0) - 1);
        row.remove();
        toast(`Đã từ chối đơn của ${name}`);
      }

      updateEnrollmentCounts();
    } catch (error) {
      toast(window.GsUi.firstErrorMessage(error), 'danger');
    } finally {
      if (button.isConnected) window.GsUi.setLoading(button, false);
    }
  }

  root.addEventListener('click', (event) => {
    const confirmButton = event.target.closest('[data-confirm-enrollment]');
    const rejectButton = event.target.closest('[data-reject-enrollment]');
    if (confirmButton && root.contains(confirmButton)) {
      handleEnrollment(confirmButton, 'confirm');
      return;
    }
    if (rejectButton && root.contains(rejectButton)) handleEnrollment(rejectButton, 'reject');
  });

  function titleArea(row, title) {
    const area = row.querySelector('[data-session-title-area]');
    if (!area) return;
    while (area.firstChild) area.removeChild(area.firstChild);
    if (!title) return;
    const text = document.createElement('span');
    text.dataset.sessionTitleText = '';
    text.textContent = title;
    area.append(text);
  }

  function cancelTitleEdit() {
    if (!editingSession) return;
    const { row, input, button, oldTitle, id } = editingSession;
    titleArea(row, oldTitle);
    delete button.dataset.saveSession;
    button.dataset.editSession = id;
    button.textContent = 'Sửa tên phiên';
    input.remove();
    editingSession = null;
  }

  function startTitleEdit(button) {
    if (editingSession) cancelTitleEdit();
    const row = button.closest('[data-session-row]');
    const area = row?.querySelector('[data-session-title-area]');
    if (!row || !area) return;

    const id = button.dataset.editSession;
    const oldTitle = row.dataset.title || '';
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'course-detail__title-input';
    input.maxLength = 60;
    input.value = oldTitle;
    input.setAttribute('aria-label', 'Tên phiên');
    titleArea(row, '');
    area.append(input);
    delete button.dataset.editSession;
    button.dataset.saveSession = id;
    button.textContent = 'Lưu tên';
    editingSession = { row, area, input, button, oldTitle, id };
    input.focus();
    input.setSelectionRange(input.value.length, input.value.length);
  }

  async function saveTitle(button) {
    if (!editingSession || editingSession.button !== button) return;
    const { row, input, oldTitle, id } = editingSession;
    const title = input.value.trim();
    if (!title) {
      cancelTitleEdit();
      return;
    }
    if (title === oldTitle) {
      cancelTitleEdit();
      return;
    }

    button.disabled = true;
    button.textContent = 'Đang lưu…';
    try {
      await window.GsApi.patch(`/course-sessions/${id}`, { title });
      row.dataset.title = title;
      row.dataset.sessionName = `Buổi ${row.querySelector('.course-detail__session-number')?.textContent.trim()} · ${title}`;
      titleArea(row, title);
      delete button.dataset.saveSession;
      button.dataset.editSession = id;
      button.textContent = 'Sửa tên phiên';
      editingSession = null;
      toast('Đã lưu tên phiên');
      refreshAllLiveButtons();
    } catch (error) {
      toast(window.GsUi.firstErrorMessage(error), 'danger');
    } finally {
      if (button.isConnected) {
        button.disabled = false;
        button.textContent = editingSession ? 'Lưu tên' : 'Sửa tên phiên';
      }
    }
  }

  root.addEventListener('click', (event) => {
    const editButton = event.target.closest('[data-edit-session]');
    const saveButton = event.target.closest('[data-save-session]');
    if (editButton && root.contains(editButton)) startTitleEdit(editButton);
    else if (saveButton && root.contains(saveButton)) saveTitle(saveButton);
  });

  root.addEventListener('keydown', (event) => {
    if (!editingSession || event.target !== editingSession.input) return;
    if (event.key === 'Enter') {
      event.preventDefault();
      saveTitle(editingSession.button);
    } else if (event.key === 'Escape') {
      event.preventDefault();
      cancelTitleEdit();
    }
  });

  root.addEventListener('click', async (event) => {
    const submitButton = event.target.closest('[data-submit-course]');
    if (!submitButton || !root.contains(submitButton)) return;
    window.GsUi.setLoading(submitButton, true, 'Đang gửi…');
    try {
      await window.GsApi.post(`/courses/${submitButton.dataset.submitCourse}/publish`);
      window.location.reload();
    } catch (error) {
      toast(window.GsUi.firstErrorMessage(error), 'danger');
      window.GsUi.setLoading(submitButton, false);
    }
  });

  root.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-view-recording]');
    if (!button || !root.contains(button)) return;
    event.preventDefault();
    try {
      const response = await window.GsApi.get(`/course-sessions/${button.dataset.viewRecording}/recording`);
      window.open(response.recording_url, '_blank', 'noopener');
    } catch (error) {
      toast(window.GsUi.firstErrorMessage(error), 'danger');
    }
  });

  function handleLive(button) {
    if (button.disabled || liveRequestInProgress) return;
    const row = sessionRow(button.dataset.sessionId);
    if (!row) return;
    const reconnecting = row.dataset.liveOpen === '1';
    if (!window.confirm(reconnecting ? 'Kết nối lại buổi live đang diễn ra?' : 'Bắt đầu buổi live ngay bây giờ?')) return;
    const liveUrl = row.dataset.liveUrl;
    if (!liveUrl) {
      toast('Không tìm thấy trang phòng live của buổi học.', 'danger');
      return;
    }

    liveRequestInProgress = true;
    button.disabled = true;
    button.textContent = 'Đang mở phòng live…';
    window.location.assign(liveUrl);
  }

  root.addEventListener('click', (event) => {
    const button = event.target.closest('[data-live-btn]');
    if (button && root.contains(button)) handleLive(button);
  });

  updateEnrollmentCounts();
  refreshAllLiveButtons();

  window.GsApi.get('/config/public').then((config) => {
    const openBeforeMinutes = Number(config.live_open_before_minutes);
    const missedBufferMinutes = Number(config.live_missed_buffer_minutes);
    if (!Number.isFinite(openBeforeMinutes) || openBeforeMinutes < -1
      || !Number.isFinite(missedBufferMinutes) || missedBufferMinutes < 0) {
      throw new Error('Cấu hình thời gian live không hợp lệ.');
    }
    liveTimingCfg.openBeforeMinutes = openBeforeMinutes;
    liveTimingCfg.missedBufferMinutes = missedBufferMinutes;
    refreshAllLiveButtons();
  }).catch((error) => {
    console.error('Không tải được cấu hình thời gian live; dùng cấu hình trang đã nhúng.', error);
    refreshAllLiveButtons();
  });

  const liveTimer = window.setInterval(refreshAllLiveButtons, 15000);
  window.addEventListener('beforeunload', () => {
    window.clearInterval(liveTimer);
  });
})();
