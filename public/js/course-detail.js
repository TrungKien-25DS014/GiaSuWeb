(function () {

  const cfg = window.GS_PAGE || {};
  const enrollmentId = cfg.enrollmentId; // do StudentController@courseShow truyền (đã kiểm tra quyền sở hữu)
  const loadingMsg = document.getElementById('loading-msg');
  const loadError = document.getElementById('load-error');
  const root = document.getElementById('course-detail-root');
  const esc = GsUi.escapeHtml;

  if (!enrollmentId) {
    loadingMsg.textContent = 'Thiếu mã ghi danh (enrollment_id). Hãy vào từ trang "Khóa học của tôi".';
    return;
  }

  const STATUS_BADGE = {
    pending_confirmation: ['badge--warning', 'Chờ gia sư xác nhận'],
    active: ['badge--success', 'Đang học'],
    completed: ['badge--success', 'Hoàn tất'],
    rejected: ['badge--danger', 'Bị từ chối'],
    abandoned: ['badge--warning', 'Nghỉ ngang'],
    cancelled: ['badge--danger', 'Đã hủy'],
  };

  // Trạng thái buổi học: nhãn chữ + class (không chỉ dựa vào màu)
  const SESSION_LABEL = { upcoming: 'Chưa diễn ra', live: 'Đang diễn ra', completed: 'Hoàn tất', missed: 'Bỏ lỡ', cancelled: 'Đã hủy' };
  const SESSION_CHIP = { live: 'cd-chip--live', completed: 'cd-chip--done', missed: 'cd-chip--missed', cancelled: 'cd-chip--cancelled', upcoming: '' };
  const RATING_LABELS = ['Rất tệ', 'Chưa tốt', 'Bình thường', 'Tốt', 'Tuyệt vời'];

  let enrollment = null;
  let countdownTimer = null;

  // Cho bản API cũ (chưa có display_status): suy ra từ trường sẵn có
  function statusOf(s) {
    if (s.display_status) return s.display_status;
    if (s.is_live_now) return 'live';
    if (s.status === 'scheduled') return 'upcoming';
    return s.status;
  }
  const sortedSessions = () => ((enrollment.course && enrollment.course.sessions) || []).slice()
    .sort((a, b) => new Date(a.scheduled_at) - new Date(b.scheduled_at) || a.session_no - b.session_no);
  const sessionName = (s) => `Buổi ${s.session_no}${s.title && s.title !== 'Buổi ' + s.session_no ? ': ' + s.title : ''}`;
  const endIso = (s) => s.ends_at || new Date(new Date(s.scheduled_at).getTime() + 120 * 60000).toISOString();
  const estimated = (s) => (s.duration_estimated === undefined ? s.status !== 'completed' : s.duration_estimated);
  const safeUrl = (u) => (/^https?:\/\//i.test(String(u || '')) ? u : '#');

  loadEnrollment();
  document.getElementById('btn-retry-load').addEventListener('click', loadEnrollment);

  function loadEnrollment() {
    loadError.hidden = true;
    loadingMsg.hidden = false;
    loadingMsg.textContent = 'Đang tải khóa học…';
    GsApi.get(`/enrollments/${enrollmentId}`)
      .then((data) => {
        enrollment = data;
        loadingMsg.hidden = true;
        root.hidden = false;
        // Mỗi khối render độc lập: lỗi ở một khối không được làm mất các khối còn lại
        [renderHeader, renderAccessBanner, renderNextSession, renderSessions, renderMaterials, renderRatingForm].forEach((fn) => {
          try { fn(); } catch (e) { if (window.console) console.error(`[course-detail] ${fn.name}`, e); }
        });
      })
      .catch((err) => {
        loadingMsg.hidden = true;
        document.getElementById('load-error-text').textContent = 'Không tải được khóa học: ' + GsUi.firstErrorMessage(err);
        loadError.hidden = false;
      });
  }

  function renderHeader() {
    const course = enrollment.course || {};
    const teacher = course.teacher || {};
    const tUser = teacher.user || {};
    const sessions = course.sessions || [];
    const done = sessions.filter((s) => s.status === 'completed').length;
    const progress = sessions.length ? Math.round((done / sessions.length) * 100) : 0;
    const teacherName = tUser.full_name || 'Gia sư';
    const teacherInitial = teacherName.trim().split(/\s+/).pop() || 'G';
    const initials = Array.from(teacherInitial).slice(0, 1).join('').toUpperCase();
    const avatarUrl = tUser.avatar_url ? safeUrl(tUser.avatar_url) : '';
    const avatar = `<span class="student-course-detail__avatar student-course-detail__avatar--initial" aria-hidden="true">${esc(initials)}${avatarUrl && avatarUrl !== '#'
      ? `<img src="${esc(avatarUrl)}" alt="" loading="lazy" onerror="this.remove()">`
      : ''}</span>`;

    document.title = `${course.subject || 'Khóa học'} | GiaSuKetNoi`;
    document.getElementById('breadcrumb-current').textContent = course.subject || '';
    document.getElementById('course-title').textContent = course.subject || '';
    document.getElementById('course-subdesc').innerHTML = `
      <span class="student-course-detail__meta-item student-course-detail__teacher-chip">${avatar}<span>Gia sư: <strong>${esc(teacherName)}</strong></span></span>
      <span class="student-course-detail__meta-item student-course-detail__progress-chip">
        <span>Đã học</span><strong>${done}/${sessions.length}</strong><span>buổi livestream</span>
        <span class="student-course-detail__progress" role="progressbar" aria-label="Tiến độ buổi học" aria-valuemin="0" aria-valuemax="100" aria-valuenow="${progress}"><i style="width:${progress}%"></i></span>
      </span>`;

    const [cls, text] = STATUS_BADGE[enrollment.status] || ['badge--info', enrollment.status];
    const badge = document.getElementById('course-status-badge');
    badge.className = 'badge ' + cls;
    badge.textContent = text;
  }

  // Giải thích rõ vì sao chưa có quyền + việc tiếp theo cần làm (R1.3)
  function renderAccessBanner() {
    const box = document.getElementById('access-banner');
    const st = enrollment.status;
    const coursesLink = `<div class="cd-banner__actions"><a class="btn btn--secondary btn--sm" href="${esc(cfg.coursesUrl || '#')}">Xem khóa học khác</a></div>`;
    let html = '';
    if (st === 'pending_confirmation') {
      html = `<div class="cd-banner cd-banner--warning" role="status"><div><p class="cd-banner__title">Đang chờ gia sư xác nhận</p>
        <p>Sau khi gia sư xác nhận, tài liệu và phòng live sẽ mở cho bạn. Trong lúc chờ, bạn vẫn xem được lịch buổi học bên dưới.</p></div></div>`;
    } else if (st === 'rejected') {
      html = `<div class="cd-banner cd-banner--danger" role="status"><div><p class="cd-banner__title">Gia sư đã từ chối đăng ký này</p>
        <p>Bạn có thể đăng ký khóa học khác phù hợp với mình.</p>${coursesLink}</div></div>`;
    } else if (st === 'cancelled') {
      html = `<div class="cd-banner cd-banner--danger" role="status"><div><p class="cd-banner__title">Đăng ký này đã bị hủy</p>
        <p>Bạn có thể đăng ký lại hoặc chọn khóa học khác.</p>${coursesLink}</div></div>`;
    } else if (st === 'abandoned') {
      const until = enrollment.material_access_expires_at;
      html = enrollment.can_view_materials
        ? `<div class="cd-banner cd-banner--warning" role="status"><div><p class="cd-banner__title">Khóa học đã dừng (nghỉ ngang)</p>
            <p>Bạn vẫn xem được tài liệu${until ? ' đến ' + esc(GsTime.dateLong(until)) : ' trong thời gian ân hạn'}.</p></div></div>`
        : `<div class="cd-banner cd-banner--warning" role="status"><div><p class="cd-banner__title">Đã hết thời hạn xem tài liệu</p>
            <p>Khóa học này đã dừng và thời gian ân hạn đã kết thúc.</p>${coursesLink}</div></div>`;
    }
    box.innerHTML = html;
  }

  // ---------------------------------------------------------------- Buổi tiếp theo / đang live
  function renderNextSession() {
    const block = document.getElementById('next-session-block');
    const sessions = sortedSessions();
    const live = sessions.find((s) => statusOf(s) === 'live');
    const next = sessions.find((s) => statusOf(s) === 'upcoming');
    const active = enrollment.status === 'active';
    block.className = 'cd-next student-course-detail__hero';

    if (countdownTimer) { clearInterval(countdownTimer); countdownTimer = null; }

    if (live) {
      block.classList.add('cd-next--live');
      block.innerHTML = `
        <p class="cd-next__eyebrow"><span class="cd-chip cd-chip--live"><span class="cd-pulse" aria-hidden="true"></span>Đang diễn ra</span></p>
        <h2 class="cd-next__title">${esc(sessionName(live))}</h2>
        <p class="cd-next__when">${esc(GsTime.dateLong(live.scheduled_at))} · ${esc(GsTime.range(live.scheduled_at, endIso(live)))}</p>
        <p class="cd-next__sub">${active ? 'Buổi live đang mở. Bấm để vào phòng học trực tiếp (2 chiều, có thể bật mic/cam).' : 'Buổi live đang mở, nhưng chỉ học sinh đang học của khóa mới vào được phòng.'}</p>
        ${active ? '<div class="cd-next__actions"><button type="button" class="btn btn--primary" id="btn-join-live">Vào phòng live</button></div>' : ''}`;
      const btn = document.getElementById('btn-join-live');
      if (btn) btn.addEventListener('click', () => joinLive(live.id));
      return;
    }

    if (next) {
      const cd = GsTime.countdown(next.scheduled_at);
      block.innerHTML = `
        <p class="cd-next__eyebrow">Buổi tiếp theo
          <span class="cd-chip ${cd && cd.today ? 'cd-chip--today' : 'cd-chip--soft'}" id="next-countdown">${esc(cd ? cd.text : 'Sắp diễn ra')}</span></p>
        <h2 class="cd-next__title">${esc(sessionName(next))}</h2>
        <p class="cd-next__when">${esc(GsTime.dateLong(next.scheduled_at))} · ${esc(GsTime.range(next.scheduled_at, endIso(next)))}</p>
        <p class="cd-next__sub">${estimated(next) ? `Thời lượng dự kiến ${esc(next.display_minutes || 120)} phút. ` : ''}${active
          ? 'Nút vào phòng live sẽ xuất hiện ở đây khi gia sư mở buổi học.'
          : (enrollment.status === 'pending_confirmation' ? 'Bạn sẽ vào được phòng live sau khi gia sư xác nhận đăng ký.' : '')}</p>`;
      if (active) {
        block.insertAdjacentHTML('beforeend', '<div class="cd-next__actions"><button type="button" class="btn btn--primary" disabled>Chờ gia sư mở phòng</button></div>');
      }
      countdownTimer = setInterval(() => {
        const el = document.getElementById('next-countdown');
        const c = GsTime.countdown(next.scheduled_at);
        if (!el) return;
        if (!c) { renderNextSession(); return; }
        el.textContent = c.text;
      }, 60000);
      return;
    }

    const total = sessions.length;
    block.innerHTML = total
      ? `<p class="cd-next__eyebrow">Buổi tiếp theo</p><h2 class="cd-next__title">Chưa có buổi sắp tới</h2>
         <p class="cd-next__sub">Các buổi của khóa này đã diễn ra hoặc đã kết thúc. Bạn có thể xem lại ở danh sách bên cạnh nếu có bản ghi.</p>`
      : `<p class="cd-next__eyebrow">Buổi tiếp theo</p><h2 class="cd-next__title">Chưa có lịch livestream</h2>
         <p class="cd-next__sub">Khóa này chưa có buổi livestream nào được lên lịch. Khi gia sư thêm lịch, bạn sẽ thấy ở đây.</p>`;
  }

  let studentLiveRoom = null;
  let activeLiveSession = null;
  let leavingStudentRoom = false;
  let replacingStudentRoom = false;
  const studentLivePage = document.getElementById('student-live-page');
  const studentLiveRoomContainer = studentLivePage?.querySelector('[data-live-room]');
  const studentLiveError = studentLivePage?.querySelector('[data-live-error]');
  const studentLiveErrorMessage = studentLivePage?.querySelector('[data-live-error-message]');
  const studentLiveRetry = studentLivePage?.querySelector('[data-live-retry]');

  async function joinLive(sessionId) {
    const btn = document.getElementById('btn-join-live');
    activeLiveSession = sortedSessions().find((session) => String(session.id) === String(sessionId));
    if (!activeLiveSession || !studentLivePage || !studentLiveRoomContainer) {
      GsUi.showToast('Không tìm thấy thông tin buổi live.');
      return;
    }

    replacingStudentRoom = true;
    studentLiveRoom?.disconnect();
    studentLiveRoom = null;
    replacingStudentRoom = false;
    leavingStudentRoom = false;
    root.hidden = true;
    studentLivePage.hidden = false;
    document.getElementById('page-container').classList.add('is-live-room');
    document.querySelector('.main-content')?.classList.add('main-content--live');
    studentLiveError.hidden = true;
    studentLiveRetry.hidden = true;
    studentLiveRoomContainer.hidden = false;
    studentLiveRoomContainer.innerHTML = '<p class="teacher-live__preparing" role="status">Đang kết nối…</p>';
    window.scrollTo(0, 0);

    const course = enrollment.course || {};
    const scheduledAt = new Date(activeLiveSession.scheduled_at);
    const scheduledTime = new Intl.DateTimeFormat('vi-VN', { hour: '2-digit', minute: '2-digit' }).format(scheduledAt);
    const scheduledDate = new Intl.DateTimeFormat('vi-VN', {
      weekday: 'long', day: '2-digit', month: '2-digit', year: 'numeric',
    }).format(scheduledAt);
    studentLivePage.querySelector('[data-live-session-title]').textContent = sessionName(activeLiveSession);
    studentLivePage.querySelector('[data-live-session-details]').textContent =
      `${course.subject || ''} · ${scheduledTime} · ${scheduledDate}`;

    GsUi.setLoading(btn, true, 'Đang kết nối…');
    try {
      const res = await GsApi.post(`/course-sessions/${sessionId}/join`);
      studentLiveRoom = await window.GsLiveRoom.connect({
        host: res.livekit_host,
        token: res.livekit_token,
        container: studentLiveRoomContainer,
        role: 'student',
        sessionId,
        courseName: course.subject || '',
        sessionName: sessionName(activeLiveSession),
        userName: cfg.userName,
        avatarUrl: cfg.avatarUrl,
        onDisconnected: () => {
          if (leavingStudentRoom || replacingStudentRoom) return;
          studentLiveRoom?.disconnect();
          studentLiveRoom = null;
          showStudentLiveError(new Error('Kết nối phòng live bị gián đoạn.'), true);
        },
        onExit: leaveStudentRoom,
      });
    } catch (err) {
      showStudentLiveError(err, true);
    } finally {
      GsUi.setLoading(btn, false);
    }
  }

  function showStudentLiveError(error, canRetry) {
    studentLiveErrorMessage.textContent = GsUi.firstErrorMessage(error);
    studentLiveError.hidden = false;
    studentLiveRetry.hidden = !canRetry;
    studentLiveRoomContainer.hidden = false;
    studentLiveRoomContainer.innerHTML = '';
  }

  function leaveStudentRoom() {
    leavingStudentRoom = true;
    studentLiveRoom?.disconnect();
    studentLiveRoom = null;
    studentLivePage.hidden = true;
    studentLiveError.hidden = true;
    document.getElementById('page-container').classList.remove('is-live-room');
    document.querySelector('.main-content')?.classList.remove('main-content--live');
    root.hidden = false;
  }

  studentLiveRetry?.addEventListener('click', () => {
    if (activeLiveSession) joinLive(activeLiveSession.id);
  });
  window.addEventListener('beforeunload', () => { studentLiveRoom?.disconnect(); });

  function viewRecording(sessionId) {
    GsApi.get(`/course-sessions/${sessionId}/recording`)
      .then((res) => window.open(res.recording_url, '_blank', 'noopener'))
      .catch((err) => alert(GsUi.firstErrorMessage(err)));
  }

  // ---------------------------------------------------------------- Lịch buổi livestream (timeline)
  function renderSessions() {
    const sessions = sortedSessions();
    const list = document.getElementById('sessions-timeline');
    const summary = document.getElementById('sessions-summary');

    if (!sessions.length) {
      summary.textContent = '';
      list.innerHTML = '<li class="text-sm text-secondary">Khóa này chưa có lịch livestream. Khi gia sư thêm lịch, bạn sẽ thấy ở đây.</li>';
      return;
    }

    const done = sessions.filter((s) => statusOf(s) === 'completed').length;
    summary.textContent = `${sessions.length} buổi · ${done} hoàn tất`;
    const nextId = (sessions.find((s) => statusOf(s) === 'upcoming') || {}).id;

    list.innerHTML = sessions.map((s) => {
      const st = statusOf(s);
      const cd = st === 'upcoming' ? GsTime.countdown(s.scheduled_at) : null;
      const today = cd && cd.today;
      const statusClass = ({ live: 'live', completed: 'done', missed: 'missed', cancelled: 'cancelled', upcoming: 'up' })[st] || 'up';
      return `
        <li class="timeline__item student-course-session${s.id === nextId ? ' timeline__item--next' : ''}">
          <span class="student-course-session__dot student-course-session__dot--${statusClass}" aria-hidden="true"></span>
          <div class="student-course-session__body">
            <p class="timeline__title">${esc(sessionName(s))}</p>
            <div class="cd-sess__row student-course-session__badges">
              <span class="cd-chip ${SESSION_CHIP[st] || ''}">${esc(SESSION_LABEL[st] || st)}</span>
              ${today ? '<span class="cd-chip cd-chip--today">Hôm nay</span>' : ''}
              ${s.id === nextId && !today ? '<span class="cd-chip cd-chip--soft">Tiếp theo</span>' : ''}
            </div>
            <time class="timeline__time" datetime="${esc(s.scheduled_at)}">${esc(GsTime.dateLong(s.scheduled_at))} · ${esc(GsTime.range(s.scheduled_at, endIso(s)))}</time>
            <p class="cd-sess__meta">${esc(s.display_minutes || '')} phút${estimated(s) ? ' (dự kiến)' : ''}</p>
            ${st === 'completed' ? (s.has_recording
              ? `<button type="button" class="btn btn--secondary btn--sm mt-2" data-view-recording="${esc(s.id)}" aria-label="Xem lại ${esc(sessionName(s))}">Xem lại</button>`
              : '<p class="cd-sess__meta">Chưa có bản ghi</p>') : ''}
          </div>
        </li>`;
    }).join('');

    list.querySelectorAll('[data-view-recording]').forEach((btn) => {
      btn.addEventListener('click', () => viewRecording(btn.dataset.viewRecording));
    });
  }

  // ---------------------------------------------------------------- Tài liệu
  function materialsLockedHtml() {
    const st = enrollment.status;
    let title = 'Chưa có quyền xem tài liệu';
    let body = 'Bạn chưa có quyền xem tài liệu của khóa này ở trạng thái hiện tại.';
    if (st === 'pending_confirmation') { title = 'Tài liệu sẽ mở sau khi gia sư xác nhận'; body = 'Gia sư đang xem đăng ký của bạn. Khi được xác nhận, tài liệu sẽ xuất hiện ở đây.'; }
    else if (st === 'abandoned') { title = 'Đã hết thời hạn xem tài liệu'; body = 'Khóa học đã dừng và thời gian ân hạn xem tài liệu đã kết thúc.'; }
    else if (st === 'rejected' || st === 'cancelled') { title = 'Đăng ký này không có tài liệu'; body = 'Đăng ký đã bị từ chối hoặc hủy nên không có quyền xem tài liệu.'; }
    return `<li class="material-item__empty"><strong>${esc(title)}</strong>${esc(body)}</li>`;
  }

  function materialHtml(m) {
    const isVideo = m.type === 'video';
    const name = m.title || m.original_name || (isVideo ? 'Video bài giảng' : 'Tài liệu');
    const actionLabel = m.downloadable ? 'Tải xuống' : 'Xem';
    const posted = m.created_at ? `Đăng ${esc(GsTime.date(m.created_at))}` : '';
    const icon = isVideo
      ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="6" width="13" height="12" rx="2"></rect><path d="m16 10 5-3v10l-5-3"></path></svg>'
      : '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"></path><path d="M14 3v5h5M9 13h6M9 17h6"></path></svg>';
    const actionIcon = m.downloadable
      ? '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 4v11m0 0 5-5m-5 5-5-5M5 20h14"></path></svg>'
      : '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"></path></svg>';
    return `
      <li class="material-item">
        <span class="material-item__icon${isVideo ? ' material-item__icon--video' : ''}" aria-hidden="true">${icon}</span>
        <div class="material-item__body">
          <p class="material-item__name" title="${esc(name)}">${esc(name)}</p>
          <div class="material-item__tags">
            <span class="cd-chip">${isVideo ? 'Video' : 'Tài liệu'}</span>
            <span class="cd-chip ${m.downloadable ? 'cd-chip--done' : 'cd-chip--soft'}">${m.downloadable ? 'Tải được' : 'Chỉ xem trực tuyến'}</span>
            ${posted ? `<span class="material-item__meta">${posted}</span>` : ''}
          </div>
        </div>
        <a href="${esc(safeUrl(m.url))}" target="_blank" rel="noopener" class="btn btn--secondary btn--sm" aria-label="${esc(actionLabel)}: ${esc(name)}">${actionIcon}${actionLabel}</a>
      </li>`;
  }

  function renderMaterials() {
    const list = document.getElementById('materials-list');
    const countEl = document.getElementById('materials-count');
    const note = document.getElementById('materials-note');
    countEl.textContent = '';
    note.hidden = true;

    if (!enrollment.can_view_materials) {
      list.innerHTML = materialsLockedHtml();
      return;
    }

    list.innerHTML = '<li class="cd-skel" aria-hidden="true"></li><li class="cd-skel" aria-hidden="true"></li><li class="sr-only" role="status">Đang tải tài liệu…</li>';

    GsApi.get(`/enrollments/${enrollmentId}/materials`)
      .then((materials) => {
        if (!materials.length) {
          list.innerHTML = '<li class="material-item__empty"><strong>Gia sư chưa đăng tài liệu nào</strong>Khi có tài liệu hoặc video bài giảng mới, bạn sẽ thấy ở đây.</li>';
          return;
        }
        countEl.textContent = `(${materials.length})`;
        note.hidden = false;
        list.innerHTML = materials.map(materialHtml).join('');
      })
      .catch((err) => {
        list.innerHTML = `<li class="material-item__empty" role="alert"><strong>Không tải được tài liệu</strong>${esc(GsUi.firstErrorMessage(err))}
          <div class="mt-2"><button type="button" class="btn btn--secondary btn--sm" id="btn-retry-materials">Thử lại</button></div></li>`;
        document.getElementById('btn-retry-materials').addEventListener('click', renderMaterials);
      });
  }

  function renderRatingForm() {
    const block = document.getElementById('rating-block');
    if (!['active', 'completed', 'abandoned'].includes(enrollment.status)) {
      block.innerHTML = '';
      return;
    }
    block.innerHTML = `
      <h2 class="section__title mt-6">Đánh giá gia sư</h2>
      <article class="card mt-4">
        <div class="card__body" id="rating-alert-zone">
          <fieldset class="form-group">
            <legend class="form-label">Bạn thấy khóa học này thế nào?</legend>
            <div class="rating rating--input student-course-detail__rating-stars mt-2" id="rating-stars" role="radiogroup" aria-label="Chọn số sao đánh giá">
              ${[1, 2, 3, 4, 5].map((n) => `
                <label class="rating__star-label">
                  <input type="radio" name="rating-score" value="${n}" class="sr-only" aria-label="${n} sao">
                  <span class="rating__star" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="M12 2.5l2.9 6.1 6.6.8-4.9 4.6 1.3 6.6L12 17.3 6.1 20.6l1.3-6.6L2.5 9.4l6.6-.8z"></path></svg></span>
                </label>`).join('')}
              <span class="student-course-detail__rating-label" id="rating-label" aria-live="polite">Chọn số sao</span>
            </div>
          </fieldset>
          <div class="form-group mt-4">
            <label class="form-label" for="rating-comment">Nhận xét <span class="form-label__optional">(không bắt buộc)</span></label>
            <textarea id="rating-comment" class="form-textarea" maxlength="2000" placeholder="Chia sẻ thêm nhận xét của bạn"></textarea>
          </div>
          <div class="student-course-detail__rating-footer">
            <span class="text-sm text-secondary" id="rating-comment-count" aria-live="polite">0/2000</span>
            <button class="btn btn--primary" id="btn-submit-rating" disabled>Gửi đánh giá</button>
          </div>
        </div>
      </article>`;

    const ratingStars = document.getElementById('rating-stars');
    const ratingInputs = Array.from(ratingStars.querySelectorAll('input[name="rating-score"]'));
    const paintRating = (score) => {
      ratingStars.querySelectorAll('.rating__star').forEach((star, idx) => {
        star.classList.toggle('rating__star--filled', idx < score);
      });
      document.getElementById('rating-label').textContent = score ? RATING_LABELS[score - 1] : 'Chọn số sao';
    };

    ratingStars.querySelectorAll('.rating__star-label').forEach((label, index) => {
      label.addEventListener('mouseenter', () => paintRating(index + 1));
    });
    ratingStars.addEventListener('mouseleave', () => {
      const selected = ratingStars.querySelector('input[name="rating-score"]:checked');
      paintRating(selected ? Number(selected.value) : 0);
    });
    ratingStars.addEventListener('focusout', (event) => {
      if (ratingStars.contains(event.relatedTarget)) return;
      const selected = ratingStars.querySelector('input[name="rating-score"]:checked');
      paintRating(selected ? Number(selected.value) : 0);
    });

    ratingInputs.forEach((input) => {
      input.addEventListener('change', () => {
        const score = Number(input.value);
        paintRating(score);
        document.getElementById('btn-submit-rating').disabled = false;
      });
      input.addEventListener('focus', () => paintRating(Number(input.value)));
    });

    document.getElementById('rating-comment').addEventListener('input', (event) => {
      document.getElementById('rating-comment-count').textContent = `${event.target.value.length}/2000`;
    });

    document.getElementById('btn-submit-rating').addEventListener('click', async () => {
      const selectedRating = document.querySelector('#rating-stars input[name="rating-score"]:checked');
      if (!selectedRating) return;
      const stars = Number(selectedRating.value);
      const comment = document.getElementById('rating-comment').value.trim();
      const btn = document.getElementById('btn-submit-rating');
      const zone = document.getElementById('rating-alert-zone');
      GsUi.setLoading(btn, true, 'Đang gửi…');
      try {
        await GsApi.post('/teacher-ratings', { enrollment_id: enrollmentId, stars, comment: comment || null });
        GsUi.showAlert(zone, 'Đã gửi đánh giá, cảm ơn bạn!', 'success');
      } catch (err) {
        GsUi.showAlert(zone, GsUi.firstErrorMessage(err));
      } finally {
        GsUi.setLoading(btn, false);
        btn.disabled = !document.querySelector('#rating-stars input[name="rating-score"]:checked');
      }
    });
  }
})();
