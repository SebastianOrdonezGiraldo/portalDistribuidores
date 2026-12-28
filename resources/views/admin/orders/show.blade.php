{{--
View contract:
- Source: App\Modules\Admin\Http\Controllers\OrderAdminController::show.
- Expects: $order, $totals, $hasFinancialGap, $nextStatuses, $paymentBlocksProgress, $timeline, $recommendedAction, $secondaryActions, $dangerActions.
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
                <a href="{{ route('admin.orders.index') }}" class="btn btn-secondary w-full justify-center sm:w-auto">Volver al listado</a>
                <a href="{{ route('admin.orders.pdf', $order) }}" class="btn btn-secondary w-full justify-center sm:w-auto">Descargar PDF</a>
                @if($recommendedAction)
                    <a href="#siguiente-paso" class="btn btn-primary w-full justify-center lg:hidden">{{ $recommendedAction['cta'] }}</a>
                @endif
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <section class="space-y-4 lg:flex lg:items-start lg:gap-6 lg:space-y-0">
        <div class="space-y-4 lg:min-w-0 lg:flex-1">
            @if($order->requiresManualPayment())
                @include('admin.orders.partials.payment-review')
            @endif

            <x-ui.card>
            <x-slot name="header">
                <div>
                    <h2 class="card-title">Productos</h2>
                </div>
            </x-slot>

            <div class="p-5 pt-0">
                @if($order->items->isEmpty())
                    <x-ui.empty-state
                        title="Sin ítems registrados"
                        description="No se encontraron líneas de producto asociadas a este pedido."
                        compact
                    />
                @else
                    <x-ui.table>
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>SKU</th>
                                <th>Producto</th>
                                <th>Cantidad</th>
                                <th>Precio</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->items as $index => $item)
                                <tr>
                                    <td data-label="#" class="text-xs text-slate-500">{{ $index + 1 }}</td>
                                    <td data-label="SKU" class="font-medium text-slate-900">{{ $item->sku_snapshot }}</td>
                                    <td data-label="Producto" data-full="true">
                                        <p class="font-medium text-slate-900">{{ $item->product_name_snapshot }}</p>
                                        @if($item->variant_value_snapshot)
                                            <p class="text-xs text-slate-500">
                                                {{ $item->variant_attribute_snapshot ?? 'Variante' }}: {{ $item->variant_value_snapshot }}
                                            </p>
                                        @endif
                                    </td>
                                    <td data-label="Cantidad">{{ $formatQuantity($item->qty) }} {{ $item->unit_label }}</td>
                                    <td data-label="Precio">
                                        ${{ number_format((float) $item->price_each, 0, ',', '.') }}
                                        <span class="mt-1 block text-xs text-slate-500">
                                            {{ \App\Modules\Orders\Support\OrderLineVat::label((bool) $item->is_vat_excluded_snapshot) }}
                                        </span>
                                    </td>
                                    <td data-label="Subtotal" class="font-semibold text-slate-900">${{ number_format((float) $item->subtotal, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.table>

                    <div class="mt-4 flex flex-wrap items-baseline justify-between gap-2 border-t border-slate-200 pt-3">
                        <p class="text-sm text-slate-600">{{ $totals['items_count'] === 1 ? '1 producto' : number_format($totals['items_count']).' productos' }} · {{ $formatQuantity($totals['units_total']) }} unidades</p>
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
                        <p class="mt-3 text-xs text-slate-600">Unidades apartadas para este pedido: {{ $formatQuantity($heldUnits) }}@if($order->isQuoteHolding()), hasta {{ \App\Modules\Orders\Support\PaymentDeadline::quoteLabel($order) }}@endif.</p>
                    @endif
                @endif
            </div>
        </x-ui.card>

            <x-ui.card>
            <h2 class="card-title">Cliente y contacto</h2>

            <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Cliente</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $order->company_name }}</dd>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">NIT / Cédula</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $order->company_nit ?? '-' }}</dd>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Contacto</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $order->contact_name }}</dd>
                    @if($order->contact_email)
                        <p class="text-xs text-slate-600">
                            <a href="mailto:{{ $order->contact_email }}" class="focus-ring rounded text-brand-dark underline-offset-2 hover:underline">{{ $order->contact_email }}</a>
                        </p>
                    @else
                        <p class="text-xs text-slate-500">Sin correo registrado.</p>
                    @endif
                    @if($order->phone)
                        <p class="text-xs text-slate-600">
                            <a href="tel:{{ preg_replace('/\s+/', '', $order->phone) }}" class="focus-ring rounded text-brand-dark underline-offset-2 hover:underline">{{ $order->phone }}</a>
                        </p>
                    @else
                        <p class="text-xs text-slate-500">Sin teléfono registrado.</p>
                    @endif
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Distribuidor / Usuario</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $order->distributor?->name ?? '-' }}</dd>
                    <p class="text-xs text-slate-500">{{ $order->user?->email }}</p>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 sm:col-span-2">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Dirección, ciudad y departamento</dt>
                    <dd class="mt-1 font-semibold text-slate-900">
                        {{ $order->company_address ?? '-' }} · {{ $order->city ?? '-' }} · {{ $order->department ?? '-' }}
                    </dd>
                </div>
                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 sm:col-span-2">
                    <dt class="text-xs uppercase tracking-wide text-slate-500">Asesor cuando se hizo el pedido</dt>
                    <dd class="mt-1 font-semibold text-slate-900">{{ $order->advisor_name_snapshot ?: 'No registrado' }}</dd>
                    <p class="break-words text-xs text-slate-600">{{ collect([$order->advisor_whatsapp_snapshot, $order->advisor_email_snapshot])->filter()->implode(' · ') }}</p>
                </div>
            </dl>
        </x-ui.card>

            @if($order->notes)
                <x-ui.card>
                <h2 class="card-title">Observaciones</h2>
                <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $order->notes }}</p>
                </x-ui.card>
            @endif
        </div>

        <aside class="space-y-4 lg:w-full lg:max-w-sm lg:flex-shrink-0">
        <x-ui.card id="siguiente-paso" class="scroll-mt-24">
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
                    <div>
                        <label class="form-label" for="order-status-note">Nota {{ $recommendedAction['requires_note'] ? '' : '(opcional)' }}</label>
                        <x-ui.textarea
                            id="order-status-note"
                            name="note"
                            rows="2"
                            maxlength="500"
                            placeholder="Ejemplo: factura FVE-123"
                            :required="$recommendedAction['requires_note']"
                        >{{ old('status') === $recommendedAction['value'] ? old('note') : '' }}</x-ui.textarea>
                    </div>
                    <x-ui.button type="submit" variant="primary" class="w-full justify-center">{{ $recommendedAction['cta'] }}</x-ui.button>
                </form>
            @elseif($otherActions->isEmpty())
                <p class="mt-2 text-sm text-slate-700">Este pedido ya terminó: no tiene más cambios de estado.</p>
            @endif

            @if($otherActions->isNotEmpty())
                <details class="mt-4 border-t border-slate-200 pt-3">
                    <summary class="focus-ring cursor-pointer rounded text-sm font-medium text-slate-700">Otras acciones</summary>
                    @foreach($otherActions as $option)
                        <form
                            action="{{ route('admin.orders.status', $order) }}"
                            method="POST"
                            class="mt-3 space-y-2"
                            data-confirm="¿{{ $option['cta'] }} {{ $order->oc_number }}?{{ $option['value'] === 'cancelled' ? ' No se puede deshacer.'.(filled($order->payment_receipt_path) ? ' El cliente ya envió un comprobante de pago.' : '') : '' }}"
                        >
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="status" value="{{ $option['value'] }}">
                            @if($option['value'] === \App\Modules\Shared\Enums\OrderStatus::Sold->value)
                                <p class="text-sm text-slate-700">Solo si el pedido ya está registrado en ContaPyme.</p>
                            @endif
                            <label class="form-label" for="note-{{ $option['value'] }}">Nota {{ $option['requires_note'] ? '' : '(opcional)' }}</label>
                            <x-ui.input id="note-{{ $option['value'] }}" name="note" maxlength="500" :required="$option['requires_note']" />
                            <button type="submit" class="btn {{ $option['value'] === 'cancelled' ? 'btn-danger' : 'btn-secondary' }} w-full justify-center">{{ $option['cta'] }}</button>
                        </form>
                    @endforeach
                </details>
            @endif

            @if($secondaryActions->isNotEmpty())
                <div class="mt-4 flex flex-wrap gap-2 border-t border-slate-200 pt-3">
                    @foreach($secondaryActions as $action)
                        <a href="{{ $action['href'] }}" class="btn btn-secondary flex-1 justify-center">{{ $action['label'] }}</a>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        <x-ui.card>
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

        <x-ui.card class="danger-zone">
            <h2 class="card-title">Eliminar pedido</h2>
            <p class="mt-1 text-xs text-slate-600">Borra el pedido, su PDF y su comprobante. No se puede deshacer.</p>

            <div class="mt-4 space-y-2">
                @foreach($dangerActions as $dangerAction)
                    <form action="{{ $dangerAction['action'] }}" method="POST" data-confirm="{{ $dangerAction['confirm'] }}" class="w-full">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-danger w-full justify-center">{{ $dangerAction['label'] }}</button>
                    </form>
                @endforeach
            </div>
        </x-ui.card>
        </aside>
    </section>
</x-app-layout>
