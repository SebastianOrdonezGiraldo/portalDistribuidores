<?php

namespace App\Modules\Orders\Mail;

use App\Modules\Orders\DTOs\AdvisorData;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\OrderStatusNotice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStatusCustomerMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly OrderStatusNotice $notice,
        public readonly ?AdvisorData $advisor = null,
        public readonly ?string $reason = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading().' | Import Corporal');
    }

    public function content(): Content
    {
        $question = "Hola, tengo una consulta sobre {$this->documentName()} {$this->order->oc_number}.";

        return new Content(
            view: 'emails.orders.status-notice',
            text: 'emails.orders.status-notice-text',
            with: [
                'heading' => $this->heading(),
                'messageText' => $this->messageText(),
                'rows' => $this->rows(),
                'paymentHint' => $this->notice === OrderStatusNotice::Cancelled && filled($this->order->payment_receipt_path),
                'advisorName' => $this->advisor?->validName(),
                'advisorEmail' => $this->advisor?->validEmail(),
                'advisorWhatsappUrl' => $this->advisor?->whatsappUrl($question),
                // Guest orders open only in the browser that made them, so they get no link.
                'orderUrl' => $this->order->user?->isDistributor() ? route('empresa.orders.show', $this->order) : null,
            ],
        );
    }

    private function heading(): string
    {
        $number = $this->order->oc_number;

        return match ($this->notice) {
            OrderStatusNotice::Dispatched => "Tu pedido {$number} va en camino",
            OrderStatusNotice::ShippingUpdated => "Guía de envío de tu pedido {$number}",
            OrderStatusNotice::Cancelled => $this->order->requiresManualPayment()
                ? "Tu pedido {$number} fue cancelado"
                : "Tu cotización {$number} fue cancelada",
        };
    }

    private function documentName(): string
    {
        return $this->notice === OrderStatusNotice::Cancelled && ! $this->order->requiresManualPayment() ? 'la cotización' : 'el pedido';
    }

    private function messageText(): string
    {
        return match ($this->notice) {
            OrderStatusNotice::Dispatched => filled($this->order->tracking_number)
                ? 'Ya despachamos tu pedido. Con este número de guía puedes seguirlo en la página de la transportadora.'
                : 'Ya despachamos tu pedido. Este envío no tiene número de guía; si necesitas saber cuándo llega, escríbele a tu asesor.',
            OrderStatusNotice::ShippingUpdated => 'Estos son los datos de envío actualizados de tu pedido. Usa este número de guía.',
            OrderStatusNotice::Cancelled => 'Ya no lo vamos a preparar y sus unidades dejaron de estar apartadas.',
        };
    }

    /** @return array<string, string> */
    private function rows(): array
    {
        $delivery = collect([$this->order->company_address, $this->order->city, $this->order->department])->filter()->implode(', ');

        return array_filter($this->notice === OrderStatusNotice::Cancelled
            ? [
                'Motivo' => $this->reason,
                'Total' => '$'.number_format((float) $this->order->total_amount, 0, ',', '.'),
            ]
            : [
                'Número de guía' => $this->order->tracking_number,
                'Transportadora' => $this->order->shippingCarrierLabel(),
                'Entrega en' => $delivery,
            ], filled(...));
    }
}
