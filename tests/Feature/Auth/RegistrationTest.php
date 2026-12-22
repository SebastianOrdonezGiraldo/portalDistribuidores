<?php

namespace Tests\Feature\Auth;

use App\Http\Controllers\Auth\RegisteredUserController;
use App\Models\User;
use App\Modules\AuthAccess\Mail\DistributorRegistrationNotificationMail;
use App\Modules\AuthAccess\Mail\EmailVerificationCodeMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\UserRole;
use App\Modules\Shared\Support\Nit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_registration_requires_valid_turnstile_when_enabled(): void
    {
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => false,
                'error-codes' => ['missing-input-response'],
            ], 200),
        ]);

        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => '1x00000000000000000000AA',
            'services.turnstile.secret_key' => '1x0000000000000000000000000000000AA',
        ]);

        Mail::fake();

        $this->from('/register')->post('/register', [
            'name' => 'Juan Pérez',
            'company_name' => 'Distribuciones Prueba SAS',
            'nit' => '9001234567',
            'city' => 'Bogotá',
            'address' => 'Calle 1 # 2-3',
            'phone' => '3001234567',
            'email' => 'registro-captcha@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'privacy_accepted' => '1',
        ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('cf-turnstile-response');

        Mail::assertNothingSent();
    }

    public function test_registration_accepts_valid_turnstile_when_enabled(): void
    {
        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response([
                'success' => true,
            ], 200),
        ]);

        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => '1x00000000000000000000AA',
            'services.turnstile.secret_key' => '1x0000000000000000000000000000000AA',
        ]);

        Mail::fake();

        $this->post('/register', [
            'name' => 'Juan Pérez',
            'company_name' => 'Distribuciones Captcha SAS',
            'nit' => '9001234599',
            'city' => 'Bogotá',
            'address' => 'Calle 1 # 2-3',
            'phone' => '3001234567',
            'email' => 'registro-ok-captcha@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'privacy_accepted' => '1',
            'cf-turnstile-response' => 'valid-token',
        ])->assertRedirect(route('register.verify-email', absolute: false));

        Mail::assertSent(EmailVerificationCodeMail::class);
    }

    public function test_registration_sends_admin_notification_email(): void
    {
        Mail::fake();
        config(['mail.registration_notification_to' => 'ventas-notify@test.com']);

        $this->post('/register', [
            'name' => 'María López',
            'company_name' => 'Distribuidora Notificación SAS',
            'nit' => '9009998887',
            'city' => 'Medellín',
            'address' => 'Carrera 10',
            'phone' => '3112223344',
            'email' => 'notif-dist@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'privacy_accepted' => '1',
        ])->assertRedirect(route('register.verify-email', absolute: false));

        $verificationCode = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$verificationCode): bool {
            $verificationCode = $mail->code;

            return $mail->recipientName === 'María López';
        });

        $this->post(route('register.verify-email.store'), [
            'code' => $verificationCode,
        ])->assertRedirect(route('register.pending', absolute: false));

        Mail::assertSent(DistributorRegistrationNotificationMail::class, function (DistributorRegistrationNotificationMail $mail): bool {
            return $mail->distributor->nit === '9009998887'
                && $mail->distributor->name === 'Distribuidora Notificación SAS';
        });
    }

    public function test_new_users_can_register(): void
    {
        Mail::fake();

        $response = $this->post('/register', [
            'name' => 'Juan Pérez',
            'company_name' => 'Distribuciones Prueba SAS',
            'nit' => '9001234567',
            'city' => 'Bogotá',
            'address' => 'Calle 1 # 2-3',
            'phone' => '3001234567',
            'email' => 'registro@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'privacy_accepted' => '1',
        ]);

        $this->assertGuest();
        $response->assertRedirect(route('register.verify-email', absolute: false));

        $this->assertDatabaseMissing('users', ['email' => 'registro@example.com']);
        $this->assertDatabaseMissing('distributors', ['nit' => '9001234567']);

        $verificationCode = null;
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$verificationCode): bool {
            $verificationCode = $mail->code;

            return $mail->recipientName === 'Juan Pérez'
                && preg_match('/^\\d{4}$/', $mail->code) === 1;
        });

        $this->post(route('register.verify-email.store'), [
            'code' => $verificationCode,
        ])->assertRedirect(route('register.pending', absolute: false));

        $user = User::query()->where('email', 'registro@example.com')->firstOrFail();
        $this->assertSame(UserRole::Distributor, $user->role);
        $this->assertNotNull($user->distributor_id);
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->privacy_accepted_at);
        $this->assertSame((string) config('legal.privacy_policy_version'), $user->privacy_policy_version);

        $this->assertDatabaseHas('distributors', [
            'id' => $user->distributor_id,
            'name' => 'Distribuciones Prueba SAS',
            'status' => DistributorStatus::PendingReview->value,
            'nit' => '9001234567',
            'city' => 'Bogotá',
            'phone' => '3001234567',
            'contact_name' => 'Juan Pérez',
            'contact_email' => 'registro@example.com',
        ]);
    }

    public function test_registration_rejects_wrong_nit_phone_and_city(): void
    {
        $this->from('/register')->post('/register', $this->form([
            'nit' => '900123456-7',
            'city' => 'Bogotá 123',
            'phone' => 'no tengo',
        ]))
            ->assertRedirect('/register')
            ->assertSessionHasErrors(['nit', 'city', 'phone']);
    }

    public function test_registration_understands_the_usual_ways_of_writing(): void
    {
        Mail::fake();

        $this->post('/register', $this->form([
            'nit' => '900.123.456-8',
            'city' => 'Bogotá D.C.',
            'phone' => '+57 300 123 4567',
            'email' => 'Compras@Example.com',
        ]))->assertSessionHasNoErrors();
        $this->confirm();

        $this->assertDatabaseHas('distributors', ['nit' => '900123456', 'city' => 'Bogotá D.C.', 'phone' => '3001234567']);
        $this->assertDatabaseHas('users', ['email' => 'compras@example.com']);
    }

    #[TestWith(['900123456', '9001234568'])]
    #[TestWith(['900123456', '900123456-8'])]
    #[TestWith(['9001234568', '900123456'])]
    #[TestWith(['900123456-8', '900123456'])]
    public function test_the_same_company_cannot_register_twice(string $saved, string $typed): void
    {
        Distributor::factory()->create(['nit' => $saved]);

        $this->from('/register')->followingRedirects()->post('/register', $this->form(['nit' => $typed]))
            ->assertSee(RegisteredUserController::COMPANY_EXISTS)
            ->assertSee('data-company-exists', false);
    }

    public function test_a_citizen_id_keeps_all_its_digits(): void
    {
        $id = collect(range(1000000000, 1000000100))->map(strval(...))
            ->first(fn (string $id): bool => Nit::checkDigit(substr($id, 0, -1)) === (int) substr($id, -1));

        $this->assertSame($id, Nit::normalize($id));
    }

    public function test_a_mistyped_email_is_fixed_without_starting_again(): void
    {
        Mail::fake();
        $this->post('/register', $this->form(['email' => 'mal@example.com']));
        $this->get('/register')->assertSee('Distribuciones Prueba SAS');

        $this->post(route('register.verify-email.change-email'), ['email' => 'Bien@example.com'])->assertSessionHasNoErrors();
        Mail::assertSent(EmailVerificationCodeMail::class, fn ($mail) => $mail->hasTo('bien@example.com'));
        $this->confirm();

        $this->assertDatabaseHas('users', ['email' => 'bien@example.com']);
        $this->assertDatabaseMissing('users', ['email' => 'mal@example.com']);
    }

    public function test_a_taken_email_or_too_many_changes_are_refused(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'Ocupado@example.com']);
        $this->post('/register', $this->form());

        $this->post(route('register.verify-email.change-email'), ['email' => 'ocupado@example.com'])->assertSessionHasErrors('email');

        foreach ([1, 2, 3] as $i) {
            $this->post(route('register.verify-email.change-email'), ['email' => "cambio{$i}@example.com"])->assertSessionHasNoErrors();
        }

        $this->post(route('register.verify-email.change-email'), ['email' => 'cambio4@example.com'])->assertSessionHasErrors('email');
        Mail::assertSentCount(4);
    }

    public function test_every_active_advisor_hears_once_about_a_new_company(): void
    {
        Mail::fake();
        CommercialAdvisor::query()->delete();
        CommercialAdvisor::factory()->create(['email' => 'uno@example.com']);
        CommercialAdvisor::factory()->create(['email' => 'dos@example.com']);
        CommercialAdvisor::factory()->create(['email' => 'inactivo@example.com', 'is_active' => false]);
        config(['mail.registration_notification_to' => 'Dos@example.com']);

        $this->post('/register', $this->form());
        $this->confirm();

        Mail::assertSent(DistributorRegistrationNotificationMail::class, 2);

        foreach (['uno@example.com', 'dos@example.com'] as $email) {
            Mail::assertSent(DistributorRegistrationNotificationMail::class, fn ($mail) => $mail->hasTo($email));
        }
    }

    public function test_a_code_stops_working_after_five_wrong_attempts(): void
    {
        Mail::fake();
        $this->post('/register', $this->form());

        foreach (range(1, 5) as $ignored) {
            $this->post(route('register.verify-email.store'), ['code' => '0000'])->assertSessionHasErrors('code');
        }

        $this->confirm()->assertSessionHasErrors('code');
        $this->assertDatabaseCount('distributors', 0);
    }

    /**
     * @param  array<string, string>  $changes
     * @return array<string, string>
     */
    private function form(array $changes = []): array
    {
        return [
            'name' => 'Juan Pérez',
            'company_name' => 'Distribuciones Prueba SAS',
            'nit' => '900123456',
            'city' => 'Bogotá',
            'phone' => '3001234567',
            'email' => 'registro@example.com',
            'password' => 'password',
            'privacy_accepted' => '1',
            ...$changes,
        ];
    }

    private function confirm(): TestResponse
    {
        $code = Mail::sent(EmailVerificationCodeMail::class)->last()->code;

        return $this->post(route('register.verify-email.store'), ['code' => $code]);
    }

    public function test_email_verification_code_resend_has_a_one_minute_cooldown(): void
    {
        Mail::fake();

        $email = 'cooldown@example.com';
        $key = 'registration-email-verification-resend:'.hash('sha256', $email);
        RateLimiter::hit($key, 60);

        $response = $this
            ->withSession(['pending_registration' => [
                'name' => 'Usuario Prueba',
                'email' => $email,
                'password' => 'hashed-password',
                'company_name' => 'Empresa Prueba',
                'nit' => '9000000001',
                'city' => 'Bogotá',
                'address' => null,
                'phone' => '3000000000',
                'code' => 'hashed-code',
                'expires_at' => now()->addMinutes(15)->timestamp,
            ]])
            ->from(route('register.verify-email'))
            ->post(route('register.verify-email.resend'));

        $response
            ->assertRedirect(route('register.verify-email', absolute: false))
            ->assertSessionHas('status', 'Espera un momento antes de solicitar otro código.');
        Mail::assertNothingSent();

        RateLimiter::clear($key);
    }

    public function test_invalid_verification_code_does_not_create_the_registration(): void
    {
        Mail::fake();

        $this->post('/register', [
            'name' => 'Ana Prueba',
            'company_name' => 'Empresa Sin Verificar SAS',
            'nit' => '9005554443',
            'city' => 'Cali',
            'address' => null,
            'phone' => '3005554443',
            'email' => 'sin-verificar@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'privacy_accepted' => '1',
        ]);

        $this->post(route('register.verify-email.store'), [
            'code' => '0000',
        ])->assertSessionHasErrors('code');

        $this->assertDatabaseMissing('users', ['email' => 'sin-verificar@example.com']);
        $this->assertDatabaseMissing('distributors', ['nit' => '9005554443']);
        Mail::assertNotSent(DistributorRegistrationNotificationMail::class);
    }

    public function test_registration_requires_privacy_acceptance(): void
    {
        Mail::fake();

        $this->from('/register')->post('/register', [
            'name' => 'Juan Pérez',
            'company_name' => 'Distribuciones Privacidad SAS',
            'nit' => '9001234501',
            'city' => 'Bogotá',
            'address' => 'Calle 1 # 2-3',
            'phone' => '3001234567',
            'email' => 'sin-privacidad@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])
            ->assertRedirect('/register')
            ->assertSessionHasErrors('privacy_accepted');

        Mail::assertNothingSent();
    }

    public function test_registration_can_be_disabled_by_configuration(): void
    {
        config()->set('auth.allow_public_registration', false);

        $this->get('/register')->assertNotFound();
        $this->post('/register', [
            'name' => 'Blocked User',
            'email' => 'blocked@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();
    }
}
