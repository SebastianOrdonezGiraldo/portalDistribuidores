<?php

namespace App\Http\Middleware;

use Illuminate\Session\Middleware\AuthenticateSession;

/**
 * A changed or recovered password closes the account on every other device, on its next page.
 */
class EndSessionsAfterPasswordChange extends AuthenticateSession
{
    protected function logout($request)
    {
        try {
            parent::logout($request);
        } finally {
            $request->session()->flash('status', 'La contraseña de tu cuenta cambió. Entra de nuevo con la nueva.');
        }
    }
}
