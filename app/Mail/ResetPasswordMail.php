<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Email atur ulang password. Tampilan HTML dibuat sendiri di resources/views/emails. */
class ResetPasswordMail extends Mailable
{
    public string $url;

    public int $expireMinutes;

    public function __construct(public User $user, string $token)
    {
        $this->url = route('password.reset', ['token' => $token, 'email' => $user->email]);
        $this->expireMinutes = (int) config('auth.passwords.users.expire', 60);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Atur ulang password akun Yifang Blog'));
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.reset-password',
            text: 'emails.reset-password-text',
        );
    }
}
