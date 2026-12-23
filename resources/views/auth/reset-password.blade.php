<x-guest-layout>
    <div class="mb-7">
        <h1 class="text-3xl font-bold tracking-tight text-slate-950">Crea otra contraseña</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Con ella entrarás al portal desde ahora.</p>
    </div>

    <form method="POST" action="{{ route('password.store') }}" data-loading-form class="space-y-5">
        @csrf

        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <div>
            <x-input-label for="email" value="Correo electrónico" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email', $request->email)" required autocomplete="username" autocapitalize="none" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <x-input-label for="password" value="Nueva contraseña" />
            <x-ui.password-input autocomplete="new-password" rules autofocus />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <x-ui.button type="submit" variant="primary" class="w-full justify-center !py-3" data-loading-label="Guardando...">Guardar contraseña</x-ui.button>
    </form>
</x-guest-layout>
