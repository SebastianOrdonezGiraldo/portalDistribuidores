<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Catalog\Models\Product;
use App\Modules\Categories\Models\Category;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminCategoriesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_admins_manage_categories(): void
    {
        $category = $this->category('Electroterapia');

        $this->get('/admin/categories')->assertRedirect('/login');

        $this->actingAs(User::factory()->create());
        $this->get('/admin/categories')->assertForbidden();
        $this->patch(route('admin.categories.move', $category), ['direction' => 'up'])->assertForbidden();
        $this->patch(route('admin.categories.status', $category), ['is_active' => 0])->assertForbidden();
        $this->assertTrue($category->refresh()->is_active);
    }

    // ── List ────────────────────────────────────────────────────────────────

    public function test_search_ignores_capitals_and_accents_and_finds_synonyms(): void
    {
        $this->category('Ejercicio terapéutico');
        $fascial = $this->category('Liberación fascial');
        $fascial->synonyms()->createMany([['term' => 'rascadores musculares'], ['term' => 'ganchos']]);

        $this->assertListed(['Ejercicio terapéutico'], ['q' => 'TERAPEUTICO']);
        $this->assertListed(['Liberación fascial'], ['q' => 'fascial Rascadores']);
        $this->assertListed([], ['q' => 'fascial ejercicio']);
        $this->assertListed([], ['q' => '%']);
    }

    public function test_tabs_tell_what_buyers_see(): void
    {
        $hidden = $this->category('Oculta', ['is_active' => false]);
        $child = $this->category('Hija', ['parent_id' => $hidden->id]);
        $visible = $this->category('Visible', ['sort_order' => 2]);
        Product::factory()->create(['category_id' => $visible->id]);
        Product::factory()->create(['category_id' => $child->id]);

        $this->assertListed(['Oculta', 'Hija', 'Visible']);
        $this->assertListed(['Visible'], ['show' => 'visible']);
        $this->assertListed(['Oculta', 'Hija'], ['show' => 'hidden'])->assertSee('Oculta con Oculta')->assertDontSee('data-category-move', false);
        $this->assertListed([], ['show' => 'empty'])
            ->assertViewHas('tabs', ['all' => 3, 'visible' => 1, 'hidden' => 2, 'empty' => 0]);
    }

    // ── Save ────────────────────────────────────────────────────────────────

    public function test_saving_never_changes_whether_the_category_is_visible(): void
    {
        foreach ([true, false] as $isActive) {
            $category = $this->category($isActive ? 'Visible' : 'Oculta', ['is_active' => $isActive]);

            $this->submitEditForm($category, ['name' => $category->name.' nueva'])->assertRedirect(route('admin.categories.edit', $category));

            $this->assertSame($isActive, $category->refresh()->is_active);
            $this->assertStringEndsWith(' nueva', $category->name);
        }
    }

    public function test_the_edit_page_has_no_form_inside_another(): void
    {
        $html = (string) $this->actingAs($this->admin)->get(route('admin.categories.edit', $this->category('Vacía')))->assertOk()->getContent();
        $open = 0;

        preg_match_all('/<(\/?)form\b/', $html, $tags);

        foreach ($tags[1] as $slash) {
            $open += $slash === '' ? 1 : -1;
            $this->assertContains($open, [0, 1]);
        }
    }

    public function test_a_new_category_goes_last_and_gets_its_own_slug(): void
    {
        $this->category('Primera', ['sort_order' => 7, 'slug' => 'camillas']);

        $this->actingAs($this->admin)
            ->post('/admin/categories', ['name' => ' Camillas ', 'parent_id' => '', 'is_active' => '1', 'synonyms' => "Mesas de Masaje, mesas  de masaje.\nCamas; "])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHasNoErrors();

        $category = Category::query()->where('name', 'Camillas')->sole();
        $this->assertSame(['camillas-2', 8, null, true], [$category->slug, $category->sort_order, $category->parent_id, $category->is_active]);
        $this->assertSame(['mesas de masaje', 'camas'], $category->synonyms()->orderBy('id')->pluck('term')->all());
    }

    public function test_invalid_categories_are_not_saved(): void
    {
        $parent = $this->category('Terapia Física');
        $child = $this->category('Hija', ['parent_id' => $parent->id]);
        $this->actingAs($this->admin);

        foreach ([
            ['name', ['name' => 'terapia fisica']],
            ['name', ['name' => '']],
            ['name', ['name' => ['x']]],
            ['parent_id', ['parent_id' => 9999]],
            ['parent_id', ['parent_id' => ['x']]],
            ['synonyms', ['synonyms' => 'uno, '.str_repeat('x', 121)]],
        ] as [$field, $change]) {
            $this->post('/admin/categories', ['name' => 'Nueva', ...$change])->assertSessionHasErrors($field);
        }

        foreach ([$parent->id, $child->id] as $inside) {
            $this->put(route('admin.categories.update', $parent), ['name' => $parent->name, 'parent_id' => $inside])->assertSessionHasErrors('parent_id');
        }

        $this->assertSame(2, Category::query()->count());
        $this->assertNull($parent->refresh()->parent_id);
    }

    public function test_an_old_repeated_name_does_not_block_other_changes(): void
    {
        $this->category('Accesorios');
        $repeated = $this->category('accesorios', ['slug' => 'accesorios-2']);

        $this->submitEditForm($repeated, ['synonyms' => 'repuestos'])->assertSessionHasNoErrors();

        $this->assertSame(['repuestos'], $repeated->synonyms()->pluck('term')->all());
    }

    public function test_changing_the_place_sends_it_to_the_end_and_keeps_the_slug(): void
    {
        $parent = $this->category('Padre', ['sort_order' => 1]);
        $this->category('Hija', ['parent_id' => $parent->id, 'sort_order' => 4]);
        $moved = $this->category('Suelta', ['sort_order' => 2, 'slug' => 'suelta']);

        $this->submitEditForm($moved, ['name' => 'Otra', 'parent_id' => $parent->id])->assertSessionHasNoErrors();

        $this->assertSame([$parent->id, 5, 'suelta'], [$moved->refresh()->parent_id, $moved->sort_order, $moved->slug]);
    }

    // ── Order ───────────────────────────────────────────────────────────────

    public function test_arrows_move_a_category_among_its_siblings(): void
    {
        // Repeated numbers, as in the real data.
        $a = $this->category('A', ['sort_order' => 1]);
        $this->category('B', ['sort_order' => 1]);
        $c = $this->category('C', ['sort_order' => 3]);
        $child = $this->category('Hija de A', ['parent_id' => $a->id, 'sort_order' => 9]);
        $this->actingAs($this->admin);

        $this->patchJson(route('admin.categories.move', $c), ['direction' => 'up'])->assertExactJson(['position' => 2, 'total' => 3]);
        $this->assertListed(['A', 'Hija de A', 'C', 'B']);

        $this->patch(route('admin.categories.move', $a), ['direction' => 'last'])->assertSessionHas('status', 'A quedó en el lugar 3 de 3.');
        $this->assertListed(['C', 'B', 'A', 'Hija de A']);

        $this->patchJson(route('admin.categories.move', $a), ['direction' => 'down'])->assertExactJson(['position' => 3, 'total' => 3]);
        $this->patchJson(route('admin.categories.move', $a), ['direction' => 'first']);
        $this->assertListed(['A', 'Hija de A', 'C', 'B']);

        $this->patchJson(route('admin.categories.move', $a), ['direction' => 'left'])->assertUnprocessable();
        $this->assertSame(9, $child->refresh()->sort_order);
    }

    public function test_the_store_menu_follows_the_new_order_at_once(): void
    {
        $this->category('Primera', ['sort_order' => 1]);
        $second = $this->category('Segunda', ['sort_order' => 2]);

        $this->get('/')->assertViewHas('categories', fn ($tree) => $tree->pluck('name')->all() === ['Primera', 'Segunda']);
        $this->actingAs($this->admin)->patchJson(route('admin.categories.move', $second), ['direction' => 'first'])->assertOk();
        $this->get('/')->assertViewHas('categories', fn ($tree) => $tree->pluck('name')->all() === ['Segunda', 'Primera']);
    }

    // ── Visibility ──────────────────────────────────────────────────────────

    public function test_hiding_takes_the_subcategories_out_of_the_menu_but_products_stay_on_sale(): void
    {
        $parent = $this->category('Terapia manual');
        $child = $this->category('Rodillos', ['parent_id' => $parent->id]);
        $product = Product::factory()->create(['name' => 'Rodillo liso', 'category_id' => $child->id]);
        $this->actingAs($this->admin);

        $this->get('/')->assertDontSee('Sin categorías destacadas');
        $this->patch(route('admin.categories.status', $parent), ['is_active' => 0])->assertSessionHas('status');

        $this->get('/')->assertSee('Rodillo liso')
            ->assertViewHas('categories', fn ($tree) => $tree->isEmpty())
            ->assertSee('Sin categorías destacadas');

        $this->patch(route('admin.categories.status', $child), ['is_active' => 0]);
        $this->patch(route('admin.categories.status', $child), ['is_active' => 1])->assertSessionHas('warning');
        $this->patch(route('admin.categories.status', $parent), ['is_active' => 1])->assertSessionHas('status');
        $this->get('/')->assertViewHas('categories', fn ($tree) => $tree->sole()->children->sole()->is($child));
        $this->assertTrue($product->refresh()->is_active);
    }

    public function test_a_product_keeps_its_hidden_category_when_edited(): void
    {
        $hidden = $this->category('Oculta', ['is_active' => false]);
        $other = $this->category('Otra oculta', ['is_active' => false]);
        $product = Product::factory()->create(['category_id' => $hidden->id]);

        $this->actingAs($this->admin)->get(route('admin.products.edit', $product))
            ->assertSee('<option value="'.$hidden->id.'" selected>Oculta (oculta)</option>', false)
            ->assertDontSee('<option value="'.$other->id.'"', false);
        $this->get(route('admin.products.create'))->assertDontSee('<option value="'.$hidden->id.'"', false);
        $this->get(route('admin.products.index', ['category_id' => $hidden->id]))->assertSee('Oculta (oculta)')->assertSee($product->name);
    }

    // ── Delete ──────────────────────────────────────────────────────────────

    public function test_only_empty_categories_are_deleted(): void
    {
        $parent = $this->category('Padre');
        $child = $this->category('Hija', ['parent_id' => $parent->id]);
        Product::factory()->count(2)->create(['category_id' => $child->id]);
        $empty = $this->category('Vacía');
        $empty->synonyms()->create(['term' => 'nada']);
        $this->actingAs($this->admin);

        $this->get(route('admin.categories.edit', $child))->assertDontSee('Eliminar categoría')->assertSee('Ver sus 2 productos');
        $this->delete(route('admin.categories.destroy', $parent))->assertSessionHas('error', fn (string $error) => str_contains($error, '1 subcategoría.'));
        $this->delete(route('admin.categories.destroy', $child))->assertSessionHas('error', fn (string $error) => str_contains($error, '2 productos.'));
        $this->assertModelExists($parent);
        $this->assertModelExists($child);

        $this->get(route('admin.categories.edit', $empty))->assertSee('Eliminar categoría');
        $this->delete(route('admin.categories.destroy', $empty))->assertRedirect(route('admin.categories.index'));
        $this->assertModelMissing($empty);
        $this->assertDatabaseCount('category_synonyms', 0);
    }

    /** @param  array<string, mixed>  $data */
    private function category(string $name, array $data = []): Category
    {
        return Category::factory()->create(['name' => $name, 'sort_order' => 1, ...$data]);
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, string>  $query
     */
    private function assertListed(array $names, array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('admin.categories.index', $query))
            ->assertOk()
            ->assertViewHas('categories', fn ($categories) => $categories->pluck('name')->all() === $names);
    }

    /**
     * Sends what a browser would: every field of the page's save form, with the given changes.
     *
     * @param  array<string, mixed>  $changes
     */
    private function submitEditForm(Category $category, array $changes): TestResponse
    {
        $page = new \DOMDocument;
        @$page->loadHTML('<?xml encoding="UTF-8">'.$this->actingAs($this->admin)->get(route('admin.categories.edit', $category))->assertOk()->getContent());
        $fields = [];

        foreach ((new \DOMXPath($page))->query('//form[@data-unsaved-guard]//*[self::input or self::textarea or self::select]') as $field) {
            $selected = (new \DOMXPath($page))->query('.//option[@selected]', $field)->item(0);
            $fields[$field->getAttribute('name')] = match ($field->nodeName) {
                'textarea' => trim($field->textContent),
                'select' => $selected?->getAttribute('value') ?? '',
                default => $field->getAttribute('value'),
            };
        }

        $this->assertArrayNotHasKey('is_active', $fields);

        return $this->post(route('admin.categories.update', $category), [...$fields, ...$changes]);
    }
}
