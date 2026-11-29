@extends('emails.layout')
@section('title', $permanent ? 'Tài khoản bị khóa vĩnh viễn' : 'Tài khoản bị tạm khóa')
@section('content')
  <p style="margin:0 0 12px;font-size:18px;font-weight:700;">Chào {{ $user->full_name }},</p>
  @if($permanent)
    <p style="margin:0 0 12px;">Tài khoản của bạn trên {{ config('giasu.brand') }} đã bị quản trị viên <strong>khóa vĩnh viễn</strong>.</p>
  @else
    <p style="margin:0 0 12px;">Tài khoản của bạn trên {{ config('giasu.brand') }} đã bị quản trị viên <strong>tạm khóa đến {{ $untilText }}</strong>. Sau thời điểm này tài khoản sẽ được tự động mở khóa.</p>
  @endif

  <p style="margin:0 0 6px;font-weight:600;">Lý do</p>
  <p style="margin:0 0 16px;padding:12px 14px;background:#F5F6F8;border-left:4px solid #2258CD;border-radius:8px;">{!! nl2br(e($reason)) !!}</p>

  <p style="margin:0 0 12px;">Trong thời gian bị khóa, bạn không thể đăng nhập hoặc sử dụng hệ thống.
    Nếu bạn cho rằng đây là nhầm lẫn, hãy liên hệ quản trị viên của {{ config('giasu.brand') }}@if(!empty($contactEmail)) qua email <strong>{{ $contactEmail }}</strong>@endif.</p>

  <p style="margin:0;color:#64666B;font-size:13px;">Nếu bạn không sử dụng {{ config('giasu.brand') }}, hãy bỏ qua thư này.</p>
@endsection
