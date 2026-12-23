<?php

namespace App\Modules\Orders\Mail;

use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\AdvisorPaymentNotice;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Internal notice for the advisor. Sent from a queued job, so it is not queued itself.
 */
class AdvisorPaymentNoticeMail extends Mailable
{
    public function __construct(
        public readonly Order $order,
        public readonly AdvisorPaymentNotice $notice,
        public readonly ?string $receiptContents = null,
    ) {}

    public function envelope(): Envelope
    {
        $prefix = match ($this->notice) {
            AdvisorPaymentNotice::ReceiptReceived => 'Revisar pago',
            AdvisorPaymentNotice::ReviewReminder => 'Sigue sin revisar',
            AdvisorPaymentNotice::OrderExpired => 'Cancelado por falta de pago',
        };

        return new Envelope(
            subject: "{$prefix}: {$this->order->oc_number}, {$this->amount()}, {$this->order->company_name}",
        );
    }

    public function content(): Content
    {
        [$heading, $message, $cta] = match ($this->notice) {
            AdvisorPaymentNotice::ReceiptReceived => [
                'Llegó un comprobante por revisar',
                "Tu cliente {$this->order->company_name} envió el comprobante. Confirma que el dinero llegó y valida el pago.",
                'Revisar el pago',
            ],
            AdvisorPaymentNotice::ReviewReminder => [
                'Este comprobante sigue sin revisar',
                "Tu cliente {$this->order->company_name} está esperando. Envió el comprobante el {$this->order->payment_receipt_uploaded_at?->format('d/m/Y \\a \\l\\a\\s H:i')}.",
                'Revisar el pago',
            ],
            AdvisorPaymentNotice::OrderExpired => [
                'Un pedido se canceló por falta de pago',
                "No llegó a tiempo un comprobante válido de {$this->order->company_name}. El pedido se canceló y las unidades quedaron libres. Contáctalo por si todavía quiere comprar.",
                'Ver el pedido',
            ],
        };

        return new Content(
            view: 'emails.orders.advisor-payment-notice',
            text: 'emails.orders.advisor-payment-notice-text',
            with: [
                'heading' => $heading,
                'messageText' => $message,
                'ctaLabel' => $cta,
                'missingReceipt' => $this->notice->asksForReview() && $this->receiptContents === null,
                'orderUrl' => route('admin.orders.show', $this->order).'#pago',
                'rows' => [
                    'Pedido' => $this->order->oc_number,
                    'Valor' => $this->amount(),
                    'Medio de pago' => $this->order->payment_method?->label() ?? '-',
                    'Cliente' => $this->order->company_name,
                    'Contacto' => $this->order->contact_name,
                    'Teléfono' => $this->order->phone ?: '-',
                    'Correo' => $this->order->contact_email ?: '-',
                ],
            ],
        );
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        if ($this->receiptContents === null) {
            return [];
        }

        return [
            Attachment::fromData(
                fn () => $this->receiptContents,
                $this->order->payment_receipt_filename ?: basename((string) $this->order->payment_receipt_path),
            )->withMime($this->order->paymentReceiptPreviewType() ?? 'application/octet-stream'),
        ];
    }

    private function amount(): string
    {
        return '$'.number_format((float) $this->order->total_amount, 0, ',', '.');
    }
}
