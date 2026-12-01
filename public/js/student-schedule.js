// Thời khóa biểu học sinh (R3): lưới tuần (desktop) + danh sách theo ngày (mobile), chuyển tuần không tải lại trang.
// Dữ liệu lần đầu do server nhúng trong #schedule-data; các tuần khác lấy từ GET /api/my-schedule?week=YYYY-MM-DD.
// Không thêm thư viện lịch ngoài. Mọi chuỗi động đều đi qua GsUi.escapeHtml.
(function () {
  'use strict';

  const esc = GsUi.escapeHtml;
  const cfg = window.GS_PAGE || {};
  const $ = (id) => document.getElementById(id);

  const body = $('sched-body');
  const nextBox = $('sched-next');
  const label = $('sched-label');
  const errBox = $('sched-error');
  const toolbar = $('sched-toolbar');
  const modal = $('sched-modal');

  const DEFAULT_START_H = 7;
  const DEFAULT_END_H = 22;

  let data = JSON.parse($('schedule-data').textContent);
  let seq = 0; // chống race khi bấm chuyển tuần liên tiếp: chỉ nhận kết quả của lần bấm cuối
  let lastTrigger = null;
  let countdownTimer = null;

  const STATUS_CLASS = { upcoming: 'upcoming', live: 'live', completed: 'completed', missed: 'missed', cancelled: 'cancelled' };

  const sessionName = (s) => `Buổi ${s.session_no}${s.title && s.title !== 'Buổi ' + s.session_no ? ': ' + s.title : ''}`;
  const evClass = (s) => `sch-ev sch-ev--${STATUS_CLASS[s.status] || 'upcoming'}${s.pending ? ' sch-ev--pending' : ''}${s.conflict ? ' sch-ev--conflict' : ''}`;
  const statusText = (s) => (s.pending ? 'Chờ gia sư xác nhận' : s.status_label);
  const ariaFor = (s) => `${s.subject || 'Buổi học'}, ${sessionName(s)}, ${GsTime.dateLong(s.start)}, ${s.start_time} đến ${s.end_time}, ${statusText(s)}${s.conflict ? ', trùng lịch' : ''}`;

  // ------------------------------------------------------------------ Tải dữ liệu một tuần
  async function loadWeek(weekKey, { push = true } = {}) {
    const mine = ++seq;
    body.setAttribute('aria-busy', 'true');
    body.classList.add('is-loading');
    errBox.hidden = true;
    try {
      const res = await GsApi.get('/my-schedule', { week: weekKey });
      if (mine !== seq) return; // đã có lần bấm mới hơn
      data = res;
      if (push) history.pushState({ week: res.week_start }, '', `?week=${res.week_start}`);
      renderAll();
    } catch (err) {
      if (mine !== seq) return;
      $('sched-error-text').textContent = 'Không tải được thời khóa biểu: ' + GsUi.firstErrorMessage(err);
      errBox.hidden = false;
      errBox.dataset.week = weekKey;
    } finally {
      if (mine === seq) {
        body.setAttribute('aria-busy', 'false');
        body.classList.remove('is-loading');
      }
    }
  }

  $('sched-prev').addEventListener('click', () => loadWeek(data.prev_week));
  $('sched-nextweek').addEventListener('click', () => loadWeek(data.next_week));
  $('sched-today').addEventListener('click', () => loadWeek(GsTime.mondayOf(GsTime.todayKey())));
  $('sched-retry').addEventListener('click', () => loadWeek(errBox.dataset.week || data.week_start, { push: false }));
  window.addEventListener('popstate', () => {
    const w = new URLSearchParams(location.search).get('week');
    loadWeek(w || GsTime.mondayOf(GsTime.todayKey()), { push: false });
  });

  // ------------------------------------------------------------------ Render
  function renderAll() {
    renderLabel();
    renderNext();
    renderBody();
    toolbar.hidden = !data.has_enrollments;
  }

  function renderLabel() {
    const a = data.week_start; const b = data.week_end;
    label.textContent = `${GsTime.dayMonth(a + 'T12:00:00+07:00')} – ${GsTime.date(b + 'T12:00:00+07:00')}`;
    const isCurrent = a === GsTime.mondayOf(GsTime.todayKey());
    $('sched-today').disabled = isCurrent;
  }

  function renderNext() {
    if (!nextBox) return;
    if (countdownTimer) { clearInterval(countdownTimer); countdownTimer = null; }
    const n = data.next_session;

    if (!data.has_enrollments) { nextBox.hidden = true; nextBox.innerHTML = ''; return; }
    nextBox.hidden = false;

    if (!n) {
      nextBox.className = 'sched-next';
      nextBox.innerHTML = `<p class="sched-next__eyebrow">Buổi tiếp theo</p>
        <p class="sched-next__title">Chưa có buổi sắp tới</p>
        <p class="sched-next__sub">Khi gia sư thêm lịch hoặc gia sư xác nhận đăng ký của bạn, buổi học tiếp theo sẽ hiện ở đây.</p>`;
      return;
    }

    const live = n.status === 'live';
    const cd = live ? null : GsTime.countdown(n.start);
    nextBox.className = 'sched-next' + (live ? ' sched-next--live' : '');
    nextBox.innerHTML = `
      <div class="sched-next__main">
        <p class="sched-next__eyebrow">Buổi tiếp theo
          ${live ? '<span class="sch-chip sch-chip--live"><span class="sched-pulse" aria-hidden="true"></span>Đang diễn ra</span>'
            : `<span class="sch-chip ${cd && cd.today ? 'sch-chip--today' : 'sch-chip--soft'}" id="sched-countdown">${esc(cd ? cd.text : 'Sắp diễn ra')}</span>`}
        </p>
        <p class="sched-next__title">${esc(n.subject || '')} · ${esc(sessionName(n))}</p>
        <p class="sched-next__sub">${esc(GsTime.dateLong(n.start))} · ${esc(n.start_time)}–${esc(n.end_time)}${n.duration_estimated ? ' (dự kiến)' : ''}${n.teacher_name ? ' · Gia sư ' + esc(n.teacher_name) : ''}</p>
      </div>
      <div class="sched-next__actions">
        ${live && n.course_url ? `<a class="btn btn--primary" href="${esc(n.course_url)}">Vào phòng học</a>` : ''}
        <button type="button" class="btn btn--secondary" data-open-session="${esc(n.id)}" data-from="next">Chi tiết</button>
      </div>`;

    if (!live) {
      countdownTimer = setInterval(() => {
        const el = $('sched-countdown');
        const c = GsTime.countdown(n.start);
        if (!el) return;
        if (!c) { clearInterval(countdownTimer); countdownTimer = null; el.textContent = 'Sắp diễn ra'; return; }
        el.textContent = c.text;
      }, 60000);
    }
  }

  function weekDays() {
    const out = [];
    for (let i = 0; i < 7; i++) out.push(GsTime.addDays(data.week_start, i));
    return out;
  }

  function renderBody() {
    if (!data.has_enrollments) {
      body.innerHTML = `<div class="sched-empty"><p class="sched-empty__title">Bạn chưa đăng ký khóa học nào</p>
        <p>Đăng ký một khóa học để lịch livestream xuất hiện ở đây.</p>
        <a class="btn btn--primary" href="${esc(cfg.coursesUrl || '#')}">Xem danh sách khóa học</a></div>`;
      return;
    }

    const sessions = data.sessions || [];
    const empty = !sessions.length
      ? `<div class="sched-empty sched-empty--week"><p class="sched-empty__title">Tuần này không có buổi học</p>
          <p>Bạn có thể xem tuần khác bằng nút "Tuần trước" / "Tuần sau", hoặc tìm thêm khóa học.</p>
          <a class="btn btn--secondary" href="${esc(cfg.coursesUrl || '#')}">Xem danh sách khóa học</a></div>`
      : '';

    body.innerHTML = renderGrid(sessions) + renderAgenda(sessions) + empty;
    // Cuộn lưới tới giờ đầu tiên có buổi (hoặc giờ hiện tại) cho dễ nhìn
  }

  // ---- Lưới tuần (desktop)
  function layoutDay(events) {
    events.sort((a, b) => a.s - b.s || b.e - a.e);
    const clusters = [];
    let cur = null;
    events.forEach((ev) => {
      if (!cur || ev.s >= cur.end) { cur = { end: ev.e, items: [] }; clusters.push(cur); }
      cur.items.push(ev);
      cur.end = Math.max(cur.end, ev.e);
    });
    clusters.forEach((c) => {
      const lanes = [];
      c.items.forEach((ev) => {
        let i = lanes.findIndex((end) => end <= ev.s);
        if (i < 0) { i = lanes.length; lanes.push(0); }
        lanes[i] = ev.e;
        ev.lane = i;
      });
      c.items.forEach((ev) => { ev.lanes = lanes.length; });
    });
    return events;
  }

  function renderGrid(sessions) {
    const days = weekDays();
    const today = data.today;

    // Khoảng giờ hiển thị: mặc định 07:00–22:00, mở rộng nếu có buổi ngoài khoảng đó
    let startH = DEFAULT_START_H; let endH = DEFAULT_END_H;
    const byDay = {};
    sessions.forEach((s) => {
      const sMin = GsTime.minutesOfDay(s.start);
      const eMin = Math.min(sMin + (s.minutes || 60), 24 * 60);
      (byDay[s.day] = byDay[s.day] || []).push({ s: sMin, e: eMin, data: s });
      startH = Math.min(startH, Math.floor(sMin / 60));
      endH = Math.max(endH, Math.ceil(eMin / 60));
    });
    const hours = endH - startH;
    const total = hours * 60;

    const axis = Array.from({ length: hours }, (_, i) => `<div class="sch-axis__h"><span>${String(startH + i).padStart(2, '0')}:00</span></div>`).join('');

    const head = days.map((d, i) => {
      const iso = d + 'T12:00:00+07:00';
      const isToday = d === today;
      return `<div class="sch-head__day${isToday ? ' is-today' : ''}"${isToday ? ' aria-current="date"' : ''}>
        <span class="sch-head__wd">${GsTime.WEEKDAY_SHORT[(i + 1) % 7]}</span><span class="sch-head__d">${esc(GsTime.dayMonth(iso))}</span></div>`;
    }).join('');

    const cols = days.map((d) => {
      const evs = layoutDay(byDay[d] || []).map((ev) => {
        const s = ev.data;
        const top = ((ev.s - startH * 60) / total) * 100;
        const height = Math.max(((ev.e - ev.s) / total) * 100, 0);
        const w = 100 / ev.lanes;
        return `<button type="button" class="${evClass(s)}" data-open-session="${esc(s.id)}" aria-label="${esc(ariaFor(s))}"
          style="top:${top.toFixed(3)}%;height:${height.toFixed(3)}%;left:calc(${(ev.lane * w).toFixed(3)}% + 2px);width:calc(${w.toFixed(3)}% - 4px)">
          <span class="sch-ev__status">${s.status === 'live' ? '<span class="sched-pulse" aria-hidden="true"></span>' : ''}${esc(statusText(s))}</span>
          <span class="sch-ev__time">${esc(s.start_time)}–${esc(s.end_time)}</span>
          <span class="sch-ev__title">${esc(s.subject || '')}</span>
          <span class="sch-ev__meta">${esc(sessionName(s))}${s.teacher_name ? ' · ' + esc(s.teacher_name) : ''}</span>
          ${s.conflict ? '<span class="sch-ev__warn">⚠ Trùng lịch</span>' : ''}
        </button>`;
      }).join('');

      let now = '';
      if (d === today) {
        const m = GsTime.minutesOfDay(new Date());
        if (m >= startH * 60 && m <= endH * 60) now = `<span class="sch-now" style="top:${(((m - startH * 60) / total) * 100).toFixed(3)}%" aria-hidden="true"></span>`;
      }
      return `<div class="sch-col${d === today ? ' is-today' : ''}">${now}${evs}</div>`;
    }).join('');

    return `<div class="sch-grid-wrap" role="region" aria-label="Lưới thời khóa biểu theo tuần" tabindex="0">
      <div class="sch-grid" style="--sch-hours:${hours}">
        <div class="sch-corner" aria-hidden="true"></div>
        <div class="sch-head">${head}</div>
        <div class="sch-axis" aria-hidden="true">${axis}</div>
        <div class="sch-cols">${cols}</div>
      </div></div>`;
  }

  // ---- Danh sách theo ngày (mobile)
  function renderAgenda(sessions) {
    const days = weekDays();
    const by = {};
    sessions.forEach((s) => { (by[s.day] = by[s.day] || []).push(s); });

    const html = days.map((d, i) => {
      const list = by[d] || [];
      const isToday = d === data.today;
      if (!list.length && !isToday) return '';
      const iso = d + 'T12:00:00+07:00';
      const items = list.map((s) => `
        <li><button type="button" class="${evClass(s)} sch-ev--row" data-open-session="${esc(s.id)}" aria-label="${esc(ariaFor(s))}">
          <span class="sch-ev__time">${esc(s.start_time)}–${esc(s.end_time)}</span>
          <span class="sch-ev__main">
            <span class="sch-ev__status">${s.status === 'live' ? '<span class="sched-pulse" aria-hidden="true"></span>' : ''}${esc(statusText(s))}${s.conflict ? ' · <span class="sch-ev__warn">⚠ Trùng lịch</span>' : ''}</span>
            <span class="sch-ev__title">${esc(s.subject || '')}</span>
            <span class="sch-ev__meta">${esc(sessionName(s))}${s.teacher_name ? ' · ' + esc(s.teacher_name) : ''}</span>
          </span>
        </button></li>`).join('');
      return `<section class="sch-agenda__day${isToday ? ' is-today' : ''}">
        <h3 class="sch-agenda__head"${isToday ? ' aria-current="date"' : ''}>${esc(GsTime.WEEKDAY_LONG[(i + 1) % 7])}, ${esc(GsTime.dayMonth(iso))}${isToday ? ' <span class="sch-chip sch-chip--today">Hôm nay</span>' : ''}</h3>
        ${list.length ? `<ul class="sch-agenda__list">${items}</ul>` : '<p class="sch-agenda__none">Hôm nay không có buổi học.</p>'}
      </section>`;
    }).join('');

    return `<div class="sch-agenda" aria-label="Danh sách buổi học theo ngày">${html}</div>`;
  }

  // ------------------------------------------------------------------ Chi tiết một buổi
  document.addEventListener('click', (e) => {
    const open = e.target.closest('[data-open-session]');
    if (open) { openModal(open.dataset.openSession, open); return; }
    if (e.target.closest('[data-sched-close]')) closeModal();
  });
  document.addEventListener('keydown', (e) => {
    if (modal.hidden) return;
    if (e.key === 'Escape') { e.preventDefault(); closeModal(); return; }
    if (e.key === 'Tab') trapFocus(e);
  });

  function findSession(id) {
    if (data.next_session && data.next_session.id === id) return data.next_session;
    return (data.sessions || []).find((s) => s.id === id);
  }

  function openModal(id, trigger) {
    const s = findSession(id);
    if (!s) return;
    lastTrigger = trigger;
    const st = s.pending ? 'Chờ gia sư xác nhận' : s.status_label;

    let actions = '';
    if (s.status === 'live' && !s.pending && s.course_url) actions += `<a class="btn btn--primary" href="${esc(s.course_url)}">Vào phòng học</a>`;
    if (s.status === 'completed' && s.has_recording && !s.pending) actions += `<button type="button" class="btn btn--primary" id="sched-recording" data-session="${esc(s.id)}">Xem lại</button>`;
    if (s.course_url) actions += `<a class="btn btn--secondary" href="${esc(s.course_url)}">Mở trang khóa học</a>`;

    $('sched-modal-body').innerHTML = `
      <p class="sched-modal__eyebrow"><span class="sch-chip sch-sch-chip--${esc(STATUS_CLASS[s.status] || 'upcoming')}">${s.status === 'live' ? '<span class="sched-pulse" aria-hidden="true"></span>' : ''}${esc(st)}</span>
        ${s.conflict ? '<span class="sch-chip sch-chip--missed">⚠ Trùng lịch</span>' : ''}</p>
      <h2 class="sched-modal__title" id="sched-modal-title">${esc(s.subject || 'Buổi học')}</h2>
      <dl class="sched-modal__list">
        <div><dt>Buổi</dt><dd>${esc(sessionName(s))}</dd></div>
        <div><dt>Gia sư</dt><dd>${esc(s.teacher_name || '—')}</dd></div>
        <div><dt>Ngày</dt><dd>${esc(GsTime.dateLong(s.start))}</dd></div>
        <div><dt>Giờ</dt><dd>${esc(s.start_time)}–${esc(s.end_time)}</dd></div>
        <div><dt>Thời lượng</dt><dd>${esc(s.minutes)} phút${s.duration_estimated ? ' (dự kiến)' : ''}</dd></div>
      </dl>
      ${s.pending ? '<p class="sched-modal__note">Khóa này đang chờ gia sư xác nhận. Sau khi được xác nhận, bạn mới vào được phòng học và xem tài liệu.</p>' : ''}
      ${s.conflict ? '<p class="sched-modal__note">Buổi này trùng giờ với một buổi của khóa khác. Hãy cân nhắc chọn buổi bạn muốn tham gia.</p>' : ''}
      ${s.status === 'completed' && !s.has_recording ? '<p class="sched-modal__note">Buổi này chưa có bản ghi.</p>' : ''}
      ${s.status === 'completed' ? renderSessionRating(s) : ''}
      <div class="sched-modal__actions">${actions}</div>`;

    const rec = $('sched-recording');
    if (rec) rec.addEventListener('click', () => {
      GsApi.get(`/course-sessions/${rec.dataset.session}/recording`)
        .then((res) => window.open(res.recording_url, '_blank', 'noopener'))
        .catch((err) => alert(GsUi.firstErrorMessage(err)));
    });

    if (s.status === 'completed' && s.can_rate) bindSessionRating(s);

    modal.hidden = false;
    document.body.classList.add('sched-modal-open');
    const panel = modal.querySelector('.sched-modal__panel');
    (panel.querySelector('a,button:not([data-sched-close])') || panel).focus();
  }

  function renderSessionRating(s) {
    if (s.rated_stars) {
      return `<div class="sched-modal__rating"><strong>Đánh giá của bạn:</strong> ${'★'.repeat(s.rated_stars)}${'☆'.repeat(5 - s.rated_stars)} (${s.rated_stars}/5)</div>`;
    }
    if (!s.can_rate) return '';
    return `
      <div class="sched-modal__rating-form" id="sched-rating-form">
        <h3 class="sched-modal__rating-title">Đánh giá gia sư sau buổi học</h3>
        <p class="text-sm text-secondary">Điểm sẽ cộng trực tiếp vào tổng sao của gia sư.</p>
        <div id="sched-rating-alert"></div>
        <fieldset class="form-group">
          <legend class="form-label">Chọn số sao</legend>
          <div class="rating rating--input" id="sched-rating-stars" role="radiogroup" aria-label="Chọn số sao">
            ${[1,2,3,4,5].map((n) => `<label class="rating__star-label"><input type="radio" name="sched-rating-score" value="${n}" class="sr-only" aria-label="${n} sao"><span class="rating__star" aria-hidden="true">★</span></label>`).join('')}
          </div>
        </fieldset>
        <div class="form-group mt-3">
          <label class="form-label" for="sched-rating-comment">Nhận xét (không bắt buộc)</label>
          <textarea id="sched-rating-comment" class="form-textarea" maxlength="2000" placeholder="Chia sẻ trải nghiệm của bạn"></textarea>
        </div>
        <button type="button" class="btn btn--primary" id="sched-submit-rating" disabled>Gửi đánh giá</button>
      </div>`;
  }

  function bindSessionRating(s) {
    const stars = $('sched-rating-stars');
    if (!stars) return;
    const inputs = Array.from(stars.querySelectorAll('input'));
    inputs.forEach((input) => input.addEventListener('change', () => {
      const score = Number(input.value);
      stars.querySelectorAll('.rating__star').forEach((star, index) => {
        star.classList.toggle('rating__star--filled', index < score);
      });
      $('sched-submit-rating').disabled = false;
    }));

    $('sched-submit-rating').addEventListener('click', async () => {
      const selected = stars.querySelector('input:checked');
      if (!selected) return;
      const button = $('sched-submit-rating');
      GsUi.setLoading(button, true, 'Đang gửi…');
      try {
        await GsApi.post('/teacher-ratings', {
          enrollment_id: s.enrollment_id,
          course_session_id: s.id,
          stars: Number(selected.value),
          comment: ($('sched-rating-comment').value || '').trim() || null
        });
        s.rated_stars = Number(selected.value);
        s.can_rate = false;
        s.teacher_rating_total = (s.teacher_rating_total || 0) + s.rated_stars;
        $('sched-rating-form').innerHTML = `<strong>Đã gửi đánh giá.</strong> Tổng sao mới của gia sư: ${s.teacher_rating_total} sao.`;
      } catch (err) {
        GsUi.showAlert($('sched-rating-alert'), GsUi.firstErrorMessage(err), 'danger');
      } finally {
        GsUi.setLoading(button, false);
      }
    });
  }

  function closeModal() {
    modal.hidden = true;
    document.body.classList.remove('sched-modal-open');
    if (lastTrigger && document.contains(lastTrigger)) lastTrigger.focus();
    lastTrigger = null;
  }

  function trapFocus(e) {
    const f = Array.from(modal.querySelectorAll('a[href],button:not([disabled])')).filter((el) => el.offsetParent !== null);
    if (!f.length) return;
    const first = f[0]; const last = f[f.length - 1];
    if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
    else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
  }

  renderAll();
})();
