<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Mail\DistributorAccountActivatedMail;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\AuthAccess\Models\DistributorChange;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\OrderStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminCompaniesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CommercialAdvisor $advisor;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->admin = User::factory()->admin()->create(['name' => 'Laura Admin']);
        $this->advisor = CommercialAdvisor::factory()->create(['name' => 'Sebastian']);
        $this->actingAs($this->admin);
    }

    /** @return array<string, array{string}> */
    public static function searches(): array
    {
        return [
            'capitals' => ['FISIOTERAPIA'],
            'accents' => ['bogotá fisioterápia'],
            'nit' => ['900123456'],
            'nit with check digit' => ['900.123.456-8'],
            'part of the nit' => ['123456'],
            'contact' => ['jose perez'],
            'email' => ['compras@fisio'],
            'login email' => ['ENTRA@fisio.test'],
            'phone with spaces' => ['300 123 4567'],
            'phone with country code' => ['+57 3001234567'],
            'city' => ['bogota'],
        ];
    }

    #[DataProvider('searches')]
    public function test_companies_are_found_as_people_type_them(string $term): void
    {
        $company = $this->company([
            'name' => 'Fisioterapia Integral SAS', 'nit' => '900123456', 'contact_name' => 'José Pérez',
            'contact_email' => 'Compras@fisio.test', 'phone' => '300-123-4567', 'city' => 'Bogotá',
        ]);
        User::factory()->create(['distributor_id' => $company->id, 'email' => 'entra@fisio.test']);
        $this->company(['name' => 'Otra Empresa', 'nit' => '800555666', 'contact_name' => 'Ana', 'contact_email' => 'ana@otra.test', 'phone' => '6015550000', 'city' => 'Cali']);

        $this->get(route('admin.distributors.index', ['q' => $term]))->assertOk()
            ->assertViewHas('distributors', fn ($found) => $found->pluck('id')->all() === [$company->id]);
    }

    public function test_wildcards_are_plain_text_in_the_search(): void
    {
        $this->company();

        foreach (['%', '_', '!'] as $term) {
            $this->get(route('admin.distributors.index', ['q' => $term]))->assertViewHas('distributors', fn ($found) => $found->total() === 0);
        }
    }

    public function test_tabs_always_count_every_company(): void
    {
        $this->company();
        $this->company(['commercial_advisor_id' => null]);
        $this->company(['tier' => DistributorTier::Gold]);
        $this->company(['status' => DistributorStatus::Suspended, 'commercial_advisor_id' => null]);
        $this->company(['status' => DistributorStatus::PendingReview, 'commercial_advisor_id' => null]);

        foreach (['', '?tier=oro', '?q=nada', '?status=active&advisor=none&per_page=60'] as $query) {
            $this->get('/admin/distributors'.$query)->assertViewHas('tabs', fn (array $tabs) => array_map(fn ($tab) => $tab['count'], $tabs) === [
                'all' => 5, 'pending' => 1, 'without_advisor' => 1, 'active' => 3, 'suspended' => 1, 'gold' => 1,
            ]);
        }

        $this->get('/admin/distributors?status=active&advisor=none&per_page=60')
            ->assertViewHas('tabs', fn (array $tabs) => $tabs['without_advisor']['current'] && ! $tabs['active']['current']);
    }

    public function test_the_list_does_not_query_once_per_company(): void
    {
        $count = function (): int {
            $queries = 0;
            \DB::listen(function () use (&$queries): void {
                $queries++;
            });
            $this->get('/admin/distributors')->assertOk();

            return $queries;
        };

        $this->company();
        $one = $count();
        Distributor::factory()->count(8)->create(['commercial_advisor_id' => $this->advisor->id]);

        // Both listeners are active the second time; each one counts the same page.
        $this->assertLessThanOrEqual($one, $count());
    }

    public function test_the_advisor_is_changed_from_the_row(): void
    {
        $company = $this->company(['commercial_advisor_id' => null]);

        $this->patchJson(route('admin.distributors.advisor.assign'), ['distributor_ids' => [$company->id], 'assign_advisor_id' => $this->advisor->id])
            ->assertOk()->assertExactJson(['message' => 'Asignada a Sebastian']);

        $this->assertSame($this->advisor->id, $company->fresh()->commercial_advisor_id);
    }

    public function test_one_save_keeps_company_contact_and_tier(): void
    {
        $company = $this->company();

        $this->put(route('admin.distributors.update', $company), [
            'name' => 'Nueva SAS', 'nit' => '900.123.456-8', 'commercial_advisor_id' => $this->advisor->id, 'tier' => 'oro',
            'contact_name' => 'Ana', 'contact_email' => 'ana@nueva.test', 'phone' => '3001234567', 'city' => 'Cali', 'department' => 'Valle del Cauca', 'address' => 'Calle 1',
        ])->assertSessionHasNoErrors()->assertRedirect(route('admin.distributors.edit', $company));

        $company->refresh();
        $this->assertSame(['Nueva SAS', '900123456', 'Ana', 'Cali'], [$company->name, $company->nit, $company->contact_name, $company->city]);
        $this->assertTrue($company->isGold());
        $this->assertSame($this->admin->id, $company->tier_changed_by_id);
        $this->get(route('admin.distributors.edit', $company))->assertSee('https://wa.me/573001234567', false)->assertSee('tel:3001234567', false);
    }

    public function test_a_wrong_nit_is_not_saved(): void
    {
        $company = $this->company(['nit' => '800555666']);

        foreach (['900123456-1', 'abc'] as $nit) {
            $this->put(route('admin.distributors.update', $company), ['name' => 'X', 'nit' => $nit, 'commercial_advisor_id' => $this->advisor->id])
                ->assertSessionHasErrors('nit');
        }

        $this->assertSame('800555666', $company->fresh()->nit);
    }

    public function test_history_tells_who_changed_what(): void
    {
        $other = CommercialAdvisor::factory()->create(['name' => 'Stefania']);
        $company = $this->company(['name' => 'Antes SAS', 'nit' => '900111222']);

        $this->put(route('admin.distributors.update', $company), ['name' => 'Después SAS', 'nit' => '900111333', 'commercial_advisor_id' => $other->id, 'tier' => 'oro', 'city' => 'Cali']);
        $this->patch(route('admin.distributors.status', $company), ['status' => 'suspended', 'suspension_note' => 'Cartera vencida']);

        $this->assertSame([
            ['advisor', 'Sebastian', 'Stefania', null],
            ['name', 'Antes SAS', 'Después SAS', null],
            ['nit', '900111222', '900111333', null],
            ['tier', 'ICM Plata', 'ICM Oro', null],
            ['status', 'Activo', 'Suspendido', 'Cartera vencida'],
        ], DistributorChange::query()->orderBy('id')->get()->map(fn ($change) => [$change->field, $change->previous_value, $change->new_value, $change->note])->all());
        $this->assertSame(['Laura Admin'], DistributorChange::query()->distinct()->pluck('user_name')->all());
        $this->get(route('admin.distributors.edit', $company))->assertSee('Cartera vencida')->assertSee('Laura Admin');
    }

    public function test_suspending_sends_no_mail_and_reactivating_is_not_a_welcome(): void
    {
        $company = $this->company();
        User::factory()->create(['distributor_id' => $company->id]);
        $url = route('admin.distributors.status', $company);

        $this->patch($url, ['status' => 'suspended'])->assertSessionHas('status', 'Empresa suspendida.');
        Mail::assertNothingSent();

        $this->patch($url, ['status' => 'active', 'commercial_advisor_id' => $this->advisor->id])
            ->assertSessionHas('status', 'Empresa activa. Le avisamos al cliente por correo.');
        $this->patch($url, ['status' => 'active']);

        Mail::assertSent(DistributorAccountActivatedMail::class, 1);
        Mail::assertSent(DistributorAccountActivatedMail::class, fn ($mail) => $mail->hasSubject('Tu acceso está activo de nuevo | Portal Distribuidores')
            && str_contains($mail->render(), 'Reactivamos el acceso'));
    }

    public function test_impossible_status_changes_are_refused(): void
    {
        $active = $this->company();
        $rejected = $this->company(['status' => DistributorStatus::Rejected]);

        $this->patch(route('admin.distributors.status', $active), ['status' => 'rejected', 'rejection_reason' => 'x'])->assertSessionHasErrors('status');
        $this->patch(route('admin.distributors.status', $active), ['status' => 'pending_review'])->assertSessionHasErrors('status');
        $this->patch(route('admin.distributors.status', $rejected), ['status' => 'suspended'])->assertSessionHasErrors('status');

        $this->assertTrue($active->fresh()->isActive());
        $this->assertSame(DistributorStatus::Rejected, $rejected->fresh()->status);
        Mail::assertNothingSent();
    }

    public function test_the_company_page_shows_real_figures(): void
    {
        $company = $this->company();

        foreach ([[OrderStatus::Sold, 100000, null], [OrderStatus::Submitted, 50000, null], [OrderStatus::Submitted, 7000, now()], [OrderStatus::Cancelled, 900000, null], [OrderStatus::Delivered, 25000, null]] as [$status, $total, $expired]) {
            Order::factory()->create(['distributor_id' => $company->id, 'status' => $status, 'total_amount' => $total, 'quote_expired_at' => $expired]);
        }

        $this->get(route('admin.distributors.edit', $company))->assertOk()
            ->assertViewHas('ordersTotal', 175000.0)
            ->assertViewHas('ordersCount', 5)
            ->assertViewHas('ordersInProgress', 2)
            ->assertSee('Tiene 2 pedidos en curso')
            ->assertDontSee('Eliminar empresa');
    }

    public function test_back_link_returns_to_the_same_search(): void
    {
        $company = $this->company(['name' => 'Fisio']);

        $this->get(route('admin.distributors.index', ['q' => 'fisio', 'tier' => 'plata']));

        $this->get(route('admin.distributors.edit', $company))->assertSee(e(route('admin.distributors.index', ['q' => 'fisio', 'tier' => 'plata'])), false);
    }

    /** @param  array<string, mixed>  $attributes */
    private function company(array $attributes = []): Distributor
    {
        return Distributor::factory()->create(['status' => DistributorStatus::Active, 'commercial_advisor_id' => $this->advisor->id, ...$attributes]);
    }
}
