(function () {
  function mount(container, session, enrollmentId) {
    if (session.rated_stars) {
      container.textContent = `Bạn đã đánh giá ${session.rated_stars}/5 sao.`;
      return;
    }
    if (!session.can_rate) return;

    container.innerHTML = `
      <details class="mt-2">
        <summary>Đánh giá gia sư</summary>
        <form class="mt-2">
          <div data-rating-alert role="alert"></div>
          <fieldset class="form-group">
            <legend class="form-label">Chọn số sao</legend>
            <div class="rating rating--input">
              ${[1, 2, 3, 4, 5].map((stars) => `
                <label class="rating__star-label">
                  <input type="radio" name="stars" value="${stars}" class="sr-only" aria-label="${stars} sao" required>
                  <span class="rating__star" aria-hidden="true">★</span>
                </label>`).join('')}
            </div>
          </fieldset>
          <label class="form-group">
            <span class="form-label">Nhận xét (không bắt buộc)</span>
            <textarea name="comment" class="form-textarea" maxlength="2000"></textarea>
          </label>
          <button type="submit" class="btn btn--primary btn--sm">Gửi đánh giá</button>
        </form>
      </details>`;

    const form = container.querySelector('form');
    const fields = form.elements;
    const button = form.querySelector('button');
    const alert = form.querySelector('[data-rating-alert]');
    form.addEventListener('change', () => {
      form.querySelectorAll('.rating__star').forEach((star, index) => {
        star.classList.toggle('rating__star--filled', index < Number(fields.stars.value));
      });
    });
    form.addEventListener('submit', async (event) => {
      event.preventDefault();
      if (button.disabled) return;
      GsUi.setLoading(button, true, 'Đang gửi…');
      try {
        const result = await GsApi.post('/teacher-ratings', {
          enrollment_id: enrollmentId,
          course_session_id: session.id,
          stars: Number(fields.stars.value),
          comment: fields.comment.value.trim() || null
        });
        session.rated_stars = result.stars;
        session.can_rate = false;
        container.setAttribute('role', 'status');
        container.textContent = `Đã gửi ${result.stars}/5 sao. Gia sư hiện có ${result.teacher_rating_total} sao tích lũy.`;
      } catch (error) {
        GsUi.showAlert(alert, GsUi.firstErrorMessage(error), 'danger');
      } finally {
        GsUi.setLoading(button, false);
      }
    });
  }

  window.GsSessionRating = { mount };
})();
