<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Mail\AccountInvitationMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\AuthAccess\Services\AccountInvitationService;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class AdminUsersTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->admin = User::factory()->admin()->create(['name' => 'Laura Admin', 'email' => 'laura@portal.test']);
    }

    public function test_only_admins_manage_accounts(): void
    {
        $account = User::factory()->create();

        $this->get('/admin/users')->assertRedirect('/login');

        $this->actingAs($account);
        $this->get('/admin/users')->assertForbidden();
        $this->patch(route('admin.users.access', $this->admin), ['is_active' => 0])->assertForbidden();
        $this->post(route('admin.users.link', $this->admin))->assertForbidden();
        $this->assertTrue($this->admin->refresh()->is_active);
    }

    // ── List ────────────────────────────────────────────────────────────────

    public function test_search_ignores_capitals_and_accents_and_finds_the_company(): void
    {
        $maria = $this->client(['name' => 'María Gómez', 'email' => 'mg@uno.test'], 'Ortopédicos del Café');
        $this->client(['name' => 'Pedro Ruiz', 'email' => 'Pedro@Dos.test'], 'Otra SAS');

        $this->actingAs($this->admin);

        foreach (['maria', 'GOMEZ maría', 'MG@UNO', 'ortopedicos cafe', 'maria cafe'] as $term) {
            $this->get(route('admin.users.index', ['q' => $term]))
                ->assertOk()
                ->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$maria->id]);
        }

        $this->get(route('admin.users.index', ['q' => 'maria otra']))->assertViewHas('users', fn ($users) => $users->isEmpty());
        $this->get(route('admin.users.index', ['q' => 'maria', 'role' => 'admin']))->assertViewHas('users', fn ($users) => $users->isEmpty());
    }

    public function test_tabs_count_every_account_and_filter_the_list(): void
    {
        $this->client();
        $unconfirmed = User::factory()->unverified()->create();
        $inactive = User::factory()->unverified()->inactive()->create();

        $counts = fn (array $tabs): array => array_map(fn (array $tab): int => $tab['count'], $tabs);

        $this->actingAs($this->admin)->get(route('admin.users.index', ['q' => 'nadie']))
            ->assertViewHas('tabs', fn (array $tabs) => $counts($tabs) === ['all' => 4, 'admins' => 1, 'clients' => 3, 'unconfirmed' => 1, 'inactive' => 1]);

        foreach (['unconfirmed' => $unconfirmed, 'inactive' => $inactive] as $state => $expected) {
            $this->get(route('admin.users.index', ['state' => $state]))
                ->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$expected->id])
                ->assertViewHas('tabs', fn (array $tabs) => $tabs[$state]['current'] && ! $tabs['all']['current']);
        }
    }

    public function test_the_list_says_who_can_enter_and_why_not(): void
    {
        $this->client(['name' => 'Suspendido'], 'Cerrada SAS', 'suspended');
        $invited = $this->client(['name' => 'Invitado', 'email_verified_at' => null]);
        AccountInvitationService::broker()->createToken($invited);
        User::factory()->inactive()->create();

        $this->actingAs($this->admin)->get('/admin/users')
            ->assertSee('Empresa suspendida')
            ->assertSee('Invitada el '.now()->format('d/m/Y'))
            ->assertSee('Desactivada')
            ->assertSee('Sin registro');

        $this->travel(8)->days();
        $this->get('/admin/users')->assertSee('Invitación vencida');
    }

    public function test_accounts_that_never_signed_in_go_last_when_sorting_by_last_login(): void
    {
        $recent = User::factory()->create(['last_login_at' => null]);
        $recent->forceFill(['last_login_at' => now()])->save();
        $old = User::factory()->create();
        $old->forceFill(['last_login_at' => now()->subMonth()])->save();

        $this->actingAs($this->admin)->get(route('admin.users.index', ['sort' => 'last_login']))
            ->assertViewHas('users', fn ($users) => $users->pluck('id')->all() === [$recent->id, $old->id, $this->admin->id]);
    }

    public function test_signing_in_records_the_date_without_changing_the_account(): void
    {
        $user = User::factory()->create(['updated_at' => now()->subYear()]);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);

        $this->assertAuthenticatedAs($user);
        $fresh = $user->fresh();
        $this->assertTrue($fresh->last_login_at->isToday());
        $this->assertFalse($fresh->updated_at->isToday());
    }

    // ── Create ──────────────────────────────────────────────────────────────

    public function test_a_new_client_account_is_invited_and_nobody_types_the_password(): void
    {
        $company = Distributor::factory()->create();

        $this->actingAs($this->admin)->get('/admin/users/create')->assertOk()->assertSee($company->name)->assertDontSee('name="password"', false);

        $response = $this->post('/admin/users', ['name' => 'Ana', 'email' => ' Ana@Fisio.test ', 'password' => 'escrita-por-otro', 'role' => 'distributor', 'distributor_id' => $company->id]);
        $user = User::query()->where('email', 'ana@fisio.test')->sole();

        $response->assertRedirect(route('admin.users.edit', $user))->assertSessionHas('status');
        $this->assertSame([$company->id, null, true], [$user->distributor_id, $user->email_verified_at, $user->is_active]);
        $this->assertFalse(Hash::check('escrita-por-otro', $user->password));
        Mail::assertSent(AccountInvitationMail::class, fn (AccountInvitationMail $mail) => $mail->hasTo('ana@fisio.test'));
    }

    public function test_a_new_admin_is_invited_with_a_text_for_the_team(): void
    {
        $this->actingAs($this->admin)
            ->post('/admin/users', ['name' => 'Nuevo Admin', 'email' => 'nuevo@portal.test', 'role' => 'admin', 'distributor_id' => Distributor::factory()->create()->id])
            ->assertSessionHasNoErrors();

        $user = User::query()->where('email', 'nuevo@portal.test')->sole();
        $this->assertTrue($user->isAdmin());
        $this->assertNull($user->distributor_id);

        /** @var AccountInvitationMail $mail */
        $mail = Mail::sent(AccountInvitationMail::class)->sole();
        $mail->assertSeeInHtml('Creamos tu cuenta de administrador')->assertSeeInText('Creamos tu cuenta de administrador')->assertDontSeeInHtml('hacer pedidos');

        $this->post('/logout');
        $this->get($mail->acceptUrl())->assertOk()->assertSee('Tu cuenta de administrador está lista');
    }

    public function test_invalid_accounts_are_not_created(): void
    {
        $taken = $this->client(['email' => 'Ana@Fisio.test']);
        $pending = Distributor::factory()->create(['status' => 'pending_review']);
        $free = Distributor::factory()->create();
        $data = ['name' => 'Ana', 'email' => 'otra@fisio.test', 'role' => 'distributor', 'distributor_id' => $free->id];
        $this->actingAs($this->admin);

        foreach ([
            ['email', ['email' => 'ANA@fisio.test']],
            ['email', ['email' => ['x']]],
            ['distributor_id', ['distributor_id' => '']],
            ['distributor_id', ['distributor_id' => $taken->distributor_id]],
            ['distributor_id', ['distributor_id' => $pending->id]],
            ['distributor_id', ['distributor_id' => 999999]],
            ['role', ['role' => 'jefe']],
        ] as [$field, $change]) {
            $this->post('/admin/users', [...$data, ...$change])->assertSessionHasErrors($field);
        }

        $this->assertSame(2, User::query()->count());
        Mail::assertNothingSent();
    }

    public function test_the_form_can_open_with_a_company_chosen(): void
    {
        $company = Distributor::factory()->create();
        $this->actingAs($this->admin);

        $this->get('/admin/users/create?role=distributor&distributor_id='.$company->id)->assertSee('value="'.$company->id.'" selected', false);
        $this->get('/admin/users/create?role=invalid&distributor_id=999999')->assertOk();
        $this->get('/admin/users/create?role[]=x')->assertOk();
    }

    // ── Edit ────────────────────────────────────────────────────────────────

    public function test_an_account_keeps_its_company_even_if_it_is_not_active(): void
    {
        $user = $this->client([], 'Cerrada SAS', 'suspended');

        $this->actingAs($this->admin)->get(route('admin.users.edit', $user))->assertOk()->assertSee('Cerrada SAS')->assertSee('Ver empresa');
        $this->put(route('admin.users.update', $user), ['name' => 'Otro nombre', 'email' => $user->email, 'role' => 'distributor', 'distributor_id' => $user->distributor_id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.users.edit', $user));

        $this->assertSame('Otro nombre', $user->refresh()->name);
        $this->assertSame('suspended', $user->distributor->status->value);
    }

    public function test_changing_the_email_cancels_the_links_sent_to_the_old_one(): void
    {
        $user = $this->client(['email' => 'viejo@fisio.test']);
        $token = Password::createToken($user);
        AccountInvitationService::broker()->createToken($user);

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), ['name' => $user->name, 'email' => 'nuevo@fisio.test', 'role' => 'distributor', 'distributor_id' => $user->distributor_id])
            ->assertSessionHasNoErrors();

        $this->assertSame('nuevo@fisio.test', $user->refresh()->email);
        $this->assertFalse(Password::tokenExists($user, $token));
        $this->assertSame(0, DB::table('password_reset_tokens')->count() + DB::table('account_invitations')->count());
    }

    public function test_an_account_that_becomes_admin_leaves_its_company(): void
    {
        $user = $this->client();

        $this->actingAs($this->admin)
            ->put(route('admin.users.update', $user), ['name' => $user->name, 'email' => $user->email, 'role' => 'admin', 'distributor_id' => $user->distributor_id])
            ->assertSessionHasNoErrors();

        $this->assertSame([UserRole::Admin, null], [$user->refresh()->role, $user->distributor_id]);
    }

    // ── Access ──────────────────────────────────────────────────────────────

    public function test_a_deactivated_person_leaves_the_portal_and_can_come_back(): void
    {
        $user = $this->client(['remember_token' => 'recordado']);
        Password::createToken($user);

        $this->actingAs($this->admin)->patch(route('admin.users.access', $user), ['is_active' => 0])->assertSessionHas('status');

        $user->refresh();
        $this->assertFalse($user->is_active);
        $this->assertNotSame('recordado', $user->remember_token);
        $this->assertDatabaseCount('password_reset_tokens', 0);

        $this->actingAs($user)->get('/')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasErrors('email');

        $this->actingAs($this->admin)->patch(route('admin.users.access', $user), ['is_active' => 1])->assertSessionHas('status');
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_reactivating_warns_when_the_company_still_blocks_the_access(): void
    {
        $user = $this->client(['is_active' => false], 'Cerrada SAS', 'suspended');

        $this->actingAs($this->admin)->patch(route('admin.users.access', $user), ['is_active' => 1])->assertSessionHas('warning');
    }

    public function test_admins_cannot_remove_their_own_access(): void
    {
        $this->actingAs($this->admin);
        $company = Distributor::factory()->create();

        $this->get(route('admin.users.edit', $this->admin))->assertOk()->assertDontSee('Desactivar cuenta')->assertDontSee('Eliminar cuenta');
        $this->patch(route('admin.users.access', $this->admin), ['is_active' => 0])->assertSessionHas('error');
        $this->delete(route('admin.users.destroy', $this->admin))->assertSessionHas('error');
        $this->put(route('admin.users.update', $this->admin), ['name' => 'Laura', 'email' => $this->admin->email, 'role' => 'distributor', 'distributor_id' => $company->id])
            ->assertSessionHasErrors('role');

        $this->assertSame([UserRole::Admin, true, 'Laura Admin'], [$this->admin->refresh()->role, $this->admin->is_active, $this->admin->name]);
    }

    public function test_another_admin_can_be_deactivated_or_become_a_client(): void
    {
        $other = User::factory()->admin()->create();
        $company = Distributor::factory()->create();
        $this->actingAs($this->admin);

        $this->put(route('admin.users.update', $other), ['name' => 'Otro', 'email' => $other->email, 'role' => 'distributor', 'distributor_id' => $company->id])
            ->assertSessionHasNoErrors();
        $this->assertTrue($other->refresh()->isDistributor());

        $third = User::factory()->admin()->create();
        $this->patch(route('admin.users.access', $third), ['is_active' => 0])->assertSessionHas('status');
        $this->assertFalse($third->refresh()->is_active);
    }

    public function test_only_accounts_without_orders_are_deleted(): void
    {
        $withOrders = $this->client();
        Order::factory()->create(['user_id' => $withOrders->id, 'distributor_id' => $withOrders->distributor_id]);
        $empty = $this->client();
        $this->actingAs($this->admin);

        $this->get(route('admin.users.edit', $withOrders))->assertDontSee('Eliminar cuenta')->assertSee('Desactivar cuenta');
        $this->delete(route('admin.users.destroy', $withOrders))->assertSessionHas('error');
        $this->assertModelExists($withOrders);

        $this->delete(route('admin.users.destroy', $empty))->assertRedirect(route('admin.users.index'));
        $this->assertModelMissing($empty);
        $this->assertModelExists($empty->distributor);
    }

    // ── Links ───────────────────────────────────────────────────────────────

    public function test_confirmed_accounts_get_a_password_link_in_spanish(): void
    {
        Notification::fake();
        $user = $this->client();

        $this->actingAs($this->admin)->post(route('admin.users.link', $user))->assertSessionHas('status');
        $this->post(route('admin.users.link', $user))->assertSessionHas('error');

        Mail::assertNothingSent();
        Notification::assertSentToTimes($user, ResetPassword::class, 1);
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $mail = $notification->toMail($user);
            $mail->assertHasSubject('Cambia tu contraseña | Portal Distribuidores')->assertSeeInHtml('Cambiar mi contraseña')->assertSeeInText('/reset-password/'.$notification->token);

            return $mail->hasTo($user->email);
        });
    }

    public function test_unconfirmed_accounts_get_the_invitation(): void
    {
        $user = $this->client(['email_verified_at' => null]);

        $this->actingAs($this->admin)->post(route('admin.users.link', $user))->assertSessionHas('status');

        Mail::assertSent(AccountInvitationMail::class, 1);
        $this->get(route('admin.users.edit', $user))->assertSee('Enviar otra invitación');
    }

    public function test_no_link_is_sent_to_who_could_not_enter(): void
    {
        Notification::fake();
        $this->actingAs($this->admin);

        foreach ([$this->client(['is_active' => false]), $this->client([], 'Cerrada SAS', 'suspended')] as $user) {
            $this->get(route('admin.users.edit', $user))->assertDontSee('Enviar enlace');
            $this->post(route('admin.users.link', $user))->assertSessionHas('error');
        }

        Notification::assertNothingSent();
        Mail::assertNothingSent();
    }

    public function test_a_link_that_did_not_leave_can_be_tried_again_right_away(): void
    {
        $user = $this->client();
        $this->mock(Dispatcher::class)->shouldReceive('send')->andThrow(new RuntimeException('SMTP'));

        $this->actingAs($this->admin)->post(route('admin.users.link', $user))->assertSessionHas('error');

        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    /** @param  array<string, mixed>  $data */
    private function client(array $data = [], string $company = 'Empresa SAS', string $status = 'active'): User
    {
        return User::factory()->create([
            'distributor_id' => Distributor::factory()->create(['name' => $company, 'status' => $status])->id,
            ...$data,
        ]);
    }
}
