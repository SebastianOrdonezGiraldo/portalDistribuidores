{{--
Component contract:
- Props from confirmed OrderPricingResult / cart display totals (pesos).
- Presentation only; no commercial rule evaluation.
--}}
@props([
    'productsSubtotal',
    'grossTotal',
    'goldPricingApplied' => false,
    'goldSavings' => 0,
    'isGold' => false,
])

@php
    $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
    $vatRate = \App\Modules\Orders\Support\OrderLineVat::DEFAULT_RATE;
    $hasGoldSavings = $goldPricingApplied && (float) $goldSavings > 0.5;
@endphp

<h2 class="text-base font-bold text-slate-900">Resumen del pedido</h2>

{{-- Without savings the subtotal would only repeat the total. --}}
@if($hasGoldSavings)
    <dl class="mt-3 space-y-2 text-sm">
        <div class="flex items-center justify-between gap-3">
            <dt class="text-slate-500">Subtotal de productos</dt>
            <dd class="font-medium text-slate-700">{{ $money($productsSubtotal) }}</dd>
        </div>
        <div class="flex items-center justify-between gap-3">
            <dt class="font-medium text-amber-700">Ahorro Cliente Oro</dt>
            <dd class="font-semibold text-amber-700">− {{ $money($goldSavings) }}</dd>
        </div>
    </dl>
@endif

<div class="cart-review-total {{ $goldPricingApplied ? 'cart-review-total--gold' : 'cart-review-total--silver' }} mt-3">
    @if($goldPricingApplied)
        <svg class="cart-review-crown" xmlns="http://www.w3.org/2000/svg" width="72" height="72" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="m5 16 -1.6 -8 4.6 3.5L12 5l3.9 6.5L20.6 8 19 16z"/></svg>
    @endif
    <p class="relative text-xs font-semibold text-slate-500">Total del pedido</p>
    <p class="relative mt-1 break-words text-3xl font-bold tracking-tight text-slate-950" data-sum-total>{{ $money($grossTotal) }} <span class="text-base font-semibold text-slate-400">COP</span></p>
    <p class="relative text-xs text-slate-500">IVA incluido ({{ number_format($vatRate * 100, 0) }}% en productos gravados)</p>
</div>
