<?php

namespace App\Modules\AuthAccess\Mail;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Services\AdvisorProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DistributorRejectedMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly User $user,
        public readonly Distributor $distributor,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Sobre tu solicitud de acceso | Portal Distribuidores',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.auth.distributor-rejected',
            text: 'emails.auth.distributor-rejected-text',
            with: [
                'user' => $this->user,
                'distributor' => $this->distributor,
                'contactEmail' => app(AdvisorProvider::class)->forDistributor($this->distributor)?->email
                    ?: (string) config('legal.controller.email'),
            ],
        );
    }
}
