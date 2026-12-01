<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Inventory\Models\InventoryHold;
use App\Modules\Orders\Actions\CreateOrderAction;
use App\Modules\Orders\DTOs\CreateOrderData;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Models\Cart;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\Cart\CartService;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use RuntimeException;
use Tests\TestCase;

/**
 * One cart instance becomes at most one order with one set of HOLDs, whatever
 * the number of tabs, devices, clicks or retries that submit it.
 */
class OrderSubmissionIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private string $browserSessionId = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
        Mail::fake();
    }

    public function test_every_tab_of_the_same_cart_renders_the_same_key(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $tabA = $this->renderCheckout($user);
        $tabB = $this->renderCheckout($user);

        $this->assertSame('cart-'.Cart::query()->sole()->id, $tabA['idempotency_key']);
        $this->assertSame($tabA, $tabB);
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $tabA['cart_fingerprint']);
    }

    public function test_guest_tabs_share_a_key_that_rotates_after_the_order(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $tabA = $this->renderCheckout();
        $this->assertSame($tabA, $this->renderCheckout());
        $this->assertStringStartsWith('guest-', $tabA['idempotency_key']);

        $this->post(route('orders.store'), $this->payload($tabA));
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $this->assertNotSame($tabA['idempotency_key'], $this->renderCheckout()['idempotency_key']);
    }

    /**
     * Two tabs rendered from the same cart, submitted one after the other.
     */
    public function test_second_tab_returns_the_first_order_without_new_holds(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tabA = $this->renderCheckout($user);
        $tabB = $this->renderCheckout($user);

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tabA))->assertRedirect();
        $order = Order::query()->sole();

        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload($tabB))
            ->assertRedirect(route('orders.submitted', ['order' => $order]))
            ->assertSessionHasNoErrors();

        $this->assertOneOrderWithOneHold($product, 2.0);
        $this->assertSame($tabA['idempotency_key'], $order->idempotency_key);
        $this->assertSame(0, Cart::query()->count());
    }

    public function test_second_tab_after_the_cart_was_refilled_does_not_order_the_new_cart(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tabB = $this->renderCheckout($user);
        $this->actingAs($user)->post(route('orders.store'), $this->payload($this->renderCheckout($user)));
        $order = Order::query()->sole();

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 3]);
        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload($tabB))
            ->assertRedirect(route('orders.submitted', ['order' => $order]));

        $this->assertOneOrderWithOneHold($product, 2.0);
        $this->assertSame(3, app(CartService::class)->count());
    }

    /**
     * Concurrent tabs: request B read the cart before request A committed. A real
     * order with a real HOLD is created in between, then B reaches its INSERT.
     */
    public function test_concurrent_tab_loses_on_the_cart_key_and_keeps_a_single_hold(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $cartId = Cart::query()->sole()->id;
        $fired = false;

        // Fires inside B's CreateOrderAction::execute, after B's replay lookup and
        // before B's transaction: request A runs to completion in that window.
        Product::retrieved(function () use (&$fired, $user, $product, $cartId, $tab): void {
            if ($fired || ! $this->insideCreateOrderAction()) {
                return;
            }

            $fired = true;
            $data = CreateOrderData::fromArray(array_merge($this->payload($tab), [
                'items' => [['product_id' => $product->id, 'variant_id' => null, 'qty' => 2, 'unit_label' => 'unidad']],
            ]));
            app(CreateOrderAction::class)->execute($user, $data, fn () => Cart::query()->whereKey($cartId)->delete());
        });

        $response = $this->actingAs($user)->post(route('orders.store'), $this->payload($tab));

        $this->assertTrue($fired);
        $order = Order::query()->sole();
        $response->assertRedirect(route('orders.submitted', ['order' => $order]));
        $this->assertOneOrderWithOneHold($product, 2.0);
        $this->assertDatabaseCount('order_items', 1);
    }

    /**
     * Guest twin of the concurrent test: no cart row to lock, so the loser is
     * stopped by the UNIQUE index on its first INSERT and rolls back its HOLDs.
     */
    public function test_concurrent_guest_submission_loses_on_the_unique_index(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout();
        $fired = false;

        Product::retrieved(function () use (&$fired, $product, $tab): void {
            if ($fired || ! $this->insideCreateOrderAction()) {
                return;
            }

            $fired = true;
            app(CreateOrderAction::class)->execute(null, CreateOrderData::fromArray(array_merge($this->payload($tab), [
                'items' => [['product_id' => $product->id, 'variant_id' => null, 'qty' => 2, 'unit_label' => 'unidades']],
                'guest_session_hash' => hash('sha256', $this->browserSessionId),
            ])));
        });

        $response = $this->post(route('orders.store'), $this->payload($tab));

        $this->assertTrue($fired);
        $response->assertRedirect(route('orders.submitted', ['order' => Order::query()->sole()]));
        $this->assertOneOrderWithOneHold($product, 2.0);
        $this->assertDatabaseCount('order_items', 1);
    }

    public function test_guest_key_does_not_grant_access_from_another_session(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $tab = $this->renderCheckout();
        $this->post(route('orders.store'), $this->payload($tab));
        $order = Order::query()->sole();

        // A different browser session: new id, empty payload.
        $this->useBrowserSession();
        $this->app['session']->flush();

        $this->post(route('orders.store'), $this->payload($tab))
            ->assertRedirect(route('cart.index'))
            ->assertSessionHasErrors();
        $this->get(route('orders.submitted', ['order' => $order]))->assertRedirect();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_guest_retry_in_the_same_session_returns_the_order(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $tab = $this->renderCheckout();
        $this->post(route('orders.store'), $this->payload($tab));
        $order = Order::query()->sole();

        $this->post(route('orders.store'), $this->payload($tab))
            ->assertRedirect(route('orders.submitted', ['order' => $order]));
        $this->assertOneOrderWithOneHold($product, 1.0);
    }

    public function test_foreign_and_unknown_keys_get_the_same_answer(): void
    {
        [$owner, $product] = $this->distributorWithProduct();
        [$other] = $this->distributorWithProduct();
        $this->actingAs($owner)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $ownerTab = $this->renderCheckout($owner);
        $this->actingAs($owner)->post(route('orders.store'), $this->payload($ownerTab));

        $this->actingAs($other)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $otherTab = $this->renderCheckout($other);

        $foreign = $this->actingAs($other)->post(route('orders.store'), $this->payload($ownerTab));
        $unknown = $this->actingAs($other)->post(route('orders.store'), $this->payload([
            'idempotency_key' => 'cart-999999',
            'cart_fingerprint' => $otherTab['cart_fingerprint'],
        ]));

        $foreign->assertRedirect(route('checkout.show'));
        $unknown->assertRedirect(route('checkout.show'));
        $this->assertSame(
            $foreign->getSession()->get('errors')->all(),
            $unknown->getSession()->get('errors')->all(),
        );
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_changed_cart_requires_reviewing_checkout(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $tab = $this->renderCheckout($user);
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload($tab))
            ->assertRedirect(route('checkout.show'))
            ->assertSessionHasErrors();
        $this->assertDatabaseCount('orders', 0);
    }

    public function test_form_without_key_still_gets_one_order_per_cart(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $cartId = Cart::query()->sole()->id;

        $this->actingAs($user)->post(route('orders.store'), $this->payload([]))->assertRedirect();
        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload([]))
            ->assertRedirect(route('cart.index'));

        $this->assertSame('cart-'.$cartId, Order::query()->sole()->idempotency_key);
    }

    public function test_invalid_key_is_rejected_and_checkout_recovers(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload(['idempotency_key' => 'no valido!']))
            ->assertSessionHasErrors('idempotency_key');
        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload(['idempotency_key' => ['x']]))
            ->assertSessionHasErrors('idempotency_key');

        // The form never echoes the rejected value back: it renders the server key.
        $tab = $this->renderCheckout($user);
        $this->assertSame('cart-'.Cart::query()->sole()->id, $tab['idempotency_key']);
        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertSessionHasNoErrors();
        $this->assertDatabaseCount('orders', 1);
    }

    public function test_failure_in_order_placed_rolls_back_everything_so_a_retry_completes_the_order(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $failures = 1;

        Event::listen(OrderPlaced::class, function () use (&$failures): void {
            if ($failures-- > 0) {
                throw new RuntimeException('queue unavailable');
            }
        });

        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertServerError();

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, InventoryHold::query()->count());
        $this->assertSame(0.0, (float) $product->fresh()->reserved_stock);
        $this->assertSame(1, Cart::query()->count());

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertRedirect();

        $this->assertTrue(Order::query()->sole()->statusHistory()->exists());
        $this->assertOneOrderWithOneHold($product, 2.0);
        $this->assertSame(0, Cart::query()->count());
    }

    /**
     * Real database queue (same connection, after_commit=false): a failure after
     * the cart was consumed and the PDF/email jobs row was written rolls both back.
     */
    public function test_failure_after_cart_consumption_rolls_back_jobs_and_cart(): void
    {
        config(['queue.default' => 'database']);
        $this->assertNull(config('queue.connections.database.connection'));
        $this->assertFalse(config('queue.connections.database.after_commit'));

        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $failures = 1;
        $jobsSeen = null;
        $cartsSeen = null;

        // Registered after GenerateOrderPdfListener: runs once the chain is queued.
        Event::listen(OrderPlaced::class, function () use (&$failures, &$jobsSeen, &$cartsSeen): void {
            if ($failures-- > 0) {
                $jobsSeen = DB::table('jobs')->count();
                $cartsSeen = Cart::query()->count();

                throw new RuntimeException('failure after queuing and consuming the cart');
            }
        });

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertServerError();

        $this->assertSame(1, $jobsSeen);
        $this->assertSame(0, $cartsSeen);
        $this->assertDatabaseCount('orders', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertSame(0, InventoryHold::query()->count());
        $this->assertSame(1, Cart::query()->count());

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertRedirect();

        $this->assertOneOrderWithOneHold($product, 2.0);
        $this->assertDatabaseCount('jobs', 1);
        $this->assertSame(0, Cart::query()->count());
    }

    /**
     * Lock order: the cart row is locked/consumed before any inventory row, the
     * same carts → products order used by cart mutations (no deadlock cycle).
     */
    public function test_cart_is_consumed_before_inventory_is_locked(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $holdsAtConsumption = null;

        Cart::deleted(function () use (&$holdsAtConsumption): void {
            $holdsAtConsumption ??= InventoryHold::query()->count();
        });

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertRedirect();

        $this->assertSame(0, $holdsAtConsumption);
        $this->assertOneOrderWithOneHold($product, 2.0);
    }

    /**
     * Another device fills a new cart right after this checkout consumed the old
     * one: nothing after the commit may delete it.
     */
    public function test_checkout_never_deletes_a_new_cart_from_another_device(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $newCartId = null;

        Cart::deleted(function () use (&$newCartId, $user, $product): void {
            if ($newCartId !== null) {
                return;
            }

            $cart = Cart::query()->create(['user_id' => $user->id]);
            $cart->items()->create([
                'product_id' => $product->id,
                'line_key' => $product->id.'-0',
                'qty' => 5,
                'unit_label' => 'unidades',
            ]);
            $newCartId = $cart->id;
        });

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertRedirect();

        $this->assertDatabaseCount('orders', 1);
        $this->assertSame($newCartId, Cart::query()->sole()->id);
        $this->assertSame(5, (int) Cart::query()->sole()->items()->sole()->qty);
    }

    /**
     * The cart changes after the fingerprint check but before the order commits:
     * the row-locked re-check aborts the order and keeps the modification.
     */
    public function test_cart_changed_during_checkout_aborts_the_order(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $changed = false;

        Product::retrieved(function () use (&$changed): void {
            if ($changed || ! $this->insideCreateOrderAction()) {
                return;
            }

            $changed = true;
            Cart::query()->sole()->items()->update(['qty' => 4]);
        });

        $this->actingAs($user)
            ->post(route('orders.store'), $this->payload($tab))
            ->assertSessionHasErrors();

        $this->assertTrue($changed);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, InventoryHold::query()->count());
        $this->assertSame(4, (int) Cart::query()->sole()->items()->sole()->qty);
    }

    /**
     * A form without key or fingerprint read cart X; before it reaches the order,
     * another device consumes X and fills cart Y. Identity and lines come from the
     * same snapshot (X), so the order is rejected instead of ordering X as cart-Y.
     */
    public function test_stale_snapshot_never_orders_old_lines_under_a_new_cart_id(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $replaced = false;

        Product::retrieved(function () use (&$replaced, $user, $product): void {
            if ($replaced || ! $this->insideCreateOrderAction()) {
                return;
            }

            $replaced = true;
            Cart::query()->where('user_id', $user->id)->delete();
            Cart::query()->create(['user_id' => $user->id])->items()->create([
                'product_id' => $product->id,
                'line_key' => $product->id.'-0',
                'qty' => 1,
                'unit_label' => 'unidades',
            ]);
        });

        $this->actingAs($user)->post(route('orders.store'), $this->payload([]))->assertSessionHasErrors();

        $this->assertTrue($replaced);
        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, (int) Cart::query()->sole()->items()->sole()->qty);
    }

    /**
     * Two concurrent GET /checkout of a guest session must not mint different
     * keys, and a stale session written back after the order cannot be ordered again.
     */
    public function test_guest_checkout_render_never_mints_a_key_and_a_restored_cart_is_not_reordered(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $staleItems = session('orders.cart.items');
        $staleToken = session('orders.cart.checkout_token');
        $this->assertIsString($staleToken);

        $tab = $this->renderCheckout();
        $this->assertSame('guest-'.$staleToken, $tab['idempotency_key']);
        $this->post(route('orders.store'), $this->payload($tab));
        $order = Order::query()->sole();

        // A slower concurrent GET saves its stale copy of the session afterwards.
        session(['orders.cart.items' => $staleItems, 'orders.cart.checkout_token' => $staleToken]);
        session()->forget('orders.guest_access');
        session()->save();

        // The restored copy is recognised as already ordered and discarded...
        $this->get(route('checkout.show'))->assertRedirect(route('catalog.index'));
        $this->assertNull(session('orders.cart.checkout_token'));

        // ...the old form still answers with its order (session-hash access)...
        $this->post(route('orders.store'), $this->payload($tab))
            ->assertRedirect(route('orders.submitted', ['order' => $order]));
        $this->assertOneOrderWithOneHold($product, 1.0);

        // ...and new additions are not stuck replaying the old order.
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 3]);
        $next = $this->renderCheckout();
        $this->assertNotSame($tab['idempotency_key'], $next['idempotency_key']);
        $this->post(route('orders.store'), $this->payload($next))->assertRedirect();

        $this->assertDatabaseCount('orders', 2);
        $this->assertSame(4.0, (float) $product->fresh()->reserved_stock);
    }

    /**
     * Audit round 3, finding 1: an add() that loaded a tokenless (pre-deploy) cart
     * before its checkout committed, and saves afterwards, writes the old lines
     * plus its new line. Its token is the session-derived one already used by the
     * order, so the copy is discarded instead of reserving the old lines again.
     */
    public function test_late_add_on_a_legacy_cart_cannot_reorder_its_lines(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $other = $this->product();
        $legacyLine = [$product->id.'-0' => ['product_id' => $product->id, 'variant_id' => null, 'qty' => 2, 'unit_label' => 'unidades']];
        session(['orders.cart.items' => $legacyLine]);

        $this->post(route('orders.store'), $this->payload($this->renderCheckout()))->assertRedirect();
        $this->assertStringStartsWith('guest-s', Order::query()->sole()->idempotency_key);

        // State saved by the racing add(): old lines + new line, token minted from
        // the session id because the cart already had lines.
        session([
            'orders.cart.items' => $legacyLine + [$other->id.'-0' => ['product_id' => $other->id, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'unidades']],
            'orders.cart.checkout_token' => 's'.substr(hash('sha256', $this->browserSessionId), 0, 40),
        ]);
        session()->save();

        $this->get(route('checkout.show'))->assertRedirect(route('catalog.index'));
        $this->post(route('orders.store'), $this->payload([]))->assertRedirect(route('cart.index'));

        $this->assertOneOrderWithOneHold($product, 2.0);
        $this->assertSame(0.0, (float) $other->fresh()->reserved_stock);
    }

    public function test_add_on_a_legacy_cart_keeps_its_session_derived_key(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        session(['orders.cart.items' => [
            $product->id.'-0' => ['product_id' => $product->id, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'unidades'],
        ]]);
        $before = $this->renderCheckout()['idempotency_key'];

        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);

        $this->assertSame($before, $this->renderCheckout()['idempotency_key']);
    }

    public function test_legacy_guest_cart_without_token_gets_a_stable_key_without_writes(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        session(['orders.cart.items' => [
            $product->id.'-0' => ['product_id' => $product->id, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'unidades'],
        ]]);

        $tabA = $this->renderCheckout();
        $tabB = $this->renderCheckout();

        $this->assertStringStartsWith('guest-s', $tabA['idempotency_key']);
        $this->assertSame($tabA, $tabB);
        $this->assertNull(session('orders.cart.checkout_token'));
    }

    public function test_guest_keeps_access_when_its_session_payload_is_lost(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->post(route('orders.store'), $this->payload($this->renderCheckout()));
        $order = Order::query()->sole();

        session()->forget('orders.guest_access');
        session()->save();

        $this->get(route('orders.submitted', ['order' => $order]))->assertOk();
        $this->assertArrayNotHasKey('guest_session_hash', $order->toArray());
    }

    public function test_guest_session_link_expires_with_the_session_lifetime(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->post(route('orders.store'), $this->payload($this->renderCheckout()));
        $order = Order::query()->sole();

        session()->forget('orders.guest_access');
        session()->save();
        $this->travel((int) config('session.lifetime') + 1)->minutes();

        $this->get(route('orders.submitted', ['order' => $order]))->assertRedirect();
    }

    public function test_fingerprint_cannot_be_forged_through_unit_label(): void
    {
        $service = app(CartService::class);
        $hash = (new \ReflectionMethod($service, 'rawFingerprint'))->getClosure($service);

        // Under a plain "a|b" concatenation these two carts hashed identically.
        $twoLines = $hash([
            'a' => ['product_id' => 1, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'x'],
            'b' => ['product_id' => 2, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'y'],
        ]);
        $forged = $hash([
            'a' => ['product_id' => 1, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'x|2:-:1:y'],
        ]);

        $this->assertNotSame($twoLines, $forged);
        $this->assertSame($twoLines, $hash([
            'b' => ['product_id' => 2, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'y'],
            'a' => ['product_id' => 1, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'x'],
        ]));
    }

    public function test_infrastructure_check_accepts_the_deploy_configuration(): void
    {
        config([
            'queue.default' => 'database',
            'cache.default' => 'database',
        ]);

        $this->artisan('orders:assert-checkout-infrastructure')->assertSuccessful();
    }

    public function test_infrastructure_check_rejects_configurations_that_break_atomicity(): void
    {
        $base = ['queue.default' => 'database', 'cache.default' => 'database'];

        foreach ([
            ['queue.connections.database.connection' => 'other'],
            ['queue.connections.database.after_commit' => true],
            ['queue.default' => 'sync'],
            ['cache.default' => 'array'],
        ] as $override) {
            config(array_merge($base, [
                'queue.connections.database.connection' => null,
                'queue.connections.database.after_commit' => false,
            ], $override));

            $this->artisan('orders:assert-checkout-infrastructure')->assertFailed();
        }
    }

    public function test_order_submission_route_serializes_requests_of_the_same_session(): void
    {
        foreach (['orders.store', 'cart.store', 'cart.update', 'cart.destroy'] as $name) {
            $this->assertNotNull(app('router')->getRoutes()->getByName($name)->locksFor(), $name);
        }
    }

    /**
     * @return array{idempotency_key: string, cart_fingerprint: string}
     */
    private function renderCheckout(?User $user = null): array
    {
        $request = $user ? $this->actingAs($user) : $this;
        $html = $request->get(route('checkout.show'))->assertOk()->getContent();

        preg_match('/name="idempotency_key" value="([^"]*)"/', $html, $key);
        preg_match('/name="cart_fingerprint" value="([^"]*)"/', $html, $fingerprint);

        return ['idempotency_key' => $key[1] ?? '', 'cart_fingerprint' => $fingerprint[1] ?? ''];
    }

    /**
     * Test requests carry no cookies, so each one would get a new session id;
     * pin the session cookie like a real browser does.
     */
    private function useBrowserSession(): void
    {
        $this->browserSessionId = Str::random(40);
        $this->withCookie(config('session.cookie'), $this->browserSessionId);
    }

    private function insideCreateOrderAction(): bool
    {
        return collect(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS))
            ->contains(fn (array $frame): bool => ($frame['class'] ?? null) === CreateOrderAction::class);
    }

    private function assertOneOrderWithOneHold(Product $product, float $reserved): void
    {
        $this->assertDatabaseCount('orders', 1);
        $this->assertSame(1, InventoryHold::query()->count());
        $this->assertSame($reserved, (float) $product->fresh()->reserved_stock);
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

        return [$user, $this->product()];
    }

    private function product(): Product
    {
        return Product::factory()->create(['price' => 20000, 'silver_price' => 20000, 'stock' => 10]);
    }

    /**
     * @param  array<string, mixed>  $checkout
     * @return array<string, mixed>
     */
    private function payload(array $checkout): array
    {
        return array_merge([
            'contact_name' => 'Comprador Test',
            'contact_email' => 'comprador@test.com',
            'phone' => '3005550000',
            'company_name' => 'Empresa Test',
            'company_nit' => '9001234567',
            'company_address' => 'Calle 123 #45-67',
            'city' => 'Bogotá',
            'department' => 'Bogotá D.C.',
        ], $checkout);
    }
}
