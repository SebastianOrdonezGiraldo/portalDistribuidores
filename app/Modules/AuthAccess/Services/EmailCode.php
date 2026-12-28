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
 * Something that waits in the session until its email is confirmed with a code.
 */
abstract class EmailCode
{
    protected const SESSION_KEY = '';

    protected const RESEND_KEY = '';

    private const MAX_CODE_ATTEMPTS = 5;

    public function __construct(private readonly Session $session) {}

    abstract protected function message(string $name, string $code): EmailVerificationCodeMail;

    /** @return array<string, mixed>|null */
    public function data(): ?array
    {
        $data = $this->session->get(static::SESSION_KEY);

        return is_array($data) ? $data : null;
    }

    /**
     * Sends a new code. When the email fails, what was saved stays as it was.
     *
     * @param  array<string, mixed>  $data
     */
    public function sendCode(array $data): bool
    {
        $code = (string) random_int(1000, 9999);

        try {
            Mail::to($data['email'])->send($this->message($data['name'], $code));
        } catch (\Throwable $exception) {
            Log::error('email_verification_code.send.failed', [
                'email' => EmailMasker::mask($data['email']),
                'mailer' => config('mail.default'),
                'error' => $exception->getMessage(),
            ]);

            return false;
        }

        $this->session->put(static::SESSION_KEY, [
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

        $this->session->put(static::SESSION_KEY.'.attempts', $attempts + 1);

        return 'El código no es correcto. Revisa el último correo que te enviamos.';
    }

    public function secondsToResend(): int
    {
        $key = $this->resendKey((string) ($this->data()['email'] ?? ''));

        return RateLimiter::tooManyAttempts($key, 1) ? RateLimiter::availableIn($key) : 0;
    }

    public function forget(): void
    {
        RateLimiter::clear($this->resendKey((string) ($this->data()['email'] ?? '')));
        $this->session->forget(static::SESSION_KEY);
    }

    private function resendKey(string $email): string
    {
        return static::RESEND_KEY.':'.hash('sha256', $email);
    }
}
