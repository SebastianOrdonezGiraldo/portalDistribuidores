<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AuthAccess\Services\AccountInvitationService;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

/**
 * First password of an account created by an admin.
 */
class AccountInvitationController extends Controller
{
    /**
     * Abrir invitacion.
     *
     * @group Autenticacion
     *
     * @unauthenticated
     *
     * @urlParam token string required Token de la invitacion.
     *
     * @queryParam email string required Correo invitado. Example: usuario@example.com
     *
     * @response 200 {"content":"Vista HTML para crear la contrasena"}
     */
    public function show(Request $request, string $token): View
    {
        $user = $this->invitedUser($request);

        return view('auth.accept-invitation', [
            'token' => $token,
            'email' => $user?->email,
            'companyName' => $user?->distributor?->name,
            'isValid' => $user !== null && AccountInvitationService::broker()->tokenExists($user, $token),
        ]);
    }

    /**
     * Aceptar invitacion y crear contrasena.
     *
     * @group Autenticacion
     *
     * @unauthenticated
     *
     * @bodyParam token string required Token de la invitacion.
     * @bodyParam email string required Correo invitado. Example: usuario@example.com
     * @bodyParam password string required Contrasena. Example: secret123
     * @bodyParam privacy_accepted boolean required Autorizacion de datos. Example: true
     *
     * @response 302 {"redirect":"login"}
     * @response 422 {"message":"Token o datos invalidos"}
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', Rules\Password::defaults()],
            'privacy_accepted' => ['accepted'],
        ], [
            'privacy_accepted.accepted' => 'Debes autorizar el tratamiento de datos personales para continuar.',
        ]);

        $user = $this->invitedUser($request);

        $status = $user === null ? Password::INVALID_USER : AccountInvitationService::broker()->reset(
            ['email' => $user->email, 'token' => $request->string('token')->toString(), 'password' => $request->string('password')->toString()],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    // The link reached their mailbox.
                    'email_verified_at' => $user->email_verified_at ?? now(),
                    'privacy_accepted_at' => now(),
                    'privacy_policy_version' => (string) config('legal.privacy_policy_version'),
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withErrors(['password' => 'Este enlace ya no sirve. Pide uno nuevo a quien te invitó.']);
        }

        return redirect()->route('login')
            ->withInput(['email' => $user?->email])
            ->with('status', 'Tu contraseña quedó lista. Ya puedes entrar.');
    }

    private function invitedUser(Request $request): ?User
    {
        $email = $request->input('email');

        return is_string($email) && $email !== ''
            ? User::query()->with('distributor')->where('email', User::registeredEmail($email))->first()
            : null;
    }
}
