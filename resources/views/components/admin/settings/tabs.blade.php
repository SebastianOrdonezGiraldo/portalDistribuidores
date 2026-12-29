{{--
Component contract:
- Props: none.
- Use for: the sections of "Reglas comerciales".
--}}
<nav class="order-tabs mb-4" aria-label="Secciones de reglas comerciales">
    @foreach([
        'admin.settings.commerce.edit' => 'Reglas de compra',
        'admin.settings.commerce.advisors.index' => 'Asesores',
        'admin.settings.commerce.texts.edit' => 'Textos del Nivel Oro',
    ] as $route => $label)
        <a href="{{ route($route) }}"
           class="btn {{ request()->routeIs($route) ? 'btn-primary' : 'btn-secondary' }} !px-3 !py-1.5 text-xs"
           @if(request()->routeIs($route)) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
