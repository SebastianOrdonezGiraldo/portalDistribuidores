<?php

namespace App\Modules\AuthAccess\Services;

use App\Modules\AuthAccess\Mail\EmailVerificationCodeMail;

/**
 * Registration waiting for its email code: nothing is written to the
 * database until the email is confirmed.
 */
class PendingRegistration extends EmailCode
{
    protected const SESSION_KEY = 'pending_registration';

    protected const RESEND_KEY = 'registration-email-verification-resend';

    private const MAX_EMAIL_CHANGES = 3;

    public function canChangeEmail(): bool
    {
        return (int) ($this->data()['email_changes'] ?? 0) < self::MAX_EMAIL_CHANGES;
    }

    public function changeEmail(string $email): bool
    {
        $data = (array) $this->data();

        return $this->sendCode([...$data, 'email' => $email, 'email_changes' => (int) ($data['email_changes'] ?? 0) + 1]);
    }

    protected function message(string $name, string $code): EmailVerificationCodeMail
    {
        return new EmailVerificationCodeMail($name, $code);
    }
}
