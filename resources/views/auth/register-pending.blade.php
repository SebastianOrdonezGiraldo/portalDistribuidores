<x-guest-layout>
    <div class="text-center">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700" aria-hidden="true">
            <x-ui.icon name="success" class="h-7 w-7" />
        </span>
        <h1 class="mt-4 text-3xl font-bold tracking-tight text-slate-950">Recibimos tu solicitud</h1>
        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">
            Vamos a validar los datos de tu empresa. Te escribiremos
            @if(session('registered_email')) a <strong class="break-words font-semibold text-slate-800">{{ session('registered_email') }}</strong>@else por correo @endif
            cuando puedas entrar y ver tus precios.
        </p>
    </div>

    <div class="mt-6 flex flex-col gap-3">
        <a href="{{ route('catalog.index') }}" class="btn btn-primary w-full justify-center !py-3">Ver el catálogo mientras tanto</a>
        @if($supportWhatsappUrl)
            <a href="{{ $supportWhatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary w-full justify-center gap-2">
                <x-ui.icon name="whatsapp" class="h-5 w-5" />
                Hablar con un asesor
            </a>
        @endif
    </div>
</x-guest-layout>
