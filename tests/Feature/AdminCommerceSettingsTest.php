<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\CommercePricingRule;
use App\Modules\Orders\Pricing\CommercePricingRulesService;
use App\Modules\Orders\Services\Cart\CartService;
use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminCommerceSettingsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function commercePayload(array $overrides = []): array
    {
        return array_merge([
            'silver_markup_percent' => '5.00',
            'silver_rounding_multiple' => 1000,
            'silver_min_order_amount' => 1_000_000,
            'gold_min_order_amount' => 1_000_000,
            'gold_pricing_threshold_amount' => 1_000_000,
            'gold_pricing_threshold_basis' => 'gold_candidate',
        ], $overrides);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_admin_can_view_commerce_settings_page(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.settings.commerce.edit'))
            ->assertOk()
            ->assertSee('Reglas comerciales')
            ->assertSee('Los precios se cambian en cada producto')
            ->assertSee('Historial');
    }

    public function test_distributor_receives_forbidden(): void
    {
        $distributor = Distributor::factory()->create();
        $user = User::factory()->create(['distributor_id' => $distributor->id]);

        $this->actingAs($user)
            ->get(route('admin.settings.commerce.edit'))
            ->assertForbidden();
    }

    public function test_page_shows_current_rule_and_history(): void
    {
        $admin = User::factory()->admin()->create();
        app(CommercePricingRulesService::class)->publish(650, 500, $admin);

        $this->actingAs($admin)
            ->get(route('admin.settings.commerce.edit'))
            ->assertOk()
            ->assertSee('Vigente')
            ->assertSee($admin->name);
    }

    public function test_admin_can_save_six_percent(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.commerce.edit'))
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '6.00',
            ]))
            ->assertRedirect(route('admin.settings.commerce.edit'))
            ->assertSessionHas('status');

        $latest = CommercePricingRule::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(600, $latest->silver_markup_basis_points);
        $this->assertSame(1000, $latest->silver_rounding_multiple);
        $this->assertSame($admin->id, $latest->created_by_id);
    }

    public function test_saving_six_percent_updates_silver_catalog_price(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::factory()->silver()->create();
        $user = User::factory()->create(['distributor_id' => $distributor->id]);
        Product::factory()->create([
            'name' => 'Producto prueba reglas',
            'price' => 96000,
            'silver_price' => 103333,
            'stock' => 10,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '6.00',
            ]))
            ->assertRedirect(route('admin.settings.commerce.edit'));

        $this->actingAs($user)
            ->get(route('catalog.index', ['term' => 'Producto prueba reglas']))
            ->assertOk()
            ->assertSee('$103.333', false);

        $goldDistributor = Distributor::factory()->gold()->create();
        $goldUser = User::factory()->create(['distributor_id' => $goldDistributor->id]);

        $this->actingAs($goldUser)
            ->get(route('catalog.index', ['term' => 'Producto prueba reglas']))
            ->assertOk()
            ->assertSee('$96.000', false);
    }

    public function test_admin_can_save_five_percent(): void
    {
        $admin = User::factory()->admin()->create();
        DB::table('commerce_pricing_rules')->delete();

        $this->actingAs($admin)
            ->from(route('admin.settings.commerce.edit'))
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '5',
            ]))
            ->assertRedirect(route('admin.settings.commerce.edit'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('commerce_pricing_rules', [
            'silver_markup_basis_points' => 500,
            'silver_rounding_multiple' => 1000,
            'created_by_id' => $admin->id,
        ]);
    }

    public function test_admin_can_save_six_point_fifty_with_comma(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '6,50',
                'silver_rounding_multiple' => 500,
            ]))
            ->assertRedirect(route('admin.settings.commerce.edit'));

        $latest = CommercePricingRule::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(650, $latest->silver_markup_basis_points);
        $this->assertSame(500, $latest->silver_rounding_multiple);
    }

    public function test_rejects_negative_percent(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.commerce.edit'))
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '-1',
            ]))
            ->assertRedirect(route('admin.settings.commerce.edit'))
            ->assertSessionHasErrors('silver_markup_percent');
    }

    public function test_rejects_percent_over_100(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.commerce.edit'))
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '101',
            ]))
            ->assertSessionHasErrors('silver_markup_percent');
    }

    public function test_rejects_more_than_two_decimals(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.commerce.edit'))
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '5.125',
            ]))
            ->assertSessionHasErrors('silver_markup_percent');
    }

    public function test_rejects_rounding_outside_options(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->from(route('admin.settings.commerce.edit'))
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_markup_percent' => '5',
                'silver_rounding_multiple' => 250,
            ]))
            ->assertSessionHasErrors('silver_rounding_multiple');
    }

    public function test_no_new_version_when_unchanged(): void
    {
        $admin = User::factory()->admin()->create();
        $before = CommercePricingRule::query()->count();

        $this->actingAs($admin)
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload())
            ->assertRedirect(route('admin.settings.commerce.edit'))
            ->assertSessionHas('status');

        $this->assertSame($before, CommercePricingRule::query()->count());
    }

    public function test_admin_can_save_minimum_order_and_gold_threshold_rules(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload([
                'silver_min_order_enabled' => '1',
                'silver_min_order_amount' => 500_000,
                'gold_min_order_enabled' => '1',
                'gold_min_order_amount' => 800_000,
                'gold_pricing_threshold_enabled' => '1',
                'gold_pricing_threshold_amount' => 1_000_000,
                'gold_pricing_threshold_basis' => 'silver_candidate',
            ]))
            ->assertRedirect(route('admin.settings.commerce.edit'));

        $latest = CommercePricingRule::query()->orderByDesc('id')->firstOrFail();
        $this->assertTrue($latest->silver_min_order_enabled);
        $this->assertSame(500_000, $latest->silver_min_order_amount);
        $this->assertTrue($latest->gold_min_order_enabled);
        $this->assertSame(800_000, $latest->gold_min_order_amount);
        $this->assertTrue($latest->gold_pricing_threshold_enabled);
        $this->assertSame(1_000_000, $latest->gold_pricing_threshold_amount);
        $this->assertSame('silver_candidate', $latest->gold_pricing_threshold_basis);
    }

    public function test_amounts_accept_thousands_separators_and_have_a_limit(): void
    {
        $admin = User::factory()->admin()->create();
        $before = CommercePricingRule::query()->count();

        $this->actingAs($admin)
            ->patch(route('admin.settings.commerce.update'), $this->commercePayload(['silver_min_order_amount' => '100.000.001']))
            ->assertSessionHasErrors(['silver_min_order_amount' => 'El pedido mínimo Plata no puede superar $100.000.000.']);

        foreach (['', 'mil', '800.000,50', '99999999999'] as $invalid) {
            $this->patch(route('admin.settings.commerce.update'), $this->commercePayload(['gold_min_order_amount' => $invalid]))
                ->assertSessionHasErrors('gold_min_order_amount');
        }

        $this->assertSame($before, CommercePricingRule::query()->count());

        $this->patch(route('admin.settings.commerce.update'), $this->commercePayload([
            'silver_min_order_enabled' => '1',
            'silver_min_order_amount' => '$850.000',
        ]))->assertSessionHasNoErrors();

        $this->assertSame(850_000, CommercePricingRule::query()->latest('id')->firstOrFail()->silver_min_order_amount);
    }

    public function test_history_says_what_changed_and_a_past_version_can_be_used_again(): void
    {
        $admin = User::factory()->admin()->create();
        $service = app(CommercePricingRulesService::class);
        $rules = ['silverMarkupBasisPoints' => 500, 'silverRoundingMultiple' => 1000, 'actor' => $admin, 'silverMinOrderEnabled' => true, 'goldMinOrderEnabled' => false];
        $old = $service->publish(...$rules, silverMinOrderAmount: 700_000)->rule;
        $service->publish(...[...$rules, 'goldMinOrderEnabled' => true], silverMinOrderAmount: 900_000, goldMinOrderAmount: 400_000);

        $page = $this->actingAs($admin)->get(route('admin.settings.commerce.edit'))->assertOk();
        $page->assertSeeInOrder(['Vigente', 'Volver a usar']);
        $text = preg_replace('/\s+/', ' ', strip_tags((string) $page->getContent()));
        $this->assertStringContainsString('Pedido mínimo Plata: $700.000 → $900.000', $text);
        $this->assertStringContainsString('Pedido mínimo Oro: sin mínimo → $400.000', $text);

        preg_match_all('/<li[^>]*data-commerce-version>.*?<\/li>/s', (string) $page->getContent(), $versions);
        $this->assertStringNotContainsString('<form', $versions[0][0]);
        $this->assertStringContainsString('Pedido mínimo Plata: $900.000 → $700.000', $versions[0][1]);
        preg_match_all('/<input type="hidden" name="(\w+)" value="([^"]*)">/', $versions[0][1], $fields);

        $this->patch(route('admin.settings.commerce.update'), array_combine($fields[1], $fields[2]))->assertSessionHasNoErrors();

        $latest = CommercePricingRule::query()->latest('id')->firstOrFail();
        $this->assertNotSame($old->id, $latest->id);
        $this->assertSame(700_000, $latest->silver_min_order_amount);
        $this->assertFalse($latest->gold_min_order_enabled);
    }

    public function test_admin_sidebar_shows_commerce_rules_link(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Reglas comerciales')
            ->assertSee(route('admin.settings.commerce.edit'), false);
    }

    public function test_distributor_sidebar_does_not_show_commerce_rules(): void
    {
        $distributor = Distributor::factory()->create();
        $user = User::factory()->create(['distributor_id' => $distributor->id]);

        $this->actingAs($user)
            ->get('/empresa')
            ->assertOk()
            ->assertDontSee('Reglas comerciales');
    }

    public function test_publishing_seven_percent_does_not_change_manual_silver_cart(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::factory()->silver()->create();
        $user = User::factory()->create(['distributor_id' => $distributor->id]);
        $product = Product::factory()->create(['price' => 100000, 'stock' => 10, 'is_active' => true]);

        $this->actingAs($user);
        app(CartService::class)->add($product, 1);
        $this->assertSame(105000.0, app(CartService::class)->items()->firstOrFail()['unit_price']);

        app(CommercePricingRulesService::class)->publish(700, 1000, $admin);

        $this->actingAs($user->fresh());
        $this->assertSame(105000.0, app(CartService::class)->items()->firstOrFail()['unit_price']);
    }

    public function test_gold_cart_keeps_base_after_rule_change(): void
    {
        $admin = User::factory()->admin()->create();
        $distributor = Distributor::factory()->gold()->create();
        $user = User::factory()->create(['distributor_id' => $distributor->id]);
        $product = Product::factory()->create(['price' => 100000, 'stock' => 10, 'is_active' => true]);

        $this->actingAs($user);
        app(CartService::class)->add($product, 1);

        app(CommercePricingRulesService::class)->publish(700, 1000, $admin);

        $this->actingAs($user->fresh());
        $line = app(CartService::class)->items()->firstOrFail();
        $this->assertSame(DistributorTier::Gold, $line['tier']);
        $this->assertSame(100000.0, $line['unit_price']);
        $this->assertSame(105000.0, $line['silver_unit_price']);
    }
}
