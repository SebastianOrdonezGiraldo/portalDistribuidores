{{--
Component contract:
- Props: $advisor (AdvisorData|null) and $fallbackUrl, both from AdvisorContactComposer.
- Single advisor contact for cart and checkout.
--}}
@props(['advisor' => null, 'fallbackUrl' => null])

@php
    $url = $advisor?->whatsappUrl('Hola, tengo dudas con mi pedido en el portal ICMTHERAPY.') ?? $fallbackUrl;
@endphp

@if($url)
    <div class="cart-advisor">
        <p>
            ¿Dudas con tu pedido?
            @if($advisor)
                <span class="block text-xs text-slate-500">Tu asesor: {{ $advisor->name }}</span>
            @endif
        </p>
        <a href="{{ $url }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary shrink-0">Contactar asesor</a>
    </div>
@endif
