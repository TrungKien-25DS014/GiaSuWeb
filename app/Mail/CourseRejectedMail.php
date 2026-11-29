<?php

namespace App\Mail;

use App\Models\Course;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email báo khóa học bị Admin từ chối (kèm lý do). Cùng layout emails.layout với mail duyệt hồ sơ gia sư. */
class CourseRejectedMail extends Mailable
{
    public function __construct(public User $user, public Course $course, public string $reason)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Khóa học "'.$this->course->subject.'" chưa được duyệt');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.course-rejected', with: ['loginUrl' => route('login')]);
    }
}
