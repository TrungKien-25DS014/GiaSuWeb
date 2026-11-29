<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email báo hồ sơ gia sư chưa được duyệt, kèm lý do Admin nhập. Cùng layout emails.layout với TeacherApprovedMail. */
class TeacherRejectedMail extends Mailable
{
    public function __construct(public User $user, public string $reason)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Hồ sơ gia sư của bạn chưa được duyệt');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.teacher-rejected', with: [
            'contactEmail' => config('giasu.legal.contact_email'),
        ]);
    }
}
