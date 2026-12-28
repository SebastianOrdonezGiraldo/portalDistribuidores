{{--
View contract:
- Source: App\Modules\Company\Http\Controllers\CompanyDashboardController::__invoke.
- Expects: $month, $receiptsDue, $rejectedQuotes, $cartUnits, $cartTotal, $recentOrders and $usualProducts.
- Owns: company home: pending tasks, recent orders and usual products.
- Notes: queries and distributor scoping stay in CompanyHomeService.
--}}
<x-app-layout>
    @php
        $user = auth()->user();
        $firstName = \Illuminate\Support\Str::before($user?->name ?? 'Distribuidor', ' ');
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $canOrder = $user?->canCreateOrders() ?? false;
        $canReorder = $user?->canReorder() ?? false;
        $hasPending = $receiptsDue->isNotEmpty() || $rejectedQuotes->isNotEmpty() || $cartUnits > 0;
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Hola, {{ $firstName }}">
            <x-slot name="meta">
                <span class="text-sm text-slate-600">
                    @if($month['orders'] > 0)
                        Este mes: {{ $month['orders'] }} {{ $month['orders'] === 1 ? 'pedido' : 'pedidos' }} por <strong class="font-semibold text-slate-900">{{ $money($month['amount']) }}</strong>
                    @else
                        Este mes aún no tienes pedidos.
                    @endif
                </span>
            </x-slot>
            @if($canOrder)
                <x-slot name="actions">
                    <a href="{{ route('catalog.index') }}" class="btn btn-primary w-full justify-center sm:w-auto">Hacer un pedido</a>
                </x-slot>
            @endif
        </x-ui.page-header>
    </x-slot>

    @if($hasPending)
        <section aria-labelledby="home-pending" class="mb-4 overflow-hidden rounded-xl border border-amber-300 bg-amber-50">
            <h2 id="home-pending" class="px-4 pt-3 font-semibold text-slate-900">Tienes pendiente</h2>
            <ul class="divide-y divide-amber-200">
                @foreach($receiptsDue as $order)
                    @php($receiptRejected = $order->payment_status === \App\Modules\Shared\Enums\PaymentStatus::Rejected)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div class="min-w-0 text-sm">
                            <p class="font-semibold text-slate-900">{{ $receiptRejected ? 'Corrige el comprobante' : 'Falta tu comprobante' }} de {{ $order->oc_number }}</p>
                            <p class="break-words text-slate-700">
                                {{ $money($order->total_amount) }}@if($receiptRejected && $order->paymentRejectionReason()). {{ $order->paymentRejectionReason() }}@elseif($order->payment_reservation_expires_at). Tienes hasta {{ \App\Modules\Orders\Support\PaymentDeadline::label($order) }}@endif

                            </p>
                        </div>
                        <a href="{{ route('empresa.orders.show', $order) }}#pago" class="btn btn-primary w-full justify-center sm:w-auto">{{ $receiptRejected ? 'Subir otro' : 'Pagar y subir comprobante' }}</a>
                    </li>
                @endforeach
                @foreach($rejectedQuotes as $order)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div class="min-w-0 text-sm">
                            <p class="font-semibold text-slate-900">Rechazaron {{ $order->oc_number }}</p>
                            <p class="break-words text-slate-700">{{ $order->approval_note ?: 'Revísala y envíala de nuevo.' }}</p>
                        </div>
                        <a href="{{ route('empresa.orders.edit', $order) }}" class="btn btn-secondary w-full justify-center sm:w-auto">Corregir</a>
                    </li>
                @endforeach
                @if($cartUnits > 0)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div class="min-w-0 text-sm">
                            <p class="font-semibold text-slate-900">Dejaste un pedido sin terminar</p>
                            <p class="text-slate-700">{{ number_format($cartUnits, 0, ',', '.') }} {{ $cartUnits === 1 ? 'unidad' : 'unidades' }} en el carrito por {{ $money($cartTotal) }}</p>
                        </div>
                        <a href="{{ route('cart.index') }}" class="btn btn-secondary w-full justify-center sm:w-auto">Ver carrito</a>
                    </li>
                @endif
            </ul>
        </section>
    @endif

    <x-ui.card padding="none" class="overflow-hidden">
        <div class="flex items-center justify-between gap-3 px-4 py-3">
            <h2 class="card-title">Pedidos recientes</h2>
            @if($recentOrders->isNotEmpty())
                <a href="{{ route('empresa.orders.index') }}" class="focus-ring rounded text-sm font-semibold text-brand-dark hover:underline">Ver todos</a>
            @endif
        </div>

        @if($recentOrders->isEmpty())
            <p class="border-t border-slate-200 px-4 py-6 text-sm text-slate-600">Aquí verás tus pedidos y podrás repetirlos.</p>
        @else
            <ul class="divide-y divide-slate-200 border-t border-slate-200">
                @foreach($recentOrders as $order)
                    <li class="grid grid-cols-[minmax(0,1fr)_auto] items-center gap-x-4 gap-y-2 px-4 py-3 text-sm md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1fr)_auto]">
                        <div class="min-w-0">
                            <a href="{{ route('empresa.orders.show', $order) }}" class="focus-ring rounded font-semibold text-slate-900 hover:underline">{{ $order->oc_number }}</a>
                            <p class="text-xs text-slate-500">{{ $order->created_at?->format('d/m/Y') }} · {{ $order->items_count }} {{ $order->items_count === 1 ? 'producto' : 'productos' }}</p>
                        </div>
                        <p class="text-right font-semibold tabular-nums text-slate-900 md:order-3">{{ $money($order->total_amount) }}</p>
                        <div class="md:order-2"><x-ui.status-badge :status="$order->displayStatus()" /></div>
                        <div class="flex justify-end gap-2 md:order-4">
                            <a href="{{ route('empresa.orders.show', $order) }}" class="btn btn-ghost" aria-label="Ver {{ $order->oc_number }}">Ver</a>
                            @if($canReorder && $order->items_count > 0)
                                <form method="POST" action="{{ route('empresa.orders.reorder', $order) }}" data-loading-form>
                                    @csrf
                                    <button type="submit" class="btn btn-secondary" data-loading-label="Agregando..." aria-label="Repetir {{ $order->oc_number }}">Repetir</button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>

    @if($canOrder && $usualProducts->isNotEmpty())
        <section aria-labelledby="home-usual" class="mt-6">
            <h2 id="home-usual" class="mb-3 text-lg font-semibold text-slate-900">Lo que más pides</h2>
            {{-- Always full rows: 4 on phones, 3 on tablets, 5 on desktop. --}}
            <div class="catalog-product-grid md:!grid-cols-3 xl:!grid-cols-5">
                @foreach($usualProducts as $product)
                    <div @class(['min-w-0', 'md:hidden xl:block' => $loop->iteration === 4, 'hidden xl:block' => $loop->iteration === 5])>
                        <x-catalog.product-card :product="$product" />
                    </div>
                @endforeach
            </div>
        </section>
    @endif
</x-app-layout>
