<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Modules\AuthAccess\Mail\AccountInvitationMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercialAdvisor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AccountInvitationTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Clave-Segura-2026';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_client_is_created_in_one_step_and_chooses_the_password(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $company = Distributor::query()->where('name', 'Fisio SAS')->sole();
        $user = $company->user;

        $this->assertTrue($company->isActive());
        $this->assertTrue($company->isSilver());
        $this->assertSame(['ana@fisio.test', 'Ana', null], [$user->email, $user->name, $user->email_verified_at]);
        $this->get(route('admin.distributors.edit', $company))->assertSee('Invitación enviada el')->assertSee('Enviar otra invitación');

        $url = $this->sentUrl();
        $this->post('/logout');
        $this->get($url)->assertOk()->assertSee('Crea tu contraseña')->assertSee('Fisio SAS');

        $this->accept($url, ['privacy_accepted' => null])->assertSessionHasErrors('privacy_accepted');
        $this->accept($url)->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $user->refresh();
        $this->assertNotNull($user->email_verified_at);
        $this->assertNotNull($user->privacy_accepted_at);
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_link_works_once_and_for_seven_days(): void
    {
        $this->store();
        $url = $this->sentUrl();
        $this->post('/logout');

        $this->travel(6)->days();
        $this->get($url)->assertSee('Crea tu contraseña');
        $this->travel(2)->days();
        $this->get($url)->assertSee('Este enlace ya no sirve');
        $this->accept($url)->assertSessionHasErrors('password');

        $this->travel(-8)->days();
        $this->accept($url)->assertSessionHasNoErrors();
        $this->accept($url)->assertSessionHasErrors('password');
        $this->get($url)->assertSee('Este enlace ya no sirve');
    }

    public function test_an_invitation_token_does_not_reset_passwords_nor_the_other_way_round(): void
    {
        $this->store();
        $user = User::query()->where('email', 'ana@fisio.test')->sole();
        parse_str((string) parse_url($this->sentUrl(), PHP_URL_QUERY), $query);
        $token = basename((string) parse_url($this->sentUrl(), PHP_URL_PATH));
        $reset = Password::broker()->createToken($user);
        $this->post('/logout');

        $this->post('/reset-password', ['token' => $token, 'email' => $query['email'], 'password' => self::PASSWORD])->assertSessionHasErrors('email');
        $this->post(route('invitation.store'), ['token' => $reset, 'email' => $user->email, 'password' => self::PASSWORD, 'privacy_accepted' => 1])->assertSessionHasErrors('password');
    }

    public function test_an_unknown_email_and_a_bad_link_look_the_same(): void
    {
        $this->store();
        $this->post('/logout');

        foreach (['ana@fisio.test', 'nadie@fisio.test'] as $email) {
            $this->get(route('invitation.show', ['token' => 'otro', 'email' => $email]))->assertOk()->assertSee('Este enlace ya no sirve')->assertDontSee('Fisio SAS');
        }
    }

    public function test_nothing_is_created_when_the_email_is_taken_or_missing(): void
    {
        User::factory()->create(['email' => 'Ana@Fisio.test']);

        $this->store()->assertSessionHasErrors('contact_email');
        $this->store(['contact_email' => ''])->assertSessionHasErrors('contact_email');

        $this->assertDatabaseMissing('distributors', ['name' => 'Fisio SAS']);
        Mail::assertNothingSent();
    }

    public function test_a_company_can_be_created_without_an_account_and_invited_later(): void
    {
        $this->store(['send_invitation' => 0]);
        $company = Distributor::query()->where('name', 'Fisio SAS')->sole();
        $this->assertNull($company->user);
        Mail::assertNothingSent();

        $this->get(route('admin.distributors.edit', $company))->assertSee('Crear cuenta e invitar');
        $this->post(route('admin.distributors.invitation', $company))->assertSessionHas('status');
        $this->post(route('admin.distributors.invitation', $company))->assertSessionHas('status');

        $this->assertSame(1, $company->user()->count());
        Mail::assertSent(AccountInvitationMail::class, 2);
    }

    public function test_only_active_companies_without_a_working_account_are_invited(): void
    {
        $verified = Distributor::factory()->create();
        User::factory()->create(['distributor_id' => $verified->id]);
        $suspended = Distributor::factory()->create(['status' => 'suspended', 'contact_name' => 'Ana', 'contact_email' => 'ana@otra.test']);

        $this->post(route('admin.distributors.invitation', $verified))->assertSessionHas('error');
        $this->post(route('admin.distributors.invitation', $suspended))->assertSessionHas('error');
        $this->actingAs(User::factory()->create())->post(route('admin.distributors.invitation', $verified))->assertForbidden();

        Mail::assertNothingSent();
    }

    /** @param  array<string, mixed>  $data */
    private function store(array $data = [])
    {
        return $this->post(route('admin.distributors.store'), [
            'name' => 'Fisio SAS',
            'nit' => '900123456',
            'commercial_advisor_id' => CommercialAdvisor::factory()->create()->id,
            'contact_name' => 'Ana',
            'contact_email' => 'Ana@fisio.test',
            'phone' => '3001234567',
            'send_invitation' => 1,
            ...$data,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function accept(string $url, array $data = [])
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return $this->post(route('invitation.store'), [
            'token' => basename((string) parse_url($url, PHP_URL_PATH)),
            'email' => $query['email'],
            'password' => self::PASSWORD,
            'privacy_accepted' => 1,
            ...$data,
        ]);
    }

    private function sentUrl(): string
    {
        return Mail::sent(AccountInvitationMail::class)->last()->acceptUrl();
    }
}
