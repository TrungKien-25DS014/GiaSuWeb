@extends('emails.layout')
@section('title', 'Tài khoản đã được mở khóa')
@section('content')
  <p style="margin:0 0 12px;font-size:18px;font-weight:700;">Chào {{ $user->full_name }},</p>
  @if($automatic)
    <p style="margin:0 0 12px;">Thời hạn tạm khóa đã kết thúc, tài khoản của bạn trên {{ config('giasu.brand') }} đã được <strong>tự động mở khóa</strong>.</p>
  @else
    <p style="margin:0 0 12px;">Tài khoản của bạn trên {{ config('giasu.brand') }} đã được quản trị viên <strong>mở khóa</strong>.</p>
  @endif
  <p style="margin:0 0 12px;">Bạn có thể đăng nhập và tiếp tục sử dụng bình thường.</p>

  @include('emails.button', ['url' => $loginUrl, 'label' => 'Đăng nhập'])

  <p style="margin:0;color:#64666B;font-size:13px;">Nếu bạn không sử dụng {{ config('giasu.brand') }}, hãy bỏ qua thư này.</p>
@endsection
