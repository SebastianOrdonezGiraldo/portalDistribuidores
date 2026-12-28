<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Company\Models\CompanyBranch;
use App\Modules\Company\Services\CompanyBranchService;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPaymentReview;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use App\View\Support\PageTitle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Problems found by walking through the portal as a customer. */
class CustomerWalkthroughTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['distributor_id' => Distributor::factory()->create()->id]);
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes = []): Order
    {
        return Order::factory()->create([
            'user_id' => $this->user->id,
            'distributor_id' => $this->user->distributor_id,
            'status' => OrderStatus::Submitted,
            'payment_status' => PaymentStatus::NotApplicable,
            ...$attributes,
        ]);
    }

    public function test_the_catalog_has_one_search_and_the_side_menu_on_phones(): void
    {
        $html = (string) $this->actingAs($this->user)->get(route('catalog.index'))->assertOk()->getContent();

        $this->assertSame(1, substr_count($html, 'data-portal-tour-target="search"'));
        $this->assertStringContainsString('Abrir menú', $html);
        $this->assertStringContainsString('Ver tutorial', $html);
        $this->assertStringNotContainsString('catalog-header-menu', $html);
    }

    public function test_the_footer_offers_to_log_in_only_to_visitors(): void
    {
        $footer = fn (): string => (string) strstr((string) $this->get(route('catalog.index'))->getContent(), '<footer');

        $this->assertStringContainsString('Iniciar sesión', $footer());
        $this->actingAs($this->user);
        $this->assertStringNotContainsString('Iniciar sesión', $footer());
    }

    public function test_each_tab_is_named_after_its_page(): void
    {
        $order = $this->order(['oc_number' => 'CTC-000777']);

        $this->actingAs($this->user)->get(route('empresa.orders.show', $order))
            ->assertSee('CTC-000777 | Portal Distribuidores</title>', false);
        $this->assertSame('Guantes & "vendas" | Portal Distribuidores', PageTitle::from('', "<h1 class=\"x\">\n Guantes &amp; &quot;vendas&quot; </h1>"));
        $this->assertSame('Portal Distribuidores', PageTitle::from('<p>Sin encabezado</p>'));
    }

    public function test_a_rejected_receipt_says_why_and_not_to_pay_again(): void
    {
        $order = $this->order([
            'payment_status' => PaymentStatus::Rejected,
            'payment_method' => PaymentMethod::Bancolombia,
            'payment_reservation_expires_at' => now()->addMinutes(45),
        ]);
        $order->paymentReviews()->create(['decision' => OrderPaymentReview::REJECTED, 'note' => 'La imagen no se lee']);

        $this->actingAs($this->user)->get(route('empresa.orders.index'))
            ->assertSee('Rechazamos tu comprobante.')
            ->assertSee('La imagen no se lee.')
            ->assertDontSee('Falta tu comprobante de pago.');
        $this->get(route('empresa.orders.show', $order))
            ->assertSee('No pagues de nuevo')
            ->assertSee('Motivo: La imagen no se lee.')
            ->assertSee('Comprobante rechazado');
    }

    public function test_orders_are_found_by_product_city_and_any_capitals(): void
    {
        $found = $this->order(['oc_number' => 'CTC-000001', 'city' => 'Pereira']);
        $found->items()->create([
            'product_name_snapshot' => 'Electrodos Cuadrados', 'sku_snapshot' => 'EL-06',
            'qty' => 2, 'unit_label' => 'unidad', 'price_each' => 10000, 'subtotal' => 20000,
        ]);
        $this->order(['oc_number' => 'CTC-000002', 'city' => 'Cali']);
        $foreign = Order::factory()->create(['distributor_id' => Distributor::factory()->create()->id, 'city' => 'Pereira']);

        $this->actingAs($this->user);

        foreach (['ELECTRODOS', 'el-06', 'pereira', 'ctc-000001'] as $term) {
            $orders = $this->get(route('empresa.orders.index', ['q' => $term]))->assertOk()->viewData('orders');
            $this->assertSame([$found->id], $orders->pluck('id')->all(), $term);
            $this->assertNotContains($foreign->id, $orders->pluck('id')->all());
        }
    }

    public function test_the_first_address_becomes_the_default_only_without_another_one(): void
    {
        $service = app(CompanyBranchService::class);
        $delivery = ['company_address' => 'Calle 10', 'city' => 'Medellín', 'department' => 'Antioquia', 'contact_name' => 'Ana', 'phone' => '3001112233'];

        foreach ([[null, true], ['Calle 1', false]] as [$own, $expected]) {
            $company = Distributor::factory()->create(['address' => $own]);
            $service->saveFromCheckout($company, 'Bodega', $delivery);
            $service->saveFromCheckout($company, 'Otra', [...$delivery, 'company_address' => 'Calle 99']);

            $this->assertSame([$expected, false], CompanyBranch::query()->whereBelongsTo($company, 'distributor')->orderBy('id')->pluck('is_default')->all());
        }
    }
}
