<x-guest-layout>
    @php
        $value = static fn (string $field): ?string => old($field, $draft[$field] ?? null);
        $companyExists = in_array(\App\Http\Controllers\Auth\RegisteredUserController::COMPANY_EXISTS, $errors->get('nit'), true);
        $emailExists = in_array(\App\Http\Controllers\Auth\RegisteredUserController::EMAIL_EXISTS, $errors->get('email'), true);
    @endphp

    <div class="mb-6">
        <p class="text-xs font-bold text-brand-primary">Portal mayorista</p>
        <h1 class="mt-2 text-3xl font-bold tracking-tight text-slate-950">Crea tu cuenta</h1>
        <p class="mt-2 text-sm leading-relaxed text-slate-600">
            Validamos tu empresa y te avisamos por correo cuando puedas entrar.
        </p>
    </div>

    <form method="POST" action="{{ route('register') }}" data-loading-form class="space-y-6">
        @csrf

        <fieldset>
            <legend class="text-base font-semibold text-slate-900">Tu empresa</legend>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-input-label for="company_name" value="Nombre de la empresa" />
                    <x-text-input id="company_name" class="mt-1 block w-full" type="text" name="company_name" :value="$value('company_name')" required autofocus maxlength="120" autocomplete="organization" />
                    <x-input-error :messages="$errors->get('company_name')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="nit" value="NIT o cédula" />
                    <x-text-input id="nit" class="mt-1 block w-full" type="text" name="nit" :value="$value('nit')" required maxlength="20" inputmode="text" placeholder="900123456-8" aria-describedby="nit-help" />
                    <p id="nit-help" class="form-help">Con o sin dígito de verificación.</p>
                    <x-input-error :messages="$errors->get('nit')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="city" value="Ciudad" />
                    <x-text-input id="city" class="mt-1 block w-full" type="text" name="city" :value="$value('city')" required maxlength="120" autocomplete="address-level2" />
                    <x-input-error :messages="$errors->get('city')" class="mt-2" />
                </div>

                @if($companyExists)
                    <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-slate-700 sm:col-span-2" data-company-exists>
                        <p>Pide el acceso a quien maneja la cuenta en tu empresa. Si nadie la tiene, tu asesor te ayuda.</p>
                        <div class="mt-3 flex flex-wrap gap-2">
                            <a href="{{ route('login') }}" class="btn btn-secondary">Iniciar sesión</a>
                            @if($supportWhatsappUrl)
                                <a href="{{ $supportWhatsappUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-secondary">Escribir por WhatsApp</a>
                            @endif
                        </div>
                    </div>
                @endif
            </div>
        </fieldset>

        <fieldset class="border-t border-slate-200 pt-5">
            <legend class="float-left w-full text-base font-semibold text-slate-900">Tu acceso</legend>
            <div class="clear-both grid gap-4 pt-3 sm:grid-cols-2">
                <div>
                    <x-input-label for="name" value="Tu nombre completo" />
                    <x-text-input id="name" class="mt-1 block w-full" type="text" name="name" :value="$value('name')" required maxlength="255" autocomplete="name" />
                    <x-input-error :messages="$errors->get('name')" class="mt-2" />
                </div>

                <div>
                    <x-input-label for="phone" value="Teléfono" />
                    <x-text-input id="phone" class="mt-1 block w-full" type="tel" name="phone" :value="$value('phone')" required maxlength="25" autocomplete="tel" placeholder="300 123 4567" />
                    <x-input-error :messages="$errors->get('phone')" class="mt-2" />
                </div>

                <div class="sm:col-span-2">
                    <x-input-label for="email" value="Correo electrónico" />
                    <x-text-input id="email" class="mt-1 block w-full" type="email" name="email" :value="$value('email')" required autocomplete="username" autocapitalize="none" aria-describedby="email-help" />
                    <p id="email-help" class="form-help">Te enviaremos un código para confirmarlo.</p>
                    <x-input-error :messages="$errors->get('email')" class="mt-2" />
                    @if($emailExists)
                        <p class="mt-1 text-sm">
                            <a href="{{ route('login') }}" class="font-semibold text-brand-dark hover:underline">Iniciar sesión</a>
                            <span class="text-slate-400" aria-hidden="true">·</span>
                            <a href="{{ route('password.request') }}" class="font-semibold text-brand-dark hover:underline">Recuperar contraseña</a>
                        </p>
                    @endif
                </div>

                <div class="sm:col-span-2">
                    <x-input-label for="password" value="Contraseña" />
                    <x-ui.password-input autocomplete="new-password" rules />
                    <x-input-error :messages="$errors->get('password')" class="mt-2" />
                </div>
            </div>
        </fieldset>

        <div>
            <label class="flex items-start gap-3 text-sm text-slate-700">
                <input
                    id="privacy_accepted"
                    type="checkbox"
                    name="privacy_accepted"
                    value="1"
                    class="mt-1 rounded border-slate-300 text-brand-primary focus:ring-brand-primary"
                    @checked(old('privacy_accepted'))
                    required
                >
                <span>
                    Autorizo el tratamiento de mis datos personales conforme al
                    <a href="{{ route('legal.treatment') }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-brand-dark hover:underline">aviso de tratamiento</a>
                    y la
                    <a href="{{ route('legal.privacy') }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-brand-dark hover:underline">política de privacidad</a>.
                    También acepto los
                    <a href="{{ route('legal.terms') }}" target="_blank" rel="noopener noreferrer" class="font-semibold text-brand-dark hover:underline">términos y condiciones</a>.
                </span>
            </label>
            <x-input-error :messages="$errors->get('privacy_accepted')" class="mt-2" />
        </div>

        <x-turnstile />

        <x-ui.button type="submit" variant="primary" class="w-full justify-center !py-3" data-loading-label="Enviando código...">Continuar</x-ui.button>

        <p class="text-center text-sm text-slate-600">
            ¿Ya tienes cuenta?
            <a class="focus-ring rounded font-semibold text-brand-dark hover:underline" href="{{ route('login') }}">Inicia sesión</a>
        </p>
    </form>
</x-guest-layout>
