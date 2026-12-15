@php
  /** @var \Illuminate\Pagination\LengthAwarePaginator $posts */
  $viewer = auth()->user();
  $roleLabels = ['student' => 'Học sinh', 'teacher' => 'Gia sư', 'admin' => 'Quản trị viên'];
  $initials = function (?string $name): string {
    $words = array_values(array_filter(preg_split('/\s+/u', trim((string) $name))));
    if (! $words) return '?';
    return mb_strtoupper(mb_substr($words[0], 0, 1).(count($words) > 1 ? mb_substr(end($words), 0, 1) : ''));
  };
  $hasFilter = $filters['q'] !== '' || $filters['role'] !== '';
  // URL giữ lại các bộ lọc còn lại khi đổi tab/sắp xếp (bỏ page để về trang 1)
  $tabUrl = fn (string $role) => route($communityRoute, array_filter([
    'q' => $filters['q'] ?: null,
    'sort' => $filters['sort'] !== 'latest' ? $filters['sort'] : null,
    'role' => $role ?: null,
  ]));
  $tabs = ['' => 'Tất cả', 'student' => 'Học sinh', 'teacher' => 'Gia sư'];
  $heart = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.5 1-1.1a5.5 5.5 0 0 0 0-7.8Z"/></svg>';
  $bubble = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12a8 8 0 0 1-11.6 7.1L3 21l1.9-5.4A8 8 0 1 1 21 12Z"/></svg>';
  $shield = '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3 4 6v6c0 4.5 3.2 8 8 9 4.8-1 8-4.5 8-9V6l-8-3Z"/><path d="m9 12 2 2 4-4"/></svg>';
