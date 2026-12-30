<?php

namespace App\Modules\AuthAccess\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Password of whoever is logged in. Wrong attempts are counted per account, across every
 * form that asks for it, so an open session cannot be used to guess it.
 */
final class CurrentPassword implements ValidationRule
{
    private const MAX_ATTEMPTS = 5;

    private const WAIT_SECONDS = 300;

    public function __construct(private readonly User $user) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $key = 'current-password:'.$this->user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60));
            $fail('Demasiados intentos. Prueba de nuevo en '.$minutes.($minutes === 1 ? ' minuto.' : ' minutos.'));

            return;
        }

        if (! is_string($value) || ! Hash::check($value, $this->user->password)) {
            RateLimiter::hit($key, self::WAIT_SECONDS);
            $fail('validation.current_password')->translate();

            return;
        }

        RateLimiter::clear($key);
    }
}
