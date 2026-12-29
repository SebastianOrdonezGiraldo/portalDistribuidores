<?php

namespace App\Modules\AuthAccess\Mail;

use App\Models\User;
use App\Modules\AuthAccess\Services\AccountInvitationService;
use App\Modules\Orders\Services\AdvisorProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Sent right away, never queued: the token would stay readable in the jobs table.
 */
class AccountInvitationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly User $user,
        private readonly string $token,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Crea tu contraseña | Portal Distribuidores');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.account-invitation',
            text: 'emails.auth.account-invitation-text',
            with: [
                'user' => $this->user,
                'companyName' => $this->user->distributor?->name,
                'advisor' => app(AdvisorProvider::class)->forUser($this->user),
                'days' => AccountInvitationService::daysValid(),
                'acceptUrl' => $this->acceptUrl(),
            ],
        );
    }

    public function acceptUrl(): string
    {
        return rtrim((string) config('app.url'), '/')
            .route('invitation.show', ['token' => $this->token, 'email' => $this->user->email], false);
    }
}
