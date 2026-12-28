<x-guest-layout>
    <div class="mb-7">
        <h1 class="text-3xl font-bold tracking-tight text-slate-950">Recupera tu acceso</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Escribe tu correo y te enviaremos un enlace para crear otra contraseña.</p>
    </div>

    <x-auth-session-status :status="session('status')" class="mb-4" />

    <form method="POST" action="{{ route('password.email') }}" data-loading-form class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" value="Correo electrónico" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" autocapitalize="none" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <x-turnstile />

        <x-ui.button type="submit" variant="primary" class="w-full justify-center !py-3" data-loading-label="Enviando...">Enviar enlace</x-ui.button>

        <p class="text-center text-sm">
            <a href="{{ route('login') }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Volver a iniciar sesión</a>
        </p>
    </form>
</x-guest-layout>
