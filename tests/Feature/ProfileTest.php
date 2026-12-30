<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Mail\EmailVerificationCodeMail;
use App\Modules\AuthAccess\Models\Distributor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->get('/profile');

        $response->assertOk();
        $response->assertDontSee('Delete Account');
    }

    public function test_distributor_profile_page_shows_link_to_company_profile(): void
    {
        $distributor = Distributor::factory()->create();
        $user = User::factory()->create([
            'distributor_id' => $distributor->id,
        ]);

        $this->actingAs($user)
            ->get('/profile')
            ->assertOk()
            ->assertSee('Datos de empresa')
            ->assertSee(route('empresa.profile.edit'), false);
    }

    public function test_name_is_saved_and_the_email_only_changes_with_a_code(): void
    {
        $user = User::factory()->create(['email' => 'antes@example.com']);

        $this->actingAs($user)->patch('/profile', ['name' => 'Test User', 'email' => 'otro@example.com'])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile');

        $this->assertSame(['Test User', 'antes@example.com'], [$user->fresh()->name, $user->fresh()->email]);
        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_name_is_required_and_short(): void
    {
        $this->actingAs(User::factory()->create());

        $this->patch('/profile', ['name' => '   '])->assertSessionHasErrors(['name' => 'Escribe tu nombre.']);
        $this->patch('/profile', ['name' => str_repeat('a', 121)])
            ->assertSessionHasErrors(['name' => 'Escribe un nombre de máximo 120 caracteres.']);
    }

    public function test_only_clients_read_about_stock_alerts_while_unconfirmed(): void
    {
        $this->actingAs(User::factory()->admin()->unverified()->create())->get('/profile')
            ->assertSee('Falta confirmar este correo.')
            ->assertDontSee('avisos de productos agotados');
    }

    public function test_new_email_replaces_the_old_one_after_its_code(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'antes@example.com']);
        $this->actingAs($user);

        $this->post(route('profile.email.store'), ['email' => 'Nuevo@example.com', 'current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertSame('antes@example.com', $user->fresh()->email);
        $this->get('/profile')->assertSee('data-email-code', false)->assertSee('nuevo@example.com');

        $this->post(route('profile.email.confirm'), ['code' => '0000'])->assertSessionHasErrorsIn('email', 'code');
        $this->confirmEmail('nuevo@example.com')->assertSessionHasNoErrors();

        $this->assertSame('nuevo@example.com', $user->fresh()->email);
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get('/profile')->assertDontSee('data-email-code', false);
    }

    public function test_email_change_needs_the_password_and_a_free_email(): void
    {
        Mail::fake();
        User::factory()->create(['email' => 'Ocupado@example.com']);
        $this->actingAs(User::factory()->create());

        $this->post(route('profile.email.store'), ['email' => 'libre@example.com', 'current_password' => 'no'])->assertSessionHasErrorsIn('email', 'current_password');
        $this->post(route('profile.email.store'), ['email' => 'ocupado@example.com', 'current_password' => 'password'])->assertSessionHasErrorsIn('email', 'email');
        Mail::assertNothingSent();
    }

    public function test_an_email_taken_while_waiting_is_not_duplicated(): void
    {
        Mail::fake();
        $user = User::factory()->create(['email' => 'antes@example.com']);
        $this->actingAs($user)->post(route('profile.email.store'), ['email' => 'nuevo@example.com', 'current_password' => 'password']);
        User::factory()->create(['email' => 'nuevo@example.com']);

        $this->confirmEmail('nuevo@example.com')->assertSessionHasErrorsIn('email', 'email');
        $this->assertSame('antes@example.com', $user->fresh()->email);
    }

    public function test_an_account_left_unconfirmed_can_confirm_its_email(): void
    {
        Mail::fake();
        $user = User::factory()->unverified()->create(['email' => 'mio@example.com']);
        $this->actingAs($user)->get('/profile')->assertSee('data-email-unverified', false);

        $this->post(route('profile.email.store'), ['email' => 'mio@example.com'])->assertSessionHasNoErrors();
        $this->confirmEmail('mio@example.com');

        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->get('/profile')->assertDontSee('data-email-unverified', false);
    }

    public function test_the_code_belongs_to_whoever_asked_for_it(): void
    {
        Mail::fake();
        $this->actingAs(User::factory()->create())->post(route('profile.email.store'), ['email' => 'nuevo@example.com', 'current_password' => 'password']);
        $other = User::factory()->create(['email' => 'otro@example.com']);
        $this->actingAs($other);

        $this->confirmEmail('nuevo@example.com');
        $this->assertSame('otro@example.com', $other->fresh()->email);
    }

    private function confirmEmail(string $email): TestResponse
    {
        $code = Mail::sent(EmailVerificationCodeMail::class, fn ($mail) => $mail->hasTo($email))->last()->code;

        return $this->post(route('profile.email.confirm'), ['code' => $code]);
    }

    public function test_delete_profile_route_is_not_available(): void
    {
        $user = User::factory()->create();

        $this
            ->actingAs($user)
            ->delete('/profile', [
                'password' => 'password',
            ])
            ->assertStatus(405);
    }
}
