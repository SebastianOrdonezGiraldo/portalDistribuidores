<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AuthAccess\Services\PendingRegistration;
use App\Modules\Shared\Support\Nit;
use App\Rules\TurnstileToken;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

class RegisteredUserController extends Controller
{
    public const COMPANY_EXISTS = 'Esta empresa ya tiene una cuenta en el portal.';

    public const EMAIL_EXISTS = 'Ya hay una cuenta con este correo.';

    public function create(PendingRegistration $pending): View
    {
        $this->ensurePublicRegistrationIsEnabled();

        // Coming back from the code screen must not empty the form.
        return view('auth.register', ['draft' => $pending->data() ?? []]);
    }

    public function pending(): View
    {
        $this->ensurePublicRegistrationIsEnabled();

        return view('auth.register-pending');
    }

    public function store(Request $request, PendingRegistration $pending): RedirectResponse
    {
        $this->ensurePublicRegistrationIsEnabled();

        $request->merge([
            'email' => Str::lower(trim((string) $request->input('email'))),
            'phone' => $this->normalizePhone((string) $request->input('phone')),
        ]);

        $payload = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => self::emailRules(),
            'password' => ['required', 'string', Rules\Password::defaults()],
            'company_name' => ['required', 'string', 'max:120'],
            'nit' => ['required', 'string', 'max:40', function (string $attribute, mixed $value, Closure $fail): void {
                $nit = Nit::normalize((string) $value);

                if ($nit === null) {
                    $fail('Revisa el NIT: el número o su dígito de verificación no es correcto.');
                } elseif (Nit::isTaken($nit)) {
                    $fail(self::COMPANY_EXISTS);
                }
            }],
            'city' => ['required', 'string', 'max:120', "regex:/^[\pL\pM\s.,'\-]+$/u"],
            'phone' => ['required', 'string', 'regex:/^\d{7,15}$/'],
            'privacy_accepted' => ['accepted'],
            'cf-turnstile-response' => [new TurnstileToken],
        ], [
            'city.regex' => 'Escribe solo el nombre de la ciudad, sin números.',
            'phone.regex' => 'Escribe un teléfono válido, por ejemplo 300 123 4567.',
            'privacy_accepted.accepted' => 'Debes autorizar el tratamiento de datos personales para continuar.',
        ]);

        $sent = $pending->sendCode([
            'name' => $payload['name'],
            'email' => $payload['email'],
            'password' => Hash::make($payload['password']),
            'company_name' => $payload['company_name'],
            'nit' => Nit::normalize($payload['nit']),
            'city' => $payload['city'],
            'phone' => $payload['phone'],
            'privacy_accepted_at' => now()->toIso8601String(),
            'privacy_policy_version' => (string) config('legal.privacy_policy_version', '2026-07'),
        ]);

        if (! $sent) {
            return back()
                ->withInput($request->except(['password']))
                ->withErrors(['email' => 'No pudimos enviar el código de verificación. Inténtalo nuevamente en unos segundos.']);
        }

        return redirect()->route('register.verify-email');
    }

    /** @return array<int, mixed> */
    public static function emailRules(): array
    {
        return ['required', 'string', 'email', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
            if (User::query()->whereRaw('LOWER(email) = ?', [Str::lower((string) $value)])->exists()) {
                $fail(self::EMAIL_EXISTS);
            }
        }];
    }

    /** "+57 300 123 4567" and "300-123-4567" are the same number. */
    private function normalizePhone(string $phone): string
    {
        $digits = (string) preg_replace('/[\s().+\-]/', '', $phone);

        return preg_match('/^57\d{10}$/', $digits) === 1 ? substr($digits, 2) : $digits;
    }

    private function ensurePublicRegistrationIsEnabled(): void
    {
        abort_unless(config('auth.allow_public_registration'), 404);
    }
}
