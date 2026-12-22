<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\User;
use App\Modules\AuthAccess\Services\PendingEmailChange;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Mostrar formulario de perfil de usuario.
     *
     * @group Autenticacion
     *
     * @authenticated
     *
     * @response 200 {"content":"Vista HTML del perfil"}
     */
    public function edit(Request $request, PendingEmailChange $change): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('profile.edit', [
            'user' => $user,
            'pendingEmail' => $change->for($user)['email'] ?? null,
            'resendCooldown' => $change->secondsToResend(),
        ]);
    }

    /**
     * Actualizar perfil del usuario autenticado.
     *
     * El correo se cambia aparte, confirmandolo con un codigo.
     *
     * @group Autenticacion
     *
     * @authenticated
     *
     * @bodyParam name string required Nombre del usuario. Example: Carlos Perez
     *
     * @response 302 {"redirect":"profile.edit", "status":"Listo, guardamos tu nombre."}
     * @response 422 {"message":"Datos invalidos"}
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user()->update($request->validated());

        return Redirect::route('profile.edit')->with('status', 'Listo, guardamos tu nombre.');
    }
}
