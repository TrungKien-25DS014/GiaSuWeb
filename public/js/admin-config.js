(function () {
  const alertZone = document.getElementById('config-alert-zone');
  const editableGrid = document.getElementById('editable-config-grid');
  const saveButton = document.getElementById('btn-save-config');
  const saveLabel = saveButton.querySelector('[data-save-label]');

  const CONFIG_FIELDS = {
    abandon_threshold: {
      label: 'Ngưỡng nghỉ ngang',
      unit: 'buổi',
      min: 0,
      max: 50,
    },
    min_session_minutes: {
      label: 'Thời lượng buổi học hợp lệ',
      unit: 'phút',
      min: 30,
      max: 480,
    },
    material_access_grace_months: {
      label: 'Ân hạn xem tài liệu',
      unit: 'tháng',
      min: 0,
      max: 24,
    },
  };

  function renderError(message) {
    editableGrid.setAttribute('aria-busy', 'false');
    editableGrid.innerHTML = `
      <p class="admin-config-banner__empty" role="alert">${GsUi.escapeHtml(message)}</p>
      <button class="admin-config-banner__retry" type="button" data-config-retry>Thử tải lại</button>`;
    saveButton.disabled = true;
  }

  function load() {
    editableGrid.setAttribute('aria-busy', 'true');
    saveButton.disabled = true;
    GsApi.get('/admin/config')
      .then((res) => {
        if (!res || !Array.isArray(res.configs)) {
          renderError('Dữ liệu cấu hình trả về không hợp lệ.');
          return;
        }

        const configs = res.configs.filter((config) => Object.prototype.hasOwnProperty.call(CONFIG_FIELDS, config.key));
        if (!configs.length) {
          editableGrid.setAttribute('aria-busy', 'false');
          editableGrid.innerHTML = '<p class="admin-config-banner__empty">Hiện chưa có tham số vận hành nào để chỉnh sửa.</p>';
          return;
        }

        editableGrid.innerHTML = configs.map((config) => {
          const field = CONFIG_FIELDS[config.key];
          const description = GsUi.escapeHtml(config.description || '');
          const value = Number(config.value);
          const defaultValue = Number(config.default);

          return `
            <article class="admin-config-banner__param" title="${description}">
              <label for="cfg-${config.key}">${field.label}</label>
              <div class="admin-config-banner__param-field">
                <input id="cfg-${config.key}" data-config-key="${config.key}" type="number" inputmode="numeric"
                  min="${field.min}" max="${field.max}" step="1" value="${Number.isFinite(value) ? value : ''}"
                  aria-describedby="cfg-help-${config.key}" required>
                <span class="admin-config-banner__param-unit">${field.unit}</span>
              </div>
              <small id="cfg-help-${config.key}">Mặc định ${Number.isFinite(defaultValue) ? defaultValue : '—'} ${field.unit} · giới hạn ${field.min}–${field.max}</small>
            </article>`;
        }).join('');
        editableGrid.setAttribute('aria-busy', 'false');
        saveButton.disabled = false;
      })
      .catch((err) => renderError(`Không tải được cấu hình: ${GsUi.firstErrorMessage(err)}`));
  }

  editableGrid.addEventListener('click', (event) => {
    if (event.target.closest('[data-config-retry]')) load();
  });

  saveButton.addEventListener('click', () => {
    const inputs = editableGrid.querySelectorAll('[data-config-key]');
    const configs = {};

    for (const input of inputs) {
      const field = CONFIG_FIELDS[input.dataset.configKey];
      const value = Number(input.value);
      if (!field || input.value.trim() === '' || !Number.isInteger(value) || value < field.min || value > field.max) {
        GsUi.showAlert(alertZone, field
          ? `Giá trị phải là số nguyên từ ${field.min} đến ${field.max}.`
          : 'Tham số cấu hình không hợp lệ.');
        input.focus();
        return;
      }
      configs[input.dataset.configKey] = value;
    }

    if (!inputs.length) {
      GsUi.showAlert(alertZone, 'Không có tham số hợp lệ để lưu.');
      return;
    }

    GsUi.clearAlert(alertZone);
    saveButton.disabled = true;
    saveLabel.textContent = 'Đang lưu…';
    GsApi.put('/admin/config', { configs })
      .then(() => {
        GsUi.showAlert(alertZone, 'Đã lưu cấu hình.', 'success');
        load();
      })
      .catch((err) => {
        GsUi.showAlert(alertZone, GsUi.firstErrorMessage(err));
        saveButton.disabled = false;
      })
      .finally(() => {
        saveLabel.textContent = 'Lưu thay đổi';
      });
  });

  load();
})();
