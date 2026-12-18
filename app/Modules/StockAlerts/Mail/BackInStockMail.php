<?php

namespace App\Modules\StockAlerts\Mail;

use App\Modules\Orders\Services\AdvisorProvider;
use App\Modules\StockAlerts\Models\StockAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class BackInStockMail extends Mailable
{
    use Queueable;

    public function __construct(public readonly StockAlert $alert) {}

    /** Replies go to the client's advisor. */
    public function envelope(): Envelope
    {
        $advisor = app(AdvisorProvider::class)->forUser($this->alert->user);
        $email = $advisor?->validEmail();

        return new Envelope(
            replyTo: $email !== null ? [new Address($email, $advisor->validName())] : [],
            subject: 'Ya está disponible: '.$this->alert->itemName(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.stock-alerts.back-in-stock',
            text: 'emails.stock-alerts.back-in-stock-text',
            with: [
                'clientName' => $this->alert->user?->name,
                'itemName' => $this->alert->itemName(),
                'sku' => $this->alert->product?->sku,
                'productUrl' => rtrim((string) config('app.url'), '/').'/products/'.$this->alert->product_id,
            ],
        );
    }
}
