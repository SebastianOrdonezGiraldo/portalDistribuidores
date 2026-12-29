<?php

namespace App\Modules\AuthAccess\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Link to choose another password, asked by the person or sent by an admin.
 * Body of the framework notification ResetPassword (AppServiceProvider).
 */
class PasswordResetMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly User $user,
        private readonly string $token,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Cambia tu contraseña | Portal Distribuidores');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.password-reset',
            text: 'emails.auth.password-reset-text',
            with: [
                'user' => $this->user,
                'minutes' => (int) config('auth.passwords.users.expire'),
                'resetUrl' => rtrim((string) config('app.url'), '/')
                    .route('password.reset', ['token' => $this->token, 'email' => $this->user->email], false),
            ],
        );
    }
}
