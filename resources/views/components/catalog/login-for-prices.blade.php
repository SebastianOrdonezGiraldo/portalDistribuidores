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
        <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>
        </svg>
        Inicia sesión para ver precios
    </a>
@else
    <div {{ $attributes->merge(['class' => 'rounded-xl border border-slate-200 bg-slate-50/80 px-4 py-4']) }} data-login-for-prices>
        <p class="flex items-center gap-2 text-sm font-semibold text-slate-900">
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 shrink-0 text-brand-primary" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>
            </svg>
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
