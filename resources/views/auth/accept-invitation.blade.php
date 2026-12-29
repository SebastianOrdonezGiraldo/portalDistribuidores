{{--
View contract:
- Source: App\Http\Controllers\Auth\AccountInvitationController::show.
- Expects: $token, $email, $companyName, $isValid.
- Owns: first password of an account created by an admin.
--}}
<x-guest-layout>
    @if($isValid)
        <div class="mb-7">
            <h1 class="text-3xl font-bold tracking-tight text-slate-950">Crea tu contraseña</h1>
            <p class="mt-2 text-sm leading-relaxed text-slate-600">@if($companyName)La cuenta de <strong class="text-slate-900">{{ $companyName }}</strong> está lista. Con esta contraseña verás tus precios y harás pedidos.@else Tu cuenta de administrador está lista. Con esta contraseña entrarás al panel del portal.@endif</p>
        </div>

        <form method="POST" action="{{ route('invitation.store') }}" data-loading-form class="space-y-5">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div>
                <x-input-label for="email" value="Tu usuario" />
                <x-text-input id="email" class="mt-1 block w-full bg-slate-50" type="email" name="email" :value="$email" readonly autocomplete="username" />
            </div>

            <div>
                <x-input-label for="password" value="Contraseña" />
                <x-ui.password-input autocomplete="new-password" rules autofocus />
                <x-input-error :messages="$errors->get('password')" class="mt-2" />
            </div>

            <x-auth-privacy-consent />

            <x-ui.button type="submit" variant="primary" class="w-full justify-center !py-3" data-loading-label="Guardando...">Crear contraseña</x-ui.button>
        </form>
    @else
        <h1 class="text-3xl font-bold tracking-tight text-slate-950">Este enlace ya no sirve</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">Venció o ya lo usaste. Si ya creaste tu contraseña, inicia sesión. Si no, pide otro enlace a quien te invitó.</p>
        <a href="{{ route('login') }}" class="btn btn-primary mt-6 w-full justify-center !py-3">Iniciar sesión</a>
    @endif
</x-guest-layout>
