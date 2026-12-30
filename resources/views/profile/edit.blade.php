{{--
View contract:
- Source: App\Http\Controllers\ProfileController::edit.
- Expects: $user, $pendingEmail (string|null), and $resendCooldown (seconds).
- Owns: name, login email (confirmed with a code), and password of whoever is logged in.
--}}
<x-app-layout>
    <x-slot name="header">
        <x-ui.page-header title="Mi perfil" subtitle="Tu nombre y con qué entras al portal." />
    </x-slot>

    <div class="grid items-start gap-4 xl:grid-cols-2">
        <x-ui.card class="p-5">
            <h2 class="card-title">Tus datos</h2>

            <form method="post" action="{{ route('profile.update') }}" class="mt-4" data-loading-form>
                @csrf
                @method('patch')
                <label class="form-label" for="name">Nombre completo</label>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <x-ui.input id="name" name="name" :value="old('name', $user->name)" required maxlength="120" autocomplete="name" class="flex-1" />
                    <button type="submit" class="btn btn-secondary justify-center" data-loading-label="Guardando...">Guardar</button>
                </div>
                <x-input-error :messages="$errors->get('name')" />
            </form>

            <div class="mt-5 border-t border-slate-200 pt-4">
                @include('profile.partials.email')
            </div>

            @if($user->isDistributor() && $user->distributor_id)
                <p class="mt-5 border-t border-slate-200 pt-4 text-sm text-slate-600">
                    La dirección, el teléfono y el correo de contacto de tu empresa están en
                    <a href="{{ route('empresa.profile.edit') }}" class="focus-ring rounded font-semibold text-brand-dark hover:underline">Datos de empresa</a>.
                </p>
            @endif
        </x-ui.card>

        <x-ui.card class="p-5">
            <h2 class="card-title">Contraseña</h2>
            <p class="mt-1 text-sm text-slate-600">Al cambiarla, tu cuenta se cierra en los demás equipos.</p>

            <form method="post" action="{{ route('password.update') }}" class="mt-4 space-y-4" data-loading-form>
                @csrf
                @method('put')
                <div>
                    <label class="form-label" for="current-password">Contraseña actual</label>
                    <x-ui.password-input id="current-password" name="current_password" autocomplete="current-password" />
                    <x-input-error :messages="$errors->updatePassword->get('current_password')" />
                </div>
                <div>
                    <label class="form-label" for="new-password">Nueva contraseña</label>
                    <x-ui.password-input id="new-password" autocomplete="new-password" rules />
                    <x-input-error :messages="$errors->updatePassword->get('password')" />
                </div>
                <button type="submit" class="btn btn-primary w-full justify-center sm:w-auto" data-loading-label="Guardando...">Cambiar contraseña</button>
            </form>
        </x-ui.card>
    </div>
</x-app-layout>
