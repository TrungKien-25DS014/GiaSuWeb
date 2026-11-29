@extends('emails.layout')
@section('title', 'Khóa học chưa được duyệt')
@section('content')
  <p style="margin:0 0 12px;font-size:18px;font-weight:700;">Chào {{ $user->full_name }},</p>
  <p style="margin:0 0 12px;">Khóa học <strong>{{ $course->subject }}</strong> của bạn trên {{ config('giasu.brand') }} chưa được quản trị viên duyệt.</p>

  <p style="margin:0 0 6px;font-weight:600;">Lý do</p>
  <p style="margin:0 0 16px;padding:12px 14px;background:#F5F6F8;border-radius:8px;">{{ $reason }}</p>

  <p style="margin:0 0 12px;">Bạn có thể chỉnh lại thông tin theo góp ý rồi chọn "Đăng ký môn dạy" để gửi khóa học mới.</p>

  @include('emails.button', ['url' => $loginUrl, 'label' => 'Đăng nhập'])

  <p style="margin:0;color:#64666B;font-size:13px;">Nếu bạn không thực hiện đăng ký khóa học này, hãy bỏ qua thư này.</p>
@endsection
