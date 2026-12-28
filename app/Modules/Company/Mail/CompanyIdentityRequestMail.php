<?php

namespace App\Modules\Company\Mail;

use App\Modules\Company\Models\CompanyIdentityRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Pending: tells the admin there is a request. Reviewed: tells the client the answer.
 */
class CompanyIdentityRequestMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /** The status is captured so a late job never sends the wrong text to the wrong person. */
    public readonly string $status;

    public function __construct(
        public readonly CompanyIdentityRequest $identityRequest,
    ) {
        $this->status = $identityRequest->status;
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading().match ($this->status) {
            CompanyIdentityRequest::PENDING => ': '.$this->identityRequest->previous_name,
            default => ' | Portal Distribuidores',
        });
    }

    public function content(): Content
    {
        $pending = $this->status === CompanyIdentityRequest::PENDING;

        return new Content(
            view: 'emails.company.identity-request',
            text: 'emails.company.identity-request-text',
            with: [
                'request' => $this->identityRequest,
                'heading' => $this->heading(),
                'intro' => match ($this->status) {
                    CompanyIdentityRequest::PENDING => "{$this->identityRequest->previous_name} pide cambiar sus datos. No cambian hasta que apruebes la solicitud.",
                    CompanyIdentityRequest::APPROVED => 'Los nuevos datos ya aparecen en tu empresa y se usarán en tus próximos pedidos.',
                    default => 'Los datos de tu empresa siguen igual.',
                },
                'note' => $pending ? $this->identityRequest->reason : $this->identityRequest->review_note,
                'ctaLabel' => $pending ? 'Revisar la solicitud' : 'Ver datos de empresa',
                'ctaUrl' => $pending
                    ? route('admin.distributors.edit', $this->identityRequest->distributor_id)
                    : route('empresa.profile.edit'),
            ],
        );
    }

    private function heading(): string
    {
        return match ($this->status) {
            CompanyIdentityRequest::PENDING => 'Solicitud para cambiar Razón Social o NIT',
            CompanyIdentityRequest::APPROVED => 'Aprobamos el cambio de datos de tu empresa',
            default => 'No aprobamos el cambio de datos de tu empresa',
        };
    }
}
