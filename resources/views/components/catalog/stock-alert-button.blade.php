@props([
    'product',
    'followsVariant' => false,
])

{{--
Component contract:
- Props: product (sold out); followsVariant when the item is the option chosen in
  [data-variant-select], in which case stock-alerts.js shows it only for sold-out options.
- Use for: cards and product page, in place of the purchase button.
- Needs: <x-catalog.stock-alert-modal /> once on the page.
--}}
@php
    $alerts = app(\App\Modules\StockAlerts\Services\StockAlertService::class);
    $viewer = auth()->user();
    $isActive = ! $followsVariant && $alerts->isPending($viewer, $product->id);
    $activeVariantIds = $followsVariant
        ? $product->activeVariantsCollection()->pluck('id')->filter(fn ($id) => $alerts->isPending($viewer, $product->id, $id))->values()
        : null;
@endphp

<button
    type="button"
    data-stock-alert
    data-product-id="{{ $product->id }}"
    data-product-name="{{ $product->name }}"
    data-active="{{ $isActive ? 'true' : 'false' }}"
    @if($followsVariant)
        data-follows-variant
        data-active-variants="{{ $activeVariantIds->toJson() }}"
    @endif
    {{ $attributes->class(['stock-alert-button focus-ring']) }}
>
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a2 2 0 0 0 3.4 0"/>
    </svg>
    <span data-stock-alert-label>{{ $isActive ? 'Te vamos a avisar' : 'Avísame cuando haya' }}</span>
    <span class="sr-only">: {{ $product->name }}</span>
</button>
