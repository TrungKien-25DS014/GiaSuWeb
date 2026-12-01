(function () {
  const root = document.getElementById('teacher-live-room');
  if (!root) return;

  const config = window.GS_TEACHER_LIVE || {};
  const errorBox = root.querySelector('[data-live-error]');
  const errorMessage = root.querySelector('[data-live-error-message]');
  const roomContainer = root.querySelector('[data-live-room]');
  const retryButton = root.querySelector('[data-live-retry]');
  const materialsButton = root.querySelector('[data-live-materials]');
  const uploadInput = root.querySelector('[data-upload-fallback]');
  const uploadStatus = root.querySelector('[data-upload-status]');
  const materialBadge = root.querySelector('[data-material-count]');
  let roomConnection = null;
  let connecting = false;
  let leaving = false;
  let ending = false;

  function updateMaterialsButtonLabel() {
    materialsButton.setAttribute(
      'aria-label',
      roomConnection ? 'Mở tài liệu buổi học' : 'Chọn tài liệu để tải lên'
    );
  }

  async function uploadWithoutRoom() {
    const files = Array.from(uploadInput?.files || []);
    if (!files.length) return;

    materialsButton.disabled = true;
    uploadStatus.hidden = false;
    const failures = [];
    for (const file of files) {
      uploadStatus.textContent = `Đang tải lên ${file.name}…`;
      const formData = new FormData();
      formData.append('file', file);
      try {
        await window.GsApi.upload(`/course-sessions/${encodeURIComponent(config.sessionId)}/materials`, formData);
        uploadStatus.textContent = `Đã tải lên ${file.name}`;
      } catch (error) {
        failures.push(`${file.name}: ${window.GsUi?.firstErrorMessage
          ? window.GsUi.firstErrorMessage(error)
          : error?.message || 'Tải lên thất bại.'}`);
      }
    }

    uploadInput.value = '';
    if (failures.length) {
      uploadStatus.textContent = failures.join(' · ');
    }
    try {
      const materials = await window.GsApi.get(`/course-sessions/${encodeURIComponent(config.sessionId)}/materials`);
      materialBadge.textContent = String(materials.length);
      materialBadge.hidden = materials.length === 0;
    } catch (error) {
      console.error('Không thể cập nhật số tài liệu sau khi tải lên.', error);
    } finally {
      materialsButton.disabled = false;
    }
  }

  function showError(error, canRetry) {
    errorMessage.textContent = window.GsUi?.firstErrorMessage
      ? window.GsUi.firstErrorMessage(error)
      : error?.message || 'Không thể kết nối phòng live.';
    errorBox.hidden = false;
    retryButton.hidden = !canRetry;
    if (!roomConnection) {
      roomContainer.hidden = false;
      roomContainer.innerHTML = '';
    }
  }

  async function connect() {
    if (connecting || ending || roomConnection) return;
    if (!window.GsApi || !window.GsLiveRoom || !config.sessionId) {
      showError(new Error('Thiếu cấu hình để mở phòng live.'), true);
      return;
    }

    connecting = true;
    errorBox.hidden = true;
    retryButton.hidden = true;
    roomContainer.hidden = false;
    roomContainer.innerHTML = '<p class="teacher-live__preparing" role="status">Đang kết nối…</p>';

    try {
      const response = await window.GsApi.post(`/course-sessions/${config.sessionId}/start-live`);
      roomConnection = await window.GsLiveRoom.connect({
        host: response.livekit_host,
        token: response.livekit_token,
        container: roomContainer,
        role: 'teacher',
        sessionId: config.sessionId,
        courseName: config.courseName,
        sessionName: config.sessionName,
        userName: config.userName,
        avatarUrl: config.avatarUrl,
        onDisconnected: () => {
          if (leaving) return;
          roomConnection?.disconnect();
          roomConnection = null;
          updateMaterialsButtonLabel();
          showError(new Error('Kết nối phòng live bị gián đoạn.'), true);
        },
        onExit: endLive,
      });
      updateMaterialsButtonLabel();
    } catch (error) {
      showError(error, true);
    } finally {
      connecting = false;
    }
  }

  async function endLive() {
    if (ending || !roomConnection || !window.confirm('Kết thúc buổi live này?')) return;
    ending = true;
    try {
      await window.GsApi.post(`/course-sessions/${config.sessionId}/end-live`);
      leaving = true;
      roomConnection.disconnect();
      roomConnection = null;
      window.location.assign(config.courseUrl);
    } catch (error) {
      showError(error, false);
    } finally {
      ending = false;
    }
  }

  retryButton.addEventListener('click', connect);
  updateMaterialsButtonLabel();
  materialsButton.addEventListener('click', () => {
    if (!roomConnection) uploadInput.click();
  });
  uploadInput.addEventListener('change', uploadWithoutRoom);
  window.addEventListener('beforeunload', () => roomConnection?.disconnect());
  connect();
})();
