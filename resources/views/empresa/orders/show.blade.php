{{--
View contract:
- Source: App\Modules\Company\Http\Controllers\CompanyOrderController::show.
- Expects: $order with items, distributor, user, statusHistory.actor, paymentReviews, plus $totals, $hasFinancialGap and $paymentUploadUrl (nullable)
- Owns: company-facing quotation detail, timeline display, reorder/edit/download actions.
- Notes: company authorization, reorder behavior, and PDF streaming stay in CompanyOrderController/services.
--}}
<x-app-layout>
    {{-- Timeline and quantity labels are presentation summaries; status history and totals are prepared by the controller/model. --}}
    @php
        $isPayOrder = $order->requiresManualPayment();
        $documentName = $isPayOrder ? 'pedido' : 'cotización';
        $formatQty = function (float|int|string|null $value): string {
            $n = (float) ($value ?? 0);
            $isInt = abs($n - round($n)) < 0.00001;
            return number_format($n, $isInt ? 0 : 2, ',', '.');
        };

        $timeline = $order->statusHistory
            ->map(function ($event) {
                $status = \App\Modules\Shared\Enums\OrderStatus::tryFrom((string) $event->to_status);

                return [
                    'title' => $status?->label() ?? strtoupper((string) $event->to_status),
                    'description' => $event->note,
                    'at' => $event->created_at,
                ];
            })
            ->values();

        if ($timeline->isEmpty()) {
            $timeline = collect([
                [
                    'title' => $isPayOrder ? 'Pedido registrado' : 'Cotización creada',
                    'description' => null,
                    'at' => $order->created_at,
                ],
            ]);
        }

        // The payment is part of the story of the order.
        foreach ($order->paymentReviews as $review) {
            $approved = $review->decision === \App\Modules\Orders\Models\OrderPaymentReview::VALIDATED;
            $timeline->push([
                'title' => $approved ? 'Pago aprobado' : 'Comprobante rechazado',
                'description' => $approved ? null : $review->note,
                'at' => $review->created_at,
            ]);
        }

        if ($order->payment_receipt_uploaded_at) {
            $timeline->push(['title' => 'Comprobante enviado', 'description' => null, 'at' => $order->payment_receipt_uploaded_at]);
        }

        $timeline = $timeline->sortByDesc('at')->values();
    @endphp

    <x-slot name="header">
        <x-ui.page-header
            title="{{ ucfirst($documentName) }} {{ $order->oc_number }}"
        >
            <x-slot name="meta">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="stat-pill">Creado: {{ $order->created_at?->format('d/m/Y H:i') ?? '—' }}</span>
                    <span class="stat-pill">Ítems: {{ number_format($totals['items_count']) }}</span>
                    <span class="stat-pill">Total: ${{ number_format((float) $order->total_amount, 0, ',', '.') }}</span>
                </div>
            </x-slot>
            <x-slot name="actions">
                <div class="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:justify-end">
                    <a href="{{ route('empresa.orders.index') }}" class="btn btn-secondary justify-center">Mis pedidos</a>
                    <a href="{{ route('empresa.orders.pdf', $order) }}" class="btn btn-secondary justify-center">Descargar PDF</a>
                    @can('update', $order)
                        @if($order->status->canBeEditedByCompany())
                            <a href="{{ route('empresa.orders.edit', $order) }}" class="btn btn-secondary col-span-2 justify-center">Editar {{ $documentName }}</a>
                        @endif
                    @endcan
                    @if(auth()->user()?->canReorder() && !$order->status->isPendingReview())
                        <form method="POST" action="{{ route('empresa.orders.reorder', $order) }}" class="col-span-2">
                            @csrf
                            {{-- While the payment is missing, the main action of the page is the receipt. --}}
                            <x-ui.button type="submit" :variant="$order->acceptsPaymentReceipt() ? 'secondary' : 'primary'" class="w-full justify-center">Repetir pedido</x-ui.button>
                        </form>
                    @endif
                </div>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    {{-- Banner de aprobación pendiente --}}
    @if($order->status->isPendingReview())
        <div class="mb-4 rounded-xl border border-violet-200 bg-violet-50 p-4">
            <div class="flex items-start gap-3">
                <x-ui.icon name="clock" class="mt-0.5 h-5 w-5 flex-shrink-0 text-violet-600" />
                <div>
                    <p class="font-semibold text-violet-800">En revisión interna</p>
                    <p class="mt-0.5 text-sm text-violet-700">Esta solicitud está siendo revisada por el equipo comercial. Recibirás una notificación cuando cambie de estado.</p>
                </div>
            </div>
        </div>
    @endif

    {{-- Banner de rechazo --}}
    @if($order->status->isRejected())
        <div class="mb-4 rounded-xl border border-red-200 bg-red-50 p-4">
            <div class="flex items-start gap-3">
                <x-ui.icon name="blocked" class="mt-0.5 h-5 w-5 flex-shrink-0 text-red-600" />
                <div>
                    <p class="font-semibold text-red-800">Solicitud rechazada</p>
                    @if($order->approval_note)
                        <p class="mt-0.5 text-sm text-red-700">Motivo: <em>{{ $order->approval_note }}</em></p>
                    @endif
                    @if(auth()->user()?->canReorder())
                        <p class="mt-2 text-sm text-red-600">Con "Repetir pedido" pasas estos productos al carrito y haces una nueva.</p>
                    @endif
                    @can('update', $order)
                        @if($order->status->canBeEditedByCompany())
                            <p class="mt-1 text-sm text-red-600">También puedes editar esta cotización y reenviarla para aprobación interna.</p>
                        @endif
                    @endcan
                </div>
            </div>
        </div>
    @endif

    <section class="grid gap-4 xl:grid-cols-[1.7fr_1fr]">
        <div class="min-w-0 space-y-4">
            @include('orders.partials.payment-panel')

            <x-ui.card padding="none" class="p-4 sm:p-5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="card-title">Productos</h2>
                    <x-ui.status-badge :status="$order->status" />
                </div>

                @if($order->items->isEmpty())
                    <x-ui.empty-state title="Sin productos" description="No se encontraron productos en este pedido." compact />
                @else
                    <ul class="order-lines">
                        @foreach($order->items as $item)
                            <li>
                                <div class="min-w-0">
                                    <p class="font-semibold text-slate-900">{{ $item->product_name_snapshot }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ $item->sku_snapshot }}
                                        @if($item->variant_value_snapshot) · {{ $item->variant_attribute_snapshot ?? 'Variante' }}: {{ $item->variant_value_snapshot }}@endif
                                    </p>
                                </div>
                                <p class="order-line-qty">{{ $formatQty($item->qty) }} {{ (float) $item->qty !== 1.0 && $item->unit_label === 'unidad' ? 'unidades' : $item->unit_label }} × ${{ number_format((float) $item->price_each, 0, ',', '.') }}
                                    <span class="block text-xs text-slate-500">{{ \App\Modules\Orders\Support\OrderLineVat::label((bool) $item->is_vat_excluded_snapshot) }}</span>
                                </p>
                                <p class="order-line-total">${{ number_format((float) $item->subtotal, 0, ',', '.') }}</p>
                            </li>
                        @endforeach
                    </ul>
                    <p class="flex items-baseline justify-between gap-3 border-t border-slate-200 pt-3 text-sm text-slate-600">
                        <span>Total, {{ $formatQty($totals['units_total']) }} {{ (float) $totals['units_total'] === 1.0 ? 'unidad' : 'unidades' }}</span>
                        <strong class="text-lg tabular-nums text-slate-950">${{ number_format((float) $order->total_amount, 0, ',', '.') }}</strong>
                    </p>
                @endif

                @if($hasFinancialGap)
                    <div class="mt-4">
                        <x-ui.alert variant="warning" title="Diferencia detectada en totales">
                            La suma de subtotales (${{ number_format($totals['subtotals_total'], 0, ',', '.') }}) no coincide con el total.
                        </x-ui.alert>
                    </div>
                @endif
            </x-ui.card>

            <x-ui.card padding="none" class="p-4 sm:p-5">
                <h2 class="card-title">Entrega y contacto</h2>
                <dl class="mt-3 grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-xs text-slate-500">Se entrega en</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">{{ $order->company_address ?? '—' }}</dd>
                        <dd class="text-slate-600">{{ implode(', ', array_filter([$order->city, $order->department])) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">Recibe</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">{{ $order->contact_name }}</dd>
                        <dd class="break-words text-slate-600">{{ implode(' · ', array_filter([$order->phone, $order->contact_email])) }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-slate-500">A nombre de</dt>
                        <dd class="mt-0.5 font-semibold text-slate-900">{{ $order->company_name }}</dd>
                        @if($order->company_nit)<dd class="text-slate-600">NIT {{ $order->company_nit }}</dd>@endif
                    </div>
                    @if($order->user)
                        <div>
                            <dt class="text-xs text-slate-500">Lo hizo</dt>
                            <dd class="mt-0.5 font-semibold text-slate-900">{{ $order->user->name }}</dd>
                        </div>
                    @endif
                </dl>
            </x-ui.card>

            {{-- Notas --}}
            @if($order->notes)
                <x-ui.card class="p-5">
                    <h2 class="card-title">Observaciones</h2>
                    <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $order->notes }}</p>
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4">
            <x-orders.shipping-info :order="$order" />

            {{-- Trazabilidad --}}
            <x-ui.card class="p-5">
                <h2 class="card-title">Historia del {{ $documentName === 'pedido' ? 'pedido' : 'trámite' }}</h2>
                <ol class="mt-3 space-y-3 border-l-2 border-slate-200 pl-4">
                    @foreach($timeline as $event)
                        <li>
                            <p class="text-sm font-semibold text-slate-900">{{ $event['title'] }}</p>
                            @if($event['description'])<p class="text-xs text-slate-600">{{ $event['description'] }}</p>@endif
                            <p class="text-xs tabular-nums text-slate-500">{{ $event['at']?->format('d/m/Y H:i') }}</p>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>
        </div>
    </section>

</x-app-layout>
