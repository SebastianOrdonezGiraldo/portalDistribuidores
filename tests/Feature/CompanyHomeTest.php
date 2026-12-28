<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderItem;
use App\Modules\Orders\Services\Cart\CartService;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyHomeTest extends TestCase
{
    use RefreshDatabase;

    private Distributor $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Distributor::factory()->create();
        $this->actingAs(User::factory()->create(['distributor_id' => $this->company->id]));
    }

    public function test_new_company_sees_a_way_to_start_and_nothing_pending(): void
    {
        $this->home()->assertSee('Hacer un pedido')->assertSee('Aquí verás tus pedidos')
            ->assertDontSee('Tienes pendiente')->assertDontSee('Lo que más pides')
            ->assertDontSee(route('checkout.show'), false);
    }

    public function test_pending_block_lists_receipts_rejected_quotes_and_the_cart(): void
    {
        $pay = ['payment_method' => PaymentMethod::cases()[0], 'status' => OrderStatus::Submitted];
        $due = $this->order([...$pay, 'payment_status' => PaymentStatus::PendingUpload, 'payment_reservation_expires_at' => now()->addHour()]);
        $this->order([...$pay, 'payment_status' => PaymentStatus::PendingUpload, 'payment_reservation_expires_at' => now()->subHour()]);
        $this->order([...$pay, 'payment_status' => PaymentStatus::PendingUpload, 'status' => OrderStatus::Cancelled]);
        $redo = $this->order([...$pay, 'payment_status' => PaymentStatus::Rejected]);
        $quote = $this->order(['status' => OrderStatus::Rejected, 'approval_note' => 'Falta la dirección']);
        $this->order(['status' => OrderStatus::Rejected, 'updated_at' => now()->subDays(40)]);
        Order::factory()->create(['status' => OrderStatus::Rejected]);
        app(CartService::class)->add(Product::factory()->create(['stock' => 20]), 3);
        app()->forgetInstance(CartService::class);

        $page = $this->home()->assertSee('Falta tu comprobante de '.$due->oc_number)
            ->assertSee('Corrige el comprobante de '.$redo->oc_number)
            ->assertSee('Falta la dirección')->assertSee('3 unidades en el carrito');

        $this->assertSame([$due->id, $redo->id], $page->viewData('receiptsDue')->pluck('id')->all());
        $this->assertSame([$quote->id], $page->viewData('rejectedQuotes')->pluck('id')->all());
    }

    public function test_month_leaves_out_cancelled_rejected_and_older_orders(): void
    {
        $this->order(['status' => OrderStatus::Sold, 'total_amount' => 100_000]);
        $this->order(['status' => OrderStatus::Cancelled, 'total_amount' => 900_000]);
        $this->order(['status' => OrderStatus::Rejected, 'total_amount' => 900_000]);
        $this->order(['status' => OrderStatus::Sold, 'total_amount' => 900_000, 'created_at' => now()->subMonthsNoOverflow(2)]);

        $this->assertEquals(['orders' => 1, 'amount' => 100_000.0], $this->home()->viewData('month'));
    }

    public function test_usual_products_rank_by_orders_and_skip_what_is_not_for_sale(): void
    {
        [$often, $bulk, $retired, $cancelled] = Product::factory()->count(4)->create(['stock' => 50])->all();
        $retired->update(['is_active' => false]);

        $this->buy([$often, 1], [$retired, 5]);
        $this->buy([$often, 1], [$bulk, 40]);
        $this->buy([$cancelled, 9])->update(['status' => OrderStatus::Cancelled]);

        $page = $this->home()->assertSee('Lo que más pides');
        $this->assertSame([$often->id, $bulk->id], $page->viewData('usualProducts')->pluck('id')->all());
    }

    public function test_reorder_skips_only_the_line_short_of_stock(): void
    {
        $short = Product::factory()->create(['name' => 'Escaso', 'stock' => 2]);
        $plenty = Product::factory()->create(['stock' => 50]);
        $order = $this->buy([$short, 10], [$plenty, 4]);

        $this->post(route('empresa.orders.reorder', $order))->assertRedirect(route('cart.index'))
            ->assertSessionHas('warning', fn (string $text) => str_contains($text, 'Escaso (no hay suficientes unidades)'));

        app()->forgetInstance(CartService::class);
        $this->assertSame([$plenty->id], app(CartService::class)->items()->map(fn ($line) => $line['product']->id)->values()->all());
    }

    private function home()
    {
        return $this->get(route('empresa.dashboard'))->assertOk();
    }

    /** @param array<string, mixed> $data */
    private function order(array $data): Order
    {
        return Order::factory()->forDistributor($this->company)->create($data);
    }

    /** @param array{0: Product, 1: int} ...$lines */
    private function buy(array ...$lines): Order
    {
        $order = $this->order(['status' => OrderStatus::Sold]);

        foreach ($lines as [$product, $qty]) {
            OrderItem::factory()->create(['order_id' => $order->id, 'product_id' => $product->id, 'product_name_snapshot' => $product->name, 'qty' => $qty]);
        }

        return $order;
    }
}
