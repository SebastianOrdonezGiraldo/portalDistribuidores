<?php

namespace App\Modules\Admin\Services;

use App\Modules\Inventory\Services\ContaPymeSyncHealth;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\OrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * @phpstan-type MonthFigure array{label: string, value: string, previous: string, change: int|null}
 */
class DashboardDataService
{
    private const RECENT_ORDERS = 8;

    private const SOLD = [OrderStatus::Sold, OrderStatus::Dispatched, OrderStatus::Sent, OrderStatus::Delivered];

    public function __construct(
        private readonly PendingTasksService $pendingTasks,
        private readonly ContaPymeSyncHealth $syncHealth,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getData(): array
    {
        return [
            'pendingTasks' => $this->pendingTasks->all(),
            'month' => $this->monthFigures(),
            'syncHealth' => $this->syncHealth->summary(),
            'recentOrders' => $this->recentOrders(),
        ];
    }

    /**
     * This month so far against the same days of the previous month: a whole
     * month would always look better than one that has just started.
     *
     * @return array{range: string, previousRange: string, figures: list<MonthFigure>}
     */
    private function monthFigures(): array
    {
        $now = now();
        $previousNow = $now->copy()->subMonthNoOverflow();
        $current = $this->figuresBetween($now->copy()->startOfMonth(), $now);
        $previous = $this->figuresBetween($previousNow->copy()->startOfMonth(), $previousNow);
        $money = fn (float|int $value): string => '$'.number_format((float) $value, 0, ',', '.');
        $number = fn (float|int $value): string => number_format((float) $value, 0, ',', '.');

        return [
            'range' => $this->rangeLabel($now),
            'previousRange' => $this->rangeLabel($previousNow),
            'figures' => [
                $this->figure('Pedidos', $current['orders'], $previous['orders'], $number),
                $this->figure('Vendido', $current['sold'], $previous['sold'], $money),
                $this->figure('Clientes que compraron', $current['buyers'], $previous['buyers'], $number),
            ],
        ];
    }

    /**
     * A sale counts on the day it was marked as sold, not when it was quoted.
     *
     * @return array{orders: int, sold: float, buyers: int}
     */
    private function figuresBetween(CarbonInterface $from, CarbonInterface $to): array
    {
        $sold = Order::query()
            ->whereIn('status', self::SOLD)
            ->whereHas('statusHistory', fn (Builder $history) => $history
                ->where('to_status', OrderStatus::Sold->value)
                ->whereBetween('created_at', [$from, $to]));

        return [
            'orders' => Order::query()
                ->whereIn('status', [OrderStatus::PendingApproval, ...OrderStatus::commerciallyCounted()])
                ->whereBetween('created_at', [$from, $to])
                ->count(),
            'sold' => (float) (clone $sold)->sum('total_amount'),
            'buyers' => (clone $sold)->whereNotNull('distributor_id')->distinct()->count('distributor_id'),
        ];
    }

    /**
     * @param  callable(float|int): string  $format
     * @return MonthFigure
     */
    private function figure(string $label, float|int $current, float|int $previous, callable $format): array
    {
        return [
            'label' => $label,
            'value' => $format($current),
            'previous' => $format($previous),
            // From zero there is no honest percentage.
            'change' => $previous > 0 ? (int) round(($current - $previous) / $previous * 100) : null,
        ];
    }

    private function rangeLabel(CarbonInterface $until): string
    {
        $month = $until->copy()->locale('es')->isoFormat('MMMM');

        return $until->day === 1 ? "1 de {$month}" : "1 al {$until->day} de {$month}";
    }

    /** @return Collection<int, Order> */
    private function recentOrders(): Collection
    {
        return Order::query()
            ->with('distributor.commercialAdvisor')
            ->latest()
            ->latest('id')
            ->limit(self::RECENT_ORDERS)
            ->get();
    }
}
