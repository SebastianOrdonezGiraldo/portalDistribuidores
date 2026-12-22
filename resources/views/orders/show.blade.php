{{--
View contract:
- Source: App\Modules\Orders\Http\Controllers\OrderController::show.
- Expects: $order with items, distributor, user, and statusHistory.actor loaded; $paymentUploadUrl (nullable).
- Owns: customer-facing order detail, timeline display, payment steps, PDF download link, and advisor contact CTA.
- Notes: access checks and private PDF streaming stay in OrderController/OrderPdfGenerator.
--}}
<x-app-layout>
    {{-- Timeline entries are presentation summaries of status history; status transitions are not decided here. --}}
    @php
        $timeline = $order->statusHistory
            ->map(function ($event) {
                $status = \App\Modules\Shared\Enums\OrderStatus::tryFrom((string) $event->to_status);

                return [
                    'title' => 'Estado: '.($status?->label() ?? strtoupper((string) $event->to_status)),
                    'description' => $event->note ?: 'Cambio de estado registrado.',
                    'status' => $event->to_status,
                    'at' => $event->created_at,
                ];
            })
            ->values();

        if ($timeline->isEmpty()) {
            $timeline = collect([
                [
                    'title' => 'Pedido recibido',
                    'description' => 'Recibimos tu pedido correctamente.',
                    'status' => $order->status,
                    'at' => $order->created_at,
                ],
            ]);
        }

        if ($order->pdf_path) {
            $timeline->push([
                'title' => 'Documento disponible',
                'description' => 'El PDF del pedido ya puede descargarse.',
                'status' => 'info',
                'at' => $order->updated_at,
            ]);
        }

        $timeline = $timeline->sortByDesc('at')->values();
        $quotationReference = (string) ($order->oc_number ?: $order->id);
        $advisorWhatsappMessage = sprintf(
            'Hola, tengo una consulta sobre %s %s.',
            $order->requiresManualPayment() ? 'el pedido' : 'la cotización',
            $quotationReference
        );
        $hasAdvisorSnapshot = $advisorSnapshot !== null;
        $displayAdvisor = $advisorSnapshot ?? $currentOrderAdvisor;
        $displayAdvisorName = $hasAdvisorSnapshot
            ? $advisorSnapshot?->validName()
            : $currentOrderAdvisor?->validName();
        $advisorWhatsappUrl = $hasAdvisorSnapshot
            ? $advisorSnapshot?->whatsappUrl($advisorWhatsappMessage)
            : ($currentOrderAdvisor?->whatsappUrl($advisorWhatsappMessage) ?? (($supportWhatsappNumber ?? null) !== null ? 'https://wa.me/'.$supportWhatsappNumber.'?text='.rawurlencode($advisorWhatsappMessage) : null));
    @endphp

    <x-slot name="header">
        <x-ui.page-header title="{{ $order->requiresManualPayment() ? 'Pedido' : 'Cotización' }} {{ $order->oc_number }}">
            <x-slot name="actions">
                <a href="{{ route('catalog.index') }}" class="btn btn-secondary w-full justify-center sm:w-auto">Volver al catálogo</a>
                {{-- The PDF is generated on download when the job has not finished yet. --}}
                <a href="{{ route('orders.pdf', $order) }}" class="btn btn-secondary w-full justify-center sm:w-auto">Descargar PDF</a>
            </x-slot>
        </x-ui.page-header>
    </x-slot>

    <section class="grid gap-4 xl:grid-cols-[1.7fr_1fr]">
        <div class="min-w-0 space-y-4">
            @include('orders.partials.payment-panel')

            <x-ui.card class="p-5">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="card-title">Datos del pedido</h2>
                    <x-ui.status-badge :status="$order->status" />
                </div>

                <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <dt class="text-xs text-slate-500">Razón social</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ $order->company_name }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <dt class="text-xs text-slate-500">NIT / Cédula</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ $order->company_nit ?? '-' }}</dd>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <dt class="text-xs text-slate-500">Contacto</dt>
                        <dd class="mt-1 font-semibold text-slate-900">{{ $order->contact_name }}</dd>
                        <p class="text-xs text-slate-500">{{ $order->contact_email ?? '-' }}</p>
                    </div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                        <dt class="text-xs text-slate-500">Dirección</dt>
                        <dd class="mt-1 font-semibold text-slate-900">
                            {{ $order->company_address ?? '-' }} · {{ $order->city ?? '-' }}
                            @if($order->department) · {{ $order->department }} @endif
                        </dd>
                    </div>
                </dl>
            </x-ui.card>

            <x-ui.card>
                <x-slot name="header">
                    <h2 class="card-title">Productos</h2>
                </x-slot>

                <div class="p-5 pt-0">
                    <x-ui.table>
                        <thead>
                            <tr>
                                <th>SKU</th>
                                <th>Producto</th>
                                <th>Cantidad</th>
                                <th>Precio</th>
                                <th>Subtotal</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($order->items as $item)
                                <tr>
                                    <td data-label="SKU" class="font-medium text-slate-900">{{ $item->sku_snapshot }}</td>
                                    <td data-label="Producto" data-full="true">
                                        <p>{{ $item->product_name_snapshot }}</p>
                                        @if($item->variant_value_snapshot)
                                            <p class="text-xs text-slate-500">
                                                {{ $item->variant_attribute_snapshot ?? 'Variante' }}: {{ $item->variant_value_snapshot }}
                                            </p>
                                        @endif
                                    </td>
                                    <td data-label="Cantidad">{{ \App\Modules\Orders\Support\UnitLabel::format((int) $item->qty, $item->unit_label) }}</td>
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

                    <div class="mt-4 flex justify-end border-t border-slate-200 pt-3">
                        <p class="text-lg font-semibold text-slate-900">Total: ${{ number_format((float) $order->total_amount, 0, ',', '.') }}</p>
                    </div>
                </div>
            </x-ui.card>

            @if($order->notes)
                <x-ui.card class="p-5">
                    <h2 class="card-title">Observaciones</h2>
                    <p class="mt-3 whitespace-pre-line text-sm text-slate-700">{{ $order->notes }}</p>
                </x-ui.card>
            @endif
        </div>

        <div class="space-y-4">
            <x-ui.card class="p-5">
                <h2 class="card-title">Historial</h2>
                <ol class="mt-4 space-y-3">
                    @foreach($timeline as $event)
                        <li class="rounded-xl border border-slate-200 bg-slate-50 p-3">
                            <div class="flex items-start justify-between gap-2">
                                <p class="text-sm font-medium text-slate-900">{{ $event['title'] }}</p>
                                <x-ui.status-badge :status="$event['status']" class="shrink-0" />
                            </div>
                            <p class="mt-1 text-xs text-slate-600">{{ $event['description'] }}</p>
                            <p class="mt-1 text-xs text-slate-500">{{ $event['at']?->format('d/m/Y H:i') }}</p>
                        </li>
                    @endforeach
                </ol>
            </x-ui.card>

            @if($advisorWhatsappUrl || $displayAdvisorName)
                <div class="cart-advisor">
                    <p>
                        ¿Necesitas ayuda?
                        @if($displayAdvisorName)
                            <span class="block text-xs text-slate-500">Tu asesor: {{ $displayAdvisorName }}</span>
                        @endif
                    </p>
                    @if($advisorWhatsappUrl)
                        <a href="{{ $advisorWhatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary shrink-0">Contactar asesor</a>
                    @endif
                </div>
            @endif
        </div>
    </section>

    @if(request()->boolean('download_pdf') || request()->boolean('open_whatsapp'))
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                if (@json(request()->boolean('download_pdf'))) {
                    const downloadFrame = document.createElement('iframe');
                    downloadFrame.style.display = 'none';
                    downloadFrame.src = @json(route('orders.pdf', $order));
                    document.body.appendChild(downloadFrame);
                }

                const cleanUrl = new URL(window.location.href);
                cleanUrl.searchParams.delete('download_pdf');
                cleanUrl.searchParams.delete('open_whatsapp');
                window.history.replaceState({}, '', cleanUrl.toString());
            });
        </script>
    @endif
</x-app-layout>
