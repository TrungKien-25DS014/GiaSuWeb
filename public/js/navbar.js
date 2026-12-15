// Dropdown avatar + chuông thông báo, dùng chung cho cả 3 role (mục 1.2, 1.3 đặc tả nâng cấp GiaSuWeb).
// Chỉ 1 dropdown/popup được mở tại 1 thời điểm - không cho lồng modal trong modal.
(function () {
  if (!window.GsApi) return; // trang login/register không include api.js

  const notifRoot = document.querySelector('[data-notif-root]');
  const avatarRoot = document.querySelector('[data-avatar-root]');
  if (!notifRoot && !avatarRoot) return; // guest, không có navbar auth

  const notifToggle = notifRoot?.querySelector('[data-notif-toggle]');
  const notifDropdown = notifRoot?.querySelector('[data-notif-dropdown]');
  const notifBadge = notifRoot?.querySelector('[data-notif-badge]');
  const notifUnreadCount = notifRoot?.querySelector('[data-notif-unread-count]');
  const notifContent = notifRoot?.querySelector('[data-notif-content]');
  const notifList = notifRoot?.querySelector('[data-notif-list]');
  const notifEmpty = notifRoot?.querySelector('[data-notif-empty]');
  const notifStatus = notifRoot?.querySelector('[data-notif-status]');
  const notifTabs = notifRoot?.querySelectorAll('[data-notif-tab]');
  const notifMarkAll = notifRoot?.querySelector('[data-notif-mark-all]');
  const notifFooter = notifRoot?.querySelector('[data-notif-footer]');
  const notifMore = notifRoot?.querySelector('[data-notif-more]');

  const avatarToggle = avatarRoot?.querySelector('[data-avatar-toggle]');
  const avatarMenu = avatarRoot?.querySelector('[data-avatar-menu]');
  const logoutConfirm = document.querySelector('[data-logout-confirm]');
  const logoutCancelBtn = logoutConfirm?.querySelector('[data-logout-cancel]');

  let currentTab = 'all';
  let activeRequest;
  let nextPage = null;
  let unreadCount = 0;
  let markingAll = false;

  // ---------- Helpers mở/đóng, đảm bảo chỉ 1 panel mở tại 1 thời điểm ----------
  function closeNotifications() {
    if (!notifDropdown) return;
    notifDropdown.hidden = true;
    notifToggle.setAttribute('aria-expanded', 'false');
  }

  function closeAll() {
    closeNotifications();
    if (avatarMenu) { avatarMenu.hidden = true; avatarToggle?.setAttribute('aria-expanded', 'false'); }
    if (logoutConfirm) logoutConfirm.hidden = true;
  }

  function openPanel(panelEl, toggleEl) {
    const willOpen = panelEl.hidden;
    closeAll();
    if (willOpen) {
      panelEl.hidden = false;
      toggleEl?.setAttribute('aria-expanded', 'true');
    }
  }

  document.addEventListener('click', (e) => {
    const dashboardTrigger = e.target.closest('[data-sh-open-bell], [data-th-open-bell]');
    if (dashboardTrigger && notifDropdown && !notifDropdown.hidden) {
      if (currentTab !== 'all') notifRoot.querySelector('[data-notif-tab="all"]').click();
      notifToggle.focus({ preventScroll: true });
    } else if (notifRoot && !notifRoot.contains(e.target)) {
      closeNotifications();
    }
    if (avatarRoot && !avatarRoot.contains(e.target) && !logoutConfirm?.contains(e.target)) {
      avatarMenu && (avatarMenu.hidden = true);
      // Không tự đóng logoutConfirm ở đây nếu người dùng đang thao tác trong chính popup đó
      if (logoutConfirm && !logoutConfirm.contains(e.target)) logoutConfirm.hidden = true;
    }
  });
  document.addEventListener('keydown', (e) => {
    if (e.key !== 'Escape') return;
    const wasOpen = notifDropdown && !notifDropdown.hidden;
    closeAll();
    if (wasOpen) notifToggle.focus();
  });

  // ---------- Chuông thông báo ----------
  const notifIcons = {
    enrollment: '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6 0 0 1 13 0M19 8v6m-3-3h6"/>',
    course: '<path d="M4 21V5.5A2.5 2.5 0 0 1 6.5 3H20v16H6.5A2.5 2.5 0 0 0 4 21zM8 8h8m-8 4h5"/>',
    profile: '<path d="m12 3 8 3v6c0 4.5-3.2 7.8-8 9-4.8-1.2-8-4.5-8-9V6zM8.5 12l2.5 2.5 4.5-5"/>',
    time: '<rect x="3.5" y="5" width="17" height="15" rx="2.5"/><path d="M8 3v4m8-4v4M3.5 10h17"/>',
    achievement: '<path d="m12 3 2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1L3.2 9.5l6.1-.9z"/>',
    default: '<path d="M6 8a6 6 0 1 1 12 0c0 6 3 9 3 9H3s3-3 3-9m4 12a2 2 0 0 0 4 0"/>',
  };
  const notifCategories = {
    enrollment: 'enrollment', course: 'course', profile: 'profile', teacher: 'profile',
    account: 'profile', certificate: 'profile', live: 'time', recording: 'time',
    achievement: 'achievement', review: 'achievement', rating: 'achievement',
  };

  function timeAgo(iso) {
    const diffSec = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
    if (!iso || !Number.isFinite(diffSec)) return '';
    if (diffSec < 60) return 'Vừa xong';
    if (diffSec < 3600) return Math.floor(diffSec / 60) + ' phút trước';
    if (diffSec < 86400) return Math.floor(diffSec / 3600) + ' giờ trước';
    return Math.floor(diffSec / 86400) + ' ngày trước';
  }

  function notifRow(n) {
    const type = n.type || '';
    const eventName = type.split('.').at(-1).split('_')[0];
    const categoryKey = type.startsWith('account.') ? 'account' : eventName;
    const category = Object.hasOwn(notifCategories, categoryKey) ? notifCategories[categoryKey] : 'default';
    const row = document.createElement('li');
    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'notif-item' + (n.read_at ? '' : ' notif-item--unread');
    btn.innerHTML = `
      <span class="notif-item__icon notif-item__icon--${category}" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">${notifIcons[category]}</svg>
      </span>
      <span class="notif-item__body">
        <strong class="notif-item__title"></strong>
        ${n.body ? '<span class="notif-item__desc"></span>' : ''}
        <time class="notif-item__time"></time>
      </span>
      <span class="notif-item__dot" aria-hidden="true"></span>`;
    btn.querySelector('.notif-item__title').textContent = n.title;
    if (n.body) btn.querySelector('.notif-item__desc').textContent = n.body;
    const time = btn.querySelector('time');
    time.textContent = timeAgo(n.created_at);
    time.hidden = !time.textContent;
    if (!time.hidden) time.dateTime = n.created_at;
    if (!n.read_at) btn.setAttribute('aria-description', 'Chưa đọc');
    btn.addEventListener('click', () => openNotification(n, btn));
    row.appendChild(btn);
    return row;
  }

  function showUnreadCount(count) {
    unreadCount = count;
    notifBadge.hidden = count === 0;
    notifBadge.textContent = count > 99 ? '99+' : String(count);
    notifUnreadCount.textContent = count;
    notifToggle.setAttribute('aria-label', count ? `Thông báo, ${count} chưa đọc` : 'Thông báo');
    notifMarkAll.disabled = markingAll || count === 0;
  }

  function showEmptyState() {
    notifEmpty.hidden = notifList.childElementCount > 0;
    const onlyUnread = currentTab === 'unread';
    notifEmpty.querySelector('[data-notif-empty-title]').textContent = onlyUnread ? 'Bạn đã đọc hết rồi' : 'Chưa có thông báo';
    notifEmpty.querySelector('[data-notif-empty-description]').textContent = onlyUnread ? 'Không còn thông báo nào chưa đọc.' : 'Thông báo mới sẽ xuất hiện ở đây.';
  }

  async function loadNotifications(page = 1, countOnly = false) {
    activeRequest?.abort();
    const request = new AbortController();
    activeRequest = request;
    const focusMore = page > 1 && document.activeElement === notifMore;
    if (!countOnly) {
      notifMore.disabled = true;
      notifStatus.textContent = page === 1 ? 'Đang tải thông báo…' : '';
      notifContent.setAttribute('aria-busy', 'true');
      notifEmpty.hidden = true;
    }

    try {
      const data = await window.GsApi.get('/notifications', {
        per_page: countOnly ? 1 : 20,
        page,
        unread: !countOnly && currentTab === 'unread' ? 1 : undefined,
      }, { signal: request.signal });
      if (request.signal.aborted) return;
      showUnreadCount(data.unread_count);
      if (countOnly) return;

      if (page === 1) {
        notifList.replaceChildren();
        notifContent.scrollTop = 0;
      }
      const rows = data.data.map(notifRow);
      notifList.append(...rows);
      nextPage = data.current_page < data.last_page ? data.current_page + 1 : null;
      if (focusMore && !notifDropdown.hidden && [notifMore, document.body].includes(document.activeElement)) {
        const row = rows[0] || notifList.lastElementChild;
        row?.firstElementChild.focus();
      }
      notifFooter.hidden = nextPage === null;
      notifStatus.textContent = '';
      showEmptyState();
    } catch {
      if (!request.signal.aborted && !countOnly) notifStatus.textContent = 'Không tải được thông báo. Vui lòng thử lại.';
    } finally {
      if (activeRequest === request) {
        activeRequest = null;
        if (!countOnly) {
          notifContent.removeAttribute('aria-busy');
          notifMore.disabled = false;
        }
      }
    }
  }

  async function openNotification(notification, button) {
    if (button.classList.contains('notif-item--unread')) {
      if (button.getAttribute('aria-busy') === 'true') return;
      button.setAttribute('aria-busy', 'true');
      try {
        await window.GsApi.post(`/notifications/${notification.id}/read`);
        if (button.isConnected && button.classList.contains('notif-item--unread')) {
          button.classList.remove('notif-item--unread');
          button.removeAttribute('aria-description');
          showUnreadCount(Math.max(0, unreadCount - 1));
        }
        if (!notification.link_url && currentTab === 'unread' && !notifDropdown.hidden) {
          if (document.activeElement === button) notifDropdown.querySelector('[aria-pressed="true"]').focus();
          await loadNotifications();
        }
      } catch {
        notifStatus.textContent = 'Không đánh dấu được thông báo đã đọc.';
      } finally {
        button.removeAttribute('aria-busy');
      }
    }
    if (notification.link_url) window.location.href = notification.link_url;
  }

  notifToggle?.addEventListener('click', () => {
    openPanel(notifDropdown, notifToggle);
    if (!notifDropdown.hidden) loadNotifications();
  });

  notifTabs?.forEach((tab) => {
    tab.addEventListener('click', () => {
      if (currentTab !== tab.dataset.notifTab) {
        currentTab = tab.dataset.notifTab;
        notifTabs.forEach((t) => t.setAttribute('aria-pressed', String(t === tab)));
        notifList.replaceChildren();
        notifFooter.hidden = true;
      }
      if (notifList.childElementCount === 0 || notifStatus.textContent) loadNotifications();
    });
  });

  notifMore?.addEventListener('click', () => { if (nextPage) loadNotifications(nextPage); });

  notifMarkAll?.addEventListener('click', async () => {
    if (markingAll) return;
    if (document.activeElement === notifMarkAll) notifDropdown.querySelector('[aria-pressed="true"]').focus();
    markingAll = true;
    notifMarkAll.disabled = true;
    try {
      await window.GsApi.post('/notifications/read-all');
      showUnreadCount(0);
      await loadNotifications();
    } catch {
      notifStatus.textContent = 'Không đánh dấu được tất cả thông báo đã đọc.';
    } finally {
      markingAll = false;
      notifMarkAll.disabled = unreadCount === 0;
    }
  });

  if (notifDropdown) {
    loadNotifications(1, true);
    setInterval(() => { if (notifDropdown.hidden && !activeRequest) loadNotifications(1, true); }, 60000);
  }

  // ---------- Dropdown avatar ----------
  avatarToggle?.addEventListener('click', () => openPanel(avatarMenu, avatarToggle));

  // "Xem thông tin cá nhân": modal to, đè lên trang. Phát custom event để module modal lắng nghe và tự mở.
  avatarRoot?.querySelector('[data-open-profile-modal]')?.addEventListener('click', () => {
    closeAll();
    document.dispatchEvent(new CustomEvent('gs:open-profile-modal'));
  });

  // ---------- Popup xác nhận đăng xuất (nhỏ, không phải modal to) ----------
  avatarRoot?.querySelector('[data-open-logout-confirm]')?.addEventListener('click', () => {
    avatarMenu.hidden = true;
    if (logoutConfirm) logoutConfirm.hidden = false;
  });
  logoutCancelBtn?.addEventListener('click', () => { if (logoutConfirm) logoutConfirm.hidden = true; });

  // Cho phép bất kỳ trang nào (vd Ví của tôi) mở modal hồ sơ bằng 1 link đơn giản, không cần biết chi tiết dropdown
  document.addEventListener('click', (e) => {
    if (e.target.closest('[data-open-profile-modal-link]')) {
      e.preventDefault();
      document.dispatchEvent(new CustomEvent('gs:open-profile-modal'));
    }
  });
})();
