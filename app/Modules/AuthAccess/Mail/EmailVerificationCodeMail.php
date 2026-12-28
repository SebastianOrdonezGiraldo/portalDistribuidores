<?php

namespace App\Modules\AuthAccess\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EmailVerificationCodeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $recipientName,
        public readonly string $code,
        public readonly string $intro = 'Ya casi terminas. Usa este código para confirmar tu correo y continuar con tu solicitud como distribuidor.',
        public readonly string $ignore = 'Si no realizaste este registro, puedes ignorar este correo de forma segura.',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Código de verificación | Portal Distribuidores',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.email-verification-code',
            text: 'emails.auth.email-verification-code-text',
            with: [
                'recipientName' => $this->recipientName,
                'code' => $this->code,
                'intro' => $this->intro,
                'ignore' => $this->ignore,
            ],
        );
    }
}
