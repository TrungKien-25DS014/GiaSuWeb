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
  const notifList = notifRoot?.querySelector('[data-notif-list]');
  const notifEmpty = notifRoot?.querySelector('[data-notif-empty]');
  const notifTabs = notifRoot?.querySelectorAll('[data-notif-tab]');
  const notifMarkAll = notifRoot?.querySelector('[data-notif-mark-all]');

  const avatarToggle = avatarRoot?.querySelector('[data-avatar-toggle]');
  const avatarMenu = avatarRoot?.querySelector('[data-avatar-menu]');
  const logoutConfirm = document.querySelector('[data-logout-confirm]');
  const logoutCancelBtn = logoutConfirm?.querySelector('[data-logout-cancel]');

  let currentTab = 'all';
  let cachedNotifications = [];

  // ---------- Helpers mở/đóng, đảm bảo chỉ 1 panel mở tại 1 thời điểm ----------
  function closeAll() {
    if (notifDropdown) { notifDropdown.hidden = true; notifToggle?.setAttribute('aria-expanded', 'false'); }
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
    if (notifRoot && !notifRoot.contains(e.target)) notifDropdown && (notifDropdown.hidden = true);
    if (avatarRoot && !avatarRoot.contains(e.target) && !logoutConfirm?.contains(e.target)) {
      avatarMenu && (avatarMenu.hidden = true);
      // Không tự đóng logoutConfirm ở đây nếu người dùng đang thao tác trong chính popup đó
      if (logoutConfirm && !logoutConfirm.contains(e.target)) logoutConfirm.hidden = true;
    }
  });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeAll(); });

  // ---------- Chuông thông báo ----------
  function timeAgo(iso) {
    const diffSec = Math.max(0, (Date.now() - new Date(iso).getTime()) / 1000);
    if (diffSec < 60) return 'Vừa xong';
    if (diffSec < 3600) return Math.floor(diffSec / 60) + ' phút trước';
    if (diffSec < 86400) return Math.floor(diffSec / 3600) + ' giờ trước';
    return Math.floor(diffSec / 86400) + ' ngày trước';
  }

  function renderNotifList() {
    if (!notifList) return;
    const items = currentTab === 'unread' ? cachedNotifications.filter((n) => !n.read_at) : cachedNotifications;
    notifList.querySelectorAll('.notif-item').forEach((el) => el.remove());
    if (notifEmpty) notifEmpty.hidden = items.length > 0;

    items.forEach((n) => {
      const btn = document.createElement('button');
      btn.type = 'button';
      btn.className = 'notif-item' + (!n.read_at ? ' notif-item--unread' : '');
      btn.innerHTML = `
        <span class="notif-item__dot${n.read_at ? ' notif-item__dot--read' : ''}"></span>
        <span class="notif-item__body">
          <span class="notif-item__title"></span>
          ${n.body ? '<span class="notif-item__desc"></span>' : ''}
          <span class="notif-item__time"></span>
        </span>`;
      btn.querySelector('.notif-item__title').textContent = n.title;
      if (n.body) btn.querySelector('.notif-item__desc').textContent = n.body;
      btn.querySelector('.notif-item__time').textContent = timeAgo(n.created_at);
      btn.addEventListener('click', async () => {
        if (!n.read_at) {
          try {
            await window.GsApi.post(`/notifications/${n.id}/read`);
            n.read_at = new Date().toISOString();
            updateBadge();
            renderNotifList();
          } catch (e) { /* im lặng, không chặn điều hướng */ }
        }
        if (n.link_url) window.location.href = n.link_url;
      });
      notifList.appendChild(btn);
    });
  }

  function updateBadge() {
    const unread = cachedNotifications.filter((n) => !n.read_at).length;
    if (!notifBadge) return;
    notifBadge.hidden = unread === 0;
    notifBadge.textContent = unread > 99 ? '99+' : String(unread);
  }

  async function loadNotifications() {
    try {
      const data = await window.GsApi.get('/notifications', { per_page: 20 });
      cachedNotifications = data.data || [];
      updateBadge();
      renderNotifList();
    } catch (e) {
      if (notifEmpty) { notifEmpty.hidden = false; notifEmpty.textContent = 'Không tải được thông báo.'; }
    }
  }

  notifToggle?.addEventListener('click', () => {
    openPanel(notifDropdown, notifToggle);
    if (!notifDropdown.hidden) loadNotifications();
  });

  notifTabs?.forEach((tab) => {
    tab.addEventListener('click', () => {
      currentTab = tab.dataset.notifTab;
      notifTabs.forEach((t) => t.classList.toggle('is-active', t === tab));
      renderNotifList();
    });
  });

  notifMarkAll?.addEventListener('click', async () => {
    try {
      await window.GsApi.post('/notifications/read-all');
      cachedNotifications.forEach((n) => { n.read_at = n.read_at || new Date().toISOString(); });
      updateBadge();
      renderNotifList();
    } catch (e) { /* noop */ }
  });

  // Poll nhẹ mỗi 60s để cập nhật unread_count không cần mở dropdown
  loadNotifications();
  setInterval(loadNotifications, 60000);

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
