<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\User;
use App\Modules\AuthAccess\Rules\CurrentPassword;
use App\Modules\AuthAccess\Services\AccountChangeNotifier;
use App\Modules\AuthAccess\Services\PendingEmailChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Login email: it only changes once the new one is confirmed with a code.
 */
class ProfileEmailController extends Controller
{
    public function __construct(
        private readonly PendingEmailChange $change,
        private readonly AccountChangeNotifier $notifier,
    ) {}

    /**
     * Pedir cambio de correo de acceso.
     *
     * Envia un codigo al correo nuevo. El correo actual sigue vigente hasta confirmarlo.
     *
     * @group Autenticacion
     *
     * @authenticated
     *
     * @bodyParam email string required Correo nuevo. Example: carlos@example.com
     * @bodyParam current_password string Contrasena actual, obligatoria si el correo cambia. Example: secret
     *
     * @response 302 {"redirect":"profile.edit"}
     */
    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $email = Str::lower(trim((string) $request->input('email')));

        if ($email === Str::lower($user->email)) {
            if ($user->hasVerifiedEmail()) {
                return $this->back()->withErrors(['email' => 'Ya usas este correo.'], 'email')->withInput(['email' => $email]);
            }

            // Only confirming the current one: nothing changes, so no password is needed.
            return $this->send($user, $user->email);
        }

        $request->merge(['email' => $email]);
        $request->validateWithBag('email', [
            'email' => RegisteredUserController::emailRules(),
            'current_password' => ['bail', 'required', 'string', new CurrentPassword($user)],
        ], ['current_password.required' => 'Escribe tu contraseña actual.']);

        return $this->send($user, $email);
    }

    public function confirm(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pending = $this->change->for($user);

        if ($pending === null) {
            return $this->back();
        }

        $request->validateWithBag('email', ['code' => ['required', 'string', 'digits:4']], ['code.*' => 'Escribe los 4 dígitos del código.']);
        $error = $this->change->codeError($request->string('code')->toString());

        if ($error !== null) {
            return $this->back()->withErrors(['code' => $error], 'email');
        }

        // Someone may have taken the email while it waited.
        if (User::query()->whereKeyNot($user->id)->whereRaw('LOWER(email) = ?', [Str::lower($pending['email'])])->exists()) {
            $this->change->forget();

            return $this->back()->withErrors(['email' => RegisteredUserController::EMAIL_EXISTS], 'email');
        }

        $previousEmail = $user->email;
        $user->forceFill(['email' => $pending['email'], 'email_verified_at' => now()])->save();
        $this->change->forget();

        if (Str::lower($previousEmail) !== Str::lower($user->email)) {
            $this->notifier->emailChanged($user, $previousEmail);
        }

        return $this->back()->with('status', 'Correo confirmado. Entras al portal con '.$user->email.'.');
    }

    public function resend(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $pending = $this->change->for($user);

        if ($pending === null) {
            return $this->back();
        }

        return $this->send($user, $pending['email']);
    }

    public function destroy(): RedirectResponse
    {
        $this->change->forget();

        return $this->back();
    }

    private function send(User $user, string $email): RedirectResponse
    {
        if (($this->change->for($user)['email'] ?? null) === $email && $this->change->secondsToResend() > 0) {
            return $this->back()->with('status', 'Espera un momento antes de pedir otro código.');
        }

        if (! $this->change->start($user, $email)) {
            return $this->back()
                ->withErrors(['email' => 'No pudimos enviar el código a ese correo. Revísalo e inténtalo de nuevo.'], 'email')
                ->withInput(['email' => $email]);
        }

        return $this->back()->with('status', 'Enviamos un código a '.$email.'.');
    }

    private function back(): RedirectResponse
    {
        return redirect()->route('profile.edit');
    }
}
