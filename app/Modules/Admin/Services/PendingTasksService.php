<?php

namespace App\Modules\Admin\Services;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Company\Models\CompanyIdentityRequest;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\PaymentDeadline;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\OrderStatus;

/**
 * What the team has to act on, for the admin home and the header bell. Each
 * task opens the list it counts, so both always show the same number.
 *
 * @phpstan-type PendingTask array{key: string, count: int, title: string, detail: string, href: string, urgent: bool}
 */
class PendingTasksService
{
    /**
     * Only tasks with something to do, most urgent first.
     *
     * @return list<PendingTask>
     */
    public function all(): array
    {
        return array_values(array_filter([
            $this->paymentsToReview(),
            $this->quotesExpiringToday(),
            $this->ordersToDispatch(),
            $this->ordersToApprove(),
            $this->companiesToApprove(),
            $this->identityRequests(),
            $this->companiesWithoutAdvisor(),
        ], fn (array $task): bool => $task['count'] > 0));
    }

    /**
     * Companies without advisor count as one chore: they would hide the rest.
     *
     * @param  list<PendingTask>  $tasks
     */
    public function badgeCount(array $tasks): int
    {
        return array_sum(array_map(fn (array $task): int => $task['key'] === 'advisor' ? 1 : $task['count'], $tasks));
    }

    /** @return PendingTask */
    private function paymentsToReview(): array
    {
        $count = Order::query()->withPaymentToReview()->count();
        $oldest = $count > 0
            ? Order::query()->withPaymentToReview()->whereNotNull('payment_receipt_uploaded_at')->oldest('payment_receipt_uploaded_at')->first()?->payment_receipt_uploaded_at
            : null;

        return [
            'key' => 'payments',
            'count' => $count,
            'title' => $count === 1 ? 'comprobante por revisar' : 'comprobantes por revisar',
            'detail' => $oldest === null ? 'El cliente espera tu respuesta.' : ($count === 1 ? 'Llegó ' : 'El más antiguo llegó ').$oldest->diffForHumans().'.',
            'href' => route('admin.orders.index', ['payment_status' => 'confirming']),
            'urgent' => true,
        ];
    }

    /** @return PendingTask */
    private function quotesExpiringToday(): array
    {
        $count = Order::query()->withQuoteExpiringToday()->count();
        $next = $count > 0 ? Order::query()->withQuoteExpiringToday()->orderBy('quote_expires_at')->first() : null;

        return [
            'key' => 'quotes',
            'count' => $count,
            'title' => $count === 1 ? 'cotización vence hoy' : 'cotizaciones vencen hoy',
            'detail' => $next === null ? '' : ($count === 1 ? 'Vence a ' : 'La primera vence a ').PaymentDeadline::quoteLabel($next, withDate: false),
            'href' => route('admin.orders.index', ['quote' => 'expires_today']),
            'urgent' => true,
        ];
    }

    /** @return PendingTask */
    private function ordersToDispatch(): array
    {
        $count = Order::query()->paidAndNotDispatched()->count();

        return [
            'key' => 'dispatch',
            'count' => $count,
            'title' => $count === 1 ? 'pedido pagado por despachar' : 'pedidos pagados por despachar',
            'detail' => 'El pago ya está validado.',
            'href' => route('admin.orders.index', ['status' => 'sold', 'payment_status' => 'validated']),
            'urgent' => true,
        ];
    }

    /** @return PendingTask */
    private function ordersToApprove(): array
    {
        $count = Order::query()->where('status', OrderStatus::PendingApproval)->count();

        return [
            'key' => 'approval',
            'count' => $count,
            'title' => $count === 1 ? 'pedido en revisión' : 'pedidos en revisión',
            'detail' => 'Falta aprobarlo o rechazarlo.',
            'href' => route('admin.orders.index', ['status' => 'pending_approval']),
            'urgent' => true,
        ];
    }

    /** @return PendingTask */
    private function companiesToApprove(): array
    {
        $query = Distributor::query()->where('status', DistributorStatus::PendingReview);
        $count = (clone $query)->count();
        $oldest = $count > 0 ? (clone $query)->oldest()->first()?->created_at : null;

        return [
            'key' => 'companies',
            'count' => $count,
            'title' => $count === 1 ? 'empresa por aprobar' : 'empresas por aprobar',
            'detail' => $oldest === null ? '' : ($count === 1 ? 'Se registró ' : 'La más antigua se registró ').$oldest->diffForHumans().'.',
            'href' => route('admin.distributors.index', ['status' => 'pending_review']),
            'urgent' => true,
        ];
    }

    /** @return PendingTask */
    private function identityRequests(): array
    {
        $companies = CompanyIdentityRequest::query()->pending()->oldest('id')->pluck('distributor_id');

        return [
            'key' => 'identity',
            'count' => $companies->count(),
            'title' => $companies->count() === 1 ? 'cambio de Razón Social o NIT' : 'cambios de Razón Social o NIT',
            'detail' => 'Los datos no cambian hasta que los apruebes.',
            'href' => $companies->count() === 1
                ? route('admin.distributors.edit', $companies->first())
                : route('admin.distributors.index').'#cambios-de-identidad',
            'urgent' => true,
        ];
    }

    /** @return PendingTask */
    private function companiesWithoutAdvisor(): array
    {
        $count = Distributor::query()
            ->where('status', DistributorStatus::Active)
            ->whereNull('commercial_advisor_id')
            ->count();

        return [
            'key' => 'advisor',
            'count' => $count,
            'title' => $count === 1 ? 'cliente sin asesor' : 'clientes sin asesor',
            'detail' => 'Sus avisos llegan a los correos generales.',
            'href' => route('admin.distributors.index', ['status' => 'active', 'advisor' => 'none', 'per_page' => 60]),
            'urgent' => false,
        ];
    }
}
