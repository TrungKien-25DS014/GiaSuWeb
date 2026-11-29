// Lớp AJAX dùng chung cho các thao tác SAU KHI TRANG ĐÃ TẢI (bấm nút duyệt, upload tài liệu, lọc bản đồ...).
// - Không còn Bearer token / localStorage: xác thực bằng SESSION cookie của Laravel (cùng origin) + CSRF token.
// - Dữ liệu dùng để render trang lần đầu KHÔNG đi qua đây nữa: Controller -> Blade lo.
// - Địa chỉ API lấy từ window.GS_CONFIG (do layouts/app.blade.php sinh ra từ url('/api')), không hard-code localhost.

(function () {
  class GsApiError extends Error {
    constructor(message, status, errors) {
      super(message);
      this.name = 'GsApiError';
      this.status = status; // 401/403/404/409/419/422/429/0(network)...
      this.errors = errors || null; // { field: [msg,...] } khi 422
    }
  }

  function buildQuery(params) {
    if (!params) return '';
    const usp = new URLSearchParams();
    Object.keys(params).forEach((k) => {
      const v = params[k];
      if (v === undefined || v === null || v === '') return;
      usp.append(k, v);
    });
    const qs = usp.toString();
    return qs ? `?${qs}` : '';
  }

  function csrfToken() {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? meta.getAttribute('content') : (window.GS_CONFIG && window.GS_CONFIG.CSRF_TOKEN) || '';
  }

  /**
   * @param {string} path đường dẫn sau /api, vd '/teacher-locations'
   * @param {object} opts { method, body, params, isForm }
   *   - isForm: true => body là FormData (upload file), không set Content-Type JSON
   */
  async function request(path, opts = {}) {
    const { method = 'GET', body, params, isForm = false } = opts;
    const url = window.GS_CONFIG.API_BASE_URL + path + buildQuery(params);

    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    if (method !== 'GET') headers['X-CSRF-TOKEN'] = csrfToken();
    if (!isForm && body !== undefined) headers['Content-Type'] = 'application/json';

    let res;
    try {
      res = await fetch(url, {
        method,
        headers,
        credentials: 'same-origin',
        body: body === undefined ? undefined : isForm ? body : JSON.stringify(body),
      });
    } catch (networkErr) {
      throw new GsApiError('Không kết nối được máy chủ. Hãy kiểm tra `php artisan serve` đang chạy.', 0);
    }

    const text = await res.text();
    const data = text ? safeJson(text) : null;

    if (!res.ok) {
      if (res.status === 401) {
        // Phiên đăng nhập hết hạn -> về trang đăng nhập của Laravel
        window.location.href = window.GS_CONFIG.LOGIN_URL;
      }
      const message = res.status === 419
        ? 'Phiên làm việc đã hết hạn, vui lòng tải lại trang.'
        : (data && data.message) || `Lỗi máy chủ (${res.status})`;
      throw new GsApiError(message, res.status, data && data.errors);
    }

    return data;
  }

  function safeJson(text) {
    try {
      return JSON.parse(text);
    } catch (e) {
      return null;
    }
  }

  window.GsApi = {
    GsApiError,
    get: (path, params, opts = {}) => request(path, { ...opts, method: 'GET', params }),
    post: (path, body, opts = {}) => request(path, { ...opts, method: 'POST', body }),
    put: (path, body, opts = {}) => request(path, { ...opts, method: 'PUT', body }),
    patch: (path, body, opts = {}) => request(path, { ...opts, method: 'PATCH', body }),
    del: (path, opts = {}) => request(path, { ...opts, method: 'DELETE' }),
    upload: (path, formData, opts = {}) => request(path, { ...opts, method: 'POST', body: formData, isForm: true }),
  };
})();
