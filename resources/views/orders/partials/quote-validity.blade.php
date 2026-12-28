{{--
Expects: $order. Tells the customer until when a quote holds its units, or that it expired.
--}}
@if($order->isQuoteExpired())
    <x-ui.alert variant="warning" title="Esta cotización venció">
        Las unidades ya no están apartadas para ti. Si aún la necesitas, escríbele a tu asesor para reactivarla.
    </x-ui.alert>
@elseif($order->isQuoteHolding())
    <p class="text-sm text-slate-600">Apartamos tus unidades hasta <strong class="text-slate-900">{{ \App\Modules\Orders\Support\PaymentDeadline::quoteLabel($order) }}</strong>.</p>
@endif
