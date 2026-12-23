@props([
    'tier',
    'size' => 'md',
    'interactive' => false,
])

{{--
Component contract:
- Props: DistributorTier $tier, size sm|md, interactive (opens upgrade modal when tier shows CTA).
- Slots: none.
- Use for: topbar / banner / sidebar level indicators.
- Notes: the icon takes its size from .tier-badge__icon (tier.css).
--}}
@php
    /** @var \App\Modules\Shared\Enums\DistributorTier $tier */
    $accent = $tier->accent();
    $label = $size === 'sm' ? $tier->topbarLabel() : $tier->badgeLabel();
    $isClickable = $interactive && $tier->hasBenefitsModal();
    $baseClasses = 'tier-badge tier-badge--'.$accent
        .' inline-flex max-w-full shrink-0 items-center gap-1.5 rounded-full font-semibold'
        .($size === 'sm' ? ' tier-badge--sm px-2.5 py-1 text-xs' : ' px-3 py-1.5 text-sm');
@endphp

@if($isClickable)
    <button
        type="button"
        {{ $attributes->merge(['class' => $baseClasses.' tier-badge--interactive cursor-pointer']) }}
        @click="$dispatch('open-modal', 'tier-upgrade')"
        title="{{ $tier->showUpgradeCta() ? 'Conoce cómo subir de nivel' : 'Ver beneficios de tu nivel' }}"
    >
        <x-ui.icon name="star" class="tier-badge__icon shrink-0" />
        <span class="truncate">{{ $label }}</span>
    </button>
@else
    <span {{ $attributes->merge(['class' => $baseClasses]) }}>
        <x-ui.icon name="star" class="tier-badge__icon shrink-0" />
        <span class="truncate">{{ $label }}</span>
    </span>
@endif
