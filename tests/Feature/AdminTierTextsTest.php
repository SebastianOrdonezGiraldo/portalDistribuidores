<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminTierTextsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        $this->admin = User::factory()->admin()->create();
    }

    public function test_the_form_starts_with_the_texts_customers_see_today(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.settings.commerce.texts.edit'))
            ->assertOk()
            ->assertSee('value="Precio 2025"', false)
            ->assertSee('Mantienes el precio de 2025 en todo el catálogo');
    }

    public function test_gold_customers_read_the_saved_texts_and_silver_ones_do_not_change(): void
    {
        $silver = DistributorTier::Silver->presentation();

        // Twice: the second time it replaces the first one.
        foreach (['Borrador', 'Precio 2027'] as $label) {
            $this->actingAs($this->admin)
                ->patch(route('admin.settings.commerce.texts.update'), $this->payload(['price_label' => $label]))
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('admin.settings.commerce.texts.edit'));
        }

        $this->assertSame(1, DB::table('tier_texts')->count());
        $this->assertSame($silver, DistributorTier::Silver->presentation());

        Product::factory()->create(['price' => 96_000, 'silver_price' => 101_000, 'stock' => 5, 'is_active' => true]);
        $gold = User::factory()->create(['distributor_id' => Distributor::factory()->gold()->create()->id]);

        $this->actingAs($gold)
            ->get(route('catalog.index'))
            ->assertOk()
            ->assertSee('Precio 2027')
            ->assertSee('Vigente hasta marzo')
            ->assertSee('2 beneficios incluidos')
            ->assertSee('Envío &lt;b&gt;gratis&lt;/b&gt;', false)
            ->assertSee('Gracias por comprar con nosotros.')
            ->assertDontSee('2025');
    }

    public function test_invalid_texts_are_rejected(): void
    {
        $this->actingAs($this->admin)
            ->patch(route('admin.settings.commerce.texts.update'), $this->payload(['price_label' => '', 'benefits' => " \n "]))
            ->assertSessionHasErrors(['price_label', 'benefits_list']);

        $this->patch(route('admin.settings.commerce.texts.update'), $this->payload([
            'price_label' => str_repeat('a', 41),
            'benefits' => implode("\n", array_fill(0, 9, 'Beneficio')),
        ]))->assertSessionHasErrors(['price_label', 'benefits_list']);

        $this->patch(route('admin.settings.commerce.texts.update'), $this->payload(['benefits' => str_repeat('a', 121)]))
            ->assertSessionHasErrors('benefits_list.0');

        $this->assertSame(0, DB::table('tier_texts')->count());
    }

    public function test_distributors_cannot_change_them(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('admin.settings.commerce.texts.edit'))->assertForbidden();
        $this->patch(route('admin.settings.commerce.texts.update'), $this->payload())->assertForbidden();
    }

    /**
     * @param  array<string, string>  $overrides
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'price_label' => 'Precio 2027',
            'price_note' => 'Vigente hasta marzo',
            'benefits_intro' => 'Gracias por comprar con nosotros.',
            'benefits' => "Envío <b>gratis</b>\n\n  Asesoría   directa \n",
        ], $overrides);
    }
}
