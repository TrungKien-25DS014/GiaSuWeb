<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email "trúng tuyển": hồ sơ gia sư đã được admin duyệt. Dùng chung layout emails.layout (Phần 4 thêm mail từ chối theo cùng mẫu). */
class TeacherApprovedMail extends Mailable
{
    public function __construct(public User $user)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Chúc mừng! Hồ sơ gia sư của bạn đã được duyệt');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.teacher-approved', with: ['loginUrl' => route('login')]);
    }
}
