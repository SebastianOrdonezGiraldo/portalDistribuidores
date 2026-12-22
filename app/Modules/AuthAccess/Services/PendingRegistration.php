<?php

namespace App\Modules\AuthAccess\Services;

use App\Modules\AuthAccess\Mail\EmailVerificationCodeMail;
use App\Modules\Shared\Support\EmailMasker;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Registration waiting for its email code. It lives in the session: nothing is
 * written to the database until the email is confirmed.
 */
class PendingRegistration
{
    private const SESSION_KEY = 'pending_registration';

    private const MAX_CODE_ATTEMPTS = 5;

    private const MAX_EMAIL_CHANGES = 3;

    public function __construct(private readonly Session $session) {}

    /** @return array<string, mixed>|null */
    public function data(): ?array
    {
        $data = $this->session->get(self::SESSION_KEY);

        return is_array($data) ? $data : null;
    }

    /**
     * Sends a new code and keeps the registration. When the email fails, what was saved stays as it was.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendCode(array $data): bool
    {
        $code = (string) random_int(1000, 9999);

        try {
            Mail::to($data['email'])->send(new EmailVerificationCodeMail($data['name'], $code));
        } catch (\Throwable $exception) {
            Log::error('email_verification_code.send.failed', [
                'email' => EmailMasker::mask($data['email']),
                'mailer' => config('mail.default'),
                'error' => $exception->getMessage(),
            ]);

            return false;
        }

        $this->session->put(self::SESSION_KEY, [
            ...$data,
            'code' => Hash::make($code),
            'expires_at' => now()->addMinutes(15)->timestamp,
            'attempts' => 0,
        ]);
        RateLimiter::hit($this->resendKey($data['email']), 60);

        return true;
    }

    /** Null when the code is right; otherwise what to tell the person. */
    public function codeError(string $code): ?string
    {
        $data = (array) $this->data();
        $attempts = (int) ($data['attempts'] ?? 0);

        if ($attempts >= self::MAX_CODE_ATTEMPTS) {
            return 'Hiciste demasiados intentos con este código. Pide uno nuevo.';
        }

        if ($data['expires_at'] <= now()->timestamp) {
            return 'El código venció. Pide uno nuevo.';
        }

        if (Hash::check($code, $data['code'])) {
            return null;
        }

        $this->session->put(self::SESSION_KEY.'.attempts', $attempts + 1);

        return 'El código no es correcto. Revisa el último correo que te enviamos.';
    }

    public function secondsToResend(): int
    {
        $key = $this->resendKey((string) ($this->data()['email'] ?? ''));

        return RateLimiter::tooManyAttempts($key, 1) ? RateLimiter::availableIn($key) : 0;
    }

    public function canChangeEmail(): bool
    {
        return (int) ($this->data()['email_changes'] ?? 0) < self::MAX_EMAIL_CHANGES;
    }

    public function changeEmail(string $email): bool
    {
        $data = (array) $this->data();

        return $this->sendCode([...$data, 'email' => $email, 'email_changes' => (int) ($data['email_changes'] ?? 0) + 1]);
    }

    public function forget(): void
    {
        RateLimiter::clear($this->resendKey((string) ($this->data()['email'] ?? '')));
        $this->session->forget(self::SESSION_KEY);
    }

    private function resendKey(string $email): string
    {
        return 'registration-email-verification-resend:'.hash('sha256', $email);
    }
}
