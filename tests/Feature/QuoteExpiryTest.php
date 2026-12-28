<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Services\OrderInventoryService;
use App\Modules\Orders\Services\OrderStatusTransitionService;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Enums\UserRole;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QuoteExpiryTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, array{string, bool}>
     */
    public static function checkoutIntents(): array
    {
        return ['cotizacion' => ['quote', true], 'pago' => ['pay', false]];
    }

    #[DataProvider('checkoutIntents')]
    public function test_only_quotes_get_a_one_day_deadline_at_checkout(string $intent, bool $hasDeadline): void
    {
        Mail::fake();
        $this->freezeSecond();
        $distributor = Distributor::create(['name' => 'Distribuidor A', 'status' => 'active']);
        $user = $this->distributorUser($distributor);
        $product = Product::factory()->create(['price' => 10000, 'silver_price' => 10500, 'stock' => 10, 'is_active' => true]);

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $this->actingAs($user)->post(route('orders.store'), $this->withCheckoutIdentity([
            'contact_name' => 'Comprador',
            'contact_email' => 'comprador@example.test',
            'phone' => '3005550000',
            'company_name' => 'Empresa',
            'company_nit' => '9001234567',
            'company_address' => 'Calle 1',
            'city' => 'Bogotá',
            'department' => 'Bogotá D.C.',
            'checkout_intent' => $intent,
            'payment_method' => $hasDeadline ? null : PaymentMethod::Bancolombia->value,
        ]))->assertSessionHasNoErrors();

        $order = Order::query()->sole();
        $this->assertSame($hasDeadline ? now()->addDay()->timestamp : null, $order->quote_expires_at?->timestamp);

        $page = $this->actingAs($user)->get(route('orders.submitted', $order))->assertOk();
        $hasDeadline ? $page->assertSee('Apartamos tus unidades hasta') : $page->assertDontSee('Apartamos tus unidades hasta');
    }

    public function test_an_expired_quote_releases_its_units_and_stays_registered(): void
    {
        [$order, $product] = $this->quote();

        $this->travel(23)->hours();
        $this->artisan('quotes:expire')->assertSuccessful();
        $this->assertSame(6.0, $product->fresh()->available_stock);

        $this->travel(61)->minutes();
        $this->artisan('quotes:expire')->expectsOutputToContain('Vencidas: 1')->assertSuccessful();
        $this->artisan('quotes:expire')->expectsOutputToContain('Vencidas: 0')->assertSuccessful();

        $order->refresh();
        $this->assertTrue($order->isQuoteExpired());
        $this->assertSame(OrderStatus::Submitted, $order->status);
        $this->assertSame(10.0, $product->fresh()->available_stock);
        $this->assertSame(10.0, (float) $product->fresh()->stock);
        $this->assertSame(['Cotización vencida'], $order->statusHistory->map->title()->all());
        $this->assertDatabaseHas('inventory_holds', ['order_id' => $order->id, 'status' => 'released', 'release_reason' => 'quote_expired']);
    }

    public function test_pay_orders_and_closed_quotes_are_not_touched(): void
    {
        [$pay] = $this->quote(['payment_status' => PaymentStatus::Confirming, 'payment_method' => PaymentMethod::Bancolombia]);
        [$sold] = $this->quote();
        app(OrderStatusTransitionService::class)->transition($sold, OrderStatus::Sold, null, 'FVE-1');

        $this->travel(3)->days();
        $this->artisan('quotes:expire')->expectsOutputToContain('Vencidas: 0');

        $this->assertNull($pay->fresh()->quote_expired_at);
        $this->assertTrue(app(OrderInventoryService::class)->hasActiveHold($pay));
        $this->assertNull($sold->fresh()->quote_expired_at);
    }

    public function test_admin_reactivates_an_expired_quote_for_another_day(): void
    {
        [$order, $product] = $this->expiredQuote();
        $this->freezeSecond();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Vencida')
            ->assertSee('Reactivar cotización');

        $this->actingAs($admin)->post(route('admin.orders.reactivate', $order))->assertSessionHas('status');

        $order->refresh();
        $this->assertFalse($order->isQuoteExpired());
        $this->assertSame(now()->addDay()->timestamp, $order->quote_expires_at?->timestamp);
        $this->assertSame(6.0, $product->fresh()->available_stock);

        $this->actingAs($admin)->get(route('admin.orders.show', $order))
            ->assertSee('Cotización reactivada')
            ->assertDontSee('Reactivar cotización');
        $this->actingAs($admin)->post(route('admin.orders.reactivate', $order))->assertSessionHasErrors();
        $this->assertSame(6.0, $product->fresh()->available_stock);
    }

    public function test_reactivating_without_enough_stock_changes_nothing(): void
    {
        [$order, $product] = $this->expiredQuote();
        $product->update(['stock' => 3]);

        $this->actingAs(User::factory()->admin()->create())
            ->post(route('admin.orders.reactivate', $order))
            ->assertSessionHasErrors();

        $this->assertTrue($order->fresh()->isQuoteExpired());
        $this->assertSame(3.0, $product->fresh()->available_stock);
    }

    public function test_a_distributor_cannot_reactivate_a_quote(): void
    {
        [$order] = $this->expiredQuote();

        $this->actingAs($this->distributorUser($order->distributor))
            ->post(route('admin.orders.reactivate', $order))
            ->assertForbidden();

        $this->assertTrue($order->fresh()->isQuoteExpired());
    }

    public function test_an_expired_quote_already_invoiced_can_be_sold_even_without_stock(): void
    {
        [$order, $product] = $this->expiredQuote();
        $product->update(['stock' => 0]);

        app(OrderStatusTransitionService::class)->transition($order, OrderStatus::Sold, null, 'FVE-123');

        $order->refresh();
        $this->assertSame(OrderStatus::Sold, $order->status);
        $this->assertFalse($order->isQuoteExpired());
        $this->assertSame(0.0, (float) $product->fresh()->reserved_stock);
    }

    public function test_a_registered_order_that_lost_its_hold_still_cannot_be_sold(): void
    {
        [$order] = $this->quote();
        app(OrderInventoryService::class)->releaseForOrder($order);

        $this->expectException(DomainException::class);
        app(OrderStatusTransitionService::class)->transition($order, OrderStatus::Sold, null, 'FVE-123');
    }

    public function test_editing_an_expired_quote_does_not_hold_units(): void
    {
        [$order, $product] = $this->expiredQuote();

        $this->actingAs(User::factory()->admin()->create())
            ->put(route('admin.orders.update', $order), [
                'contact_name' => 'Contacto', 'contact_email' => 'contacto@example.test', 'phone' => '3005550000',
                'company_name' => 'Empresa', 'company_nit' => '9001234567', 'company_address' => 'Calle 1',
                'city' => 'Bogotá', 'department' => 'Bogotá D.C.',
                'items' => [['id' => $order->items()->sole()->id, 'qty' => 2, 'unit_label' => 'unidades']],
            ])->assertSessionHasNoErrors();

        $this->assertSame(2.0, (float) $order->items()->sole()->qty);
        $this->assertTrue($order->fresh()->isQuoteExpired());
        $this->assertSame(10.0, $product->fresh()->available_stock);
    }

    public function test_a_quote_approved_later_gets_its_deadline_then(): void
    {
        [$order] = $this->quote(['status' => OrderStatus::PendingApproval, 'quote_expires_at' => null], hold: false);
        $this->freezeSecond();

        app(OrderStatusTransitionService::class)->transition($order, OrderStatus::Submitted);

        $this->assertSame(now()->addDay()->timestamp, $order->fresh()->quote_expires_at?->timestamp);
    }

    public function test_the_customer_sees_that_the_quote_expired(): void
    {
        [$order] = $this->expiredQuote();
        $user = $this->distributorUser($order->distributor);

        $this->actingAs($user)->get(route('empresa.orders.show', $order))->assertOk()->assertSee('Esta cotización venció');
        $this->actingAs($user)->get(route('empresa.orders.index'))->assertOk()->assertSee('Vencida');
        $this->actingAs($user)->get(route('orders.show', $order))->assertOk()->assertSee('Esta cotización venció');
    }

    public function test_old_quotes_only_release_when_someone_names_them(): void
    {
        [$first, $product] = $this->quote(['quote_expires_at' => null, 'oc_number' => 'CTC-000001', 'created_at' => now()->subMonth()]);
        [$second] = $this->quote(['quote_expires_at' => null, 'oc_number' => 'CTC-000002', 'created_at' => now()->subMonth()]);
        [$recent] = $this->quote(['oc_number' => 'CTC-000003']);

        $this->artisan('quotes:expire')->expectsOutputToContain('Vencidas: 0');
        $this->artisan('quotes:old')
            ->expectsOutputToContain('CTC-000001')
            ->doesntExpectOutputToContain('CTC-000003')
            ->assertSuccessful();
        $this->assertSame(6.0, $product->fresh()->available_stock);

        $this->artisan('quotes:old', ['--release' => ['CTC-000001']])->assertSuccessful();
        $this->artisan('quotes:old', ['--release' => ['CTC-000003']])->assertFailed();

        $this->assertTrue($first->fresh()->isQuoteExpired());
        $this->assertSame(10.0, $product->fresh()->available_stock);
        $this->assertFalse($second->fresh()->isQuoteExpired());
        $this->assertFalse($recent->fresh()->isQuoteExpired());
    }

    /**
     * Quote of 4 units of a product with 10 in stock.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{Order, Product}
     */
    private function quote(array $attributes = [], bool $hold = true): array
    {
        $product = Product::factory()->create(['price' => 60000, 'silver_price' => 60000, 'stock' => 10, 'is_active' => true]);
        $order = Order::factory()->create([
            'distributor_id' => Distributor::create(['name' => 'Distribuidor '.fake()->unique()->numerify('####'), 'status' => 'active'])->id,
            'quote_expires_at' => now()->addDay(),
            ...$attributes,
        ]);
        OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'qty' => 4]);

        if ($hold) {
            app(OrderInventoryService::class)->holdForOrder($order);
        }

        return [$order, $product];
    }

    /**
     * @return array{Order, Product}
     */
    private function expiredQuote(): array
    {
        [$order, $product] = $this->quote();
        $this->travel(25)->hours();
        $this->artisan('quotes:expire')->assertSuccessful();

        return [$order->fresh(), $product->fresh()];
    }

    private function distributorUser(Distributor $distributor): User
    {
        return User::factory()->create([
            'role' => UserRole::Distributor,
            'distributor_id' => $distributor->id,
            'email_verified_at' => now(),
        ]);
    }
}
