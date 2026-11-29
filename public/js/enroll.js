// Đăng ký khóa học (học sinh): mọi nút có [data-enroll-course="<course_id>"] đều gọi POST /api/enrollments.
// Số liệu hợp lệ (chỗ trống, khóa còn mở, trùng đăng ký) do backend quyết định.
(function () {
  document.addEventListener('click', (e) => {
    const btn = e.target.closest('[data-enroll-course]');
    if (!btn || btn.disabled) return;
    e.preventDefault();

    GsUi.setLoading(btn, true, 'Đang đăng ký…');
    GsApi.post('/enrollments', { course_id: btn.dataset.enrollCourse })
      .then(() => { window.location.href = GS_CONFIG.ROUTES.studentCourses + '?registered=1'; })
      .catch((err) => {
        GsUi.setLoading(btn, false);
        window.alert(GsUi.firstErrorMessage(err));
      });
  });
})();
