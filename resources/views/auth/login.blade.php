<x-guest-layout>
    <div class="mb-7">
        <p class="text-xs font-bold text-brand-primary">Portal mayorista</p>
        <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-950">Iniciar sesión</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Entra para ver tus precios y hacer pedidos.</p>
    </div>

    <x-auth-session-status :status="session('status')" class="mb-4" />

    <form method="POST" action="{{ route('login') }}" data-loading-form class="space-y-5">
        @csrf

        <div>
            <x-input-label for="email" :value="__('Correo electrónico')" />
            <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="old('email')" required autofocus autocomplete="username" autocapitalize="none" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>

        <div>
            <div class="flex items-center justify-between">
                <x-input-label for="password" :value="__('Contraseña')" />
                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" class="text-xs font-medium text-slate-600 hover:text-slate-900">¿Olvidaste tu contraseña?</a>
                @endif
            </div>
            <x-ui.password-input autocomplete="current-password" />
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>

        <label class="inline-flex items-center gap-2 text-sm text-slate-600">
            <input id="remember_me" type="checkbox" class="form-checkbox" name="remember">
            <span>Mantener sesión activa</span>
        </label>

        <x-turnstile />

        <x-ui.button type="submit" variant="primary" class="w-full justify-center !py-3" data-loading-label="Ingresando...">Iniciar sesión</x-ui.button>

        @if(config('auth.allow_public_registration') && Route::has('register'))
            <p class="border-t border-slate-200 pt-5 text-center text-sm text-slate-600">
                ¿Aún no tienes una cuenta?
                <a href="{{ route('register') }}" class="font-semibold text-brand-dark hover:underline">Crea tu cuenta de distribuidor</a>
            </p>
        @endif
    </form>
</x-guest-layout>
