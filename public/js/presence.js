// Heartbeat "đang online": báo server định kỳ khi tab đang hiển thị. Server hết hạn trạng thái online sau config('giasu.presence_minutes').
(function () {
  if (!window.GsApi) return;
  var INTERVAL = 2 * 60 * 1000;
  function ping() {
    if (document.visibilityState === 'hidden') return;
    window.GsApi.get('/presence/ping').catch(function () { /* im lặng: không làm phiền người dùng */ });
  }
  ping();
  setInterval(ping, INTERVAL);
  document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'visible') ping(); });
})();
