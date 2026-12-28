@props(['order'])

@php($receiptRejected = $order->payment_status === \App\Modules\Shared\Enums\PaymentStatus::Rejected)

<article {{ $attributes->merge(['class' => 'card overflow-hidden transition hover:border-slate-300']) }}>
    @if($order->awaitsPaymentReceipt())
        <div class="order-payment-due">
            <p><strong>{{ $receiptRejected ? 'Rechazamos tu comprobante.' : 'Falta tu comprobante de pago.' }}</strong>@if($receiptRejected && $order->paymentRejectionReason()) {{ Str::finish($order->paymentRejectionReason(), '.') }}@endif @if($order->payment_reservation_expires_at) Tienes hasta {{ \App\Modules\Orders\Support\PaymentDeadline::label($order) }}@endif</p>
            <a href="{{ route('empresa.orders.show', $order) }}#pago" class="btn btn-primary w-full justify-center sm:w-auto">{{ $receiptRejected ? 'Subir otro comprobante' : 'Pagar y subir comprobante' }}</a>
        </div>
    @endif
    <details class="group">
        <summary class="focus-ring cursor-pointer list-none rounded-2xl p-4 sm:p-5 [&::-webkit-details-marker]:hidden">
            <div class="grid items-start gap-4 xl:grid-cols-[8rem_minmax(7rem,1fr)_6rem_8.5rem_minmax(21rem,1.6fr)_1.5rem] xl:items-center">
                <div class="flex items-start justify-between gap-3 xl:block">
                    <div>
                        <p class="text-xs font-semibold text-slate-500">Pedido</p>
                        <p class="mt-1 font-display text-base font-semibold text-slate-950">{{ $order->oc_number }}</p>
                    </div>
                    <div class="xl:hidden"><x-ui.status-badge :status="$order->displayStatus()" /></div>
                </div>

                <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-slate-900">{{ $order->city ?: $order->company_name }}</p>
                    <p class="mt-0.5 truncate text-xs text-slate-500">Recibe {{ $order->contact_name }}</p>
                </div>

                <div class="hidden xl:block">
                    <p class="text-xs font-semibold text-slate-500">Fecha</p>
                    <p class="mt-1 text-sm font-medium tabular-nums text-slate-800">{{ $order->created_at?->format('d/m/Y') }}</p>
                    <p class="text-xs tabular-nums text-slate-400">{{ $order->created_at?->format('H:i') }}</p>
                </div>

                <div class="flex items-end justify-between gap-3 xl:block">
                    <div>
                        <p class="text-xs font-semibold text-slate-500">Monto</p>
                        <p class="mt-1 text-base font-bold tabular-nums text-slate-950">${{ number_format((float) $order->total_amount, 0, ',', '.') }}</p>
                    </div>
                    <div class="hidden xl:block"><x-ui.status-badge :status="$order->displayStatus()" /></div>
                    <p class="text-xs tabular-nums text-slate-500 xl:hidden">{{ $order->created_at?->format('d/m/Y') }}</p>
                </div>

                <x-orders.stepper :status="$order->status" />

                <x-ui.icon name="chevron-down" class="hidden h-5 w-5 text-slate-400 transition group-open:rotate-180 xl:block" />
            </div>

            <div class="mt-4 flex items-center justify-center gap-2 border-t border-slate-100 pt-3 text-xs font-semibold text-brand-dark xl:hidden">
                <span>Ver trazabilidad y acciones</span>
                <x-ui.icon name="chevron-down" class="h-4 w-4 transition group-open:rotate-180" />
            </div>
        </summary>

        <div class="grid gap-6 border-t border-slate-200 bg-slate-50/70 px-4 py-5 sm:px-5 lg:grid-cols-[minmax(0,1.35fr)_minmax(15rem,.65fr)]">
            <x-orders.timeline :order="$order" />

            <div class="lg:border-l lg:border-slate-200 lg:pl-6">
                <h4 class="text-xs font-semibold text-slate-500">Resumen y acciones</h4>
                <x-orders.shipping-info :order="$order" class="mt-4" />
                <dl class="mt-4 space-y-3 text-sm">
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Generado por</dt><dd class="text-right font-medium text-slate-800">{{ $order->user?->name ?? '—' }}</dd></div>
                    <div class="flex justify-between gap-4"><dt class="text-slate-500">Última actualización</dt><dd class="text-right font-medium text-slate-800">{{ $order->updated_at?->diffForHumans() }}</dd></div>
                    @if($order->requiresManualPayment())
                        <div class="flex justify-between gap-4"><dt class="text-slate-500">Pago</dt><dd><x-ui.status-badge :status="$order->payment_status" /></dd></div>
                    @endif
                    @if($order->status->isRejected() && $order->approval_note)
                        <div class="rounded-xl border border-red-200 bg-red-50 p-3 text-red-800">
                            <dt class="text-xs font-semibold">Motivo</dt>
                            <dd class="mt-1 text-sm">{{ $order->approval_note }}</dd>
                        </div>
                    @endif
                </dl>

                <div class="mt-5 flex flex-wrap gap-2">
                    <a href="{{ route('empresa.orders.show', $order) }}" class="btn btn-primary flex-1">Ver pedido</a>
                    @if($order->pdf_path)
                        <a href="{{ route('empresa.orders.pdf', $order) }}" class="btn btn-secondary" aria-label="Descargar PDF de {{ $order->oc_number }}">PDF</a>
                    @endif
                    @if(auth()->user()?->canReorder() && $order->status->value !== 'pending_approval')
                        <form method="POST" action="{{ route('empresa.orders.reorder', $order) }}" class="flex-1">
                            @csrf
                            <button type="submit" class="btn btn-secondary w-full">Repetir pedido</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </details>
</article>
