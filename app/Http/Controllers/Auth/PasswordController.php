<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\AuthAccess\Rules\CurrentPassword;
use App\Modules\AuthAccess\Services\AccountChangeNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Cambiar contrasena del usuario autenticado.
     *
     * Valida la contrasena actual y actualiza con la nueva. Cierra la cuenta en los demas
     * equipos y avisa por correo.
     *
     * @group Autenticacion
     *
     * @authenticated
     *
     * @bodyParam current_password string required Contrasena actual del usuario. Example: secret
     * @bodyParam password string required Nueva contrasena (min 8 caracteres). Example: nuevo-secret-123
     *
     * @response 302 {"redirect":"back", "status":"Contrasena cambiada"}
     * @response 422 {"message":"current_password", "errors":{"current_password":["La contrasena actual es incorrecta."]}}
     */
    public function update(Request $request, AccountChangeNotifier $notifier): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['bail', 'required', 'string', new CurrentPassword($user)],
            'password' => ['required', 'string', 'different:current_password', Password::defaults()],
        ], [
            'current_password.required' => 'Escribe tu contraseña actual.',
            'password.different' => 'Elige una contraseña distinta a la actual.',
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'remember_token' => Str::random(60),
        ])->save();

        $notifier->passwordChanged($user);

        return back()->with('status', 'Contraseña cambiada. Cerramos tu cuenta en los demás equipos.');
    }
}
