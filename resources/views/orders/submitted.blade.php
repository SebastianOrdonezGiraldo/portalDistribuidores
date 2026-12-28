{{--
View contract:
- Source: App\Modules\Orders\Http\Controllers\OrderController::submitted.
- Expects: $order with items loaded and access already checked, $detailUrl, $paymentUploadUrl (nullable).
- Owns: confirmation UI (quote or pay order), advisor link, and one-time PDF autodownload for quotes.
- Notes: PDF generation and notification email are triggered by OrderPlaced/GenerateOrderPdfListener jobs, not from this view.
--}}
<x-app-layout>
    @php
        $isPayOrder = $order->requiresManualPayment();
        $needsReceipt = $isPayOrder && $order->acceptsPaymentReceipt();
        // The payment panel already offers the advisor, with the message about this payment.
        $receiptInReview = $isPayOrder && ! $order->isClosed() && $order->payment_status === \App\Modules\Shared\Enums\PaymentStatus::Confirming;
        $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
        $itemsCount = $order->items->count();
        $visibleItems = 6;

        $advisorMessage = 'Hola, tengo una consulta sobre '.($isPayOrder ? 'el pedido ' : 'la cotización ').$order->oc_number.'.';
        $advisor = $advisorSnapshot ?? $currentOrderAdvisor;
        $advisorName = $advisor?->validName();
        $whatsappUrl = $advisor?->whatsappUrl($advisorMessage);

        if ($advisorSnapshot === null && $whatsappUrl === null && ($supportWhatsappNumber ?? null) !== null) {
            $whatsappUrl = 'https://wa.me/'.$supportWhatsappNumber.'?text='.rawurlencode($advisorMessage);
        }

        $title = match (true) {
            $needsReceipt => 'Pedido registrado: falta tu pago',
            $receiptInReview => 'Comprobante recibido',
            $isPayOrder => 'Pedido registrado',
            default => 'Cotización enviada',
        };
    @endphp

    <x-slot name="header">
        <x-ui.page-header :title="$title" :subtitle="($isPayOrder ? 'Pedido ' : 'Cotización ').$order->oc_number" :data-payment-page-title="$needsReceipt ? 'Comprobante recibido' : null" />
    </x-slot>

    <section class="grid gap-4 lg:grid-cols-[minmax(0,1.6fr)_minmax(18rem,1fr)] lg:items-start">
        <div class="min-w-0 space-y-4">
            @if($isPayOrder)
                @include('orders.partials.payment-panel')
            @else
                <x-ui.card class="p-4 sm:p-5">
                    <h2 class="card-title">Qué sigue</h2>
                    <ul class="mt-3 list-disc space-y-2 pl-5 text-sm leading-relaxed text-slate-700">
                        @if($order->contact_email)
                            <li>En unos minutos te llegará el PDF a <strong class="break-all">{{ $order->contact_email }}</strong>.</li>
                        @endif
                        <li>La cotización tiene vigencia de <strong>1 día</strong>.@if($order->isQuoteHolding()) Apartamos tus unidades hasta {{ \App\Modules\Orders\Support\PaymentDeadline::quoteLabel($order) }}.@endif</li>
                        <li>Nuestro equipo comercial la revisará. Si quieres confirmarla o ajustarla, escríbele a tu asesor.</li>
                    </ul>
                    <div class="mt-4 flex flex-col gap-2 sm:flex-row">
                        <a href="{{ route('orders.pdf', $order) }}" class="btn btn-primary justify-center">Descargar PDF</a>
                        <a href="{{ route('catalog.index') }}" class="btn btn-secondary justify-center">Seguir comprando</a>
                    </div>
                </x-ui.card>
            @endif
        </div>

        <aside class="min-w-0 space-y-3">
            <x-ui.card class="p-4">
                <p class="flex items-baseline justify-between gap-3 text-sm text-slate-600">
                    Total
                    <strong class="text-xl tabular-nums text-slate-900">{{ $money($order->total_amount) }}</strong>
                </p>
                <h2 class="mt-3 border-t border-slate-200 pt-3 text-sm font-semibold text-slate-900">{{ $itemsCount }} {{ $itemsCount === 1 ? 'producto' : 'productos' }}</h2>
                <ul class="divide-y divide-slate-100">
                    @foreach($order->items->take($visibleItems) as $item)
                        <li class="flex items-start justify-between gap-3 py-2.5">
                            <div class="min-w-0">
                                <p class="line-clamp-2 text-sm font-medium leading-snug text-slate-900">{{ $item->product_name_snapshot }}</p>
                                <p class="text-xs text-slate-500">{{ $item->sku_snapshot }}@if($item->variant_value_snapshot) · {{ $item->variant_value_snapshot }}@endif · {{ \App\Modules\Orders\Support\UnitLabel::format((int) $item->qty, $item->unit_label) }}</p>
                            </div>
                            <p class="shrink-0 text-sm font-semibold tabular-nums text-slate-900">{{ $money($item->subtotal) }}</p>
                        </li>
                    @endforeach
                </ul>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-x-4 border-t border-slate-200 pt-2 text-sm font-semibold text-brand-dark">
                    <a href="{{ $detailUrl }}" class="focus-ring inline-flex min-h-10 items-center rounded hover:underline">{{ $itemsCount > $visibleItems ? 'Ver los '.$itemsCount.' productos' : 'Ver detalle' }}</a>
                    @if($isPayOrder)
                        <a href="{{ route('orders.pdf', $order) }}" class="focus-ring inline-flex min-h-10 items-center rounded hover:underline">Descargar PDF</a>
                    @endif
                </div>
            </x-ui.card>

            @if(! $receiptInReview && ($whatsappUrl || $advisorName))
                <div class="cart-advisor">
                    <p>
                        ¿Necesitas ayuda?
                        @if($advisorName)
                            <span class="block text-xs text-slate-500">Tu asesor: {{ $advisorName }}</span>
                        @endif
                    </p>
                    @if($whatsappUrl)
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary shrink-0">Contactar asesor</a>
                    @endif
                </div>
            @endif
        </aside>
    </section>

    @unless($isPayOrder)
        <script>
            document.addEventListener('DOMContentLoaded', () => {
                const storageKey = 'order_pdf_autodownloaded_{{ $order->id }}';

                try {
                    if (window.sessionStorage.getItem(storageKey)) {
                        return;
                    }

                    window.sessionStorage.setItem(storageKey, '1');
                } catch (error) {
                    // Continue with download even if sessionStorage is unavailable.
                }

                const downloadFrame = document.createElement('iframe');
                downloadFrame.style.display = 'none';
                downloadFrame.src = @json(route('orders.pdf', $order));
                document.body.appendChild(downloadFrame);
            });
        </script>
    @endunless
</x-app-layout>
