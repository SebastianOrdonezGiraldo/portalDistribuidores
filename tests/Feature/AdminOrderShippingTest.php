<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Jobs\SendOrderStatusNoticeJob;
use App\Modules\Orders\Mail\OrderStatusCustomerMail;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\OrderStatusNotice;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AdminOrderShippingTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $advisor = CommercialAdvisor::factory()->create(['name' => 'Asesora Actual', 'email' => 'actual@example.com', 'whatsapp' => '3001112233', 'is_active' => true]);
        $distributor = Distributor::factory()->create(['commercial_advisor_id' => $advisor->id]);
        $this->admin = User::factory()->admin()->create();
        $this->customer = User::factory()->create(['role' => UserRole::Distributor, 'distributor_id' => $distributor->id, 'email_verified_at' => now()]);
    }

    public function test_dispatching_saves_the_tracking_number_suggests_the_carrier_and_tells_the_customer(): void
    {
        $order = $this->order(OrderStatus::Sold);

        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))->assertSee('Número de guía');
        $this->changeStatus($order, OrderStatus::Dispatched, ['tracking_number' => ' 2258298191 '])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', fn (string $status): bool => str_contains($status, 'Le avisamos al cliente'));

        $this->assertDatabaseHas('orders', ['id' => $order->id, 'status' => 'dispatched', 'tracking_number' => '2258298191', 'shipping_carrier' => 'servientrega']);
        Queue::assertPushed(SendOrderStatusNoticeJob::class, fn ($job): bool => $job->orderId === $order->id && $job->notice === OrderStatusNotice::Dispatched);
    }

    public function test_every_action_of_a_dispatched_order_says_what_it_does(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.orders.show', $this->order(OrderStatus::Dispatched)))
            ->assertOk()
            ->assertSee('Marcar como entregado')
            ->assertSee('Marcar como enviado')
            ->assertDontSee('Actualizar estado');

        // "Cancelar" next to "¿Cancelar pedido?" did not say which one was cancelled.
        $this->assertMatchesRegularExpression('/data-confirm-cancel[^>]*>\s*Volver\s*</', (string) $response->getContent());
    }

    public function test_dispatching_needs_a_tracking_number_or_a_note(): void
    {
        $order = $this->order(OrderStatus::Sold);

        $this->changeStatus($order, OrderStatus::Dispatched)->assertSessionHasErrors();
        $this->changeStatus($order, OrderStatus::Dispatched, ['tracking_number' => '612345'])->assertSessionHasErrors();
        $this->changeStatus($order, OrderStatus::Dispatched, ['tracking_number' => '<b>1</b>'])->assertSessionHasErrors('tracking_number');
        $this->assertSame(OrderStatus::Sold, $order->refresh()->status);
        Queue::assertNothingPushed();

        $this->changeStatus($order, OrderStatus::Dispatched, ['note' => 'Lo recogen en bodega'])->assertSessionHasNoErrors();
        $this->assertSame(OrderStatus::Dispatched, $order->refresh()->status);
        $this->assertNull($order->tracking_number);
    }

    public function test_the_tracking_number_can_be_corrected_and_the_customer_is_told_once(): void
    {
        $order = $this->order(OrderStatus::Dispatched, ['tracking_number' => '2258298191', 'shipping_carrier' => 'servientrega']);
        $save = fn (array $data) => $this->actingAs($this->admin)->patch(route('admin.orders.shipping', $order), $data);

        $save(['tracking_number' => '957000255300', 'shipping_carrier' => 'Transportes del Café'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('orders', ['id' => $order->id, 'tracking_number' => '957000255300', 'shipping_carrier' => 'Transportes del Café']);
        $this->assertSame('Guía de envío actualizada', $order->statusHistory()->first()->title());

        $save(['tracking_number' => '957000255300', 'shipping_carrier' => 'Transportes del Café'])->assertSessionHasNoErrors();
        $save(['tracking_number' => ''])->assertSessionHasErrors('tracking_number');
        Queue::assertPushedTimes(SendOrderStatusNoticeJob::class, 1);
    }

    public function test_an_order_that_has_not_left_takes_no_tracking_number(): void
    {
        $order = $this->order(OrderStatus::Sold);

        $this->actingAs($this->admin)->patch(route('admin.orders.shipping', $order), ['tracking_number' => '2258298191'])->assertSessionHasErrors();

        $this->assertNull($order->refresh()->tracking_number);
        $this->actingAs($this->customer)->patch(route('admin.orders.shipping', $order), ['tracking_number' => '2258298191'])->assertForbidden();
    }

    public function test_cancelling_tells_the_customer_the_reason_and_other_changes_do_not_write(): void
    {
        $cancelled = $this->order(OrderStatus::Sold);
        $delivered = $this->order(OrderStatus::Dispatched);

        $this->changeStatus($delivered, OrderStatus::Delivered)->assertSessionHasNoErrors();
        Queue::assertNothingPushed();

        $this->changeStatus($cancelled, OrderStatus::Cancelled, ['note' => 'Sin existencias'])->assertSessionHasNoErrors();
        Queue::assertPushed(SendOrderStatusNoticeJob::class, fn ($job): bool => $job->notice === OrderStatusNotice::Cancelled && $job->reason === 'Sin existencias');
    }

    public function test_the_mail_carries_the_shipment_and_the_advisor_assigned_today(): void
    {
        Mail::fake();
        $order = $this->order(OrderStatus::Dispatched, ['tracking_number' => '2258298191', 'shipping_carrier' => 'servientrega', 'advisor_name_snapshot' => 'Asesor Anterior', 'advisor_email_snapshot' => 'anterior@example.com']);

        app()->call([new SendOrderStatusNoticeJob($order->id, OrderStatusNotice::Dispatched), 'handle']);

        Mail::assertSent(OrderStatusCustomerMail::class, function (OrderStatusCustomerMail $mail) use ($order): bool {
            $mail->assertTo($order->contact_email);
            $mail->assertHasSubject("Tu pedido {$order->oc_number} va en camino | Import Corporal");

            foreach (['2258298191', 'Servientrega', 'Asesora Actual', 'wa.me/573001112233', route('empresa.orders.show', $order)] as $text) {
                $mail->assertSeeInHtml($text);
                $mail->assertSeeInText($text);
            }
            $mail->assertDontSeeInHtml('Asesor Anterior');

            return true;
        });
    }

    public function test_the_cancellation_mail_talks_about_the_receipt_only_when_there_is_one(): void
    {
        $paid = $this->order(OrderStatus::Cancelled, ['payment_method' => PaymentMethod::cases()[0], 'payment_status' => PaymentStatus::Validated, 'payment_receipt_path' => 'x.jpg']);
        $quote = $this->order(OrderStatus::Cancelled, ['user_id' => null]);

        (new OrderStatusCustomerMail($paid, OrderStatusNotice::Cancelled, null, 'Sin existencias'))
            ->assertSeeInHtml('Sin existencias')
            ->assertSeeInHtml('Nos enviaste un comprobante de pago');
        (new OrderStatusCustomerMail($quote, OrderStatusNotice::Cancelled))
            ->assertSeeInHtml("Tu cotización {$quote->oc_number} fue cancelada")
            ->assertDontSeeInHtml('comprobante')
            ->assertDontSeeInHtml('Motivo')
            ->assertDontSeeInHtml('Ver mi pedido');
    }

    public function test_the_customer_sees_the_shipment_only_after_it_leaves(): void
    {
        $sold = $this->order(OrderStatus::Sold);
        $sent = $this->order(OrderStatus::Dispatched, ['tracking_number' => '2258298191', 'shipping_carrier' => 'servientrega']);
        $withoutNumber = $this->order(OrderStatus::Dispatched);

        $this->actingAs($this->customer);
        $this->get(route('empresa.orders.show', $sold))->assertOk()->assertDontSee('guía');
        $this->get(route('empresa.orders.show', $sent))->assertSee('2258298191')->assertSee('Servientrega');
        $this->get(route('empresa.orders.show', $withoutNumber))->assertSee('Este envío no tiene número de guía');
    }

    /** @param array<string, mixed> $attributes */
    private function order(OrderStatus $status, array $attributes = []): Order
    {
        return Order::factory()->create([
            'distributor_id' => $this->customer->distributor_id,
            'user_id' => $this->customer->id,
            'status' => $status,
            'payment_status' => PaymentStatus::NotApplicable,
            ...$attributes,
        ]);
    }

    /** @param array<string, string> $data */
    private function changeStatus(Order $order, OrderStatus $status, array $data = []): TestResponse
    {
        return $this->actingAs($this->admin)->patch(route('admin.orders.status', $order), ['status' => $status->value, ...$data]);
    }
}
