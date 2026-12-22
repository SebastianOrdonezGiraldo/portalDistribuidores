<?php

namespace App\Modules\Orders\Jobs;

use App\Modules\Orders\Mail\AdvisorPaymentNoticeMail;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderAdvisorResolver;
use App\Modules\Orders\Services\Payment\PaymentReceiptUploadService;
use App\Modules\Shared\Enums\AdvisorPaymentNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Tells the advisor assigned to the client about a payment. Queued, so the
 * client never waits for the mail server and a failed attempt is retried.
 */
class SendAdvisorPaymentNoticeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(
        public readonly int $orderId,
        public readonly AdvisorPaymentNotice $notice,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [30, 120, 300, 600];
    }

    public function handle(OrderAdvisorResolver $advisors): void
    {
        $order = Order::query()->with('distributor.commercialAdvisor')->find($this->orderId);

        if (! $order || ($this->notice->asksForReview() && ! $order->hasPaymentToReview())) {
            return;
        }

        $recipient = $advisors->paymentNoticeEmail($order);

        if ($recipient === null) {
            Log::error('payment.advisor_notice.no_recipient', ['order_id' => $order->id]);

            return;
        }

        $receipt = $this->notice->asksForReview() ? $this->receiptContents($order) : null;

        Mail::to($recipient)->send(new AdvisorPaymentNoticeMail($order, $this->notice, $receipt));
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('payment.advisor_notice.failed', [
            'order_id' => $this->orderId,
            'notice' => $this->notice->value,
            'error' => $exception?->getMessage(),
        ]);
    }

    /**
     * Null when the file is missing: the advisor still gets the notice, without attachment.
     */
    private function receiptContents(Order $order): ?string
    {
        if (! filled($order->payment_receipt_path)) {
            return null;
        }

        try {
            $disk = Storage::disk(PaymentReceiptUploadService::diskName());

            return $disk->exists($order->payment_receipt_path) ? $disk->get($order->payment_receipt_path) : null;
        } catch (Throwable $exception) {
            // Storage may be back on the next attempt; on the last one the notice matters more.
            if ($this->attempts() < $this->tries) {
                throw $exception;
            }

            return null;
        }
    }
}
