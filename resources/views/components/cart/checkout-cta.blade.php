{{--
Component contract:
- Props: checkoutAllowed (bool from backend).
- Confirmed CTA only (allowed / blocked by minimum). No "Actualizando carrito…" state.
--}}
@props([
    'checkoutAllowed' => true,
])

@if($checkoutAllowed)
    <x-ui.button type="submit" variant="primary" class="w-full justify-center" data-loading-label="Procesando..." data-checkout-submit>
        Continuar al checkout
        <x-ui.icon name="arrow-right" class="h-5 w-5" />
    </x-ui.button>
@else
    <x-ui.button type="button" variant="primary" class="w-full justify-center opacity-60" disabled data-checkout-blocked>
        Completa el pedido mínimo
    </x-ui.button>
@endif
