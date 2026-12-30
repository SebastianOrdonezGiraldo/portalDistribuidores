<?php

namespace App\Modules\AuthAccess\Mail;

use App\View\Composers\SupportContactData;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tells the owner of an account that its password or its login email changed.
 */
class AccountChangedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly bool $emailChanged,
        public readonly CarbonImmutable $changedAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title().' | Portal Distribuidores');
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.account-changed',
            text: 'emails.auth.account-changed-text',
            with: [
                'title' => $this->title(),
                'when' => $this->changedAt->format('d/m/Y').' a las '.$this->changedAt->format('H:i'),
                'resetUrl' => rtrim((string) config('app.url'), '/').route('password.request', absolute: false),
                'supportUrl' => SupportContactData::forView()['supportWhatsappUrl'],
            ],
        );
    }

    private function title(): string
    {
        return $this->emailChanged ? 'Cambió el correo de tu cuenta' : 'Cambió la contraseña de tu cuenta';
    }
}
