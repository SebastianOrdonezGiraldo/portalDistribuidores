{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\OrderAdminController::index.
- Expects: $orders paginator, $filters, option lists, $distributors, $statusSummary, $advisors, $metrics, $activeFiltersCount.
- Styles: resources/css/admin/orders.css turns each row into two lines on phones.
- Owns: admin order listing, work queue shortcuts, filters, and status shortcuts.
- Notes: query validation, status rules, and authorization stay in OrderAdminController/Order policy.
--}}
<x-app-layout>
    @php
        $reviewing = $filters['payment_status'] === \App\Modules\Shared\Enums\PaymentStatus::Confirming->value;
        $tabQuery = request()->except(['page', 'status', 'payment_status', 'quote', 'sort']);
        $tabs = collect(\App\Modules\Shared\Enums\OrderStatus::cases())
            ->filter(fn ($status) => $statusSummary[$status->value] > 0 || $filters['status'] === $status->value);
        $moreFiltersOpen = filled($filters['date_from']) || filled($filters['date_to']);
        $formFiltersCount = collect([$filters['q'], $filters['payment_status'], $filters['distributor_id'], $filters['advisor'], $filters['date_from'], $filters['date_to']])->filter(fn ($value) => filled($value))->count();
        $quoteTabs = [
            ['expires_today', 'Vencen hoy', $metrics['quotes_expiring_today'], true],
            ['expired', 'Cotizaciones vencidas', $metrics['quotes_expired'], false],
        ];
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Pedidos" />
    </x-slot>

    <nav class="order-tabs" aria-label="Filtrar pedidos">
        @if($metrics['payments_to_review'] > 0 || $reviewing)
            <a href="{{ route('admin.orders.index', array_merge($tabQuery, ['payment_status' => 'confirming'])) }}"
               class="btn {{ $reviewing ? 'btn-primary' : 'btn-secondary !border-amber-300 !bg-amber-50' }} !px-3 !py-1.5 text-xs" @if($reviewing) aria-current="page" @endif>
                Comprobantes por revisar <span class="ml-1 font-semibold">{{ number_format($metrics['payments_to_review']) }}</span>
            </a>
        @endif
        @foreach($quoteTabs as [$value, $label, $count, $urgent])
            @if($count > 0 || $filters['quote'] === $value)
                <a href="{{ route('admin.orders.index', array_merge($tabQuery, ['quote' => $value])) }}"
                   class="btn {{ $filters['quote'] === $value ? 'btn-primary' : 'btn-secondary'.($urgent ? ' !border-amber-300 !bg-amber-50' : '') }} !px-3 !py-1.5 text-xs" @if($filters['quote'] === $value) aria-current="page" @endif>
                    {{ $label }} <span class="ml-1 font-semibold">{{ number_format($count) }}</span>
                </a>
            @endif
        @endforeach
        <a href="{{ route('admin.orders.index', $tabQuery) }}"
           class="btn {{ empty($filters['status']) && empty($filters['payment_status']) && empty($filters['quote']) ? 'btn-primary' : 'btn-secondary' }} !px-3 !py-1.5 text-xs">
            Todos <span class="ml-1 opacity-80">{{ number_format($metrics['all_orders']) }}</span>
        </a>
        @foreach($tabs as $status)
            <a href="{{ route('admin.orders.index', array_merge($tabQuery, ['status' => $status->value])) }}"
               class="btn {{ $filters['status'] === $status->value ? 'btn-primary' : 'btn-secondary' }} !px-3 !py-1.5 text-xs">
                {{ $status->label() }} <span class="ml-1 opacity-80">{{ number_format($statusSummary[$status->value]) }}</span>
            </a>
        @endforeach
    </nav>

    <div x-data="{ open: false }" class="mt-3">
    <button type="button" class="btn btn-secondary w-full justify-center xl:hidden" @click="open = ! open" :aria-expanded="open" aria-controls="orders-filters">
        Buscar y filtrar{{ $formFiltersCount > 0 ? ' ('.$formFiltersCount.')' : '' }}
    </button>
    <x-ui.filter-bar method="GET" action="{{ route('admin.orders.index') }}" id="orders-filters" class="mt-3 hidden !p-4 xl:mt-0 xl:block" x-bind:class="{ '!block': open }">
        @if(filled($filters['status']))
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
        @endif
        @if(filled($filters['quote']))
            <input type="hidden" name="quote" value="{{ $filters['quote'] }}">
        @endif
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_minmax(0,1fr)_auto] xl:items-end">
        <div class="col-span-2 xl:col-span-1">
            <label class="form-label" for="orders-q">Buscar</label>
            <x-ui.input id="orders-q" name="q" :value="$filters['q']" placeholder="Pedido, cliente, NIT, teléfono o correo" />
        </div>

        <div>
            <label class="form-label" for="orders-payment">Pago</label>
            <x-ui.select id="orders-payment" name="payment_status">
                <option value="">Todos</option>
                @foreach($paymentStatusOptions as $option)
                    <option value="{{ $option }}" @selected($filters['payment_status'] === $option)>{{ \App\Modules\Shared\Enums\PaymentStatus::from($option)->label() }}</option>
                @endforeach
            </x-ui.select>
        </div>

        <div>
            <label class="form-label" for="orders-distributor">Cliente</label>
            <x-ui.select id="orders-distributor" name="distributor_id">
                <option value="">Todos</option>
                @foreach($distributors as $distributor)
                    <option value="{{ $distributor->id }}" @selected((string) $filters['distributor_id'] === (string) $distributor->id)>{{ $distributor->name }}</option>
                @endforeach
            </x-ui.select>
        </div>

        <div class="col-span-2 xl:col-span-1">
            <label class="form-label" for="orders-advisor">Asesor</label>
            <x-ui.select id="orders-advisor" name="advisor">
                <option value="">Todos</option>
                @foreach($advisors as $advisor)
                    <option value="{{ $advisor->id }}" @selected($filters['advisor'] === (string) $advisor->id)>{{ $advisor->name }}</option>
                @endforeach
                <option value="none" @selected($filters['advisor'] === 'none')>Sin asesor</option>
            </x-ui.select>
        </div>

        <x-ui.button type="submit" variant="primary" class="col-span-2 w-full justify-center xl:col-span-1 xl:w-auto">Buscar</x-ui.button>
        </div>

        <details class="mt-3" @if($moreFiltersOpen) open @endif>
            <summary class="focus-ring cursor-pointer rounded text-sm font-medium text-slate-700">Fechas y orden</summary>
            <div class="mt-3 grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
        <div>
            <label class="form-label" for="orders-date-from">Fecha desde</label>
            <x-ui.input id="orders-date-from" name="date_from" type="date" :value="$filters['date_from']" />
        </div>

        <div>
            <label class="form-label" for="orders-date-to">Fecha hasta</label>
            <x-ui.input id="orders-date-to" name="date_to" type="date" :value="$filters['date_to']" />
        </div>

        <div>
            <label class="form-label" for="orders-sort">Orden</label>
            <x-ui.select id="orders-sort" name="sort">
                @if($reviewing)
                    <option value="receipt_oldest" @selected($filters['sort'] === 'receipt_oldest')>Comprobante más antiguo</option>
                @endif
                <option value="newest" @selected($filters['sort'] === 'newest')>Más recientes</option>
                <option value="oldest" @selected($filters['sort'] === 'oldest')>Más antiguos</option>
                <option value="amount_desc" @selected($filters['sort'] === 'amount_desc')>Mayor valor</option>
                <option value="amount_asc" @selected($filters['sort'] === 'amount_asc')>Menor valor</option>
            </x-ui.select>
        </div>

        <div>
            <label class="form-label" for="orders-per-page">Por página</label>
            <x-ui.select id="orders-per-page" name="per_page">
                @foreach($perPageOptions as $option)
                    <option value="{{ $option }}" @selected((int) $filters['per_page'] === $option)>{{ $option }}</option>
                @endforeach
            </x-ui.select>
        </div>

            </div>
        </details>
    </x-ui.filter-bar>
    </div>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
        <p>
            <strong class="text-slate-900">{{ $orders->total() === 1 ? '1 pedido' : number_format($orders->total()).' pedidos' }}</strong>
            · ${{ number_format($metrics['total_amount'], 0, ',', '.') }}
            @if($metrics['closed_orders'] > 0)
                <span class="text-slate-500">({{ $metrics['closed_orders'] === 1 ? 'sin contar 1 cancelado o rechazado' : 'sin contar '.number_format($metrics['closed_orders']).' cancelados o rechazados' }})</span>
            @endif
            @if($activeFiltersCount > 0)
                · <a href="{{ route('admin.orders.index') }}" class="focus-ring rounded font-medium text-brand-dark hover:underline">Quitar filtros</a>
            @endif
        </p>
        <div class="hidden items-center gap-2 sm:flex">
            <span class="text-xs">Seleccionados: <strong data-bulk-count>0</strong></span>
            <x-ui.button type="button" variant="secondary" size="sm" data-bulk-copy disabled>Copiar números</x-ui.button>
        </div>
    </div>

    <section data-bulk-table class="mt-3">
        @if($orders->isEmpty())
            <x-ui.empty-state :title="$reviewing ? 'No hay comprobantes por revisar' : 'No se encontraron pedidos'" :description="$reviewing ? 'Estás al día.' : 'Prueba con otra búsqueda o quita los filtros.'">
                <x-slot name="action">
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-primary">Ver todos los pedidos</a>
                </x-slot>
            </x-ui.empty-state>
        @else
            <div class="table-wrap order-list">
                <table class="table-base">
                    <thead>
                        <tr>
                            <th class="w-10"><input type="checkbox" class="form-checkbox" data-bulk-master aria-label="Seleccionar todos"></th>
                            <th>Pedido</th>
                            <th>Cliente</th>
                            <th>Asesor</th>
                            <th>Estado</th>
                            <th>Pago</th>
                            <th class="text-right">Total</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($orders as $order)
                            <tr>
                                <td class="order-list__select"><input type="checkbox" class="form-checkbox" data-bulk-row value="{{ $order->oc_number }}" aria-label="Seleccionar {{ $order->oc_number }}"></td>
                                <td class="order-list__number">
                                    <a href="{{ route('admin.orders.show', $order) }}" class="order-list__link focus-ring rounded font-semibold text-brand-dark hover:underline">{{ $order->oc_number }}</a>
                                    <span class="block whitespace-nowrap text-xs text-slate-500" title="{{ $order->created_at?->format('d/m/Y H:i') }}">{{ $order->created_at?->format('d/m/Y') }}</span>
                                </td>
                                <td class="order-list__customer">
                                    <p class="font-medium text-slate-900">{{ $order->company_name }}</p>
                                    @if(mb_strtolower((string) $order->contact_name) !== mb_strtolower((string) $order->company_name))
                                        <p class="order-list__contact text-xs text-slate-500">{{ $order->contact_name }}</p>
                                    @endif
                                </td>
                                <td class="order-list__advisor text-sm">
                                    @if($order->distributor?->commercialAdvisor)
                                        <span class="text-slate-700">{{ $order->distributor->commercialAdvisor->name }}</span>
                                    @else
                                        <span class="text-slate-500">Sin asesor</span>
                                    @endif
                                </td>
                                <td class="order-list__status"><x-ui.status-badge :status="$order->displayStatus()" /></td>
                                <td class="order-list__payment">
                                    @if($order->requiresManualPayment())
                                        <span class="badge {{ $order->payment_status->badgeClass() }}">{{ $order->payment_status->label() }}</span>
                                        @if($order->hasPaymentToReview() && $order->payment_receipt_uploaded_at)
                                            <span class="block text-xs text-slate-500 md:mt-1">Llegó {{ $order->payment_receipt_uploaded_at->diffForHumans() }}</span>
                                        @endif
                                    @else
                                        <span class="text-sm text-slate-500">Cotización</span>
                                        @if($order->isQuoteHolding())
                                            <span class="block text-xs text-slate-500 md:mt-1">Vence a {{ \App\Modules\Orders\Support\PaymentDeadline::quoteLabel($order, withDate: false) }}</span>
                                        @endif
                                    @endif
                                </td>
                                <td class="order-list__total text-right font-semibold tabular-nums text-slate-900">${{ number_format((float) $order->total_amount, 0, ',', '.') }}</td>
                                <td class="order-list__actions text-right">
                                    <div class="flex items-center justify-end gap-2">
                                        <a href="{{ route('admin.orders.pdf', $order) }}" class="btn btn-secondary px-3 text-sm" aria-label="Descargar PDF de {{ $order->oc_number }}">PDF</a>
                                        @if($order->hasPaymentToReview())
                                            <a href="{{ route('admin.orders.show', $order) }}#pago" class="btn btn-primary whitespace-nowrap px-3 text-sm">Revisar pago</a>
                                        @else
                                            <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-secondary px-3 text-sm" aria-label="Ver {{ $order->oc_number }}">Ver</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                <x-ui.pagination :paginator="$orders" />
            </div>
        @endif
    </section>
</x-app-layout>
