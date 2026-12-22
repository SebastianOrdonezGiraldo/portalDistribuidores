{{--
Component contract:
- Props: subtotal (pesos).
--}}
@props([
    'subtotal',
])

@php
    $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
@endphp

<p class="text-base font-bold tabular-nums text-slate-950" data-cart-subtotal-amount>{{ $money($subtotal) }}</p>
