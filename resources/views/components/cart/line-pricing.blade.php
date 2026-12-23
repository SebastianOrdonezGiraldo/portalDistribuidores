{{--
Component contract:
- Props: unitPrice, silverUnitPrice, vatLabel, goldPricingApplied, lineSavings, isGold.
- Presentation only; no commercial rule evaluation.
--}}
@props([
    'unitPrice',
    'silverUnitPrice',
    'vatLabel',
    'goldPricingApplied' => false,
    'lineSavings' => 0,
    'isGold' => false,
])

@php
    $money = fn ($value) => '$'.number_format((float) $value, 0, ',', '.');
    $showGoldLinePricing = $goldPricingApplied && (float) $silverUnitPrice > (float) $unitPrice;
    $showSilverAppliedLabel = $isGold && ! $goldPricingApplied;
@endphp

@if($showGoldLinePricing)
    <p class="text-xs text-slate-500 line-through">{{ $money($silverUnitPrice) }}</p>
@endif
<p class="text-sm font-semibold tabular-nums text-slate-900">{{ $money($unitPrice) }}<span class="font-normal text-slate-500 lg:hidden"> c/u</span></p>
<p class="text-xs text-slate-500">{{ $vatLabel }}</p>
{{-- The status panel above says it once for the whole order; here only for screen readers. --}}
@if($showGoldLinePricing && (float) $lineSavings > 0.5)
    <p class="sr-only">Precio Oro aplicado</p>
@elseif($showSilverAppliedLabel)
    <p class="sr-only">Precio Plata aplicado</p>
@endif
