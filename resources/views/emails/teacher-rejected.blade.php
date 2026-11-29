@extends('emails.layout')
@section('title', 'Hồ sơ gia sư chưa được duyệt')
@section('content')
  <p style="margin:0 0 12px;font-size:18px;font-weight:700;">Chào {{ $user->full_name }},</p>
  <p style="margin:0 0 12px;">Cảm ơn bạn đã đăng ký làm gia sư trên {{ config('giasu.brand') }}. Rất tiếc, hồ sơ gia sư của bạn <strong>chưa được quản trị viên duyệt</strong>.</p>

  <p style="margin:0 0 6px;font-weight:600;">Lý do</p>
  <p style="margin:0 0 16px;padding:12px 14px;background:#F5F6F8;border-left:4px solid #2258CD;border-radius:8px;">{!! nl2br(e($reason)) !!}</p>

  <p style="margin:0 0 12px;">
    Nếu bạn cần làm rõ lý do hoặc muốn trao đổi thêm về hồ sơ, hãy liên hệ quản trị viên của {{ config('giasu.brand') }}@if(!empty($contactEmail)) qua email <strong>{{ $contactEmail }}</strong>@endif.
  </p>

  <p style="margin:0;color:#64666B;font-size:13px;">Nếu bạn không đăng ký làm gia sư trên {{ config('giasu.brand') }}, hãy bỏ qua thư này.</p>
@endsection
