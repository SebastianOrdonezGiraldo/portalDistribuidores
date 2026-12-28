@props([
    'product',
    'detailUrl' => null,
])

{{--
Component contract:
- Props: product without a published price; detailUrl to offer when there is no advisor to write to.
- Use for: cards and product page, in place of the purchase button.
- Opens WhatsApp with the client's own advisor and the product already written.
--}}
@php
    $askPriceUrl = app(\App\Modules\Orders\Services\AdvisorProvider::class)
        ->forUser(auth()->user())
        ?->whatsappUrl("Hola, quiero saber el precio de {$product->name} (SKU {$product->sku}).");
@endphp

@if($askPriceUrl)
    <a href="{{ $askPriceUrl }}" target="_blank" rel="noopener noreferrer" {{ $attributes->class(['stock-alert-button focus-ring']) }}>
        <x-ui.icon name="whatsapp" />
        <span>Preguntar precio</span>
        <span class="sr-only">de {{ $product->name }} por WhatsApp</span>
    </a>
@elseif($detailUrl)
    <a href="{{ $detailUrl }}" {{ $attributes->class(['stock-alert-button focus-ring']) }}>Ver producto</a>
@endif
