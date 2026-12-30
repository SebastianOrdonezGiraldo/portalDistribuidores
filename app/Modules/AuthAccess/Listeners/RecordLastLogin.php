<?php

namespace App\Modules\AuthAccess\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/** Also runs when "Mantener sesión activa" opens a new session. */
class RecordLastLogin
{
    public function handle(Login $event): void
    {
        // Not through the model: signing in is not a change of the account (updated_at).
        User::query()->whereKey($event->user->getAuthIdentifier())->toBase()->update(['last_login_at' => now()]);
    }
}
