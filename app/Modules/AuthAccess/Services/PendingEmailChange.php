<?php

namespace App\Modules\AuthAccess\Services;

use App\Models\User;
use App\Modules\AuthAccess\Mail\EmailVerificationCodeMail;

/**
 * New login email waiting for its code. Until then the account keeps the old one.
 */
class PendingEmailChange extends EmailCode
{
    protected const SESSION_KEY = 'pending_email_change';

    protected const RESEND_KEY = 'email-change-resend';

    public function start(User $user, string $email): bool
    {
        return $this->sendCode(['user_id' => $user->id, 'name' => $user->name, 'email' => $email]);
    }

    /** @return array<string, mixed>|null */
    public function for(User $user): ?array
    {
        $data = $this->data();

        return $data !== null && $data['user_id'] === $user->id ? $data : null;
    }

    protected function message(string $name, string $code): EmailVerificationCodeMail
    {
        return new EmailVerificationCodeMail(
            $name,
            $code,
            intro: 'Usa este código para confirmar el correo con el que entras al portal.',
            ignore: 'Si no lo pediste, puedes ignorar este correo: tu cuenta no cambia.',
        );
    }
}
