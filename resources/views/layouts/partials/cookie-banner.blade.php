{{-- inline: the notice takes its own space at the end of the page, so it never covers a form. --}}
<div
    data-cookie-banner
    @class([
        'hidden items-center gap-3 border border-slate-200 bg-white [&:not(.hidden)]:flex',
        'mx-auto mb-5 w-[calc(100%-2rem)] max-w-xl rounded-2xl p-3' => $inline ?? false,
        'fixed inset-x-3 bottom-3 z-[120] rounded-2xl p-3 shadow-panel sm:inset-x-auto sm:right-4 sm:w-[26rem]' => ! ($inline ?? false),
    ])
    role="region"
    aria-label="Aviso de cookies"
>
    <p class="min-w-0 flex-1 text-xs leading-relaxed text-slate-600">
        Usamos solo cookies esenciales de sesión y seguridad.
        <a href="{{ route('legal.privacy') }}" class="font-semibold text-brand-dark hover:underline">Ver política</a>
    </p>
    <button type="button" class="btn btn-secondary shrink-0" data-cookie-accept>Aceptar</button>
</div>
