<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Jobs\SendOrderNotificationEmailJob;
use App\Modules\Orders\Mail\OrderCreatedCustomerPaymentMail;
use App\Modules\Orders\Mail\OrderCreatedCustomerQuotationMail;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Support\PaymentDeadline;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OrderPaymentStepsTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-22 15:32:00');
        $this->user = User::factory()->create(['distributor_id' => Distributor::factory()->create()->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes = []): Order
    {
        return Order::factory()->create(array_merge([
            'user_id' => $this->user->id,
            'distributor_id' => $this->user->distributor_id,
            'contact_email' => 'cliente@example.test',
            'status' => OrderStatus::Submitted,
            'total_amount' => 1234567,
            'payment_status' => PaymentStatus::NotApplicable,
        ], $attributes));
    }

    /** @param array<string, mixed> $attributes */
    private function payOrder(array $attributes = []): Order
    {
        return $this->order(array_merge([
            'payment_status' => PaymentStatus::PendingUpload,
            'payment_method' => PaymentMethod::Bancolombia,
            'payment_reservation_expires_at' => now()->addMinutes(45),
        ], $attributes));
    }

    public function test_confirmation_of_a_pay_order_lets_the_customer_pay_and_upload(): void
    {
        $order = $this->payOrder();

        $this->actingAs($this->user)->get(route('orders.submitted', $order))
            ->assertOk()
            ->assertSee('falta tu pago')
            ->assertSee('$1.234.567')
            ->assertSee('data-payment-copy="1234567"', false)
            ->assertSee('data-payment-copy="75690965348"', false)
            ->assertSee('antes de <strong>las 4:17 p. m.</strong>', false)
            ->assertSee('data-payment-countdown="2700"', false)
            ->assertSee(route('orders.payment-receipt.upload', $order), false)
            ->assertSee(route('empresa.orders.show', $order), false)
            ->assertDontSee('Cotización enviada')
            ->assertDontSee('order_pdf_autodownloaded', false);
    }

    public function test_confirmation_of_a_quote_does_not_mention_payment(): void
    {
        $order = $this->order();

        $this->actingAs($this->user)->get(route('orders.submitted', $order))
            ->assertOk()
            ->assertSee('Cotización enviada')
            ->assertSee('cliente@example.test')
            ->assertSee('order_pdf_autodownloaded', false)
            ->assertDontSee('data-payment-panel', false);
    }

    public function test_company_order_detail_and_list_offer_the_receipt_upload(): void
    {
        $order = $this->payOrder();

        $this->actingAs($this->user)->get(route('empresa.orders.show', $order))
            ->assertOk()
            ->assertSee('Pedido '.$order->oc_number)
            ->assertSee(route('orders.payment-receipt.upload', $order), false);

        $this->actingAs($this->user)->get(route('empresa.orders.index'))
            ->assertOk()
            ->assertSee('Falta tu comprobante de pago.')
            ->assertSee(route('empresa.orders.show', $order).'#pago', false);

        $this->actingAs($this->user)->get(route('empresa.dashboard'))
            ->assertOk()
            ->assertSee('Falta tu comprobante');
    }

    public function test_nothing_asks_for_a_receipt_once_it_is_sent_or_expired(): void
    {
        foreach ([PaymentStatus::Confirming, PaymentStatus::Validated, PaymentStatus::Expired] as $status) {
            $order = $this->payOrder(['payment_status' => $status, 'payment_reservation_expires_at' => null]);

            $this->actingAs($this->user)->get(route('empresa.orders.show', $order))
                ->assertOk()
                ->assertSee($status->label())
                ->assertDontSee('data-payment-copy=', false)
                ->assertDontSee(route('orders.payment-receipt.upload', $order), false);
        }

        $this->actingAs($this->user)->get(route('empresa.orders.index'))
            ->assertOk()
            ->assertDontSee('Falta tu comprobante de pago.');
    }

    public function test_another_company_cannot_open_the_payment_steps(): void
    {
        $order = $this->payOrder();
        $stranger = User::factory()->create(['distributor_id' => Distributor::factory()->create()->id]);

        $this->actingAs($stranger)->get(route('empresa.orders.show', $order))->assertForbidden();
        $this->actingAs($stranger)->get(route('orders.submitted', $order))->assertForbidden();
    }

    public function test_every_method_copies_the_same_account_it_describes(): void
    {
        foreach (PaymentMethod::cases() as $method) {
            $account = $method->account();

            $this->assertNotNull($account);
            $this->assertStringContainsString($account['value'], implode(' ', $method->instructionLines()));
            $this->assertStringNotContainsString($account['value'], implode(' ', $method->supportingLines()));
        }
    }

    public function test_pay_order_email_has_amount_account_deadline_and_link(): void
    {
        $order = $this->payOrder();
        $mail = $this->sentPaymentMail($order);

        $this->assertStringContainsString('Falta tu pago', $mail->envelope()->subject);

        foreach (['assertSeeInHtml', 'assertSeeInText'] as $assert) {
            $mail->{$assert}('$1.234.567');
            $mail->{$assert}('75690965348');
            $mail->{$assert}('4:17 p. m. del 22/12/2026');
            $mail->{$assert}(route('empresa.orders.show', $order).'#pago');
        }
        $mail->assertDontSeeInHtml('no confirma una compra');
    }

    public function test_guest_pay_order_email_has_an_upload_link_valid_until_the_deadline(): void
    {
        $order = $this->payOrder(['user_id' => null, 'distributor_id' => null]);
        $mail = $this->sentPaymentMail($order);

        $this->assertStringContainsString('token=', $mail->actionUrl);

        Carbon::setTestNow(now()->addMinutes(44));
        $this->get($mail->actionUrl)->assertOk()->assertSee('Adjunta tu comprobante');

        Carbon::setTestNow(now()->addMinutes(2));
        $this->get($mail->actionUrl)->assertDontSee('Adjunta tu comprobante');
    }

    public function test_late_pay_order_email_does_not_ask_for_money(): void
    {
        $order = $this->payOrder(['payment_status' => PaymentStatus::Expired, 'payment_reservation_expires_at' => null]);

        $mail = $this->sentPaymentMail($order);
        $mail->assertDontSeeInHtml('75690965348');
        $mail->assertDontSeeInText('75690965348');
    }

    public function test_deadline_wording_agrees_at_one_o_clock(): void
    {
        $order = $this->payOrder(['payment_reservation_expires_at' => '2026-12-22 13:05:00']);

        $this->assertSame('la 1:05 p. m.', PaymentDeadline::label($order));
    }

    public function test_quote_keeps_its_own_email(): void
    {
        $this->sendMail($this->order());

        Mail::assertSent(OrderCreatedCustomerQuotationMail::class);
        Mail::assertNotSent(OrderCreatedCustomerPaymentMail::class);
    }

    private function sentPaymentMail(Order $order): OrderCreatedCustomerPaymentMail
    {
        $this->sendMail($order);
        Mail::assertNotSent(OrderCreatedCustomerQuotationMail::class);

        return Mail::sent(OrderCreatedCustomerPaymentMail::class)->sole();
    }

    private function sendMail(Order $order): void
    {
        Mail::fake();
        Storage::fake('private');
        config(['filesystems.order_pdfs_disk' => 'private']);
        Storage::disk('private')->put('orders/test.pdf', '%PDF-test');
        $order->update(['pdf_path' => 'orders/test.pdf']);

        app()->call([new SendOrderNotificationEmailJob($order->id), 'handle']);
    }
}
