<?php

namespace App\Modules\Orders\Jobs;

use App\Modules\Orders\Mail\OrderStatusCustomerMail;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderAdvisorResolver;
use App\Modules\Shared\Enums\OrderStatusNotice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendOrderStatusNoticeJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $orderId,
        public readonly OrderStatusNotice $notice,
        public readonly ?string $reason = null,
    ) {}

    public function handle(OrderAdvisorResolver $advisors): void
    {
        $order = Order::query()->with('distributor', 'user')->find($this->orderId);

        if (! $order || ! filled($order->contact_email)) {
            return;
        }

        try {
            Mail::to($order->contact_email)->send(new OrderStatusCustomerMail(
                $order,
                $this->notice,
                $advisors->currentForOrder($order) ?? $advisors->snapshotFor($order),
                $this->reason,
            ));
        } catch (Throwable $exception) {
            Log::warning('order.status_notice_failed', [
                'order_id' => $this->orderId,
                'notice' => $this->notice->value,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
