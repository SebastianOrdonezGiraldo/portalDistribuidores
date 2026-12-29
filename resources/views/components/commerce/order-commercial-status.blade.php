{{--
Component contract:
- Props: $pricing (OrderPricingResult|null), $tier (DistributorTier), optional $context (cart|checkout).
- Combines minimum-order and gold-threshold (Oro) status using backend flags only.
--}}
@props([
    'pricing' => null,
    'tier' => null,
    'context' => 'cart',
])

@php
    use App\Modules\Shared\Enums\DistributorTier;

    /** @var \App\Modules\Orders\Pricing\OrderPricingResult|null $pricing */
    $tier = $tier ?? DistributorTier::Silver;
    $isGold = $tier === DistributorTier::Gold;
    $moneyFromCents = fn (int $cents) => '$'.number_format(intdiv(max(0, $cents), 100), 0, ',', '.');

    $min = $pricing?->minimumOrderDecision;
    $gold = $pricing?->goldPricingDecision;
    $checkoutAllowed = $pricing?->checkoutAllowed() ?? true;
    $goldApplied = $pricing?->goldPricingApplied ?? false;
    $minEnabled = (bool) ($min?->enabled);
    $goldEnabled = (bool) ($gold?->ruleEnabled);
    $minReached = (bool) ($min?->allowed);

    $showBlock = false;
    $mode = 'hidden';

    if ($pricing !== null) {
        if ($isGold) {
            if ($minEnabled && ! $minReached) {
                $mode = 'gold-blocked';
                $showBlock = true;
            } elseif ($goldEnabled && $goldApplied) {
                $mode = 'gold-threshold-ok';
                $showBlock = true;
            } elseif ($goldEnabled && ! $goldApplied) {
                $mode = 'gold-threshold-pending';
                $showBlock = true;
            } elseif (! $goldEnabled) {
                $mode = 'gold-free';
                $showBlock = $context === 'cart';
            }
        } else {
            if ($minEnabled && ! $minReached) {
                $mode = 'silver-blocked';
                $showBlock = true;
            } elseif ($minEnabled && $minReached) {
                $mode = 'silver-ok';
                $showBlock = $context === 'cart';
            }
        }

        if ($context === 'checkout') {
            if (! $checkoutAllowed) {
                $mode = 'checkout-blocked';
                $showBlock = true;
            } elseif ($isGold && $goldApplied) {
                $mode = 'checkout-gold-applied';
                $showBlock = true;
            } elseif ($isGold && $goldEnabled && ! $goldApplied) {
                $mode = 'checkout-gold-pays-silver';
                $showBlock = true;
            } elseif (! $isGold && $minEnabled && $minReached) {
                $mode = 'checkout-silver-ok';
                $showBlock = true;
            } else {
                $showBlock = false;
            }
        }
    }
@endphp

@if($pricing !== null && $showBlock && $min !== null && $gold !== null)
    @if($context === 'checkout' && $mode === 'checkout-blocked')
        <div {{ $attributes->class('commerce-status-panel commerce-status-panel--blocked') }}>
            <p class="text-base font-semibold text-slate-900">Aún no puedes finalizar el pedido</p>
            <p class="mt-2 text-sm font-bold text-amber-900">
                Te faltan {{ $moneyFromCents($min->missingAmountCents) }} para completar el pedido mínimo.
            </p>
        </div>
    @elseif($context === 'checkout' && $mode === 'checkout-gold-pays-silver')
        <div {{ $attributes->class('commerce-status-panel commerce-status-panel--notice') }}>
            <p class="text-sm text-amber-950">
                Este pedido aún no alcanza el monto requerido para precios Oro. Se aplicarán precios Plata.
            </p>
        </div>
    @elseif($context === 'checkout' && $mode === 'checkout-gold-applied')
        <div {{ $attributes->class('commerce-status-compact commerce-status-compact--ok') }}>
            <span class="commerce-status-dot commerce-status-dot--ok" aria-hidden="true"></span>
            <p class="text-sm font-semibold text-emerald-800">Precios Oro aplicados.</p>
        </div>
    @elseif($context === 'checkout' && $mode === 'checkout-silver-ok')
        <x-commerce.minimum-order-status :decision="$min" variant="checkout" />
    @elseif($mode === 'gold-blocked')
        <div {{ $attributes->class('commerce-status-panel') }}>
            <h2 class="text-sm font-bold text-slate-900">Estado de tu pedido</h2>
            <div class="mt-3 space-y-4">
                <x-commerce.minimum-order-status :decision="$min" variant="cart" />
                <x-commerce.gold-pricing-status :decision="$gold" :gold-pricing-applied="$goldApplied" :can-continue="false" />
            </div>
        </div>
    @elseif($mode === 'gold-free')
        <div {{ $attributes->class('commerce-status-panel commerce-status-panel--compact') }}>
            <p class="text-sm font-semibold text-emerald-800">Tus precios Oro están activos.</p>
        </div>
    @elseif($mode === 'gold-threshold-ok')
        <div {{ $attributes->class('commerce-status-panel') }}>
            <h2 class="text-sm font-bold text-slate-900">Estado de tu pedido</h2>
            <div class="mt-3">
                <x-commerce.gold-pricing-status :decision="$gold" :gold-pricing-applied="true" />
            </div>
        </div>
    @elseif($mode === 'gold-threshold-pending')
        <div {{ $attributes->class('commerce-status-panel') }}>
            <h2 class="text-sm font-bold text-slate-900">Estado de tu pedido</h2>
            <div class="mt-3">
                <x-commerce.gold-pricing-status :decision="$gold" :gold-pricing-applied="false" :total-cents="$pricing->effectiveTotalCents" />
            </div>
        </div>
    @elseif($mode === 'silver-ok')
        <div {{ $attributes->class('commerce-status-panel commerce-status-panel--compact') }}>
            <h2 class="sr-only">Estado de tu pedido</h2>
            <x-commerce.minimum-order-status :decision="$min" variant="row" />
        </div>
    @elseif($mode === 'silver-blocked')
        <div {{ $attributes->class('commerce-status-panel') }}>
            <h2 class="text-sm font-bold text-slate-900">Estado de tu pedido</h2>
            <div class="mt-3">
                <x-commerce.minimum-order-status :decision="$min" variant="cart" />
            </div>
        </div>
    @endif
@endif
