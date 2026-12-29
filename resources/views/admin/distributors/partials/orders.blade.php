{{-- Orders of the company. Expects: $distributor, $recentOrders, $ordersCount, $ordersInProgress, $ordersTotal. --}}
<x-ui.card class="p-5">
    <div class="flex items-baseline justify-between gap-3">
        <h2 class="card-title">Pedidos</h2>
        @if($ordersCount > 0)
            <a href="{{ route('admin.orders.index', ['distributor_id' => $distributor->id]) }}" class="focus-ring rounded text-sm font-semibold text-brand-dark hover:underline">{{ $ordersCount === 1 ? 'Ver el pedido' : 'Ver los '.number_format($ordersCount, 0, ',', '.') }}</a>
        @endif
    </div>

    @if($ordersCount === 0)
        <p class="mt-2 text-sm text-slate-600">Todavía no ha hecho pedidos.</p>
    @else
        <p class="mt-3 text-2xl font-semibold tabular-nums text-slate-900">${{ number_format($ordersTotal, 0, ',', '.') }}</p>
        <p class="text-xs text-slate-500">Total registrado, sin cancelados, rechazados, en revisión ni cotizaciones vencidas</p>
        @if($ordersInProgress > 0)
            <p class="mt-1 text-sm text-slate-700">{{ $ordersInProgress === 1 ? '1 pedido en curso' : $ordersInProgress.' pedidos en curso' }}</p>
        @endif

        <ul class="mt-3 divide-y divide-slate-100 border-t border-slate-100">
            @foreach($recentOrders as $order)
                <li class="flex items-center justify-between gap-3 py-2 text-sm">
                    <div class="min-w-0">
                        <a href="{{ route('admin.orders.show', $order) }}" class="focus-ring rounded font-medium text-slate-900 hover:underline">{{ $order->oc_number }}</a>
                        <p class="text-xs text-slate-500">{{ $order->created_at?->format('d/m/Y') }} · <span class="tabular-nums">${{ number_format((float) $order->total_amount, 0, ',', '.') }}</span></p>
                    </div>
                    <x-ui.status-badge :status="$order->displayStatus()" />
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
