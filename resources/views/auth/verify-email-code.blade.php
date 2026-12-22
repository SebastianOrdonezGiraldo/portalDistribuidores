<x-guest-layout>
    <div class="text-center">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-brand-primary/10 text-brand-dark" aria-hidden="true">
            <x-ui.icon name="mail" class="h-6 w-6" />
        </span>
        <h1 class="mt-4 text-3xl font-bold tracking-tight text-slate-950">Confirma tu correo</h1>
        <p class="mx-auto mt-2 max-w-md text-sm leading-6 text-slate-600">
            Enviamos un código de 4 dígitos a <strong class="break-words font-semibold text-slate-800">{{ $email }}</strong>. Vence en 15 minutos.
        </p>
    </div>

    <x-auth-session-status :status="session('status')" class="mt-5" />

    <form
        method="POST"
        action="{{ route('register.verify-email.store') }}"
        x-data="verificationCode"
        @paste.prevent="fill(0, ($event.clipboardData || window.clipboardData).getData('text'))"
        data-loading-form
        class="mt-6 space-y-5"
    >
        @csrf

        <fieldset>
            <legend class="sr-only">Código de 4 dígitos</legend>
            <div class="flex justify-center gap-3" x-ref="digits">
                @for ($i = 0; $i < 4; $i++)
                    <input
                        type="text"
                        inputmode="numeric"
                        aria-label="Dígito {{ $i + 1 }}"
                        @input="fill({{ $i }}, $event.target.value)"
                        @keydown="move($event, {{ $i }})"
                        @focus="$event.target.select()"
                        @if($i === 0) autofocus autocomplete="one-time-code" @else autocomplete="off" @endif
                        @if($errors->has('code')) aria-invalid="true" aria-describedby="code-error" @endif
                        class="h-16 w-14 rounded-xl border border-slate-300 bg-slate-50 text-center text-2xl font-bold text-slate-900 shadow-sm transition focus:border-brand-primary focus:bg-white focus:outline-none focus:ring-4 focus:ring-brand-primary/15"
                    />
                @endfor
            </div>
            <input type="hidden" name="code" x-ref="code">
            <x-input-error id="code-error" role="alert" :messages="$errors->get('code')" class="mt-3 text-center" />
        </fieldset>

        <x-ui.button type="submit" variant="primary" class="w-full justify-center !py-3" data-loading-label="Confirmando...">Confirmar código</x-ui.button>
    </form>

    <div class="mt-6 space-y-3 border-t border-slate-200 pt-5 text-center text-sm text-slate-600">
        <form
            method="POST"
            action="{{ route('register.verify-email.resend') }}"
            x-data="resendCooldown(@js($resendCooldown))"
            data-loading-form
        >
            @csrf
            ¿No te llegó? Mira en correo no deseado o
            <button type="submit" x-bind:disabled="remaining > 0" class="focus-ring rounded font-semibold text-brand-dark hover:underline disabled:text-slate-500 disabled:no-underline">
                <span x-show="remaining === 0">pide otro código</span>
                <span x-cloak x-show="remaining > 0">pide otro en <span x-text="remaining"></span> s</span>
            </button>
        </form>

        @if($canChangeEmail)
            <details @if($errors->has('email')) open @endif>
                <summary class="focus-ring inline-block cursor-pointer rounded font-semibold text-brand-dark hover:underline">El correo está mal escrito</summary>
                <form method="POST" action="{{ route('register.verify-email.change-email') }}" class="mt-3 text-left" data-loading-form>
                    @csrf
                    <x-input-label for="new-email" value="Correo correcto" />
                    <div class="mt-1 flex flex-col gap-2 sm:flex-row">
                        <x-text-input id="new-email" class="w-full flex-1" type="email" name="email" :value="old('email', $email)" required autocomplete="email" autocapitalize="none" />
                        <button type="submit" class="btn btn-secondary justify-center" data-loading-label="Enviando...">Cambiar y enviar código</button>
                    </div>
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                </form>
            </details>
        @else
            <x-input-error :messages="$errors->get('email')" />
        @endif
    </div>
</x-guest-layout>
