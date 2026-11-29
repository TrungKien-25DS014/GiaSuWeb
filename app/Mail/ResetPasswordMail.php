<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email đặt lại mật khẩu (tiếng Việt). Dùng chung layout emails.layout với các email khác (vd duyệt gia sư). */
class ResetPasswordMail extends Mailable
{
    public function __construct(public User $user, public string $url, public int $expireMinutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Đặt lại mật khẩu tài khoản '.config('giasu.brand'));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reset-password');
    }
}
