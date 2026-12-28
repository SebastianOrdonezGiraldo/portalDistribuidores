@props(['order'])

{{-- Shipment data for the customer. It only shows once there is something to tell. --}}
@if($order->status->hasLeftWarehouse())
    <section {{ $attributes->merge(['class' => 'rounded-2xl border border-sky-200 bg-sky-50/60 p-4']) }}>
        <h3 class="flex items-center gap-2 text-sm font-semibold text-slate-950">
            <x-ui.icon name="truck" class="h-5 w-5 text-sky-700" />
            Envío
        </h3>

        @if($order->tracking_number)
            <dl class="mt-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <dt class="text-xs font-semibold text-slate-500">Número de guía</dt>
                    <dd class="mt-1 select-all break-all text-sm font-semibold tabular-nums text-slate-900">{{ $order->tracking_number }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-semibold text-slate-500">Transportadora</dt>
                    <dd class="mt-1 text-sm font-semibold text-slate-900">{{ $order->shippingCarrierLabel() ?? 'Por identificar' }}</dd>
                </div>
            </dl>
        @else
            <p class="mt-2 text-sm leading-6 text-slate-700">Este envío no tiene número de guía. Si necesitas saber cuándo llega, escríbele a tu asesor.</p>
        @endif
    </section>
@endif
