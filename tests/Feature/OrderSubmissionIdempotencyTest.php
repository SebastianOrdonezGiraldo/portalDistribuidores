<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\InventoryHold;
use App\Modules\Orders\Actions\CreateOrderAction;
use App\Modules\Orders\DTOs\CreateOrderData;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Exceptions\DuplicateOrderSubmissionException;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\Cart\CartService;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * A checkout submission (one idempotency key) must create at most one order and
 * one set of inventory HOLDs, whatever the number of times it reaches the server.
 */
class OrderSubmissionIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Mail::fake();
    }

    public function test_checkout_form_carries_a_fresh_idempotency_key(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $first = $this->actingAs($user)->get(route('checkout.show'))->assertOk()->getContent();
        $second = $this->actingAs($user)->get(route('checkout.show'))->assertOk()->getContent();

        preg_match('/name="idempotency_key" value="([^"]+)"/', $first, $a);
        preg_match('/name="idempotency_key" value="([^"]+)"/', $second, $b);

        $this->assertTrue(Str::isUuid($a[1] ?? ''));
        $this->assertTrue(Str::isUuid($b[1] ?? ''));
        $this->assertNotSame($a[1], $b[1]);
    }

    public function test_resubmitting_the_same_key_returns_the_original_order_without_new_holds(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $key = (string) Str::uuid();

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload($key))->assertRedirect();

        $order = Order::query()->sole();
        $this->assertSame($key, $order->idempotency_key);

        // Browser retry after the first response was lost: the cart is already
        // empty, the key must still lead to the original order (not "cart empty").
        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload($key))
            ->assertRedirect(route('orders.submitted', ['order' => $order]))
            ->assertSessionHasNoErrors();

        // Even with a refilled cart, the same submission never becomes a new order
        // and the new cart is left untouched for a real next order.
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 3]);
        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload($key))
            ->assertRedirect(route('orders.submitted', ['order' => $order]));

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(1, InventoryHold::query()->count());
        $this->assertSame(2.0, (float) $product->fresh()->reserved_stock);
        // count() sums units: the refilled cart (qty 3) was not cleared by the replay.
        $this->assertSame(3, app(CartService::class)->count());
    }

    public function test_a_new_key_creates_a_new_order(): void
    {
        [$user, $product] = $this->distributorWithProduct();

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload((string) Str::uuid()));
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload((string) Str::uuid()));

        $this->assertDatabaseCount('orders', 2);
        $this->assertSame(2.0, (float) $product->fresh()->reserved_stock);
    }

    public function test_submission_without_key_keeps_previous_behaviour(): void
    {
        [$user, $product] = $this->distributorWithProduct();

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload(null))->assertRedirect();

        $this->assertNull(Order::query()->sole()->idempotency_key);
    }

    public function test_idempotency_key_header_is_accepted_for_api_clients(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $key = (string) Str::uuid();

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload(null), ['Idempotency-Key' => $key]);
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload(null), ['Idempotency-Key' => $key]);

        $this->assertSame($key, Order::query()->sole()->idempotency_key);
    }

    public function test_invalid_key_is_rejected(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload('not-a-uuid'))
            ->assertSessionHasErrors('idempotency_key');

        $this->assertDatabaseCount('orders', 0);
    }

    public function test_key_of_another_owner_is_never_replayed(): void
    {
        [$owner, $product] = $this->distributorWithProduct();
        [$other] = $this->distributorWithProduct();
        $key = (string) Str::uuid();

        $this->actingAs($owner)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->actingAs($owner)->post(route('orders.store'), $this->payload($key));
        $order = Order::query()->sole();

        $this->actingAs($other)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->actingAs($other)
            ->post(route('orders.store'), $this->payload($key))
            ->assertRedirect(route('checkout.show'))
            ->assertSessionHasErrors();

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame($owner->id, $order->fresh()->user_id);
    }

    public function test_guest_retry_keeps_access_to_the_original_order(): void
    {
        $product = Product::factory()->create(['price' => 20000, 'silver_price' => 20000, 'stock' => 10]);
        $key = (string) Str::uuid();

        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->post(route('orders.store'), $this->payload($key));
        $order = Order::query()->sole();

        $this->flushSession();

        $this->post(route('orders.store'), $this->payload($key))
            ->assertRedirect(route('orders.submitted', ['order' => $order]));
        $this->get(route('orders.submitted', ['order' => $order]))->assertOk();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_replay_clears_a_leftover_cart_identical_to_the_order(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $key = (string) Str::uuid();

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload($key));

        // Same lines left in the cart, as if clearing it had failed after the commit.
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload($key))->assertRedirect();

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(0, app(CartService::class)->count());
    }

    public function test_failure_in_order_placed_rolls_back_everything_so_a_retry_completes_the_order(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $key = (string) Str::uuid();
        $failures = 1;

        Event::listen(OrderPlaced::class, function () use (&$failures): void {
            if ($failures-- > 0) {
                throw new RuntimeException('queue unavailable');
            }
        });

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $this->actingAs($user)->post(route('orders.store'), $this->payload($key))->assertServerError();

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, InventoryHold::query()->count());
        $this->assertSame(0.0, (float) $product->fresh()->reserved_stock);

        $this->actingAs($user)->post(route('orders.store'), $this->payload($key))->assertRedirect();

        $order = Order::query()->sole();
        $this->assertTrue($order->statusHistory()->exists());
        $this->assertSame(2.0, (float) $product->fresh()->reserved_stock);
        $this->assertSame(0, app(CartService::class)->count());
    }

    public function test_order_submission_route_serializes_requests_of_the_same_session(): void
    {
        $route = app('router')->getRoutes()->getByName('orders.store');

        $this->assertNotNull($route->locksFor());
    }

    /**
     * Concurrent double click: the second request passed the replay lookup before
     * the first committed. The UNIQUE index must stop it and roll back its HOLDs.
     */
    public function test_concurrent_submission_loses_on_unique_index_and_rolls_back_holds(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $key = (string) Str::uuid();
        $winner = null;

        // Product::retrieved fires after the replay lookup and before the order
        // transaction: simulate the other request committing in that window.
        Product::retrieved(function () use (&$winner, $user, $key): void {
            $winner ??= Order::factory()->create([
                'user_id' => $user->id,
                'distributor_id' => $user->distributor_id,
                'idempotency_key' => $key,
            ]);
        });

        $data = CreateOrderData::fromArray(array_merge($this->payload($key), [
            'items' => [['product_id' => $product->id, 'variant_id' => null, 'qty' => 2, 'unit_label' => 'unidades']],
        ]));

        try {
            app(CreateOrderAction::class)->execute($user, $data);
            $this->fail('Expected DuplicateOrderSubmissionException.');
        } catch (DuplicateOrderSubmissionException $duplicate) {
            $this->assertTrue($duplicate->order->is($winner));
        }

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(0, InventoryHold::query()->count());
        $this->assertDatabaseCount('order_items', 0);
        $this->assertSame(0.0, (float) $product->fresh()->reserved_stock);
    }

    /**
     * @return array{0: User, 1: Product}
     */
    private function distributorWithProduct(): array
    {
        $distributor = Distributor::factory()->create();
        $user = User::factory()->create([
            'role' => UserRole::Distributor,
            'distributor_id' => $distributor->id,
            'email_verified_at' => now(),
        ]);
        $product = Product::factory()->create(['price' => 20000, 'silver_price' => 20000, 'stock' => 10]);

        return [$user, $product];
    }

    /**
     * @return array<string, string>
     */
    private function payload(?string $key): array
    {
        return array_filter([
            'contact_name' => 'Comprador Test',
            'contact_email' => 'comprador@test.com',
            'phone' => '3005550000',
            'company_name' => 'Empresa Test',
            'company_nit' => '9001234567',
            'company_address' => 'Calle 123 #45-67',
            'city' => 'Bogotá',
            'department' => 'Bogotá D.C.',
            'idempotency_key' => $key,
        ], fn ($value) => $value !== null);
    }
}
