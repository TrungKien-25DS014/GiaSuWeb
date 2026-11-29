@extends('emails.layout')
@section('title', 'Hồ sơ gia sư đã được duyệt')
@section('content')
  <p style="margin:0 0 12px;font-size:18px;font-weight:700;">Chúc mừng {{ $user->full_name }}! 🎉</p>
  <p style="margin:0 0 12px;">Hồ sơ gia sư của bạn trên {{ config('giasu.brand') }} đã được quản trị viên <strong>duyệt</strong>. Từ bây giờ bạn có thể bắt đầu giảng dạy trên nền tảng.</p>

  @include('emails.button', ['url' => $loginUrl, 'label' => 'Đăng nhập'])

  <p style="margin:0 0 6px;font-weight:600;">Bước tiếp theo</p>
  <ol style="margin:0 0 16px;padding-left:20px;">
    <li>Đăng nhập bằng email bạn đã đăng ký.</li>
    <li>Chọn "Đăng ký môn dạy" để tạo khóa học đầu tiên.</li>
    <li>Khóa học sẽ hiển thị công khai sau khi quản trị viên duyệt.</li>
  </ol>
  <p style="margin:0;color:#64666B;font-size:13px;">Nếu bạn không đăng ký làm gia sư trên {{ config('giasu.brand') }}, hãy bỏ qua thư này.</p>
@endsection
