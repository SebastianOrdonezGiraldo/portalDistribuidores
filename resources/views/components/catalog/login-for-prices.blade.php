@props([
    'compact' => false,
])

{{-- Shown to visitors without a session in place of prices and purchase controls. --}}
@php
    $loginUrl = route('login');
    $registerUrl = \Illuminate\Support\Facades\Route::has('register') ? route('register') : null;
@endphp

@if($compact)
    <a
        href="{{ $loginUrl }}"
        {{ $attributes->merge(['class' => 'relative z-10 inline-flex items-center gap-1.5 text-sm font-semibold text-brand-primary hover:underline focus-ring rounded']) }}
        data-login-for-prices
    >
        <x-ui.icon name="lock" class="h-4 w-4 shrink-0" />
        Inicia sesión para ver precios
    </a>
@else
    <div {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-4']) }} data-login-for-prices>
        <p class="flex items-center gap-2 text-sm font-semibold text-slate-900">
            <x-ui.icon name="lock" class="h-4 w-4 shrink-0 text-brand-primary" />
            Precios exclusivos para distribuidores
        </p>
        <p class="mt-1 text-sm text-slate-600">Inicia sesión con tu cuenta de distribuidor para ver precios y hacer pedidos.</p>
        <div class="mt-3 flex flex-wrap gap-2">
            <a href="{{ $loginUrl }}" class="btn btn-primary h-10 justify-center px-4 text-sm">Iniciar sesión</a>
            @if($registerUrl)
                <a href="{{ $registerUrl }}" class="btn btn-secondary h-10 justify-center px-4 text-sm">Solicitar cuenta</a>
            @endif
        </div>
    </div>
@endif
