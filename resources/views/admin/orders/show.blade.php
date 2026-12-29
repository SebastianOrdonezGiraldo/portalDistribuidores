{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\OrderAdminController::show.
- Expects: $order, $totals, $hasFinancialGap, $nextStatuses, $paymentBlocksProgress, $timeline, $recommendedAction, $customerWhatsapp (nullable).
- Owns: admin order review, payment review, status actions and history.
- Notes: transition and payment rules stay in OrderAdminController/services/jobs.
--}}
<x-app-layout>
    @php
        $formatQuantity = function (float|int|string|null $value): string {
            $number = (float) ($value ?? 0);
            $isInteger = abs($number - round($number)) < 0.00001;

            return number_format($number, $isInteger ? 0 : 2, ',', '.');
        };

        $heldUnits = $order->inventoryHolds
            ->where('status', \App\Modules\Inventory\Models\InventoryHold::STATUS_ACTIVE)
            ->sum('quantity');
        $vatLabels = $order->items->map(fn ($item) => \App\Modules\Orders\Support\OrderLineVat::label((bool) $item->is_vat_excluded_snapshot))->unique();
        $address = collect([$order->company_address, $order->city, $order->department])->filter()->implode(', ');
        $currentAdvisor = $order->distributor?->commercialAdvisor?->name;
        $dispatches = ($recommendedAction['value'] ?? null) === \App\Modules\Shared\Enums\OrderStatus::Dispatched->value;
        $notePlaceholder = match ($recommendedAction['value'] ?? null) {
            'sold' => 'Ejemplo: factura FVE-123',
            'dispatched' => 'Ejemplo: lo recogen en bodega',
            'delivered' => 'Ejemplo: lo recibió Ana Pérez',
            default => '',
        };
        $otherActions = $nextStatuses->where('value', '!=', $recommendedAction['value'] ?? null);
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="Pedido {{ $order->oc_number }}" subtitle="{{ $order->company_name }}">
            <x-slot name="meta">
                <div class="flex flex-wrap items-center gap-2">
                    <x-ui.status-badge :status="$order->displayStatus()" />
                    <span class="stat-pill">Total: ${{ number_format((float) $order->total_amount, 0, ',', '.') }}</span>
                    <span class="stat-pill">Creado: {{ $order->created_at?->format('d/m/Y H:i') ?? '-' }}</span>
                </div>
            </x-slot>
            <x-slot name="actions">
                <div class="flex gap-2 max-sm:*:flex-1 max-sm:*:justify-center">
                    <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary">Pedidos</a>
                    <a href="{{ route('admin.orders.pdf', $order) }}" class="btn btn-secondary">PDF</a>
                    @if($order->status->canBeEditedByAdmin())
                        <a href="{{ route('admin.orders.edit', $order) }}" class="btn btn-secondary">Editar</a>
                    @endif
                </div>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    {{-- On phones the columns dissolve and the order is payment, next step, products, history (admin/orders.css). --}}
    <section class="order-detail">
        <div class="order-detail__column">
        @if($order->requiresManualPayment())
            <div class="order-detail__payment">@include('admin.orders.partials.payment-review')</div>
        @endif

        <div class="order-detail__main">
            <x-ui.card>
                <h2 class="card-title">Productos</h2>

                @if($order->items->isEmpty())
                    <x-ui.empty-state
                        title="Sin ítems registrados"
                        description="No se encontraron líneas de producto asociadas a este pedido."
                        compact
                    />
                @else
                    <table class="order-lines mt-3">
                        <thead>
                            <tr>
                                <th>Código</th>
                                <th>Producto</th>
                                <th class="text-right">Cantidad</th>
                                <th class="text-right">Precio</th>
                                <th class="text-right">Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->items as $item)
                                <tr>
                                    <td class="order-lines__sku">{{ $item->sku_snapshot }}</td>
                                    <td class="order-lines__name">
                                        {{ $item->product_name_snapshot }}
                                        @if($item->variant_value_snapshot)
                                            <span class="block text-xs font-normal text-slate-500">{{ $item->variant_attribute_snapshot ?? 'Variante' }}: {{ $item->variant_value_snapshot }}</span>
                                        @endif
                                    </td>
                                    <td class="order-lines__qty">{{ \App\Modules\Orders\Support\UnitLabel::format($item->qty, $item->unit_label) }}</td>
                                    <td class="order-lines__price">
                                        ${{ number_format((float) $item->price_each, 0, ',', '.') }}
                                        @if($vatLabels->count() > 1)
                                            <span class="block text-xs text-slate-500">{{ \App\Modules\Orders\Support\OrderLineVat::label((bool) $item->is_vat_excluded_snapshot) }}</span>
                                        @endif
                                    </td>
                                    <td class="order-lines__subtotal">${{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>

                    <div class="flex flex-wrap items-baseline justify-between gap-2 border-t border-slate-200 pt-3">
                        <p class="text-sm text-slate-600">
                            {{ $totals['items_count'] === 1 ? '1 producto' : number_format($totals['items_count']).' productos' }} · {{ (float) $totals['units_total'] === 1.0 ? '1 unidad' : $formatQuantity($totals['units_total']).' unidades' }}@if($vatLabels->count() === 1) · {{ $vatLabels->first() }}@endif
                        </p>
                        <p class="text-lg font-semibold text-slate-900">Total ${{ number_format((float) $order->total_amount, 0, ',', '.') }}</p>
                    </div>
                    @if($hasFinancialGap)
                        <div class="mt-3">
                            <x-ui.alert variant="warning" title="El total no cuadra">
                                Los productos suman ${{ number_format($totals['subtotals_total'], 0, ',', '.') }} y el pedido dice ${{ number_format((float) $order->total_amount, 0, ',', '.') }}.
                            </x-ui.alert>
                        </div>
                    @endif
                    @if($heldUnits > 0)
                        <p class="mt-1 text-xs text-slate-600">Unidades apartadas para este pedido: {{ $formatQuantity($heldUnits) }}@if($order->isQuoteHolding()), hasta {{ \App\Modules\Orders\Support\PaymentDeadline::quoteLabel($order) }}@endif.</p>
                    @endif
                @endif
            </x-ui.card>

            <x-ui.card>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <h2 class="card-title">Cliente y entrega</h2>
                        <p class="mt-2 break-words font-semibold text-slate-900">{{ $order->company_name }}</p>
                        <p class="text-sm text-slate-600">NIT {{ $order->company_nit ?: 'sin registrar' }}@if($order->distributor && $order->distributor->name !== $order->company_name) · Cuenta: {{ $order->distributor->name }}@endif</p>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if($customerWhatsapp)
                            <a href="{{ $customerWhatsapp }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">Escribir por WhatsApp</a>
                        @endif
                        @if($order->contact_email)
                            <a href="mailto:{{ $order->contact_email }}?subject={{ rawurlencode('Pedido '.$order->oc_number) }}" class="btn btn-secondary">Correo</a>
                        @endif
                    </div>
                </div>

                <dl class="mt-3 grid gap-x-6 gap-y-3 border-t border-slate-200 pt-3 text-sm sm:grid-cols-2">
                    <div class="min-w-0">
                        <dt class="text-slate-500">Contacto</dt>
                        <dd class="font-medium text-slate-900">{{ $order->contact_name }}</dd>
                        <dd class="break-words text-slate-700">
                            {{ $order->contact_email ?: 'Sin correo registrado' }}<br>
                            @if($order->phone)<a href="tel:{{ preg_replace('/\s+/', '', $order->phone) }}" class="focus-ring rounded hover:underline">{{ $order->phone }}</a>@else Sin teléfono registrado @endif
                        </dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-slate-500">Entregar en</dt>
                        <dd class="break-words font-medium text-slate-900">{{ $address ?: 'Sin dirección registrada' }}</dd>
                    </div>
                    <div class="min-w-0">
                        <dt class="text-slate-500">Asesor</dt>
                        <dd class="font-medium text-slate-900">{{ $currentAdvisor ?? 'Sin asesor asignado' }}</dd>
                        @if($order->advisor_name_snapshot && $order->advisor_name_snapshot !== $currentAdvisor)
                            <dd class="text-xs text-slate-500">Cuando se hizo el pedido: {{ $order->advisor_name_snapshot }}</dd>
                        @endif
                    </div>
                    @if($order->user && $order->user->email !== $order->contact_email)
                        <div class="min-w-0">
                            <dt class="text-slate-500">Lo hizo el usuario</dt>
                            <dd class="break-words text-slate-700">{{ $order->user->email }}</dd>
                        </div>
                    @endif
                </dl>
            </x-ui.card>

            @if($order->notes)
                <x-ui.card>
                <h2 class="card-title">Observaciones</h2>
                <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $order->notes }}</p>
                </x-ui.card>
            @endif
        </div>
        </div>

        <aside class="order-detail__column">
        <x-ui.card id="siguiente-paso" class="order-detail__next scroll-mt-24">
            <h2 class="card-title">Siguiente paso</h2>

            @if($order->isQuoteExpired())
                <p class="mt-2 text-sm text-slate-700">Esta cotización venció y sus unidades volvieron al stock. Al reactivarla se apartan de nuevo por 1 día, si todavía hay.</p>
                <form action="{{ route('admin.orders.reactivate', $order) }}" method="POST" class="mt-3" data-loading-form>
                    @csrf
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center">Reactivar cotización</x-ui.button>
                </form>
            @elseif($paymentBlocksProgress)
                <p class="mt-2 text-sm text-slate-700">
                    @if($order->hasPaymentToReview())
                        Primero valida el pago. Después podrás {{ $order->status === \App\Modules\Shared\Enums\OrderStatus::Sold ? 'despachar el pedido' : 'marcar el pedido como vendido' }}.
                    @elseif($order->awaitsPaymentReceipt())
                        Falta que el cliente envíe su comprobante. Cuando lo valides podrás continuar.
                    @else
                        El pago no está validado ({{ mb_strtolower($order->payment_status->label()) }}), así que el pedido no puede avanzar.
                    @endif
                </p>
            @elseif($recommendedAction)
                <form action="{{ route('admin.orders.status', $order) }}" method="POST" class="mt-3 space-y-3" data-loading-form>
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="status" value="{{ $recommendedAction['value'] }}">
                    @if($recommendedAction['value'] === \App\Modules\Shared\Enums\OrderStatus::Sold->value)
                        <p class="text-sm text-slate-700">Hazlo cuando el pedido ya esté registrado en ContaPyme. Las unidades apartadas en el portal se liberan.</p>
                    @endif
                    @if($dispatches)
                        <x-orders.shipping-fields :order="$order" />
                    @endif
                    <div>
                        <label class="form-label" for="order-status-note">Nota {{ $dispatches ? '(obligatoria si no hay guía)' : ($recommendedAction['requires_note'] ? '' : '(opcional)') }}</label>
                        <x-ui.textarea
                            id="order-status-note"
                            name="note"
                            rows="2"
                            maxlength="500"
                            placeholder="{{ $notePlaceholder }}"
                            :required="$recommendedAction['requires_note'] && ! $dispatches"
                        >{{ old('status') === $recommendedAction['value'] ? old('note') : '' }}</x-ui.textarea>
                        <p class="mt-1 text-xs text-slate-500">El cliente ve esta nota en el historial de su pedido.@if($dispatches && $order->contact_email) Al despachar le avisamos por correo.@endif</p>
                    </div>
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center">{{ $recommendedAction['cta'] }}</x-ui.button>
                </form>
            @elseif($otherActions->isEmpty())
                <p class="mt-2 text-sm text-slate-700">Este pedido ya terminó: no tiene más cambios de estado.</p>
            @endif

            @if($order->status->hasLeftWarehouse())
                <details class="mt-4 border-t border-slate-200 pt-3" @if(blank($order->tracking_number) || $errors->has('tracking_number')) open @endif>
                    <summary class="focus-ring cursor-pointer rounded text-sm font-medium text-slate-700">{{ $order->tracking_number ? 'Guía '.$order->tracking_number.' · '.$order->shippingCarrierLabel() : 'Agregar guía de envío' }}</summary>
                    <form action="{{ route('admin.orders.shipping', $order) }}" method="POST" class="mt-3 space-y-3" data-loading-form>
                        @csrf
                        @method('PATCH')
                        <x-orders.shipping-fields :order="$order" id-prefix="shipping" required />
                        @if($order->contact_email)
                            <p class="text-xs text-slate-500">Al guardar le enviamos la guía al cliente por correo.</p>
                        @endif
                        <x-ui.button type="submit" variant="secondary" class="w-full justify-center">Guardar guía</x-ui.button>
                    </form>
                </details>
            @endif

            @if($otherActions->isNotEmpty() || auth()->user()->can('delete', $order))
                <details class="mt-4 border-t border-slate-200 pt-3">
                    <summary class="focus-ring cursor-pointer rounded text-sm font-medium text-slate-700">Otras acciones</summary>
                    @foreach($otherActions as $option)
                        <form
                            action="{{ route('admin.orders.status', $order) }}"
                            method="POST"
                            class="mt-3 space-y-2"
                            @if($option['value'] === 'cancelled') data-confirm-danger @endif
                            data-confirm="¿{{ $option['cta'] }} {{ $order->oc_number }}?{{ $option['value'] === 'cancelled' ? ' No se puede deshacer.'.(filled($order->payment_receipt_path) ? ' El cliente ya envió un comprobante de pago.' : '') : '' }}"
                        >
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $option['value'] }}">
                            @if($option['value'] === \App\Modules\Shared\Enums\OrderStatus::Sold->value)
                                <p class="text-sm text-slate-700">Solo si el pedido ya está registrado en ContaPyme.</p>
                            @endif
                            <label class="form-label" for="note-{{ $option['value'] }}">{{ $option['value'] === 'cancelled' ? ($order->contact_email ? 'Motivo (opcional, el cliente lo recibe por correo)' : 'Motivo (opcional)') : 'Nota '.($option['requires_note'] ? '' : '(opcional)') }}</label>
                            <x-ui.input id="note-{{ $option['value'] }}" name="note" maxlength="500" :required="$option['requires_note']" />
                            <button type="submit" class="btn btn-secondary w-full justify-center">{{ $option['cta'] }}</button>
                        </form>
                    @endforeach
                    @can('delete', $order)
                        <form action="{{ route('admin.orders.destroy', $order) }}" method="POST" class="mt-4 border-t border-slate-200 pt-3" data-confirm-danger data-confirm="¿Eliminar {{ $order->oc_number }}? Se borran el pedido, su PDF y su comprobante. No se puede deshacer y al cliente no le avisamos.">
                            @csrf
                            @method('DELETE')
                            <p class="text-xs text-slate-600">Eliminar borra el pedido y su historial. Si el cliente ya no lo quiere, es mejor cancelarlo.</p>
                            <button type="submit" class="focus-ring mt-2 rounded text-sm font-medium text-red-700 hover:underline">Eliminar pedido</button>
                        </form>
                    @endcan
                </details>
            @endif
        </x-ui.card>

        <x-ui.card class="order-detail__history">
            <h2 class="card-title">Historial</h2>
            <ol class="mt-3 divide-y divide-slate-200">
                @foreach($timeline as $event)
                    <li class="py-3 first:pt-0 last:pb-0">
                        <p class="text-sm font-medium text-slate-900">{{ $event['title'] }}</p>
                        @if($event['description'])
                            <p class="mt-0.5 break-words text-sm text-slate-700">{{ $event['description'] }}</p>
                        @endif
                        <p class="mt-0.5 text-xs text-slate-500">{{ $event['at']?->format('d/m/Y H:i') }} · {{ $event['actor'] }}</p>
                    </li>
                @endforeach
            </ol>
        </x-ui.card>
        </aside>
    </section>
</x-app-layout>
