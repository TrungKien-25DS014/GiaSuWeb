@extends('emails.layout')
@section('title', 'Đặt lại mật khẩu')
@section('content')
  <p style="margin:0 0 12px;">Xin chào {{ $user->full_name }},</p>
  <p style="margin:0 0 12px;">Chúng tôi nhận được yêu cầu đặt lại mật khẩu cho tài khoản {{ config('giasu.brand') }} của bạn. Bấm nút bên dưới để tạo mật khẩu mới.</p>

  @include('emails.button', ['url' => $url, 'label' => 'Đặt lại mật khẩu'])

  <p style="margin:0 0 12px;">Liên kết có hiệu lực trong <strong>{{ $expireMinutes }} phút</strong> kể từ lúc bạn yêu cầu.</p>
  <p style="margin:0 0 6px;color:#64666B;font-size:13px;">Nếu nút không bấm được, hãy sao chép đường dẫn sau và dán vào trình duyệt:</p>
  <p style="margin:0 0 20px;font-size:13px;word-break:break-all;"><a href="{{ $url }}" style="color:#2258CD;">{{ $url }}</a></p>
  <p style="margin:0;color:#64666B;font-size:13px;">Nếu bạn không yêu cầu đặt lại mật khẩu, hãy bỏ qua thư này. Mật khẩu của bạn sẽ không thay đổi.</p>
@endsection
