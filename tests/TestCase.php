<?php

namespace Tests;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Like a real login, whoever acts next does not inherit the password mark of the previous
     * account (EndSessionsAfterPasswordChange would sign them out).
     */
    public function be(Authenticatable $user, $guard = null)
    {
        $this->app['session']->forget('password_hash_'.($guard ?? config('auth.defaults.guard')));

        return parent::be($user, $guard);
    }

    /**
     * Adds the checkout identity (idempotency key and cart fingerprint) that the
     * current checkout page renders, like a browser submitting that form. When
     * checkout cannot be rendered (empty cart, no access) the payload is unchanged.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function withCheckoutIdentity(array $payload): array
    {
        $response = $this->get(route('checkout.show'));

        if ($response->getStatusCode() !== 200) {
            return $payload;
        }

        $html = (string) $response->getContent();

        if (preg_match('/name="idempotency_key" value="([^"]*)"/', $html, $key) === 1) {
            $payload['idempotency_key'] ??= html_entity_decode($key[1]);
        }

        if (preg_match('/name="cart_fingerprint" value="([^"]*)"/', $html, $fingerprint) === 1) {
            $payload['cart_fingerprint'] ??= $fingerprint[1];
        }

        return $payload;
    }
}
