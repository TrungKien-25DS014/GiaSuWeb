(function () {

  const alertZone = document.getElementById('config-alert-zone');
  const editableGrid = document.getElementById('editable-config-grid');

  const KEY_LABEL = {
    abandon_threshold: 'Ngưỡng nghỉ ngang (buổi bỏ lỡ)',
    min_session_minutes: 'Thời lượng tối thiểu 1 buổi live hợp lệ (phút)',
    suspension_min_days: 'Số ngày khóa tối thiểu (rating ~2 sao)',
    suspension_max_days: 'Số ngày khóa tối đa (rating ~1 sao)',
    material_access_grace_months: 'Số tháng ân hạn xem tài liệu sau nghỉ ngang',
  };

  function load() {
    GsApi.get('/admin/config')
      .then((res) => {
        editableGrid.innerHTML = res.configs.map((c) => `
          <article class="card">
            <div class="card__body">
              <label class="form-label" for="cfg-${c.key}">${KEY_LABEL[c.key] || c.key}</label>
              <input id="cfg-${c.key}" data-config-key="${c.key}" type="number" class="form-input mt-2" value="${c.value}">
              <p class="text-tertiary text-sm mt-2">${GsUi.escapeHtml(c.description)} (mặc định: ${c.default})</p>
            </div>
          </article>`).join('');
      })
      .catch((err) => {
        editableGrid.innerHTML = `<p class="text-secondary text-sm">Không tải được cấu hình: ${GsUi.escapeHtml(GsUi.firstErrorMessage(err))}</p>`;
      });
  }

  document.getElementById('btn-save-config').addEventListener('click', () => {
    const inputs = editableGrid.querySelectorAll('[data-config-key]');
    const configs = {};
    inputs.forEach((input) => { configs[input.dataset.configKey] = Number(input.value); });

    const btn = document.getElementById('btn-save-config');
    GsUi.setLoading(btn, true, 'Đang lưu…');
    GsApi.put('/admin/config', { configs })
      .then(() => {
        GsUi.showAlert(alertZone, 'Đã lưu cấu hình.', 'success');
        load();
      })
      .catch((err) => GsUi.showAlert(alertZone, GsUi.firstErrorMessage(err)))
      .finally(() => GsUi.setLoading(btn, false));
  });

  load();
})();
