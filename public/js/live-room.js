window.GsLiveRoom = (function () {
  const MATERIAL_LIMIT = 20 * 1024 * 1024;
  const MATERIAL_TYPES = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'zip'];
  const ICONS = {
    mic: '<rect x="9" y="3" width="6" height="11" rx="3"/><path d="M5 11a7 7 0 0 0 14 0M12 18v3"/>',
    camera: '<rect x="3" y="6" width="13" height="12" rx="2"/><path d="m16 10 5-3v10l-5-3"/>',
    screen: '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M12 16v4m-4 0h8M12 12V8m-3 2 3-3 3 3"/>',
    hand: '<path d="M8 13V6a1.5 1.5 0 0 1 3 0v5M11 11V4.5a1.5 1.5 0 0 1 3 0V11m0 0V6a1.5 1.5 0 0 1 3 0v8a6 6 0 0 1-6 6h-1a6 6 0 0 1-5-3l-2-4a1.5 1.5 0 0 1 2.5-1.5L8 14"/>',
    people: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.5a6.5 6.5 0 0 1 3.5 5.5"/>',
    chat: '<path d="M4 5h16v11H9l-5 4z"/>',
    documents: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8m-8 4h8"/>',
    download: '<path d="M12 3v12m0 0 4-4m-4 4-4-4M5 17v4h14v-4"/>',
    upload: '<path d="M12 16V4m0 0L8 8m4-4 4 4M5 17v4h14v-4"/>',
    close: '<path d="m6 6 12 12M18 6 6 18"/>',
    send: '<path d="m4 12 16-8-6 16-3-7zM11 13l9-9"/>',
    leave: '<path d="M3 15c5-5 13-5 18 0l-2.5 2.5-3-1.5v-2.5c-2-.7-4-.7-6 0V16l-3 1.5z"/>',
    file: '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6"/>',
    trash: '<path d="M3 6h18m-2 0-.9 14H5.9L5 6m4 0V4h6v2m-5 4v6m4-6v6"/>',
  };

  function sdk() {
    return window.LivekitClient || window.LiveKitClient || window.LiveKit || null;
  }

  function icon(name) {
    return `<svg class="meet-icon" viewBox="0 0 24 24" aria-hidden="true">${ICONS[name] || ''}</svg>`;
  }

  function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (char) => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;',
    })[char]);
  }

  function errorMessage(error) {
    const text = `${error?.name || ''} ${error?.message || ''}`;
    if (/permission|denied|notallowed|not allowed/i.test(text)) {
      return 'Chưa được cấp quyền camera hoặc micro. Bạn vẫn có thể tham gia ở chế độ chỉ xem; hãy cho phép quyền trong cài đặt trình duyệt nếu muốn bật thiết bị.';
    }
    return 'Không thể bật thiết bị. Bạn vẫn có thể tham gia ở chế độ chỉ xem.';
  }

  function connect(options) {
    return connectRoom(options);
  }

  async function connectRoom(options) {
    const LK = sdk();
    if (!LK) throw new Error('Không tải được LiveKit Client SDK.');
    if (!options.host || !options.token) throw new Error('Thiếu cấu hình máy chủ hoặc token LiveKit.');

    const wsUrl = options.host.replace(/^https:\/\//, 'wss://').replace(/^http:\/\//, 'ws://');
    const room = new LK.Room({ adaptiveStream: true, dynacast: true });
    const root = options.container;
    const localParticipant = room.localParticipant;
    const state = {
      activeSpeakers: new Set(),
      raisedHands: new Map(),
      profiles: new Map(),
      messages: [],
      unread: 0,
      selectedTab: null,
      materials: [],
      materialError: '',
      materialLoading: false,
      mediaNotice: '',
      closed: false,
    };
    const uploadRequests = new Set();
    let materialPoll = null;
    let toastTimer = null;

    root.hidden = false;
    root.innerHTML = `
      <div class="meet-layout">
        <main class="meet-main">
          <div class="meet-video-area">
            <div class="meet-share-banner" data-share-banner hidden>
              <span>Bạn đang chia sẻ màn hình</span>
              <button type="button" data-action="share">Dừng chia sẻ</button>
            </div>
            <div class="meet-media-notice" data-media-notice role="status" hidden></div>
            <div class="meet-scene" data-scene aria-label="Người tham gia"></div>
          </div>
          <footer class="meet-bar">
            <div class="meet-info">
              <time data-clock></time><span aria-hidden="true">|</span>
              <span class="meet-info__course">${escapeHtml(options.courseName)} · ${escapeHtml(options.sessionName)}</span>
              <span class="meet-info__status" data-meet-status role="status">Đang kết nối…</span>
            </div>
            <div class="meet-controls" aria-label="Điều khiển phòng live">
              <button type="button" class="meet-control" data-action="mic" aria-label="Tắt micro" aria-pressed="true">${icon('mic')}</button>
              <button type="button" class="meet-control" data-action="camera" aria-label="Tắt camera" aria-pressed="true">${icon('camera')}</button>
              ${options.role === 'teacher' ? `<button type="button" class="meet-control" data-action="share" aria-label="Chia sẻ màn hình" aria-pressed="false">${icon('screen')}</button>` : ''}
              <button type="button" class="meet-control" data-action="hand" aria-label="Giơ tay" aria-pressed="false">${icon('hand')}</button>
              <button type="button" class="meet-control meet-control--leave" data-action="leave" aria-label="Rời buổi học">${icon('leave')}</button>
            </div>
            <div class="meet-shortcuts">
              <button type="button" class="meet-shortcut" data-open-tab="people" aria-label="Mở danh sách người tham gia">
                ${icon('people')}<span>Người tham gia</span><span class="meet-shortcut__count" data-people-count>1</span>
              </button>
              <button type="button" class="meet-shortcut" data-open-tab="chat" aria-label="Mở trò chuyện">
                ${icon('chat')}<span>Trò chuyện</span><span class="meet-badge" data-unread-badge hidden></span>
              </button>
              <button type="button" class="meet-shortcut" data-open-tab="materials" aria-label="Mở tài liệu">
                ${icon('documents')}<span>Tài liệu</span>
              </button>
            </div>
          </footer>
        </main>
        <aside class="meet-panel" data-panel hidden aria-label="Bảng bên">
          <div class="meet-panel__header">
            <div class="meet-tabs" role="tablist" aria-label="Nội dung bảng bên">
              <button type="button" data-tab="people" role="tab">Người tham gia (1)</button>
              <button type="button" data-tab="chat" role="tab">Trò chuyện</button>
              <button type="button" data-tab="materials" role="tab">Tài liệu</button>
            </div>
            <button type="button" class="meet-panel__close" data-close-panel aria-label="Đóng bảng bên">${icon('close')}</button>
          </div>
          <div class="meet-panel__content" data-panel-content></div>
        </aside>
      </div>
      <div class="meet-toast" data-meet-toast role="status" aria-live="polite"></div>`;

    const scene = root.querySelector('[data-scene]');
    const panel = root.querySelector('[data-panel]');
    const panelContent = root.querySelector('[data-panel-content]');
    const status = root.querySelector('[data-meet-status]');
    const toast = root.querySelector('[data-meet-toast]');
    const panelTabs = [...root.querySelectorAll('[data-tab]')];
    const profileName = localParticipant.name || options.userName || 'Bạn';
    const localId = localParticipant.identity || 'local';
    state.profiles.set(localId, { name: profileName, role: options.role, avatar: options.avatarUrl || '' });

    function participants() {
      const list = [localParticipant];
      room.remoteParticipants.forEach((participant) => list.push(participant));
      return list;
    }

    function participantProfile(participant) {
      const id = participant.identity || participant.sid;
      const received = state.profiles.get(id);
      const name = participant.name || received?.name || participant.identity || 'Người tham gia';
      const role = received?.role || (participant === localParticipant
        ? (options.role === 'teacher' ? 'Gia sư' : 'Học viên')
        : (options.role === 'teacher' ? 'Học viên' : 'Gia sư'));
      return { id, name, role, avatar: received?.avatar || '' };
    }

    function publications(participant) {
      return [...(participant.videoTrackPublications?.values?.() || [])];
    }

    function findTrack(participant, type) {
      return publications(participant).find((publication) => {
        const source = String(publication.source || '').toLowerCase();
        const isScreen = source.indexOf('screen') >= 0;
        return type === 'screen' ? isScreen : !isScreen;
      });
    }

    function hasCamera(participant) {
      const publication = findTrack(participant, 'camera');
      return Boolean(publication && (publication.track || publication.isSubscribed));
    }

    function hasScreenShare(participant) {
      const publication = findTrack(participant, 'screen');
      return Boolean(publication && (publication.track || publication.isSubscribed));
    }

    function currentScreenShare() {
      return participants().find(hasScreenShare) || null;
    }

    function setStatus(message) {
      status.textContent = message || '';
      status.hidden = !message;
    }

    function showToast(message) {
      toast.textContent = message;
      toast.classList.add('is-visible');
      clearTimeout(toastTimer);
      toastTimer = setTimeout(() => toast.classList.remove('is-visible'), 2600);
    }

    function initials(name) {
      const words = String(name || '').trim().split(/\s+/);
      return (words.length > 1 ? words[words.length - 1][0] : words[0]?.[0] || '?').toLocaleUpperCase('vi');
    }

    function avatarHtml(profile, sizeClass) {
      return profile.avatar
        ? `<img class="meet-avatar ${sizeClass || ''}" src="${escapeHtml(profile.avatar)}" alt="">`
        : `<span class="meet-avatar ${sizeClass || ''}" aria-hidden="true">${escapeHtml(initials(profile.name))}</span>`;
    }

    function videoPublications(participant) {
      return publications(participant).filter((publication) => publication.track);
    }

    function detachVisibleTracks() {
      participants().forEach((participant) => {
        videoPublications(participant).forEach((publication) => {
          scene.querySelectorAll(`[data-track-sid="${CSS.escape(publication.track.sid)}"]`).forEach((element) => {
            publication.track.detach(element);
          });
        });
        [...(participant.audioTrackPublications?.values?.() || [])].forEach((publication) => {
          if (publication.track) {
            root.querySelectorAll(`[data-track-sid="${CSS.escape(publication.track.sid)}"]`).forEach((element) => {
              publication.track.detach(element);
            });
          }
        });
      });
    }

    function attachVideo(publication, video) {
      if (!publication?.track) return;
      video.dataset.trackSid = publication.track.sid;
      publication.track.attach(video);
    }

    function attachAudio(participant) {
      [...(participant.audioTrackPublications?.values?.() || [])].forEach((publication) => {
        if (!publication.track) return;
        const audio = document.createElement('audio');
        audio.autoplay = true;
        audio.dataset.trackSid = publication.track.sid;
        root.appendChild(audio);
        publication.track.attach(audio);
      });
    }

    function renderTile(participant) {
      const profile = participantProfile(participant);
      const muted = participant.isMicrophoneEnabled === false;
      const sharing = hasScreenShare(participant);
      const camera = !sharing && hasCamera(participant) ? findTrack(participant, 'camera') : null;
      const speaker = state.activeSpeakers.has(profile.id);
      const hand = state.raisedHands.has(profile.id);
      const displayName = participant === localParticipant ? 'Bạn' : profile.name;
      const mic = muted
        ? `<span class="meet-mic-off" aria-label="Micro đã tắt">${icon('mic')}</span>`
        : '';
      const video = camera ? '<video class="meet-tile__video" autoplay playsinline muted></video>' : '';
      const avatar = camera ? '' : avatarHtml(profile);
      const tile = document.createElement('article');
      tile.className = `meet-tile${speaker ? ' is-speaking' : ''}${sharing ? ' is-sharing' : ''}`;
      tile.setAttribute('aria-label', `${displayName}${muted ? ', micro tắt' : ''}`);
      tile.innerHTML = `
        <div class="meet-tile__media">${video}${avatar}</div>
        ${mic}
        ${hand ? `<span class="meet-hand" aria-label="Đã giơ tay">${icon('hand')}</span>` : ''}
        <span class="meet-tile__name">${escapeHtml(displayName)}</span>`;
      const videoEl = tile.querySelector('video');
      if (videoEl) attachVideo(camera, videoEl);
      return tile;
    }

    function renderScene() {
      detachVisibleTracks();
      const people = participants();
      const sharing = currentScreenShare();
      const banner = root.querySelector('[data-share-banner]');
      banner.hidden = !(sharing === localParticipant && hasScreenShare(localParticipant));
      const mediaNotice = root.querySelector('[data-media-notice]');
      mediaNotice.textContent = state.mediaNotice;
      mediaNotice.hidden = !state.mediaNotice;
      scene.innerHTML = '';

      if (sharing) {
        scene.className = 'meet-scene is-presenting';
        const publication = findTrack(sharing, 'screen');
        const presentation = document.createElement('div');
        presentation.className = 'meet-presentation';
        presentation.innerHTML = `<video autoplay playsinline${sharing === localParticipant ? ' muted' : ''}></video>
          <span>${escapeHtml(sharing === localParticipant ? 'Bạn đang chia sẻ màn hình' : `${participantProfile(sharing).name} đang chia sẻ màn hình`)}</span>`;
        attachVideo(publication, presentation.querySelector('video'));
        const strip = document.createElement('div');
        strip.className = 'meet-strip';
        people.forEach((participant) => strip.appendChild(renderTile(participant)));
        scene.append(presentation, strip);
      } else {
        scene.className = 'meet-scene';
        const columns = people.length <= 1 ? 1 : people.length <= 4 ? 2 : 3;
        scene.style.setProperty('--meet-columns', columns);
        people.forEach((participant) => scene.appendChild(renderTile(participant)));
      }
      people.forEach(attachAudio);
      root.querySelector('[data-people-count]').textContent = String(people.length);
      panelTabs[0].textContent = `Người tham gia (${people.length})`;
      renderPeoplePanel();
      renderControls();
      renderMaterialBadge();
    }

    function renderControls() {
      const mic = root.querySelector('[data-action="mic"]');
      const camera = root.querySelector('[data-action="camera"]');
      const hand = root.querySelector('[data-action="hand"]');
      if (mic) {
        const enabled = localParticipant.isMicrophoneEnabled === true;
        mic.classList.toggle('is-off', !enabled);
        mic.setAttribute('aria-label', enabled ? 'Tắt micro' : 'Bật micro');
        mic.setAttribute('aria-pressed', String(enabled));
        mic.innerHTML = enabled ? icon('mic') : `${icon('mic')}<span class="meet-slash" aria-hidden="true"></span>`;
      }
      if (camera) {
        const enabled = localParticipant.isCameraEnabled === true;
        camera.classList.toggle('is-off', !enabled);
        camera.setAttribute('aria-label', enabled ? 'Tắt camera' : 'Bật camera');
        camera.setAttribute('aria-pressed', String(enabled));
        camera.innerHTML = enabled ? icon('camera') : `${icon('camera')}<span class="meet-slash" aria-hidden="true"></span>`;
      }
      const share = root.querySelector('[data-action="share"]');
      if (share) {
        const enabled = hasScreenShare(localParticipant);
        share.classList.toggle('is-on', enabled);
        share.setAttribute('aria-label', enabled ? 'Dừng chia sẻ màn hình' : 'Chia sẻ màn hình');
        share.setAttribute('aria-pressed', String(enabled));
      }
      const raised = state.raisedHands.has(localId);
      hand.classList.toggle('is-hand-raised', raised);
      hand.setAttribute('aria-pressed', String(raised));
      hand.setAttribute('aria-label', raised ? 'Hạ tay xuống' : 'Giơ tay');
    }

    function renderPeoplePanel() {
      if (state.selectedTab !== 'people') return;
      const people = participants();
      panelContent.innerHTML = `<div class="meet-people-list">${people.map((participant) => {
        const profile = participantProfile(participant);
        const muted = participant.isMicrophoneEnabled === false;
        const hand = state.raisedHands.has(profile.id);
        return `<div class="meet-person">
          ${avatarHtml(profile, 'meet-avatar--small')}
          <span class="meet-person__details"><strong>${escapeHtml(profile.name)}${participant === localParticipant ? ' (Bạn)' : ''}</strong><small>${escapeHtml(profile.role)}</small></span>
          ${hand ? `<span class="meet-person__hand" aria-label="Đã giơ tay">${icon('hand')}</span>` : ''}
          <span class="meet-person__mic${muted ? ' is-off' : ''}" aria-label="${muted ? 'Micro đã tắt' : 'Micro đang bật'}">${icon('mic')}${muted ? '<span class="meet-slash"></span>' : ''}</span>
        </div>`;
      }).join('')}</div>`;
    }

    function formatTime(value) {
      return value.toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' });
    }

    function renderMessages() {
      if (state.selectedTab !== 'chat') return;
      panelContent.innerHTML = `
        <div class="meet-chat">
          <div class="meet-chat__messages" data-chat-messages>
            ${state.messages.map((message) => `<article class="meet-message">
              <strong>${escapeHtml(message.name)}</strong><time>${escapeHtml(message.time)}</time>
              <p>${escapeHtml(message.text)}</p>
            </article>`).join('')}
            ${state.messages.length ? '' : '<p class="meet-empty">Chưa có tin nhắn nào.</p>'}
          </div>
          <form class="meet-compose" data-chat-form>
            <label class="sr-only" for="meet-chat-input">Tin nhắn</label>
            <input id="meet-chat-input" name="message" maxlength="300" autocomplete="off" placeholder="Gửi tin nhắn cho mọi người">
            <button type="submit" aria-label="Gửi tin nhắn">${icon('send')}</button>
          </form>
        </div>`;
      const messages = panelContent.querySelector('[data-chat-messages]');
      messages.scrollTop = messages.scrollHeight;
      panelContent.querySelector('[data-chat-form]').addEventListener('submit', sendChat);
    }

    function formatSize(size) {
      const bytes = Number(size) || 0;
      return bytes >= 1024 * 1024
        ? `${(bytes / (1024 * 1024)).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
    }

    function formatDate(value) {
      if (!value) return '';
      const date = new Date(value);
      return Number.isNaN(date.getTime()) ? '' : date.toLocaleString('vi-VN', { dateStyle: 'short', timeStyle: 'short' });
    }

    function renderMaterialBadge() {
      const badge = root.closest('.teacher-live')?.querySelector('[data-material-count]');
      if (!badge) return;
      badge.textContent = String(state.materials.length);
      badge.hidden = state.materials.length === 0;
    }

    function renderMaterials() {
      if (state.selectedTab !== 'materials') return;
      const uploader = options.role === 'teacher' ? `
        <div class="meet-upload" data-dropzone>
          <input type="file" data-file-input multiple accept=".pdf,.doc,.docx,.ppt,.pptx,.xls,.xlsx,.png,.jpg,.jpeg,.zip" hidden>
          <span class="meet-upload__icon">${icon('upload')}</span>
          <strong>Kéo thả tệp vào đây</strong>
          <span>hoặc</span>
          <button type="button" data-select-files>Chọn tệp</button>
          <small>PDF, Word, PowerPoint, Excel, ảnh hoặc ZIP · tối đa 20 MB/tệp</small>
        </div>
        <div class="meet-upload-list" data-upload-list></div>` : '';
      const rows = state.materials.map((material) => {
        const name = material.original_name || 'Tài liệu';
        const ext = name.split('.').pop().toLowerCase();
        const typeClass = ['pdf', 'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'png', 'jpg', 'jpeg', 'zip'].includes(ext)
          ? ext : 'file';
        return `<article class="meet-material">
          <span class="meet-material__icon meet-material__icon--${typeClass}" aria-hidden="true">${icon('file')}<small>${escapeHtml(ext.slice(0, 4).toUpperCase())}</small></span>
          <span class="meet-material__details"><strong title="${escapeHtml(name)}">${escapeHtml(name)}</strong>
            <small>${escapeHtml(ext.toUpperCase())} · ${escapeHtml(formatSize(material.size_bytes))} · ${escapeHtml(formatDate(material.created_at))}</small></span>
          <a class="meet-material__download" href="${escapeHtml(material.download_url)}" aria-label="Tải xuống ${escapeHtml(name)}">${icon('download')}</a>
          ${options.role === 'teacher' ? `<button type="button" class="meet-material__delete" data-delete-material="${escapeHtml(material.id)}" data-material-name="${escapeHtml(name)}" aria-label="Xóa ${escapeHtml(name)}">${icon('trash')}</button>` : ''}
        </article>`;
      }).join('');
      const error = state.materialError ? `<div class="meet-material-error" role="alert">${escapeHtml(state.materialError)} <button type="button" data-retry-materials>Thử lại</button></div>` : '';
      panelContent.innerHTML = `${options.role === 'teacher' ? uploader : ''}
        ${state.materialLoading ? '<p class="meet-empty" role="status">Đang tải tài liệu…</p>' : ''}
        ${error}
        <div class="meet-material-list">${rows || (!state.materialLoading && !state.materialError ? '<p class="meet-empty">Gia sư chưa đăng tài liệu nào.</p>' : '')}</div>`;
      bindMaterialControls();
    }

    function bindMaterialControls() {
      const dropzone = panelContent.querySelector('[data-dropzone]');
      if (!dropzone) {
        panelContent.querySelector('[data-retry-materials]')?.addEventListener('click', loadMaterials);
        panelContent.querySelectorAll('[data-delete-material]').forEach((button) => {
          button.addEventListener('click', deleteMaterial);
        });
        return;
      }
      const input = dropzone.querySelector('[data-file-input]');
      dropzone.querySelector('[data-select-files]').addEventListener('click', () => input.click());
      input.addEventListener('change', () => {
        uploadFiles([...input.files]);
        input.value = '';
      });
      ['dragenter', 'dragover'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => {
        event.preventDefault();
        dropzone.classList.add('is-dragging');
      }));
      ['dragleave', 'drop'].forEach((eventName) => dropzone.addEventListener(eventName, (event) => {
        event.preventDefault();
        dropzone.classList.remove('is-dragging');
      }));
      dropzone.addEventListener('drop', (event) => uploadFiles([...event.dataTransfer.files]));
      panelContent.querySelectorAll('[data-delete-material]').forEach((button) => {
        button.addEventListener('click', deleteMaterial);
      });
    }

    async function loadMaterials() {
      if (!window.GsApi || !options.sessionId || state.materialLoading) return;
      state.materialLoading = true;
      state.materialError = '';
      renderMaterials();
      try {
        const materials = await window.GsApi.get(`/course-sessions/${options.sessionId}/materials`);
        state.materials = materials.map((material) => ({
          ...material,
          download_url: `${window.GS_CONFIG.API_BASE_URL}/course-session-materials/${encodeURIComponent(material.id)}/download`,
        }));
      } catch (error) {
        state.materialError = window.GsUi?.firstErrorMessage
          ? window.GsUi.firstErrorMessage(error)
          : error?.message || 'Không tải được danh sách tài liệu.';
      } finally {
        state.materialLoading = false;
        renderMaterialBadge();
        renderMaterials();
      }
    }

    async function deleteMaterial(event) {
      const button = event.currentTarget;
      const id = button.dataset.deleteMaterial;
      const name = button.dataset.materialName;
      if (!window.confirm(`Xóa tài liệu "${name}"?`)) return;
      button.disabled = true;
      try {
        await window.GsApi.del(`/course-sessions/${options.sessionId}/materials/${encodeURIComponent(id)}`);
        showToast(`Đã xóa ${name}`);
        await loadMaterials();
      } catch (error) {
        showToast(window.GsUi?.firstErrorMessage ? window.GsUi.firstErrorMessage(error) : 'Không tải được tệp, thử lại nhé');
        button.disabled = false;
      }
    }

    function uploadFiles(files) {
      files.forEach((file) => uploadFile(file));
    }

    function uploadFile(file) {
      const row = document.createElement('div');
      row.className = 'meet-upload-item';
      const extension = file.name.split('.').pop().toLowerCase();
      const invalid = !MATERIAL_TYPES.includes(extension)
        ? 'Loại tệp không được hỗ trợ.'
        : file.size > MATERIAL_LIMIT ? 'Tệp vượt quá giới hạn 20 MB.' : '';
      row.innerHTML = `<span class="meet-upload-item__name">${escapeHtml(file.name)}</span>
        <span class="meet-upload-item__progress" role="status">${invalid ? escapeHtml(invalid) : 'Đang tải lên…'}</span>
        <progress max="100" value="0" aria-label="Tiến trình tải ${escapeHtml(file.name)}" ${invalid ? 'hidden' : ''}></progress>
        <button type="button" aria-label="Hủy tải ${escapeHtml(file.name)}" ${invalid ? 'hidden' : ''}>Hủy</button>`;
      const list = panelContent.querySelector('[data-upload-list]');
      if (list) list.prepend(row);
      if (invalid) {
        row.classList.add('has-error');
        return;
      }

      const xhr = new XMLHttpRequest();
      uploadRequests.add(xhr);
      const progress = row.querySelector('progress');
      const label = row.querySelector('.meet-upload-item__progress');
      const cancel = row.querySelector('button');
      cancel.addEventListener('click', () => xhr.abort());
      xhr.open('POST', `${window.GS_CONFIG.API_BASE_URL}/course-sessions/${encodeURIComponent(options.sessionId)}/materials`);
      xhr.withCredentials = true;
      xhr.setRequestHeader('Accept', 'application/json');
      xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
      const csrf = document.querySelector('meta[name="csrf-token"]')?.content || window.GS_CONFIG.CSRF_TOKEN || '';
      xhr.setRequestHeader('X-CSRF-TOKEN', csrf);
      xhr.upload.addEventListener('progress', (event) => {
        if (!event.lengthComputable) return;
        const percent = Math.round((event.loaded / event.total) * 100);
        progress.value = percent;
        label.textContent = `${percent}%`;
      });
      xhr.addEventListener('load', () => {
        uploadRequests.delete(xhr);
        if (xhr.status < 200 || xhr.status >= 300) {
          const response = parseResponse(xhr.responseText);
          label.textContent = response?.errors?.file?.[0] || response?.message || 'Không tải được tệp, thử lại nhé';
          row.classList.add('has-error');
          cancel.hidden = true;
          showToast('Không tải được tệp, thử lại nhé');
          return;
        }
        label.textContent = 'Đã tải lên';
        cancel.hidden = true;
        showToast(`Đã tải lên ${file.name}`);
        loadMaterials();
      });
      xhr.addEventListener('error', () => {
        uploadRequests.delete(xhr);
        label.textContent = 'Không tải được tệp, thử lại nhé';
        row.classList.add('has-error');
        cancel.hidden = true;
        showToast('Không tải được tệp, thử lại nhé');
      });
      xhr.addEventListener('abort', () => {
        uploadRequests.delete(xhr);
        label.textContent = 'Đã hủy tải lên.';
        row.classList.add('has-error');
        cancel.hidden = true;
      });
      const data = new FormData();
      data.append('file', file);
      xhr.send(data);
    }

    function parseResponse(text) {
      try {
        return JSON.parse(text);
      } catch {
        return null;
      }
    }

    async function publish(payload) {
      const bytes = new TextEncoder().encode(JSON.stringify(payload));
      await localParticipant.publishData(bytes, { reliable: true });
    }

    async function sendChat(event) {
      event.preventDefault();
      const input = panelContent.querySelector('[name="message"]');
      const text = input.value.trim().slice(0, 300);
      if (!text) return;
      try {
        await publish({ type: 'chat', text });
        appendMessage({ identity: localId, name: profileName, text, time: formatTime(new Date()) });
        input.value = '';
      } catch (error) {
        showToast('Không gửi được tin nhắn. Vui lòng thử lại.');
      }
    }

    function appendMessage(message) {
      state.messages.push(message);
      if (state.messages.length > 200) state.messages.shift();
      if (state.selectedTab === 'chat') {
        renderMessages();
      } else if (message.identity !== localId) {
        state.unread += 1;
        renderUnread();
      }
    }

    function renderUnread() {
      const badge = root.querySelector('[data-unread-badge]');
      badge.textContent = String(state.unread);
      badge.hidden = state.unread < 1;
    }

    function decodeData(payload) {
      try {
        return JSON.parse(new TextDecoder().decode(payload));
      } catch {
        return null;
      }
    }

    function handleData(payload, participant) {
      const message = decodeData(payload);
      if (!message || !participant) return;
      const id = participant.identity || participant.sid;
      const name = participant.name || message.name || participant.identity || 'Người tham gia';
      if (message.type === 'presence') {
        state.profiles.set(id, { name, role: message.role, avatar: message.avatar || '' });
        renderScene();
      } else if (message.type === 'presence_request') {
        publish({ type: 'presence', role: options.role, name: profileName, avatar: options.avatarUrl || '' }).catch(() => {});
      } else if (message.type === 'chat' && typeof message.text === 'string') {
        appendMessage({ identity: id, name, text: message.text.slice(0, 300), time: formatTime(new Date()) });
      } else if (message.type === 'hand' && typeof message.raised === 'boolean') {
        if (message.raised) {
          state.raisedHands.set(id, name);
          showToast(`${name} đã giơ tay`);
        } else {
          state.raisedHands.delete(id);
        }
        renderScene();
      }
    }

    function openTab(tab) {
      state.selectedTab = tab;
      panel.hidden = false;
      panelTabs.forEach((button) => {
        const active = button.dataset.tab === tab;
        button.classList.toggle('is-active', active);
        button.setAttribute('aria-selected', String(active));
      });
      if (tab === 'people') renderPeoplePanel();
      if (tab === 'chat') {
        state.unread = 0;
        renderUnread();
        renderMessages();
        requestAnimationFrame(() => panelContent.querySelector('[name="message"]')?.focus());
      }
      if (tab === 'materials') {
        if (!materialPoll) materialPoll = setInterval(loadMaterials, 15000);
        renderMaterials();
        loadMaterials();
      }
    }

    async function toggleMicrophone() {
      const enabled = localParticipant.isMicrophoneEnabled === true;
      try {
        await localParticipant.setMicrophoneEnabled(!enabled);
        state.mediaNotice = '';
      } catch (error) {
        state.mediaNotice = errorMessage(error);
      }
      renderScene();
    }

    async function toggleCamera() {
      const enabled = localParticipant.isCameraEnabled === true;
      try {
        await localParticipant.setCameraEnabled(!enabled);
        state.mediaNotice = '';
      } catch (error) {
        state.mediaNotice = errorMessage(error);
      }
      renderScene();
    }

    async function toggleScreenShare() {
      if (options.role !== 'teacher') return;
      const enabled = hasScreenShare(localParticipant);
      try {
        await localParticipant.setScreenShareEnabled(!enabled);
      } catch (error) {
        showToast('Không thể chia sẻ màn hình. Hãy kiểm tra quyền của trình duyệt.');
      }
      renderScene();
    }

    async function toggleHand() {
      const raised = !state.raisedHands.has(localId);
      try {
        await publish({ type: 'hand', raised });
        if (raised) {
          state.raisedHands.set(localId, profileName);
          showToast('Bạn đã giơ tay');
        } else {
          state.raisedHands.delete(localId);
          showToast('Đã hạ tay xuống');
        }
        renderScene();
      } catch (error) {
        showToast('Không gửi được trạng thái giơ tay. Vui lòng thử lại.');
      }
    }

    function leave() {
      if (options.onExit) options.onExit();
    }

    root.addEventListener('click', (event) => {
      const action = event.target.closest('[data-action]')?.dataset.action;
      if (action === 'mic') toggleMicrophone();
      else if (action === 'camera') toggleCamera();
      else if (action === 'share') toggleScreenShare();
      else if (action === 'hand') toggleHand();
      else if (action === 'leave') leave();
      const tab = event.target.closest('[data-open-tab]')?.dataset.openTab;
      if (tab) openTab(tab);
      if (event.target.closest('[data-close-panel]')) {
        panel.hidden = true;
        state.selectedTab = null;
      }
      const panelTab = event.target.closest('[data-tab]')?.dataset.tab;
      if (panelTab) openTab(panelTab);
    });

    root.closest('.teacher-live')?.querySelectorAll('[data-live-materials]').forEach((button) => {
      button.addEventListener('click', () => openTab('materials'));
    });

    function updateClock() {
      root.querySelector('[data-clock]').textContent = formatTime(new Date());
    }
    updateClock();
    const clockTimer = setInterval(updateClock, 30000);
    renderScene();

    const Events = LK.RoomEvent || {};
    room
      .on(Events.TrackSubscribed, () => renderScene())
      .on(Events.TrackUnsubscribed, () => renderScene())
      .on(Events.TrackPublished, () => renderScene())
      .on(Events.TrackUnpublished, () => renderScene())
      .on(Events.LocalTrackPublished, () => renderScene())
      .on(Events.LocalTrackUnpublished, () => renderScene())
      .on(Events.TrackMuted, () => renderScene())
      .on(Events.TrackUnmuted, () => renderScene())
      .on(Events.ParticipantConnected, (participant) => {
        const id = participant.identity || participant.sid;
        state.profiles.set(id, { name: participant.name || id, role: '', avatar: '' });
        renderScene();
      })
      .on(Events.ParticipantDisconnected, (participant) => {
        const id = participant.identity || participant.sid;
        state.profiles.delete(id);
        state.raisedHands.delete(id);
        renderScene();
      })
      .on(Events.ActiveSpeakersChanged, (speakers) => {
        state.activeSpeakers = new Set(speakers.map((participant) => participant.identity || participant.sid));
        renderScene();
      })
      .on(Events.DataReceived, (payload, participant) => handleData(payload, participant))
      .on(Events.Disconnected, () => {
        setStatus('');
        if (!state.closed && options.onDisconnected) options.onDisconnected();
      });

    try {
      setStatus('Đang kết nối…');
      await room.connect(wsUrl, options.token);
      setStatus('');
      loadMaterials();
      materialPoll = setInterval(loadMaterials, 15000);
      await publish({ type: 'presence', role: options.role, name: profileName, avatar: options.avatarUrl || '' }).catch(() => {});
      await publish({ type: 'presence_request' }).catch(() => {});
      renderScene();
      try {
        await localParticipant.setMicrophoneEnabled(true);
      } catch (error) {
        state.mediaNotice = errorMessage(error);
      }
      try {
        await localParticipant.setCameraEnabled(true);
      } catch (error) {
        state.mediaNotice = state.mediaNotice || errorMessage(error);
      }
      renderScene();
    } catch (error) {
      state.closed = true;
      setStatus('');
      clearInterval(clockTimer);
      clearInterval(materialPoll);
      room.disconnect();
      throw error;
    }

    return {
      room,
      disconnect() {
        if (state.closed) return;
        state.closed = true;
        clearInterval(clockTimer);
        clearInterval(materialPoll);
        clearTimeout(toastTimer);
        uploadRequests.forEach((xhr) => xhr.abort());
        room.disconnect();
        root.innerHTML = '';
        root.hidden = true;
      },
    };
  }

  return { connect };
})();