@endphp
<div class="container ca-body">
  @include('components.flash')

  @if($isAdminPage)
    <section class="admin-community__stats" aria-label="Thống kê cộng đồng">
      <article><strong>{{ number_format($communityStats['posts']) }}</strong><span>Bài đã duyệt</span></article>
      <article><strong>{{ number_format($communityStats['likes']) }}</strong><span>Lượt thích</span></article>
      <article><strong>{{ number_format($communityStats['comments']) }}</strong><span>Bình luận</span></article>
      <article><strong>{{ number_format($communityStats['my_posts']) }}</strong><span>Bài do bạn đăng</span></article>
    </section>
  @endif

  <div class="cm-layout">
    {{-- ======================= CỘT TRÁI: tạo bài, bộ lọc, bảng tin ======================= --}}
    <div class="cm-main">
      @auth
        <form method="POST" action="{{ route('community.store') }}" enctype="multipart/form-data" class="ui2-card cm-composer" id="cm-composer" data-reveal="fade-up">
          @csrf
          @if($isAdminPage)<input type="hidden" name="origin" value="admin">@endif
          @if($filters['q'] !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
          @if($filters['role'] !== '')<input type="hidden" name="role" value="{{ $filters['role'] }}">@endif
          @if($filters['sort'] !== 'latest')<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
          <div class="cm-composer__row">
            <span class="cm-avatar cm-avatar--lg">
              @if($viewer->avatar_url)<img src="{{ $viewer->avatar_url }}" alt="Ảnh đại diện của {{ $viewer->full_name }}">@else{{ $initials($viewer->full_name) }}@endif
            </span>
            <textarea id="cm-composer-input" name="content" class="cm-composer__input{{ $errors->has('content') ? ' is-invalid' : '' }}" rows="1"
                      placeholder="Hôm nay, bạn đã học được điều gì?" aria-label="Nội dung bài viết" maxlength="5000">{{ old('content') }}</textarea>
          </div>
          <div class="cm-composer__attachments">
            <label for="cm-attachments">Ảnh hoặc tài liệu (tối đa 10 tệp, 10 MB/tệp)</label>
            <input id="cm-attachments" name="attachments[]" type="file" multiple
                   accept=".jpg,.jpeg,.png,.webp,.pdf,.docx,.xlsx,.pptx,image/jpeg,image/png,image/webp,application/pdf">
            <div class="cm-attachment-preview" data-attachment-preview aria-live="polite"></div>
            @error('attachments')<p class="ach-error" role="alert">{{ $message }}</p>@enderror
            @error('attachments.*')<p class="ach-error" role="alert">{{ $message }}</p>@enderror
          </div>
          @error('content')<p class="ach-error" style="padding:0 var(--space-6) var(--space-3)" role="alert"><svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="display:inline-block;vertical-align:text-bottom"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg> {{ $message }}</p>@enderror
          <div class="cm-composer__foot">
            <span class="cm-note">{!! $shield !!} Bài viết được duyệt trước khi hiển thị</span>
            <button type="submit" class="ui2-btn" data-loading-text="Đang gửi…">Chia sẻ bài viết</button>
          </div>
          <a class="cm-linkbtn cm-mine-link" href="{{ route('community.mine') }}">Quản lý bài đăng của tôi</a>
        </form>
      @else
        <div class="ui2-card cm-composer" data-reveal="fade-up">
          <div class="cm-composer__row">
            <span class="cm-avatar cm-avatar--lg" aria-hidden="true">
              <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m22 10-10-5L2 10l10 5 10-5Z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/></svg>
            </span>
            <div class="cm-composer__fake">Hôm nay, bạn đã học được điều gì?</div>
          </div>
          <div class="cm-composer__foot">
            <span class="cm-note">{!! $shield !!} Bài viết được duyệt trước khi hiển thị</span>
            <a href="{{ route('login') }}" class="cm-linkbtn" data-auth-modal="login">Đăng nhập để chia sẻ
              <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg></a>
          </div>
        </div>
      @endauth

      {{-- Bộ lọc theo vai trò tác giả + sắp xếp: đều là truy vấn thật phía server --}}
      <div class="cm-toolbar">
        <nav class="cm-tabs" aria-label="Lọc bài viết theo tác giả">
          @foreach($tabs as $roleKey => $label)
            <a class="cm-tab" href="{{ $tabUrl($roleKey) }}" @if($filters['role'] === $roleKey) aria-current="page" @endif>{{ $label }}</a>
          @endforeach
        </nav>
        <form method="GET" action="{{ route($communityRoute) }}" class="cm-sort">
          @if($filters['q'] !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
          @if($filters['role'] !== '')<input type="hidden" name="role" value="{{ $filters['role'] }}">@endif
          <label class="sr-only" for="cm-sort-select" style="position:absolute;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0)">Sắp xếp</label>
          <select id="cm-sort-select" name="sort" data-autosubmit>
            <option value="latest" @selected($filters['sort'] === 'latest')>Mới nhất</option>
            <option value="likes" @selected($filters['sort'] === 'likes')>Nhiều lượt thích</option>
            <option value="comments" @selected($filters['sort'] === 'comments')>Nhiều bình luận</option>
          </select>
          <noscript><button type="submit" class="ui2-btn ui2-btn--ghost">Áp dụng</button></noscript>
        </form>
      </div>

      @if($filters['q'] !== '')
        <p class="text-secondary text-sm" role="status">Kết quả cho “<strong>{{ $filters['q'] }}</strong>” — {{ $posts->total() }} bài viết.
          <a class="cm-linkbtn" href="{{ route($communityRoute, array_filter(['role' => $filters['role'] ?: null, 'sort' => $filters['sort'] !== 'latest' ? $filters['sort'] : null])) }}">Xóa tìm kiếm</a></p>
      @endif

      @forelse($posts as $post)
        @php
          $author = $post->author;
          $liked = (bool) ($post->liked_by_me ?? false);
        @endphp
        <article class="ui2-card cm-post" id="post-{{ $post->id }}" @if($loop->index < 3) data-reveal="fade-up" @endif>
          <header class="cm-post__head">
            <span class="cm-avatar cm-avatar--lg">
              @if($author?->avatar_url)<img src="{{ $author->avatar_url }}" alt="Ảnh đại diện của {{ $author->full_name }}" loading="lazy">@else{{ $initials($author?->full_name) }}@endif
            </span>
            <div>
              <p class="cm-post__name">{{ $author?->full_name ?: 'Người dùng' }}</p>
              <p class="cm-post__meta">
                @if($author?->role)<span>{{ $roleLabels[$author->role] ?? ucfirst($author->role) }}</span>@endif
                <span><time datetime="{{ $post->created_at->toIso8601String() }}" title="{{ $post->created_at->format('d/m/Y H:i') }}">{{ $post->created_at->diffForHumans() }}</time></span>
              </p>
            </div>
            @if($viewer && $viewer->id === $post->author_id)
              <div class="cm-post__owner-actions">
                <a class="cm-linkbtn" href="{{ route('community.posts.edit', $post) }}">Sửa</a>
                <form method="POST" action="{{ route('community.posts.destroy', $post) }}" onsubmit="return confirm('Xóa bài đăng này?')">
                  @csrf @method('DELETE')
                  <button type="submit" class="cm-linkbtn cm-linkbtn--danger">Xóa</button>
                </form>
              </div>
            @endif
          </header>

          <div class="cm-post__body" data-post-body>{{ $post->content }}</div>
          @if($post->attachments->isNotEmpty())
            <div class="cm-media-grid" aria-label="Tệp đính kèm">
              @foreach($post->attachments as $attachment)
                @if($attachment->is_image)
                  <a class="cm-media-image" href="{{ $attachment->url }}" target="_blank" rel="noopener">
                    <img src="{{ $attachment->url }}" alt="Ảnh đính kèm: {{ $attachment->original_name }}" loading="lazy">
                  </a>
                @else
                  <a class="cm-media-file" href="{{ $attachment->url }}">
                    <span aria-hidden="true">📎</span>
                    <span>{{ $attachment->original_name }}</span>
                    <small>{{ number_format($attachment->size / 1048576, 1) }} MB</small>
                  </a>
                @endif
              @endforeach
            </div>
          @endif

          <div class="cm-post__stats">
            <span>
              @foreach(['like' => ['👍', 'reaction_like_count'], 'love' => ['❤️', 'reaction_love_count'], 'haha' => ['😂', 'reaction_haha_count'], 'wow' => ['😮', 'reaction_wow_count'], 'sad' => ['😢', 'reaction_sad_count'], 'angry' => ['😡', 'reaction_angry_count']] as $reaction)
                @if(($post->{$reaction[1]} ?? 0) > 0){{ $reaction[0] }} {{ $post->{$reaction[1]} }} @endif
              @endforeach
              {{ $post->likes_count }} cảm xúc
            </span>
            <span>{{ $post->comments_count }} bình luận</span>
          </div>

          <div class="cm-post__actions">
            @auth
              <form method="POST" action="{{ route('community.like', $post) }}">
                @csrf
                  @if($isAdminPage)<input type="hidden" name="origin" value="admin">@endif
                  @if($filters['q'] !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                  @if($filters['role'] !== '')<input type="hidden" name="role" value="{{ $filters['role'] }}">@endif
                  @if($filters['sort'] !== 'latest')<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
                <button type="submit" class="cm-action{{ $liked ? ' cm-action--liked' : '' }}" aria-pressed="{{ $liked ? 'true' : 'false' }}">
                  {{ ['like' => '👍', 'love' => '❤️', 'haha' => '😂', 'wow' => '😮', 'sad' => '😢', 'angry' => '😡'][$post->my_reaction ?? 'like'] ?? '👍' }}
                  {{ $liked ? 'Bỏ cảm xúc' : 'Thích' }}
                </button>
              </form>
              <details class="cm-reaction-picker">
                <summary aria-label="Chọn cảm xúc">😊 Cảm xúc</summary>
                <div class="cm-reaction-picker__items">
                  @foreach(['like' => '👍', 'love' => '❤️', 'haha' => '😂', 'wow' => '😮', 'sad' => '😢', 'angry' => '😡'] as $reactionName => $emoji)
                    <form method="POST" action="{{ route('community.reaction', $post) }}">
                      @csrf
                      @if($isAdminPage)<input type="hidden" name="origin" value="admin">@endif
                      @if($filters['q'] !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                      @if($filters['role'] !== '')<input type="hidden" name="role" value="{{ $filters['role'] }}">@endif
                      @if($filters['sort'] !== 'latest')<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
                      <button type="submit" name="reaction" value="{{ $reactionName }}" aria-label="Thả cảm xúc {{ $reactionName }}"
                              aria-pressed="{{ ($post->my_reaction ?? null) === $reactionName ? 'true' : 'false' }}">{{ $emoji }}</button>
                    </form>
                  @endforeach
                </div>
              </details>
            @else
              <a href="{{ route('login') }}" class="cm-action" data-auth-modal="login">{!! $heart !!} Thích</a>
            @endauth
            <button type="button" class="cm-action" data-toggle-comments aria-expanded="true" aria-controls="comments-{{ $post->id }}">{!! $bubble !!} Bình luận</button>
          </div>

          {{-- Khu bình luận: JS thu gọn lúc tải trang và mở bằng nút "Bình luận"; không có JS thì luôn hiển thị đầy đủ --}}
          <div class="cm-comments__panel" id="comments-{{ $post->id }}" data-comments-panel>
            @if($post->comments->isNotEmpty())
              <ul class="cm-comments__list">
                @foreach($post->comments as $comment)
                  <li class="cm-comment">
                    <strong>{{ $comment->author?->full_name ?: 'Người dùng' }}</strong>
                    <time datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans() }}</time>
                    <p>{{ $comment->content }}</p>
                  </li>
                @endforeach
              </ul>
            @endif
            @auth
              <form method="POST" action="{{ route('community.comment', $post) }}" class="cm-commentform">
                @csrf
                @if($isAdminPage)<input type="hidden" name="origin" value="admin">@endif
                @if($filters['q'] !== '')<input type="hidden" name="q" value="{{ $filters['q'] }}">@endif
                @if($filters['role'] !== '')<input type="hidden" name="role" value="{{ $filters['role'] }}">@endif
                @if($filters['sort'] !== 'latest')<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
                <input type="text" name="content" placeholder="Viết bình luận…" aria-label="Viết bình luận" required maxlength="2000">
                <button type="submit" class="ui2-btn" data-loading-text="Đang gửi…">Gửi</button>
              </form>
            @else
              <p class="text-secondary text-sm" style="margin-top:var(--space-3)"><a class="cm-linkbtn" href="{{ route('login') }}" data-auth-modal="login">Đăng nhập</a> để bình luận.</p>
            @endauth
          </div>
        </article>
      @empty
        <div class="ui2-card cm-empty">
          @if($hasFilter)
            <strong>Không tìm thấy bài viết phù hợp</strong>
            Thử đổi từ khóa hoặc bộ lọc.             <a class="cm-linkbtn" href="{{ route($communityRoute) }}">Xem tất cả bài viết</a>
          @else
            <strong>Chưa có bài đăng nào được duyệt</strong>
            Hãy là người đầu tiên chia sẻ điều bạn vừa học được.
          @endif
        </div>
      @endforelse

      @if($posts->hasPages())
        <nav class="cm-pager flex-between" aria-label="Phân trang bài viết">
          @if($posts->onFirstPage())<span></span>@else<a class="ui2-btn ui2-btn--ghost" href="{{ $posts->previousPageUrl() }}">← Bài mới hơn</a>@endif
          <span class="text-secondary text-sm">Trang {{ $posts->currentPage() }}/{{ $posts->lastPage() }}</span>
          @if($posts->hasMorePages())<a class="ui2-btn ui2-btn--ghost" href="{{ $posts->nextPageUrl() }}">Bài cũ hơn →</a>@else<span></span>@endif
        </nav>
      @endif

      @if($posts->count() > 0 && ! $posts->hasMorePages())
        <p class="cm-end">Bạn đã xem hết các bài viết</p>
      @endif
    </div>

    {{-- ======================= CỘT PHẢI: tìm kiếm, nội quy, tiện ích ======================= --}}
    <aside class="cm-side" aria-label="Tiện ích cộng đồng">
      <form method="GET" action="{{ route($communityRoute) }}" class="ui2-card cm-search" role="search" data-reveal="fade-up" data-reveal-delay="60">
        @if($filters['role'] !== '')<input type="hidden" name="role" value="{{ $filters['role'] }}">@endif
        @if($filters['sort'] !== 'latest')<input type="hidden" name="sort" value="{{ $filters['sort'] }}">@endif
        <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>
        <input type="search" name="q" value="{{ $filters['q'] }}" placeholder="Tìm trong cộng đồng..." aria-label="Tìm trong cộng đồng" maxlength="100">
      </form>

      <section class="ui2-card cm-rules" data-reveal="fade-up" data-reveal-delay="120">
        <span class="cm-rules__icon">{!! str_replace('width="16" height="16"', 'width="26" height="26"', $shield) !!}</span>
        <h2>Cùng xây dựng một cộng đồng tích cực</h2>
        <p>Một không gian an toàn để học hỏi và chia sẻ.</p>
        <ol>
          <li><b>01</b> Tôn trọng gia sư và học viên khác.</li>
          <li><b>02</b> Không đăng nội dung quảng cáo ngoài nền tảng.</li>
          <li><b>03</b> Bài đăng vi phạm sẽ bị Admin từ chối duyệt.</li>
        </ol>
        <p class="cm-rules__foot">{!! $shield !!} Được kiểm duyệt bởi Admin</p>
      </section>

      @if($myPosts->isNotEmpty())
        <section class="ui2-card cm-mine" data-reveal="fade-up" data-reveal-delay="160">
          <h2><a href="{{ route('community.mine') }}">Bài đăng của tôi</a></h2>
          <ul>
            @foreach($myPosts as $mine)
              <li>
                <span>{{ \Illuminate\Support\Str::limit($mine->content, 40) }}</span>
                <span class="badge {{ ['approved' => 'badge--success', 'pending' => 'badge--warning', 'rejected' => 'badge--danger'][$mine->status] ?? 'badge--info' }}">
                  {{ ['approved' => 'Đã duyệt', 'pending' => 'Chờ duyệt', 'rejected' => 'Bị từ chối'][$mine->status] ?? $mine->status }}
                </span>
              </li>
            @endforeach
          </ul>
        </section>
      @endif

      <a href="{{ route($isAdminPage ? 'admin.achievements' : 'achievements') }}" class="cm-cta" data-reveal="fade-up" data-reveal-delay="200">
        <span class="cm-cta__eyebrow">
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m12 3 1.8 4.7L18.5 9l-4.7 1.8L12 15.5l-1.8-4.7L5.5 9l4.7-1.3L12 3Z"/></svg>
          Mỗi nỗ lực đều có giá trị
        </span>
        <h2>Những bước tiến đáng tự hào.</h2>
        <p>Cùng ghi nhận hành trình của học sinh và gia sư.</p>
        <span class="cm-cta__link">Khám phá bảng thành tích
          <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg></span>
        <span class="cm-cta__bars" aria-hidden="true"><span></span><span></span><span>
          <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="m22 10-10-5L2 10l10 5 10-5Z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/></svg></span></span>
      </a>

      <p class="cm-tagline">Học hỏi. Kết nối. Trưởng thành.</p>
    </aside>
  </div>
</div>
