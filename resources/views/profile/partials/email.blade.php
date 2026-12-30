{{-- Login email. Expects: $user, $pendingEmail and $resendCooldown. --}}
@php($bag = $errors->getBag('email'))
<h3 class="form-label">Correo para entrar</h3>

@if($pendingEmail)
    <div class="mt-2 rounded-xl border border-slate-200 bg-slate-50 p-4 text-center" data-email-code>
        <p class="text-sm text-slate-700">
            Escribe el código que enviamos a <strong class="break-words font-semibold text-slate-900">{{ $pendingEmail }}</strong>.
            @if($pendingEmail !== $user->email) Hasta entonces sigues entrando con {{ $user->email }}. @endif
        </p>
        <form
            method="POST"
            action="{{ route('profile.email.confirm') }}"
            x-data="verificationCode"
            @paste.prevent="fill(0, ($event.clipboardData || window.clipboardData).getData('text'))"
            data-loading-form
            class="mt-4 space-y-4"
        >
            @csrf
            <x-ui.code-input :messages="$bag->get('code')" />
            <button type="submit" class="btn btn-primary w-full justify-center" data-loading-label="Confirmando...">Confirmar correo</button>
        </form>
        <div class="mt-3 flex flex-wrap items-center justify-center gap-x-5 gap-y-2 text-sm">
            <form method="POST" action="{{ route('profile.email.resend') }}" x-data="resendCooldown(@js($resendCooldown))">
                @csrf
                <button type="submit" x-bind:disabled="remaining > 0" class="focus-ring rounded font-semibold text-brand-dark hover:underline disabled:text-slate-500 disabled:no-underline">
                    <span x-show="remaining === 0">Pedir otro código</span>
                    <span x-cloak x-show="remaining > 0">Pedir otro en <span x-text="remaining"></span> s</span>
                </button>
            </form>
            <form method="POST" action="{{ route('profile.email.destroy') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="focus-ring rounded font-semibold text-slate-600 hover:underline">Cancelar</button>
            </form>
        </div>
        <x-input-error :messages="$bag->get('email')" class="mt-2" />
    </div>
@else
    <p class="mt-1 break-words text-slate-900">{{ $user->email }}</p>

    @unless($user->hasVerifiedEmail())
        <form method="POST" action="{{ route('profile.email.store') }}" class="mt-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-slate-700" data-loading-form data-email-unverified>
            @csrf
            <input type="hidden" name="email" value="{{ $user->email }}">
            <p>Falta confirmar este correo.@if($user->isDistributor()) Mientras tanto no puedes recibir avisos de productos agotados.@endif</p>
            <button type="submit" class="btn btn-secondary mt-3" data-loading-label="Enviando...">Enviarme un código</button>
        </form>
    @endunless

    <details class="mt-3" @if($bag->any()) open @endif>
        <summary class="focus-ring inline-block cursor-pointer rounded text-sm font-semibold text-brand-dark hover:underline">Cambiar correo</summary>
        <form method="POST" action="{{ route('profile.email.store') }}" class="mt-3 space-y-4" data-loading-form>
            @csrf
            <div>
                <label class="form-label" for="new-email">Correo nuevo</label>
                <x-ui.input id="new-email" name="email" type="email" :value="old('email')" required maxlength="255" autocomplete="email" autocapitalize="none" />
                <p class="form-help">Te enviaremos un código para confirmarlo.</p>
                <x-input-error :messages="$bag->get('email')" />
            </div>
            <div>
                <label class="form-label" for="email-password">Tu contraseña actual</label>
                <x-ui.password-input id="email-password" name="current_password" autocomplete="current-password" />
                <x-input-error :messages="$bag->get('current_password')" />
            </div>
            <button type="submit" class="btn btn-secondary w-full justify-center sm:w-auto" data-loading-label="Enviando...">Enviar código</button>
        </form>
    </details>
@endif
