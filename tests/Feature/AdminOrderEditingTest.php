<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Queries\OrderEditCatalogOptionsQuery;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** What was quoted keeps its price, and what was paid keeps its products. */
class AdminOrderEditingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Product $product;

    private Order $order;

    private OrderItem $item;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->product = Product::factory()->create(['price' => 100000, 'silver_price' => 105000, 'stock' => 50, 'is_active' => true]);
        $this->order = Order::factory()->forDistributor(Distributor::factory()->silver()->create())->create([
            'status' => OrderStatus::Rejected,
            'distributor_tier_snapshot' => DistributorTier::Silver,
            'total_amount' => 210000,
        ]);
        $this->item = OrderItem::factory()->create([
            'order_id' => $this->order->id,
            'product_id' => $this->product->id,
            'qty' => 2,
            'price_each' => 105000,
            'base_unit_price' => 100000,
            'silver_unit_price' => 105000,
            'subtotal' => 210000,
        ]);
    }

    public function test_quoted_products_keep_their_price_when_the_catalog_changes(): void
    {
        $this->product->update(['price' => 200000, 'silver_price' => 210000]);

        $this->update(['items' => [$this->line(qty: 2)]])->assertSessionHasNoErrors();

        $this->assertSame('210000.00', $this->order->refresh()->total_amount);
        $this->assertDatabaseHas('order_items', ['order_id' => $this->order->id, 'qty' => 2, 'price_each' => 105000, 'silver_unit_price' => 105000]);
        $this->assertSame('Cotización actualizada por administrador.', $this->order->statusHistory()->latest('id')->value('note'));
    }

    public function test_added_products_take_todays_price_and_the_history_says_how_the_total_changed(): void
    {
        $this->product->update(['price' => 200000, 'silver_price' => 210000]);
        $added = Product::factory()->create(['price' => 9000, 'silver_price' => 10000, 'stock' => 5, 'is_active' => true]);

        $this->update([
            'items' => [$this->line(qty: 3)],
            'new_items' => [['catalog_ref' => 'p:'.$added->id, 'qty' => 2, 'unit_label' => 'unidades']],
        ])->assertSessionHasNoErrors();

        $this->assertSame('335000.00', $this->order->refresh()->total_amount);
        $this->assertDatabaseHas('order_items', ['product_id' => $added->id, 'price_each' => 10000]);
        $this->assertStringContainsString('El total pasó de $210.000 a $335.000.', $this->order->statusHistory()->latest('id')->value('note'));
    }

    public function test_a_line_without_price_snapshot_keeps_what_it_charged(): void
    {
        $this->item->update(['price_each' => 90000, 'base_unit_price' => null, 'silver_unit_price' => null]);

        $this->update(['items' => [$this->line(qty: 1)]])->assertSessionHasNoErrors();

        $this->assertSame('90000.00', $this->order->refresh()->total_amount);
    }

    /** @return array<string, array{PaymentStatus}> */
    public static function paidStatuses(): array
    {
        return ['por revisar' => [PaymentStatus::Confirming], 'validado' => [PaymentStatus::Validated]];
    }

    #[DataProvider('paidStatuses')]
    public function test_with_the_receipt_sent_only_the_contact_can_change(PaymentStatus $status): void
    {
        $this->pay($status);
        $this->product->update(['price' => 200000, 'silver_price' => 210000]);

        $this->actingAs($this->admin)->get(route('admin.orders.edit', $this->order))
            ->assertOk()
            ->assertSee('los productos y las cantidades no se pueden cambiar')
            ->assertDontSee('data-product-search', false)
            ->assertDontSee('name="items[0][qty]"', false);

        $this->update(['city' => 'Pereira'])->assertSessionHasNoErrors();

        $this->order->refresh();
        $this->assertSame('Pereira', $this->order->city);
        $this->assertSame('210000.00', $this->order->total_amount);
        $this->assertSame($status, $this->order->payment_status);
        $this->assertDatabaseHas('order_items', ['id' => $this->item->id, 'qty' => 2, 'price_each' => 105000]);
    }

    public function test_a_form_opened_before_the_receipt_arrived_cannot_change_the_products(): void
    {
        $this->pay(PaymentStatus::Confirming);

        $this->update(['city' => 'Pereira', 'items' => [$this->line(qty: 9)]])->assertSessionHasErrors();
        $this->update(['city' => 'Pereira', 'items' => [$this->line(qty: 2)], 'new_items' => [
            ['catalog_ref' => 'p:'.$this->product->id, 'qty' => 1, 'unit_label' => 'unidades'],
        ]])->assertSessionHasErrors();

        $this->assertNotSame('Pereira', $this->order->refresh()->city);
        $this->assertDatabaseHas('order_items', ['id' => $this->item->id, 'qty' => 2]);

        // The same products are not a change.
        $this->update(['city' => 'Pereira', 'items' => [$this->line(qty: 2)]])->assertSessionHasNoErrors();
        $this->assertSame('Pereira', $this->order->refresh()->city);
    }

    public function test_products_are_still_required_without_a_receipt(): void
    {
        $this->update([])->assertSessionHasErrors('items');
    }

    public function test_the_form_gives_the_live_total_the_quoted_prices_and_the_rule(): void
    {
        $this->product->update(['price' => 200000, 'silver_price' => 210000]);

        $this->actingAs($this->admin)->get(route('admin.orders.edit', $this->order))
            ->assertOk()
            ->assertSee('data-gold="100000" data-silver="105000"', false)
            ->assertSee('data-current-total="210000"', false)
            ->assertViewHas('pricingRule', fn (array $rule): bool => $rule['gold'] === false);

        $query = app(OrderEditCatalogOptionsQuery::class);
        $gold = Order::factory()->forDistributor(Distributor::factory()->gold()->create())->create(['distributor_tier_snapshot' => DistributorTier::Gold]);
        $guest = Order::factory()->create(['distributor_id' => null, 'distributor_tier_snapshot' => DistributorTier::Gold]);

        $this->assertTrue($query->pricingRule($gold)['gold']);
        // Without a company the order is priced as Plata, whatever its snapshot says.
        $this->assertFalse($query->pricingRule($guest)['gold']);
    }

    private function pay(PaymentStatus $status): void
    {
        $this->order->update([
            'status' => OrderStatus::Submitted,
            'payment_method' => PaymentMethod::cases()[0],
            'payment_status' => $status,
            'payment_receipt_path' => 'orders/payment-receipts/x.jpg',
        ]);
    }

    /** @return array{id: int, qty: int, unit_label: string} */
    private function line(int $qty): array
    {
        return ['id' => $this->item->id, 'qty' => $qty, 'unit_label' => 'unidades'];
    }

    /** @param array<string, mixed> $data */
    private function update(array $data): TestResponse
    {
        return $this->actingAs($this->admin)->put(route('admin.orders.update', $this->order), [
            'contact_name' => 'Ana Pérez',
            'contact_email' => 'ana@example.com',
            'phone' => '3001234567',
            'company_name' => 'Empresa Prueba',
            'company_nit' => '900123456',
            'company_address' => 'Calle 1',
            'city' => 'Armenia',
            'department' => 'Quindío',
            ...$data,
        ]);
    }
}
