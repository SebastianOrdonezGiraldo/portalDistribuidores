<?php

namespace App\Modules\Orders\Services;

use App\Models\User;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderStatusHistory;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * A quote holds its units for one day. When it expires the units go back to
 * the available stock, but the quote stays registered: the advisor can
 * reactivate it, sell it or cancel it.
 */
class QuoteExpiryService
{
    /** Same validity printed in the PDF, the checkout and the confirmation page. */
    public const VALID_HOURS = 24;

    public function __construct(
        private readonly OrderInventoryService $orderInventoryService,
    ) {}

    public static function newDeadline(): Carbon
    {
        return now()->addHours(self::VALID_HOURS);
    }

    /**
     * @return array{expired: int, failed: int}
     */
    public function expireOverdue(): array
    {
        $result = ['expired' => 0, 'failed' => 0];

        $this->openQuotes()
            ->where('quote_expires_at', '<=', now())
            ->chunkById(50, function ($orders) use (&$result): void {
                foreach ($orders as $order) {
                    try {
                        $result['expired'] += $this->expire($order) ? 1 : 0;
                    } catch (Throwable $exception) {
                        $result['failed']++;
                        Log::error('quote.expire_failed', [
                            'order_id' => $order->id,
                            'message' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        return $result;
    }

    /**
     * Quotes created before the deadline existed, older than its validity and
     * still holding units. They only expire when someone asks for it.
     *
     * @return Builder<Order>
     */
    public function oldQuotes(): Builder
    {
        return $this->openQuotes()
            ->whereNull('quote_expires_at')
            ->where('created_at', '<=', now()->subHours(self::VALID_HOURS))
            ->whereHas('activeInventoryHolds')
            ->orderBy('id');
    }

    /**
     * Release the units of a quote. Idempotent: false when it is no longer an
     * open quote, or when its deadline moved while waiting for the lock.
     */
    public function expire(Order $order): bool
    {
        return DB::transaction(function () use ($order): bool {
            $locked = $this->openQuotes()->whereKey($order->id)->lockForUpdate()->first();

            if ($locked === null || $locked->quote_expires_at?->isFuture()) {
                return false;
            }

            $this->orderInventoryService->releaseForOrder($locked, null, 'quote_expired');
            $locked->update(['quote_expired_at' => now()]);
            $this->record($locked, null, OrderStatusHistory::QUOTE_EXPIRED, 'Las unidades volvieron al stock.');

            return true;
        });
    }

    /**
     * Hold the units again for another day.
     *
     * @throws DomainException when it is not an expired quote or there is not enough stock
     */
    public function reactivate(Order $order, ?User $actor): Order
    {
        return DB::transaction(function () use ($order, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isQuoteExpired()) {
                throw new DomainException('Esta cotización no está vencida.');
            }

            $this->orderInventoryService->holdForOrder($locked, $actor, 'quote_reactivated');
            $locked->update([
                'quote_expired_at' => null,
                'quote_expires_at' => self::newDeadline(),
            ]);
            $this->record($locked, $actor, OrderStatusHistory::QUOTE_REACTIVATED, 'Las unidades quedaron apartadas por 1 día más.');

            return $locked;
        });
    }

    /**
     * @return Builder<Order>
     */
    private function openQuotes(): Builder
    {
        return Order::query()
            ->where('status', OrderStatus::Submitted->value)
            ->where('payment_status', PaymentStatus::NotApplicable->value)
            ->whereNull('quote_expired_at');
    }

    private function record(Order $order, ?User $actor, string $type, string $note): void
    {
        $order->statusHistory()->create([
            'from_status' => $order->status->value,
            'to_status' => $order->status->value,
            'changed_by_user_id' => $actor?->id,
            'note' => $note,
            'metadata' => ['type' => $type],
        ]);
    }
}
