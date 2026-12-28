<?php

namespace App\Modules\Orders\Mail;

use App\Modules\Orders\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderCreatedNotificationMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly string $pdfContents,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->order->requiresManualPayment() ? 'Pedido nuevo, espera pago: ' : 'Cotización nueva: ')
                .$this->order->oc_number.', '.$this->order->company_name,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.created',
            text: 'emails.orders.created-text',
            with: [
                'order' => $this->order,
                'heading' => $this->order->requiresManualPayment() ? 'Pedido nuevo, espera pago' : 'Cotización nueva',
                'intro' => $this->order->requiresManualPayment()
                    ? "Tu cliente {$this->order->company_name} va a pagar por {$this->order->payment_method?->label()}. Te avisaremos cuando envíe el comprobante."
                    : "Tu cliente {$this->order->company_name} pidió una cotización. No ha elegido pagar todavía.",
                'orderUrl' => route('admin.orders.show', $this->order),
            ],
        );
    }

    public function attachments(): array
    {
        return [
            Attachment::fromData(
                fn () => $this->pdfContents,
                $this->order->oc_number.'.pdf',
            )
                ->withMime('application/pdf'),
        ];
    }
}
