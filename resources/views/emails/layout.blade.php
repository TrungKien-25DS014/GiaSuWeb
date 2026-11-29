{{--
  Layout chung cho mọi email của hệ thống (đặt lại mật khẩu, duyệt gia sư, ...).
  Email client không đọc được CSS var(--...) nên màu được ghi trực tiếp, lấy theo bảng màu trong public/css/design-tokens.css
  (brand-600 #2258CD, neutral-900 #1B1C1D, neutral-600 #64666B, surface-page #F2F2F3).
  Dùng: @extends('emails.layout') + @section('content') ... @endsection. Nút bấm: @include('emails.button', ['url' => ..., 'label' => ...]).
--}}
<!DOCTYPE html>
<html lang="vi">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', config('giasu.brand'))</title>
</head>
<body style="margin:0;padding:0;background:#F2F2F3;font-family:'Segoe UI',Arial,sans-serif;color:#1B1C1D;">
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F2F2F3;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#FFFFFF;border-radius:12px;overflow:hidden;">
          <tr>
            <td style="background:#2258CD;padding:20px 28px;color:#FFFFFF;font-size:20px;font-weight:700;">{{ config('giasu.brand') }}</td>
          </tr>
          <tr>
            <td style="padding:28px;font-size:15px;line-height:1.6;">
              @yield('content')
            </td>
          </tr>
          <tr>
            <td style="padding:16px 28px;background:#F2F2F3;color:#64666B;font-size:12px;line-height:1.5;">
              Đây là thư tự động từ {{ config('giasu.brand') }}, vui lòng không trả lời trực tiếp thư này.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
