{{-- Thanh menu Admin nằm ngang, dùng cho các trang dùng chung với người dùng khác (Thành tích, Cộng đồng). Chỉ hiện với Admin. --}}
@if(auth()->check() && auth()->user()->role === 'admin')
  <nav class="admin-bar" aria-label="Điều hướng quản trị">
    <div class="container admin-bar__inner">
      @include('components.admin-menu', ['variant' => 'bar'])
    </div>
  </nav>
@endif
