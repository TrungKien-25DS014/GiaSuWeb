(function () {
  const root = document.querySelector('[data-teacher-courses]');
  if (!root) return;

  const cards = Array.from(root.querySelectorAll('[data-course-card]'));
  const tabs = Array.from(root.querySelectorAll('[data-course-filter]'));
  const search = root.querySelector('[data-course-search]');
  const empty = root.querySelector('[data-course-filter-empty]');
  const pendingOverview = root.querySelector('[data-pending-overview]');
  let stateFilter = 'all';
  let pendingOnly = false;
  let searchTerm = '';

  function renderFilters() {
    let visibleCount = 0;
    cards.forEach((card) => {
      const stateMatches = stateFilter === 'all' || card.dataset.courseState === stateFilter;
      const pendingMatches = !pendingOnly || Number(card.dataset.coursePendingCount) > 0;
      const searchMatches = !searchTerm || card.dataset.courseName.includes(searchTerm);
      card.hidden = !(stateMatches && pendingMatches && searchMatches);
      if (!card.hidden) visibleCount += 1;
    });
    if (empty && cards.length > 0) empty.hidden = visibleCount > 0;
  }

  function updatePendingTotals() {
    const total = Math.max(0, Number(root.dataset.pendingTotal) - 1);
    root.dataset.pendingTotal = String(total);

    document.querySelectorAll('[data-nav-pending-count]').forEach((badge) => {
      badge.textContent = String(total);
      badge.setAttribute('aria-label', `${total} đơn chờ xác nhận`);
      badge.hidden = total === 0;
    });

    const count = root.querySelector('[data-pending-overview-count]');
    if (count) count.textContent = `${total} đơn chờ xác nhận`;
    if (pendingOverview && total === 0) pendingOverview.hidden = true;
  }

  function addStudentAvatar(card, row, activeCount) {
    const rack = card.querySelector('[data-active-avatars]');
    if (!rack) return;

    const activeAvatars = rack.querySelectorAll('[data-active-avatar]');
    let overflow = rack.querySelector('[data-active-overflow]');
    if (activeAvatars.length >= 5) {
      if (activeCount > 5 && !overflow) {
        overflow = document.createElement('span');
        overflow.className = 'tc-course-card__avatar tc-course-card__avatar--more';
        overflow.dataset.activeOverflow = '';
        rack.append(overflow);
      }
      if (overflow) overflow.textContent = `+${activeCount - 5}`;
      return;
    }

    const name = row.dataset.studentName || 'Học viên';
    const avatarUrl = row.dataset.studentAvatar;
    let avatar;
    if (avatarUrl) {
      avatar = document.createElement('img');
      avatar.src = avatarUrl;
      avatar.alt = '';
      avatar.loading = 'lazy';
      avatar.title = name;
    } else {
      avatar = document.createElement('span');
      avatar.className = 'tc-course-card__avatar--initials';
      avatar.textContent = name.trim().split(/\s+/).slice(-2).map((part) => part.charAt(0)).join('');
      avatar.title = name;
    }
    avatar.classList.add('tc-course-card__avatar');
    avatar.dataset.activeAvatar = '';

    const firstSeat = rack.querySelector('[data-seat-slot]');
    if (firstSeat) rack.insertBefore(avatar, firstSeat);
    else rack.append(avatar);
  }

  function renderSeatSlots(card) {
    const capacity = Number(card.dataset.courseCapacity);
    const rack = card.querySelector('[data-active-avatars]');
    if (!rack || !Number.isFinite(capacity) || capacity <= 0) return;

    const activeCount = Number(card.querySelector('[data-active-count]')?.textContent) || 0;
    const pendingCount = Number(card.dataset.coursePendingCount) || 0;
    const targetCount = Math.min(5, Math.max(0, capacity - activeCount - pendingCount));
    let slots = Array.from(rack.querySelectorAll('[data-seat-slot]'));

    while (slots.length > targetCount) {
      slots.pop().remove();
    }
    while (slots.length < targetCount) {
      const slot = document.createElement('span');
      slot.className = 'tc-course-card__avatar tc-course-card__avatar--slot';
      slot.dataset.seatSlot = '';
      slot.setAttribute('aria-hidden', 'true');
      slot.textContent = '+';
      rack.append(slot);
      slots.push(slot);
    }
  }

  function updateCourseAfterDecision(card, row, action) {
    const pendingCount = Math.max(0, Number(card.dataset.coursePendingCount) - 1);
    card.dataset.coursePendingCount = String(pendingCount);
    const pendingLabel = card.querySelector('[data-course-pending-count]');
    if (pendingLabel) pendingLabel.textContent = String(pendingCount);

    if (action === 'confirm') {
      const activeLabel = card.querySelector('[data-active-count]');
      const activeCount = (Number(activeLabel && activeLabel.textContent) || 0) + 1;
      if (activeLabel) activeLabel.textContent = String(activeCount);
      const rack = card.querySelector('[data-active-avatars]');
      if (rack) rack.setAttribute('aria-label', `${activeCount} học viên đang học`);
      addStudentAvatar(card, row, activeCount);
    }
    renderSeatSlots(card);

    if (pendingCount === 0) {
      const toggle = card.querySelector('[data-toggle-course-pending]');
      const list = card.querySelector('[data-course-pending-list]');
      if (toggle) toggle.remove();
      if (list) list.remove();
    }
  }

  root.addEventListener('input', (event) => {
    if (event.target === search) {
      searchTerm = search.value.trim().toLocaleLowerCase('vi');
      renderFilters();
    }
  });

  root.addEventListener('click', async (event) => {
    if (!(event.target instanceof Element)) return;

    const tab = event.target.closest('[data-course-filter]');
    if (tab) {
      stateFilter = tab.dataset.courseFilter;
      pendingOnly = false;
      tabs.forEach((item) => {
        const active = item === tab;
        item.classList.toggle('is-active', active);
        item.setAttribute('aria-pressed', String(active));
      });
      renderFilters();
      return;
    }

    const pendingFilter = event.target.closest('[data-filter-pending]');
    if (pendingFilter) {
      stateFilter = 'all';
      pendingOnly = true;
      tabs.forEach((item) => {
        const active = item.dataset.courseFilter === 'all';
        item.classList.toggle('is-active', active);
        item.setAttribute('aria-pressed', String(active));
      });
      renderFilters();
      root.querySelector('[data-course-grid]').scrollIntoView({ behavior: 'smooth', block: 'start' });
      return;
    }

    const toggle = event.target.closest('[data-toggle-course-pending]');
    if (toggle) {
      const list = toggle.parentElement.querySelector('[data-course-pending-list]');
      if (!list) return;
      const expanded = toggle.getAttribute('aria-expanded') === 'true';
      toggle.setAttribute('aria-expanded', String(!expanded));
      list.hidden = expanded;
      toggle.querySelector('.tc-course-card__pending-action').firstChild.textContent = expanded ? 'Xem ' : 'Ẩn ';
      return;
    }

    const button = event.target.closest('[data-course-enrollment-action]');
    if (!button || !window.GsApi) return;

    const action = button.dataset.courseEnrollmentAction;
    if (action === 'reject' && !window.confirm('Từ chối đơn đăng ký này?')) return;

    const row = button.closest('[data-course-pending-order]');
    const card = button.closest('[data-course-card]');
    if (!row || !card) return;

    const buttons = Array.from(row.querySelectorAll('[data-course-enrollment-action]'));
    buttons.forEach((item) => { item.disabled = true; });
    GsUi.setLoading(button, true, action === 'confirm' ? 'Đang xác nhận…' : 'Đang từ chối…');

    try {
      await window.GsApi.post(`/enrollments/${button.dataset.enrollmentId}/${action}`);
      updateCourseAfterDecision(card, row, action);
      row.remove();
      updatePendingTotals();
      renderFilters();
      GsUi.showToast(
        action === 'confirm'
          ? 'Đã xác nhận đơn. Học viên đã chuyển sang trạng thái Đang học.'
          : 'Đã từ chối đơn đăng ký.',
        'success'
      );
    } catch (error) {
      GsUi.showToast(GsUi.firstErrorMessage(error), 'danger');
      GsUi.setLoading(button, false);
      buttons.forEach((item) => { item.disabled = false; });
    }
  });
})();
