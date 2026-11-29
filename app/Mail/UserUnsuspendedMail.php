<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email báo tài khoản đã được mở khóa (thủ công bởi Admin hoặc tự động khi hết hạn). */
class UserUnsuspendedMail extends Mailable
{
    public function __construct(public User $user, public bool $automatic = false)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Tài khoản của bạn đã được mở khóa');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.user-unsuspended', with: ['loginUrl' => route('login')]);
    }
}
