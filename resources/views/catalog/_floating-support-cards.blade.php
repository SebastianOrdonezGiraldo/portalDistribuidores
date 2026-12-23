{{-- Acceso compacto a asesoría, visible sin invadir el contenido. --}}
<aside class="catalog-support-bubbles {{ request()->routeIs('products.show') ? 'catalog-support-bubbles--product' : '' }}" aria-label="Ayuda por WhatsApp">
    @php
        $advisorMessage = 'Hola, vengo desde el portal.';
        $advisorWhatsappUrl = ($currentAdvisor ?? null)?->whatsappUrl($advisorMessage)
            ?? $supportWhatsappUrl
            ?? null;
    @endphp
    @if($advisorWhatsappUrl)
        <a
            href="{{ $advisorWhatsappUrl }}"
            target="_blank"
            rel="noopener noreferrer"
            class="catalog-support-bubble catalog-support-bubble--whatsapp"
            aria-label="Escríbenos por WhatsApp"
            title="Escríbenos por WhatsApp"
        >
            <x-ui.icon name="whatsapp" />
        </a>
    @endif
</aside>
