<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Catalog\Models\Product;
use App\Modules\Orders\Actions\CreateOrderAction;
use App\Modules\Orders\DTOs\CreateOrderData;
use App\Modules\Orders\Events\OrderPlaced;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Pricing\DistributorTierResolver;
use App\Modules\Orders\Pricing\OrderPricingCalculator;
use App\Modules\Orders\Pricing\OrderPricingSnapshotMapper;
use App\Modules\Orders\Services\AdvisorProvider;
use App\Modules\Orders\Services\OrderAdvisorResolver;
use App\Modules\Orders\Services\OrderInventoryService;
use App\Modules\Orders\Services\OrderStatusTransitionService;
use App\Modules\Orders\Services\Payment\OrderPaymentService;
use App\Modules\Shared\Enums\DistributorTier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class OrderAdvisorRoutingTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_pricing_fallback_does_not_create_advisor_snapshots(): void
    {
        Event::fake([OrderPlaced::class]);
        $product = Product::factory()->create(['price' => 10000, 'stock' => 10, 'is_active' => true]);
        $action = $this->makeAction();

        $order = $action->execute(null, $this->orderData($product));

        $this->assertSame(DistributorTier::Silver, $order->distributor_tier_snapshot);
        $this->assertNull($order->distributor_id);
        $this->assertNull($order->advisor_name_snapshot);
        $this->assertNull($order->advisor_email_snapshot);
        $this->assertNull($order->advisor_whatsapp_snapshot);
    }

    public function test_gold_client_order_goes_to_its_own_advisor_and_keeps_it(): void
    {
        Event::fake([OrderPlaced::class]);
        $advisor = CommercialAdvisor::factory()->create([
            'name' => 'Sebastian',
            'email' => 'sebastian@example.test',
            'whatsapp' => '573212591209',
        ]);
        $distributor = Distributor::factory()->gold()->create(['commercial_advisor_id' => $advisor->id]);
        $user = User::factory()->create(['distributor_id' => $distributor->id]);
        $product = Product::factory()->create(['price' => 10000, 'stock' => 10, 'is_active' => true]);

        $order = $this->makeAction()->execute($user, $this->orderData($product));

        $this->assertSame('Sebastian', $order->advisor_name_snapshot);
        $this->assertSame('sebastian@example.test', $order->advisor_email_snapshot);
        $this->assertSame('573212591209', $order->advisor_whatsapp_snapshot);

        $distributor->update(['commercial_advisor_id' => CommercialAdvisor::factory()->create()->id]);

        $this->assertSame('Sebastian', $order->fresh()->advisor_name_snapshot);
        $this->assertSame('sebastian@example.test', $order->fresh()->advisor_email_snapshot);
    }

    public function test_advisor_channels_are_validated_independently(): void
    {
        $distributor = Distributor::factory()->create([
            'commercial_advisor_id' => CommercialAdvisor::factory()->create([
                'name' => 'Nombre válido',
                'email' => 'correo inválido',
                'whatsapp' => '573001112233',
            ])->id,
        ]);

        $advisor = app(AdvisorProvider::class)->forDistributor($distributor);

        $this->assertNotNull($advisor);
        $this->assertSame('Nombre válido', $advisor->validName());
        $this->assertNull($advisor->validEmail());
        $this->assertSame('573001112233', $advisor->validWhatsapp());
        $this->assertStringStartsWith('https://wa.me/573001112233', (string) $advisor->whatsappUrl('Hola'));
    }

    private function makeAction(): CreateOrderAction
    {
        $statusService = $this->createMock(OrderStatusTransitionService::class);
        $statusService->expects($this->once())->method('recordInitialStatus');
        $inventoryService = $this->createMock(OrderInventoryService::class);
        $inventoryService->expects($this->once())->method('holdForOrder');

        return new CreateOrderAction(
            $statusService,
            $inventoryService,
            new DistributorTierResolver,
            app(OrderPricingCalculator::class),
            app(OrderPaymentService::class),
            app(OrderPricingSnapshotMapper::class),
            app(AdvisorProvider::class),
            app(OrderAdvisorResolver::class),
        );
    }

    private function orderData(Product $product): CreateOrderData
    {
        return new CreateOrderData(
            contactName: 'Comprador Test',
            contactEmail: 'comprador@example.test',
            phone: '3001234567',
            companyName: 'Empresa Test',
            companyNit: '9001234567',
            companyAddress: 'Calle 123',
            city: 'Bogota',
            department: 'Cundinamarca',
            notes: null,
            items: [[
                'product_id' => $product->id,
                'variant_id' => null,
                'qty' => 1,
                'unit_label' => 'unidad',
            ]],
        );
    }
}
