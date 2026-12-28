<?php

namespace App\Modules\Company\Services;

use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a company sees when it comes back: what is pending and what it usually buys.
 */
final class CompanyHomeService
{
    private const RECENT_ORDERS = 5;

    private const USUAL_PRODUCTS = 5;

    /** An older rejected quotation is history, not something pending. */
    private const REJECTED_QUOTE_DAYS = 30;

    /**
     * Orders of the current month, without those cancelled, rejected or still in review.
     *
     * @return array{orders: int, amount: float}
     */
    public function currentMonth(int $distributorId): array
    {
        $orders = $this->orders($distributorId)
            ->whereIn('status', OrderStatus::commerciallyCounted())
            ->where('created_at', '>=', now()->startOfMonth());

        return ['orders' => (clone $orders)->count(), 'amount' => (float) $orders->sum('total_amount')];
    }

    /** @return Collection<int, Order> */
    public function receiptsDue(int $distributorId): Collection
    {
        return $this->orders($distributorId)
            ->whereIn('payment_status', [PaymentStatus::PendingUpload, PaymentStatus::Rejected])
            ->with('paymentReviews')
            ->oldest('id')
            ->get()
            ->filter(fn (Order $order): bool => $order->awaitsPaymentReceipt())
            ->values();
    }

    /** @return Collection<int, Order> */
    public function rejectedQuotes(int $distributorId): Collection
    {
        return $this->orders($distributorId)
            ->where('status', OrderStatus::Rejected)
            ->where('updated_at', '>=', now()->subDays(self::REJECTED_QUOTE_DAYS))
            ->latest('id')
            ->get();
    }

    /** @return Collection<int, Order> */
    public function recentOrders(int $distributorId): Collection
    {
        return $this->orders($distributorId)
            ->withCount('items')
            ->latest('id')
            ->limit(self::RECENT_ORDERS)
            ->get();
    }

    /**
     * Products bought in the most orders first; units only break ties, so one big
     * purchase does not hide what the company buys every time.
     *
     * @return Collection<int, Product>
     */
    public function usualProducts(int $distributorId): Collection
    {
        $ids = OrderItem::query()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->join('products', 'products.id', '=', 'order_items.product_id')
            ->where('orders.distributor_id', $distributorId)
            ->whereIn('orders.status', OrderStatus::commerciallyCounted())
            ->where('products.is_active', true)
            ->groupBy('order_items.product_id')
            ->orderByRaw('COUNT(DISTINCT order_items.order_id) DESC, SUM(order_items.qty) DESC, order_items.product_id')
            ->limit(self::USUAL_PRODUCTS)
            ->pluck('order_items.product_id');

        return Product::query()
            ->active()
            ->whereKey($ids)
            ->with(['category', 'primaryPhoto', 'photos', 'variantAttribute', 'variants.attributeValue'])
            ->get()
            ->sortBy(fn (Product $product) => $ids->search($product->id))
            ->values();
    }

    /** @return Builder<Order> */
    private function orders(int $distributorId): Builder
    {
        return Order::query()->where('distributor_id', $distributorId);
    }
}
