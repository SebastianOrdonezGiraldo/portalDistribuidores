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
use App\Modules\Orders\Services\OrderInventoryService;
use App\Modules\Orders\Support\GuestOrderAccess;
use App\Modules\Shared\Enums\UserRole;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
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

    public function test_form_without_identity_never_creates_an_order(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $tab = $this->renderCheckout($user);

        foreach ([[], ['idempotency_key' => $tab['idempotency_key']], ['cart_fingerprint' => $tab['cart_fingerprint']]] as $partial) {
            $this->actingAs($user)
                ->post(route('orders.store'), $this->payload($partial))
                ->assertRedirect(route('checkout.show'))
                ->assertSessionHasErrors();
        }

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(1, (int) Cart::query()->sole()->items()->sole()->qty);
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
     * Real database queue (same connection, after_commit=false): a failure at the
     * very last step (deleting the cart), after the PDF/email jobs row was
     * written, rolls back the jobs row, the order, its HOLDs and the cart delete.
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

        DB::listen(function (QueryExecuted $query) use (&$failures, &$jobsSeen): void {
            if ($failures > 0 && str_starts_with($query->sql, 'delete from "carts"')) {
                $failures--;
                $jobsSeen = DB::table('jobs')->count();

                throw new RuntimeException('failure after deleting the cart');
            }
        });

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertServerError();

        $this->assertSame(1, $jobsSeen);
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
     * Lock order carts → products/variants → order_items/HOLDs → cart delete: the
     * cart row is read under lock first; products are locked before order_items
     * (whose FKs take FOR KEY SHARE) so two carts sharing a product cannot
     * deadlock; the cart is deleted only after the HOLDs, so a catalog delete
     * (products → cart_items cascade) cannot form a cycle either.
     */
    public function test_cart_is_locked_first_and_deleted_last(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $events = [];

        DB::listen(function (QueryExecuted $query) use (&$events): void {
            $sql = $query->sql;

            if (str_starts_with($sql, 'select * from "carts" where "carts"."id" = ?') && $this->insideCreateOrderAction()) {
                $events[] = 'lock cart';
            } elseif (str_starts_with($sql, 'select "id" from "products"') && $this->insideCreateOrderAction()) {
                $events[] = 'lock products';
            } elseif (str_starts_with($sql, 'insert into "order_items"')) {
                $events[] = 'items';
            } elseif (str_starts_with($sql, 'insert into "inventory_holds"')) {
                $events[] = 'hold';
            } elseif (str_starts_with($sql, 'delete from "carts"')) {
                $events[] = 'delete cart';
            }
        });

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertRedirect();

        $this->assertSame(['lock cart', 'lock products', 'items', 'hold', 'delete cart'], array_values(array_unique($events)));
        $this->assertOneOrderWithOneHold($product, 2.0);
    }

    /**
     * Another device fills a new cart right after this checkout deleted the old
     * one: nothing after that may delete it.
     */
    public function test_checkout_never_deletes_a_new_cart_from_another_device(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
        $newCartId = null;

        DB::listen(function (QueryExecuted $query) use (&$newCartId, $user, $product): void {
            if ($newCartId !== null || ! str_starts_with($query->sql, 'delete from "carts"')) {
                return;
            }

            $newCartId = 0;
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
     * The request read cart X; before its transaction, another device consumes X
     * and fills cart Y. Identity and lines come from the same snapshot (X), so the
     * locked re-read finds X gone and the order is rejected; Y is untouched.
     */
    public function test_stale_snapshot_never_orders_old_lines_under_a_new_cart_id(): void
    {
        [$user, $product] = $this->distributorWithProduct();
        $this->actingAs($user)->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 2]);
        $tab = $this->renderCheckout($user);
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

        $this->actingAs($user)->post(route('orders.store'), $this->payload($tab))->assertSessionHasErrors();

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

    public function test_tokenless_guest_cart_is_discarded_with_a_notice(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        session(['orders.cart.items' => [
            $product->id.'-0' => ['product_id' => $product->id, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'unidades'],
        ]]);

        $this->get(route('checkout.show'))
            ->assertRedirect(route('catalog.index'))
            ->assertSessionHas('warning');
        $this->assertNull(session('orders.cart.items'));
        $this->assertDatabaseCount('orders', 0);

        // A new addition starts a cart with its own token.
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->assertStringStartsWith('guest-', $this->renderCheckout()['idempotency_key']);
    }

    /**
     * Login rotates the session id and carries the payload over: tokenless lines
     * are dropped before that, and guest-order links of the old id are revoked
     * (access that should survive moves with orders.guest_access).
     */
    public function test_login_drops_tokenless_lines_and_revokes_guest_links(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->post(route('orders.store'), $this->payload($this->renderCheckout()));
        $order = Order::query()->sole();
        $this->assertNotNull($order->guest_session_hash);

        session(['orders.cart.items' => [
            $product->id.'-0' => ['product_id' => $product->id, 'variant_id' => null, 'qty' => 2, 'unit_label' => 'unidades'],
        ]]);
        session()->save();

        $admin = User::factory()->create(['role' => UserRole::Admin, 'email_verified_at' => now()]);
        $this->post(route('login'), ['email' => $admin->email, 'password' => 'password'])->assertRedirect();

        $this->assertAuthenticatedAs($admin);
        $this->assertNull(session('orders.cart.items'));
        $this->assertNull($order->fresh()->guest_session_hash);
        $this->assertDatabaseCount('orders', 1);
    }

    /**
     * A checkout that outlives the session lock (30 s) can commit after login
     * revoked its session: the revocation still applies to that order.
     */
    public function test_revocation_also_covers_an_order_committed_after_it(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $tab = $this->renderCheckout();

        // Login of this session runs first and revokes its id...
        GuestOrderAccess::revokeForSession($this->browserSessionId);

        // ...then the slow checkout commits with the old id's hash.
        $this->post(route('orders.store'), $this->payload($tab));
        $order = Order::query()->sole();
        $this->assertSame(GuestOrderAccess::hashFor($this->browserSessionId), $order->guest_session_hash);

        session()->forget('orders.guest_access');
        session()->save();

        $this->get(route('orders.submitted', ['order' => $order]))->assertRedirect();
        $this->assertDatabaseHas('revoked_guest_sessions', ['session_hash' => $order->guest_session_hash]);
    }

    /**
     * A late request of a revoked session id writes orders.guest_access back
     * under that id: the list must not grant access from a revoked id, while
     * access that moved to the new id on login keeps working.
     */
    public function test_revoked_session_id_never_grants_access_through_its_guest_list(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $this->post(route('orders.store'), $this->payload($this->renderCheckout()));
        $order = Order::query()->sole();
        $this->get(route('orders.submitted', ['order' => $order]))->assertOk();

        // Login destroyed this id; a late checkout response restores its list.
        GuestOrderAccess::revokeForSession($this->browserSessionId);
        session([GuestOrderAccess::SESSION_KEY => [$order->id]]);
        session()->save();

        $this->get(route('orders.submitted', ['order' => $order]))->assertRedirect();
        $this->assertFalse(GuestOrderAccess::sessionGrants($order));

        // The same list under a new, non-revoked id (migrated on login) still works.
        $this->useBrowserSession();
        session([GuestOrderAccess::SESSION_KEY => [$order->id]]);
        session()->save();

        $this->get(route('orders.submitted', ['order' => $order]))->assertOk();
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

        // Login revokes guest links: it must wait for an order of the same session.
        $login = app('router')->getRoutes()->match(Request::create('/login', 'POST'));
        $this->assertNotNull($login->locksFor());
    }

    public function test_deleting_the_order_never_lets_its_guest_cart_be_ordered_again(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $staleItems = session('orders.cart.items');
        $staleToken = session('orders.cart.checkout_token');
        $tab = $this->renderCheckout();
        $this->post(route('orders.store'), $this->payload($tab));
        $order = Order::query()->sole();

        // An admin deletes the order (as OrderAdminController::destroy does)...
        DB::transaction(function () use ($order): void {
            app(OrderInventoryService::class)->releaseForOrder($order, null, 'order_deleted');
            $order->delete();
        });
        $this->assertDatabaseHas('order_checkout_keys', ['checkout_key' => $tab['idempotency_key'], 'order_id' => null]);

        // ...and a stale copy of the cart comes back to the session.
        session(['orders.cart.items' => $staleItems, 'orders.cart.checkout_token' => $staleToken]);
        session()->save();

        $this->post(route('orders.store'), $this->payload($tab))->assertRedirect(route('cart.index'));

        $this->assertDatabaseCount('orders', 0);
        $this->assertSame(0, InventoryHold::query()->where('status', InventoryHold::STATUS_ACTIVE)->count());
        $this->assertSame(0.0, (float) $product->fresh()->reserved_stock);
        $this->assertNull(session('orders.cart.items'));
    }

    public function test_consumed_key_is_rejected_even_if_the_cart_copy_survives(): void
    {
        $this->useBrowserSession();
        $product = $this->product();
        $this->post(route('cart.store'), ['product_id' => $product->id, 'qty' => 1]);
        $tab = $this->renderCheckout();
        // Consumed by an order that was deleted afterwards (order_id set to NULL).
        DB::table('order_checkout_keys')->insert(['checkout_key' => $tab['idempotency_key'], 'order_id' => null, 'created_at' => now()]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage(CreateOrderAction::CONSUMED_CART_MESSAGE);

        app(CreateOrderAction::class)->execute(null, CreateOrderData::fromArray([
            'contact_name' => 'Invitado',
            'contact_email' => 'invitado@test.com',
            'phone' => '3001112233',
            'company_name' => 'Empresa',
            'company_nit' => '900111222',
            'company_address' => 'Calle 1',
            'city' => 'Bogota',
            'department' => 'Cundinamarca',
            'items' => [['product_id' => $product->id, 'variant_id' => null, 'qty' => 1, 'unit_label' => 'unidades']],
            'idempotency_key' => $tab['idempotency_key'],
        ]));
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
