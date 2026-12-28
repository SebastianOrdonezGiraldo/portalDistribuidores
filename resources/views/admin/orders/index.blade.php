{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\OrderAdminController::index.
- Expects: $orders paginator, $filters, option lists, $distributors, $statusSummary, $metrics, $activeFiltersCount.
- Owns: admin order listing, receipt queue shortcut, filters, and status shortcuts.
- Notes: query validation, status rules, and authorization stay in OrderAdminController/Order policy.
--}}
<x-app-layout>
    @php
        $reviewing = $filters['payment_status'] === \App\Modules\Shared\Enums\PaymentStatus::Confirming->value;
        $tabQuery = request()->except(['page', 'status', 'payment_status', 'sort']);
        $tabs = collect(\App\Modules\Shared\Enums\OrderStatus::cases())
            ->filter(fn ($status) => $statusSummary[$status->value] > 0 || $filters['status'] === $status->value);
        $moreFiltersOpen = filled($filters['date_from']) || filled($filters['date_to']);
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Pedidos" />
    </x-slot>

    <nav class="flex flex-wrap items-center gap-2" aria-label="Filtrar pedidos">
        @if($metrics['payments_to_review'] > 0 || $reviewing)
            <a href="{{ route('admin.orders.index', array_merge($tabQuery, ['payment_status' => 'confirming'])) }}"
               class="btn {{ $reviewing ? 'btn-primary' : 'btn-secondary !border-amber-300 !bg-amber-50' }} !px-3 !py-1.5 text-xs" @if($reviewing) aria-current="page" @endif>
                Comprobantes por revisar <span class="ml-1 font-semibold">{{ number_format($metrics['payments_to_review']) }}</span>
            </a>
        @endif
        <a href="{{ route('admin.orders.index', $tabQuery) }}"
           class="btn {{ empty($filters['status']) && empty($filters['payment_status']) ? 'btn-primary' : 'btn-secondary' }} !px-3 !py-1.5 text-xs">
            Todos <span class="ml-1 opacity-80">{{ number_format($metrics['all_orders']) }}</span>
        </a>
        @foreach($tabs as $status)
            <a href="{{ route('admin.orders.index', array_merge($tabQuery, ['status' => $status->value])) }}"
               class="btn {{ $filters['status'] === $status->value ? 'btn-primary' : 'btn-secondary' }} !px-3 !py-1.5 text-xs">
                {{ $status->label() }} <span class="ml-1 opacity-80">{{ number_format($statusSummary[$status->value]) }}</span>
            </a>
        @endforeach
    </nav>

    <x-ui.filter-bar method="GET" action="{{ route('admin.orders.index') }}" class="mt-4 !p-4">
        @if(filled($filters['status']))
            <input type="hidden" name="status" value="{{ $filters['status'] }}">
        @endif
        <div class="grid grid-cols-2 gap-3 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_minmax(0,1fr)_auto] xl:items-end">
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

    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600">
        <p>
            <strong class="text-slate-900">{{ $orders->total() === 1 ? '1 pedido' : number_format($orders->total()).' pedidos' }}</strong>
            · ${{ number_format($metrics['total_amount'], 0, ',', '.') }}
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
            <x-ui.table>
                <thead>
                    <tr>
                        <th class="w-10"><input type="checkbox" class="form-checkbox" data-bulk-master></th>
                        <th>Pedido</th>
                        <th>Cliente</th>
                        <th>Estado</th>
                        <th>Pago</th>
                        <th>Total</th>
                        <th class="text-right">Acciones</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($orders as $order)
                        <tr>
                            <td class="max-sm:!hidden"><input type="checkbox" class="form-checkbox" data-bulk-row value="{{ $order->oc_number }}" aria-label="Seleccionar {{ $order->oc_number }}"></td>
                            <td data-label="Pedido">
                                <a href="{{ route('admin.orders.show', $order) }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">{{ $order->oc_number }}</a>
                                <p class="text-xs text-slate-500" title="{{ $order->created_at?->format('d/m/Y H:i') }}">{{ $order->created_at?->format('d/m/Y') }}</p>
                            </td>
                            <td data-label="Cliente">
                                <p class="font-medium text-slate-900">{{ $order->company_name }}</p>
                                <p class="text-xs text-slate-500">{{ $order->contact_name }}</p>
                            </td>
                            <td data-label="Estado"><x-ui.status-badge :status="$order->displayStatus()" /></td>
                            <td data-label="Pago">
                                @if($order->requiresManualPayment())
                                    <span class="badge {{ $order->payment_status->badgeClass() }}">{{ $order->payment_status->label() }}</span>
                                    @if($order->hasPaymentToReview() && $order->payment_receipt_uploaded_at)
                                        <p class="mt-1 text-xs text-slate-500">Llegó {{ $order->payment_receipt_uploaded_at->diffForHumans() }}</p>
                                    @endif
                                @else
                                    <span class="text-sm text-slate-500">Cotización</span>
                                @endif
                            </td>
                            <td data-label="Total" class="font-semibold tabular-nums text-slate-900">${{ number_format((float) $order->total_amount, 0, ',', '.') }}</td>
                            <td data-label="Acciones" class="text-right">
                                <div class="flex items-center justify-end gap-2">
                                @if($order->hasPaymentToReview())
                                    <a href="{{ route('admin.orders.show', $order) }}#pago" class="btn btn-primary btn-sm whitespace-nowrap px-3 text-sm">Revisar pago</a>
                                @else
                                    <a href="{{ route('admin.orders.show', $order) }}" class="btn btn-secondary px-3 text-sm">Ver</a>
                                @endif
                                <x-ui.action-menu label="Más">
                                    <a href="{{ route('admin.orders.pdf', $order) }}" class="block rounded-lg px-3 py-2 hover:bg-slate-50">Descargar PDF</a>
                                    <form action="{{ route('admin.orders.destroy', $order) }}" method="POST" data-confirm="¿Eliminar {{ $order->oc_number }}? Esta acción no se puede deshacer.">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="block w-full rounded-lg px-3 py-2 text-left text-red-700 hover:bg-red-50">Eliminar</button>
                                    </form>
                                </x-ui.action-menu>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.table>

            <div class="mt-4">
                <x-ui.pagination :paginator="$orders" />
            </div>
        @endif
    </section>
</x-app-layout>
