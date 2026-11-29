<?php

namespace App\Mail;

use App\Models\User;
use App\Models\UserSuspension;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email báo tài khoản bị Admin khóa (có thời hạn hoặc vĩnh viễn) kèm lý do. Dùng emails.layout như các mail khác. */
class UserSuspendedMail extends Mailable
{
    public function __construct(public User $user, public UserSuspension $suspension)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->suspension->isPermanent()
            ? 'Tài khoản của bạn đã bị khóa vĩnh viễn'
            : 'Tài khoản của bạn đã bị tạm khóa');
    }

    public function content(): Content
    {
        $until = $this->suspension->suspended_until?->timezone(config('app.timezone'));

        return new Content(view: 'emails.user-suspended', with: [
            'permanent' => $this->suspension->isPermanent(),
            'untilText' => $until ? $until->format('H:i').' ngày '.$until->format('d/m/Y') : null,
            'reason' => $this->suspension->reason,
            'contactEmail' => config('giasu.legal.contact_email'),
        ]);
    }
}
