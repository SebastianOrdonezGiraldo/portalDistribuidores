<?php

namespace App\Modules\Orders\Mail;

use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\PaymentDeadline;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmation for a customer who chose to pay: amount, account, deadline and
 * where to upload the receipt.
 */
class OrderCreatedCustomerPaymentMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Order $order,
        public readonly string $pdfContents,
        public readonly string $actionUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->order->awaitsPaymentReceipt() ? 'Falta tu pago: pedido ' : 'Pedido registrado ')
                .$this->order->oc_number.' | Import Corporal',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.orders.customer-payment',
            text: 'emails.orders.customer-payment-text',
            with: [
                'order' => $this->order,
                'actionUrl' => $this->actionUrl,
                'awaitsReceipt' => $this->order->awaitsPaymentReceipt(),
                'amount' => '$'.number_format((float) $this->order->total_amount, 0, ',', '.'),
                'deadline' => PaymentDeadline::label($this->order, withDate: true),
                'account' => $this->order->payment_method?->account(),
                // The email does not carry the QR image, so it does not mention it.
                'methodLines' => array_values(array_filter(
                    $this->order->payment_method?->supportingLines() ?? [],
                    static fn (string $line) => ! str_contains($line, 'QR'),
                )),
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
