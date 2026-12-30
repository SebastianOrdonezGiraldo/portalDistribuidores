<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\AuthAccess\Mail\AccountChangedMail;
use App\Modules\AuthAccess\Mail\EmailVerificationCodeMail;
use App\Modules\AuthAccess\Services\AccountInvitationService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class AccountSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
    }

    public function test_the_device_that_changes_the_password_stays_signed_in(): void
    {
        $user = User::factory()->create();
        $this->logIn($user);

        $this->changePassword('password', 'new-password')
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'Contraseña cambiada. Cerramos tu cuenta en los demás equipos.');

        $this->nextRequest()->get('/profile')->assertOk();
    }

    public function test_other_devices_are_signed_out_when_the_password_changes(): void
    {
        $user = User::factory()->create();
        $this->logIn($user);
        $this->nextRequest()->get('/profile')->assertOk();

        // Changed on another device: this one only finds out on its next page.
        User::query()->findOrFail($user->id)->forceFill(['password' => Hash::make('new-password')])->save();

        $this->nextRequest()->get('/profile')
            ->assertRedirect(route('login'))
            ->assertSessionHas('status', 'La contraseña de tu cuenta cambió. Entra de nuevo con la nueva.');
        $this->assertGuest();
        $this->nextRequest()->get('/login')->assertOk()->assertSee('La contraseña de tu cuenta cambió.');
    }

    public function test_sessions_open_before_the_release_are_kept(): void
    {
        $user = User::factory()->create();
        $this->logIn($user);
        $this->app['session']->forget('password_hash_web');

        $this->nextRequest()->get('/profile')->assertOk();
    }

    public function test_the_new_password_must_be_a_different_one(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user);
        $this->changePassword('password', 'password')
            ->assertSessionHasErrorsIn('updatePassword', ['password' => 'Elige una contraseña distinta a la actual.']);

        Mail::assertNothingQueued();
    }

    public function test_wrong_passwords_are_counted_across_every_form(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (range(1, 3) as $attempt) {
            $this->changePassword('wrong-'.$attempt, 'new-password')
                ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'La contraseña actual no es correcta.']);
        }
        $this->post('/profile/email', ['email' => 'nuevo@example.test', 'current_password' => 'wrong'])
            ->assertSessionHasErrorsIn('email', ['current_password' => 'La contraseña actual no es correcta.']);
        $this->post('/confirm-password', ['password' => 'wrong'])->assertSessionHasErrors('password');

        // Even the right one has to wait now.
        $this->changePassword('password', 'new-password')
            ->assertSessionHasErrorsIn('updatePassword', ['current_password' => 'Demasiados intentos. Prueba de nuevo en 5 minutos.']);
        $this->assertTrue(Hash::check('password', $user->refresh()->password));

        // Another account is not affected.
        $this->actingAs(User::factory()->create());
        $this->changePassword('password', 'new-password')->assertSessionHasNoErrors();

        $this->travel(6)->minutes();
        $this->actingAs($user);
        $this->changePassword('password', 'new-password')->assertSessionHasNoErrors();
    }

    public function test_the_right_password_clears_earlier_mistakes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        foreach (range(1, 2) as $round) {
            foreach (range(1, 4) as $attempt) {
                $this->changePassword('wrong', 'new-password')->assertSessionHasErrorsIn('updatePassword', 'current_password');
            }
            $this->post('/confirm-password', ['password' => 'password'])->assertSessionHasNoErrors();
        }
    }

    public function test_the_owner_is_told_when_the_password_changes(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->changePassword('password', 'new-password');

        Mail::assertQueued(AccountChangedMail::class, 1);
        Mail::assertQueued(AccountChangedMail::class, fn (AccountChangedMail $mail): bool => $mail->hasTo($user->email) && ! $mail->emailChanged);
    }

    public function test_the_owner_is_told_when_the_password_is_recovered(): void
    {
        $user = User::factory()->create();

        $this->post('/reset-password', [
            'token' => Password::createToken($user),
            'email' => $user->email,
            'password' => 'new-password',
        ])->assertRedirect(route('login'))->assertSessionHas('status', 'Contraseña cambiada. Entra con la nueva.');

        Mail::assertQueued(AccountChangedMail::class, fn (AccountChangedMail $mail): bool => $mail->hasTo($user->email) && ! $mail->emailChanged);
    }

    public function test_the_first_password_of_an_invitation_sends_no_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->post(route('invitation.store'), [
            'token' => AccountInvitationService::broker()->createToken($user),
            'email' => $user->email,
            'password' => 'new-password',
            'privacy_accepted' => '1',
        ])->assertRedirect(route('login'));

        Mail::assertNotQueued(AccountChangedMail::class);
    }

    public function test_the_previous_email_is_told_when_it_changes(): void
    {
        $user = User::factory()->create(['email' => 'antes@example.test']);

        $this->confirmEmail($user, 'nuevo@example.test');

        $this->assertSame('nuevo@example.test', $user->refresh()->email);
        Mail::assertQueued(AccountChangedMail::class, 1);
        Mail::assertQueued(AccountChangedMail::class, fn (AccountChangedMail $mail): bool => $mail->hasTo('antes@example.test') && $mail->emailChanged);
    }

    public function test_confirming_the_same_email_sends_no_notice(): void
    {
        $user = User::factory()->unverified()->create(['email' => 'mismo@example.test']);

        $this->confirmEmail($user, 'mismo@example.test');

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
        Mail::assertNotQueued(AccountChangedMail::class);
    }

    public function test_the_password_changes_even_if_the_notice_fails(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Mail::shouldReceive('to')->andThrow(new RuntimeException('Sin correo'));

        $this->changePassword('password', 'new-password')->assertSessionHasNoErrors()->assertRedirect('/profile');

        $this->assertTrue(Hash::check('new-password', $user->refresh()->password));
    }

    public function test_the_notice_says_what_to_do_and_never_shows_the_new_email(): void
    {
        $at = CarbonImmutable::parse('2026-12-30 15:05');

        $password = new AccountChangedMail('Ana & Luis', false, $at);
        $password->assertHasSubject('Cambió la contraseña de tu cuenta | Portal Distribuidores');
        $password->assertSeeInHtml('El 30/12/2026 a las 15:05');
        $password->assertSeeInHtml(route('password.request', absolute: false));
        $password->assertSeeInText('Hola Ana & Luis,');

        $email = new AccountChangedMail('Ana', true, $at);
        $email->assertHasSubject('Cambió el correo de tu cuenta | Portal Distribuidores');
        $email->assertSeeInHtml('Este correo ya no sirve para entrar.');
        $email->assertSeeInHtml('https://wa.me/');
        $email->assertSeeInText('https://wa.me/');

        config()->set('commerce.support.whatsapp_number', '');
        (new AccountChangedMail('Ana', true, $at))->assertDontSeeInHtml('WhatsApp');
    }

    private function logIn(User $user): void
    {
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    /** The account is read again from the session, as in a real visit. */
    private function nextRequest(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    /** @return TestResponse<Response> */
    private function changePassword(string $current, string $new): TestResponse
    {
        return $this->from('/profile')->put('/password', ['current_password' => $current, 'password' => $new]);
    }

    private function confirmEmail(User $user, string $email): void
    {
        $this->actingAs($user)->post('/profile/email', ['email' => $email, 'current_password' => 'password'])->assertSessionHasNoErrors();

        $code = '';
        Mail::assertSent(EmailVerificationCodeMail::class, function (EmailVerificationCodeMail $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->post('/profile/email/confirm', ['code' => $code])->assertSessionHasNoErrors();
    }
}
