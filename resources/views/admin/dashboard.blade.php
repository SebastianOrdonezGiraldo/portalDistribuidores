{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\DashboardController::__invoke.
- Expects: $pendingTasks, $month, $syncHealth and $recentOrders.
- Owns: admin home: what needs attention, month figures, ContaPyme state and recent orders.
- Notes: queries stay in DashboardDataService and PendingTasksService (shared with the header bell).
--}}
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Hola, {{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}" />
    </x-slot>

    <section aria-labelledby="home-pending" class="admin-home-card">
        <h2 id="home-pending" class="card-title px-4 py-3">Por atender</h2>
        @forelse($pendingTasks as $task)
            <a href="{{ $task['href'] }}" class="admin-home-task" data-pending-task="{{ $task['key'] }}">
                <span @class(['admin-home-task__count', 'admin-home-task__count--calm' => ! $task['urgent']])>{{ number_format($task['count'], 0, ',', '.') }}</span>
                <span class="min-w-0 flex-1 md:flex md:items-baseline md:gap-3">
                    <span class="block font-semibold text-slate-900">{{ $task['title'] }}</span>
                    <span class="block text-xs text-slate-600 md:text-sm">{{ $task['detail'] }}</span>
                </span>
                <x-ui.icon name="chevron-right" class="h-4 w-4 shrink-0 text-slate-400" />
            </a>
        @empty
            <p class="border-t border-slate-200 px-4 py-4 text-sm text-slate-600">Estás al día. No hay nada por atender.</p>
        @endforelse
    </section>

    <section aria-labelledby="home-month" class="admin-home-card mt-4">
        <h2 id="home-month" class="sr-only">Este mes</h2>
        <dl class="grid grid-cols-3 divide-x divide-slate-200">
            @foreach($month['figures'] as $figure)
                <div class="flex min-w-0 flex-col px-3 py-3 sm:px-4">
                    <dt class="text-xs text-slate-600 sm:text-sm">{{ $figure['label'] }}</dt>
                    <dd class="mt-auto pt-1">
                        <span class="block text-base font-semibold tabular-nums text-slate-900 sm:text-xl">{{ $figure['value'] }}</span>
                        <span class="block text-xs text-slate-600">
                            antes {{ $figure['previous'] }}
                            @if($figure['change'] !== null && $figure['change'] !== 0)
                                <strong @class(['whitespace-nowrap font-semibold', 'text-emerald-700' => $figure['change'] > 0, 'text-red-700' => $figure['change'] < 0])>{{ $figure['change'] > 0 ? '+' : '' }}{{ $figure['change'] }} %</strong>
                            @endif
                        </span>
                    </dd>
                </div>
            @endforeach
        </dl>
        <p class="border-t border-slate-200 px-3 py-2 text-xs text-slate-500 sm:px-4">Del {{ $month['range'] }}, comparado con el {{ $month['previousRange'] }}.</p>
    </section>

    <section aria-labelledby="home-sync" @class(['admin-home-sync mt-4', 'admin-home-sync--warning' => ! $syncHealth['healthy']])>
        <x-ui.icon :name="$syncHealth['healthy'] ? 'check' : 'warning'" class="mt-0.5 h-5 w-5 shrink-0 {{ $syncHealth['healthy'] ? 'text-emerald-600' : 'text-amber-700' }}" />
        <div class="min-w-0 flex-1 text-sm">
            <h2 id="home-sync" class="font-semibold text-slate-900">{{ $syncHealth['title'] }}</h2>
            <p class="break-words text-slate-600">
                {{ $syncHealth['detail'] }}
                @if($syncHealth['missing'] > 0)
                    <a href="{{ route('admin.products.index', ['status' => 'active', 'stock' => 'missing_contapyme']) }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">{{ $syncHealth['missing'] === 1 ? '1 producto no está en ContaPyme' : $syncHealth['missing'].' productos no están en ContaPyme' }}</a>
                @endif
            </p>
        </div>
        <form method="POST" action="{{ route('admin.contapyme.sync') }}" class="w-full sm:w-auto" data-confirm="Se actualizarán las existencias de todos los productos desde ContaPyme. ¿Continuar?">
            @csrf
            <input type="hidden" name="from" value="home">
            <button type="submit" class="btn btn-secondary w-full justify-center sm:w-auto" @disabled($syncHealth['running'])>{{ $syncHealth['running'] ? 'Sincronizando...' : 'Sincronizar ahora' }}</button>
        </form>
    </section>

    <section aria-labelledby="home-orders" class="admin-home-card mt-4">
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <h2 id="home-orders" class="card-title">Pedidos recientes</h2>
            @if($recentOrders->isNotEmpty())
                <a href="{{ route('admin.orders.index') }}" class="focus-ring rounded text-sm font-semibold text-brand-dark hover:underline">Ver todos</a>
            @endif
        </div>
        @if($recentOrders->isEmpty())
            <p class="border-t border-slate-200 px-4 py-6 text-sm text-slate-600">Aquí verás los pedidos a medida que lleguen.</p>
        @else
            <ul>
                @foreach($recentOrders as $order)
                    @php
                        $advisor = $order->advisor_name_snapshot ?: $order->distributor?->commercialAdvisor?->name;
                        $deadline = match (true) {
                            $order->isQuoteHolding() => 'Vence a '.\App\Modules\Orders\Support\PaymentDeadline::quoteLabel($order, withDate: false),
                            $order->awaitsPaymentReceipt() && $order->payment_reservation_expires_at !== null => 'Plazo hasta '.\App\Modules\Orders\Support\PaymentDeadline::label($order),
                            default => null,
                        };
                    @endphp
                    <li>
                        <a href="{{ route('admin.orders.show', $order) }}" class="admin-home-order">
                            <span class="admin-home-order__client">
                                <strong class="block truncate font-semibold text-slate-900">{{ $order->company_name }}</strong>
                                <span class="block truncate text-xs text-slate-600">{{ $order->oc_number }} · <span title="{{ $order->created_at?->format('d/m/Y H:i') }}">{{ $order->created_at?->diffForHumans() }}</span></span>
                            </span>
                            <span class="admin-home-order__advisor">{{ $advisor ?: 'Sin asesor' }}</span>
                            <span class="admin-home-order__state">
                                <x-ui.status-badge :status="$order->displayStatus()" />
                                @if($order->requiresManualPayment())
                                    <span class="badge {{ $order->payment_status->badgeClass() }}">{{ $order->payment_status->label() }}</span>
                                @endif
                                @if($deadline)
                                    <span class="text-xs text-slate-600">{{ $deadline }}</span>
                                @endif
                            </span>
                            <span class="admin-home-order__total">${{ number_format((float) $order->total_amount, 0, ',', '.') }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</x-app-layout>
