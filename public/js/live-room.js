// Module dùng chung để gia sư/học sinh connect vào phòng LiveKit thật, giao diện 2 chiều kiểu Meet (mục 6.4).
// LƯU Ý: tên global export của livekit-client UMD có thể đổi theo version (thường là `LivekitClient`,
// cũng có thể là `LiveKitClient`/`LiveKit` tùy bản) — code bên dưới tự dò vài tên phổ biến, nhưng
// CẦN kiểm tra lại đúng tên global + API `Room`/`RoomEvent`/`Track` của version thật lúc triển khai
// (xem https://github.com/livekit/client-sdk-js — phần UMD build).
window.GsLiveRoom = (function () {
  function sdk() {
    return window.LivekitClient || window.LiveKitClient || window.LiveKit || null;
  }

  /**
   * @param {Object} opts { host, token, container, onDisconnected }
   *   host: vd https://xxx.livekit.cloud (http) -> tự đổi sang wss://
   *   container: phần tử DOM chứa lưới video
   * @returns {Promise<{room: any, disconnect: Function}>}
   */
  async function connect(opts) {
    const LK = sdk();
    if (!LK) throw new Error('Chưa tải được LiveKit Client SDK (kiểm tra lại CDN/tên global - xem comment đầu file).');
    if (!opts.host || !opts.token) throw new Error('Thiếu livekit_host hoặc livekit_token từ API.');

    const wsUrl = opts.host.replace(/^https:\/\//, 'wss://').replace(/^http:\/\//, 'ws://');
    const room = new LK.Room({ adaptiveStream: true, dynacast: true });

    const grid = document.createElement('div');
    grid.className = 'live-room__grid';
    opts.container.innerHTML = '';
    opts.container.hidden = false;
    opts.container.appendChild(grid);

    function attachTrack(track, participantIdentity) {
      const el = track.attach();
      el.dataset.participant = participantIdentity;
      el.autoplay = true;
      el.playsInline = true;
      grid.appendChild(el);
    }

    room
      .on(LK.RoomEvent.TrackSubscribed, (track) => attachTrack(track, track.sid))
      .on(LK.RoomEvent.TrackUnsubscribed, (track) => track.detach().forEach((el) => el.remove()))
      .on(LK.RoomEvent.Disconnected, () => { opts.onDisconnected && opts.onDisconnected(); });

    await room.connect(wsUrl, opts.token);
    await room.localParticipant.enableCameraAndMicrophone();

    room.localParticipant.videoTrackPublications.forEach((pub) => pub.track && attachTrack(pub.track, 'me'));

    const controls = document.createElement('div');
    controls.className = 'live-room__controls';
    controls.innerHTML = `
      <button type="button" class="btn btn--secondary btn--sm" data-toggle-mic>Tắt mic</button>
      <button type="button" class="btn btn--secondary btn--sm" data-toggle-cam>Tắt cam</button>`;
    opts.container.appendChild(controls);

    controls.querySelector('[data-toggle-mic]').addEventListener('click', async (e) => {
      const enabled = room.localParticipant.isMicrophoneEnabled;
      await room.localParticipant.setMicrophoneEnabled(!enabled);
      e.target.textContent = enabled ? 'Bật mic' : 'Tắt mic';
    });
    controls.querySelector('[data-toggle-cam]').addEventListener('click', async (e) => {
      const enabled = room.localParticipant.isCameraEnabled;
      await room.localParticipant.setCameraEnabled(!enabled);
      e.target.textContent = enabled ? 'Bật cam' : 'Tắt cam';
    });

    return {
      room,
      disconnect() { room.disconnect(); opts.container.hidden = true; opts.container.innerHTML = ''; },
    };
  }

  return { connect };
})();
