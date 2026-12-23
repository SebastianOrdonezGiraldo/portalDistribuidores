@php
    $whatsappUrl = ($currentAdvisor ?? null)?->whatsappUrl('Hola, vengo desde la plataforma.')
        ?? $supportWhatsappUrl
        ?? null;
    $isProductDetail = request()->routeIs('products.show');
    $bottomPositionClasses = $isProductDetail ? 'bottom-[42dvh] sm:bottom-6' : 'bottom-5 sm:bottom-6';
@endphp

@if($whatsappUrl)
    <a
        href="{{ $whatsappUrl }}"
        target="_blank"
        rel="noopener noreferrer"
        class="catalog-support-bubble catalog-support-bubble--whatsapp fixed right-4 {{ $bottomPositionClasses }} z-[110]"
        aria-label="Hablar por WhatsApp"
        title="Hablar por WhatsApp"
    >
        <x-ui.icon name="whatsapp" />
        <span class="sr-only">Hablar por WhatsApp</span>
    </a>
@endif
