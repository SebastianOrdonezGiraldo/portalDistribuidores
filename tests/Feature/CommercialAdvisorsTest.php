<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Models\CommercePricingRule;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Shared\Enums\DistributorStatus;
use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommercialAdvisorsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_admin_creates_and_edits_advisors_without_versioning_pricing(): void
    {
        $pricingCount = CommercePricingRule::query()->count();

        $this->actingAs($this->admin)
            ->post(route('admin.settings.commerce.advisors.store'), $this->payload())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('admin.settings.commerce.advisors.index'));

        $advisor = CommercialAdvisor::query()->sole();
        $this->assertSame('573117479607', $advisor->whatsapp);
        $this->assertTrue($advisor->is_active);

        $this->patch(route('admin.settings.commerce.advisors.update', $advisor), $this->payload(['name' => 'Carolina Ruiz']))
            ->assertSessionHasNoErrors();

        $this->assertSame('Carolina Ruiz', $advisor->fresh()->name);
        $this->assertSame($pricingCount, CommercePricingRule::query()->count());

        $this->get(route('admin.settings.commerce.advisors.index'))
            ->assertOk()
            ->assertSee('+57 311 747 9607')
            ->assertSee('Avisos solo por correo')
            ->assertSee('Carolina Ruiz')
            ->assertSee('Crear asesor');
    }

    public function test_invalid_data_is_rejected_in_the_form_that_was_sent(): void
    {
        $advisor = CommercialAdvisor::factory()->create(['whatsapp' => '573001112233']);

        $this->actingAs($this->admin)
            ->post(route('admin.settings.commerce.advisors.store'), $this->payload([
                'email' => 'not-an-email',
                'whatsapp' => '300 111 2233',
            ]))
            ->assertSessionHasErrorsIn('advisor_new', ['email', 'whatsapp']);

        $this->patch(route('admin.settings.commerce.advisors.update', $advisor), $this->payload(['whatsapp' => 'not a phone']))
            ->assertSessionHasErrorsIn('advisor_'.$advisor->id, ['whatsapp']);

        $this->assertSame(1, CommercialAdvisor::query()->count());
    }

    public function test_distributors_cannot_manage_advisors_or_assignments(): void
    {
        $advisor = CommercialAdvisor::factory()->create();
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.settings.commerce.advisors.index'))->assertForbidden();
        $this->post(route('admin.settings.commerce.advisors.store'), $this->payload())->assertForbidden();
        $this->patch(route('admin.settings.commerce.advisors.active', $advisor), ['is_active' => 0])->assertForbidden();
        $this->patch(route('admin.distributors.advisor.assign'), [
            'distributor_ids' => [$user->distributor_id],
            'assign_advisor_id' => $advisor->id,
        ])->assertForbidden();
    }

    public function test_advisor_with_active_clients_cannot_be_deactivated(): void
    {
        $advisor = CommercialAdvisor::factory()->create();
        $distributor = Distributor::factory()->create(['commercial_advisor_id' => $advisor->id]);

        $this->actingAs($this->admin)
            ->patch(route('admin.settings.commerce.advisors.active', $advisor), ['is_active' => 0])
            ->assertRedirect(route('admin.distributors.index', ['advisor' => $advisor->id]))
            ->assertSessionHas('error');
        $this->assertTrue($advisor->fresh()->is_active);

        $distributor->update(['status' => DistributorStatus::Suspended]);

        $this->patch(route('admin.settings.commerce.advisors.active', $advisor), ['is_active' => 0]);
        $this->assertFalse($advisor->fresh()->is_active);
    }

    public function test_the_list_tells_who_has_clients_and_which_companies_have_no_advisor(): void
    {
        $busy = CommercialAdvisor::factory()->create();
        $free = CommercialAdvisor::factory()->create();
        Distributor::factory()->create(['commercial_advisor_id' => $busy->id]);
        Distributor::factory()->count(2)->create(['commercial_advisor_id' => null]);

        $this->actingAs($this->admin)
            ->get(route('admin.settings.commerce.advisors.index'))
            ->assertOk()
            ->assertSee('2 empresas activas no tienen asesor.')
            ->assertSee('1 empresa activa')
            ->assertDontSee(route('admin.settings.commerce.advisors.active', $busy))
            ->assertSee(route('admin.settings.commerce.advisors.active', $free));
    }

    public function test_active_company_requires_an_active_advisor(): void
    {
        $inactive = CommercialAdvisor::factory()->inactive()->create();

        $this->actingAs($this->admin);

        $this->post(route('admin.distributors.store'), ['name' => 'Sin asesor', 'status' => 'active'])
            ->assertSessionHasErrors('commercial_advisor_id');
        $this->post(route('admin.distributors.store'), ['name' => 'Inactivo', 'status' => 'active', 'commercial_advisor_id' => $inactive->id])
            ->assertSessionHasErrors('commercial_advisor_id');
        $this->post(route('admin.distributors.store'), ['name' => 'En revisión', 'status' => 'pending_review'])
            ->assertSessionHasNoErrors();

        $pending = Distributor::query()->where('name', 'En revisión')->sole();

        $this->patch(route('admin.distributors.status', $pending), ['status' => 'active'])
            ->assertRedirect(route('admin.distributors.edit', $pending))
            ->assertSessionHasErrors('commercial_advisor_id');
        $this->assertSame(DistributorStatus::PendingReview, $pending->fresh()->status);

        $pending->update(['commercial_advisor_id' => CommercialAdvisor::factory()->create()->id]);

        $this->patch(route('admin.distributors.status', $pending), ['status' => 'active']);
        $this->assertTrue($pending->fresh()->isActive());
    }

    public function test_several_companies_can_be_reassigned_at_once_regardless_of_tier(): void
    {
        $from = CommercialAdvisor::factory()->create();
        $to = CommercialAdvisor::factory()->create(['name' => 'Sebastian']);
        $gold = Distributor::factory()->gold()->create(['commercial_advisor_id' => $from->id]);
        $silver = Distributor::factory()->silver()->create();
        $untouched = Distributor::factory()->create(['commercial_advisor_id' => $from->id]);

        $this->actingAs($this->admin)
            ->patch(route('admin.distributors.advisor.assign'), [
                'distributor_ids' => [$gold->id, $silver->id],
                'assign_advisor_id' => $to->id,
            ])
            ->assertSessionHas('status', '2 empresas asignadas a Sebastian.');

        $this->assertSame($to->id, $gold->fresh()->commercial_advisor_id);
        $this->assertSame($to->id, $silver->fresh()->commercial_advisor_id);
        $this->assertSame($from->id, $untouched->fresh()->commercial_advisor_id);
    }

    public function test_companies_can_be_filtered_by_advisor(): void
    {
        $advisor = CommercialAdvisor::factory()->create();
        Distributor::factory()->create(['name' => 'Empresa Atendida', 'commercial_advisor_id' => $advisor->id]);
        Distributor::factory()->create(['name' => 'Empresa Huérfana']);

        $this->actingAs($this->admin);

        $this->get(route('admin.distributors.index', ['advisor' => $advisor->id]))
            ->assertOk()->assertSee('Empresa Atendida')->assertDontSee('Empresa Huérfana');
        $this->get(route('admin.distributors.index', ['advisor' => 'none']))
            ->assertOk()->assertSee('Empresa Huérfana')->assertDontSee('Empresa Atendida');
    }

    public function test_changing_the_tier_keeps_the_advisor(): void
    {
        $advisor = CommercialAdvisor::factory()->create();
        $distributor = Distributor::factory()->silver()->create(['commercial_advisor_id' => $advisor->id]);

        $this->actingAs($this->admin)
            ->patch(route('admin.distributors.tier.update', $distributor), ['tier' => 'oro']);

        $this->assertSame(DistributorTier::Gold, $distributor->fresh()->tier);
        $this->assertSame($advisor->id, $distributor->fresh()->commercial_advisor_id);
    }

    public function test_migration_gives_each_company_the_advisor_its_tier_had(): void
    {
        $migration = require database_path('migrations/2026_12_18_000001_create_commercial_advisors_table.php');
        $this->assertInstanceOf(Migration::class, $migration);
        $migration->down();

        $gold = Distributor::factory()->gold()->create();
        $silver = Distributor::factory()->silver()->create();

        foreach (['oro' => ['Stefania', '573117479607'], 'plata' => ['Sebastian', '573212591209']] as $tier => [$name, $whatsapp]) {
            DB::table('commerce_tier_advisors')->insert([
                'tier' => $tier,
                'advisor_name' => $name,
                'advisor_email' => strtolower($name).'@example.test',
                'advisor_whatsapp' => $whatsapp,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $migration->up();

        $this->assertSame('Stefania', $gold->fresh()->commercialAdvisor->name);
        $this->assertSame('Sebastian', $silver->fresh()->commercialAdvisor->name);
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Carolina',
            'email' => 'Carolina@Example.test',
            'whatsapp' => '+57 311 747 9607',
            ...$overrides,
        ];
    }
}
