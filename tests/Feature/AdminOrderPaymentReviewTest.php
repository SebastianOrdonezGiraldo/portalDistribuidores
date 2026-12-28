<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Orders\Jobs\SendPaymentStatusNotificationJob;
use App\Modules\Orders\Mail\PaymentStatusCustomerMail;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderStatusTransitionService;
use App\Modules\Orders\Services\Payment\OrderPaymentService;
use App\Modules\Orders\Services\Payment\PaymentReceiptUploadService;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminOrderPaymentReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config(['filesystems.order_pdfs_disk' => 'private']);
        $this->admin = User::factory()->admin()->create(['name' => 'Laura Admin']);
    }

    #[DataProvider('unsettledPayments')]
    public function test_cannot_sell_before_the_payment_is_validated(PaymentStatus $paymentStatus): void
    {
        $order = $this->payOrder(['payment_status' => $paymentStatus]);

        $this->actingAs($this->admin)
            ->patch(route('admin.orders.status', $order), ['status' => 'sold', 'note' => 'FVE-1'])
            ->assertSessionHasErrors();

        $this->assertSame(OrderStatus::Submitted, $order->fresh()->status);
        $this->actingAs($this->admin)->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertDontSee('Marcar como vendido')
            ->assertSee('Cancelar pedido');
    }

    /** @return array<string, array{PaymentStatus}> */
    public static function unsettledPayments(): array
    {
        return [
            'sin comprobante' => [PaymentStatus::PendingUpload],
            'por revisar' => [PaymentStatus::Confirming],
            'rechazado' => [PaymentStatus::Rejected],
        ];
    }

    public function test_validating_records_who_did_it_and_unlocks_selling(): void
    {
        Queue::fake();
        $order = $this->payOrder();

        $this->actingAs($this->admin)
            ->post(route('admin.orders.payment.validate', $order))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('order_payment_reviews', [
            'order_id' => $order->id,
            'reviewed_by_user_id' => $this->admin->id,
            'decision' => 'validated',
        ]);
        $this->get(route('admin.orders.show', $order))
            ->assertSee('Marcar como vendido')
            ->assertSeeInOrder(['Historial', 'Pago validado', 'Laura Admin']);
    }

    public function test_rejecting_requires_a_reason(): void
    {
        $order = $this->payOrder();

        $this->actingAs($this->admin)
            ->post(route('admin.orders.payment.reject', $order), ['note' => '  '])
            ->assertSessionHasErrors('note');

        $this->assertSame(PaymentStatus::Confirming, $order->fresh()->payment_status);
    }

    public function test_rejection_reason_is_saved_shown_and_mailed_and_file_is_deleted(): void
    {
        Queue::fake();
        $order = $this->payOrder();
        $path = $order->payment_receipt_path;

        $this->actingAs($this->admin)
            ->post(route('admin.orders.payment.reject', $order), ['note' => 'El valor no coincide'])
            ->assertSessionHasNoErrors();

        Storage::disk('private')->assertMissing($path);
        Queue::assertPushed(SendPaymentStatusNotificationJob::class);
        $order = $order->fresh();
        $this->assertSame('El valor no coincide', $order->paymentRejectionReason());
        $this->get(route('admin.orders.show', $order))->assertSee('El valor no coincide');

        $mail = new PaymentStatusCustomerMail($order, 'rejected', app(OrderPaymentService::class)->customerActionUrl($order));
        $mail->assertSeeInHtml('El valor no coincide');
        $mail->assertSeeInText('El valor no coincide');
        $mail->assertSeeInHtml('antes de la');
    }

    public function test_rejection_mail_job_sends(): void
    {
        Mail::fake();
        $order = $this->payOrder(['payment_status' => PaymentStatus::Rejected, 'payment_receipt_path' => null]);

        SendPaymentStatusNotificationJob::dispatchSync($order->id, 'rejected');

        Mail::assertSent(PaymentStatusCustomerMail::class);
    }

    public function test_cancelled_order_stops_asking_for_the_receipt(): void
    {
        $order = $this->payOrder(['payment_status' => PaymentStatus::PendingUpload, 'payment_receipt_path' => null]);

        $order = app(OrderStatusTransitionService::class)->transition($order, OrderStatus::Cancelled, $this->admin);

        $this->assertFalse($order->awaitsPaymentReceipt());
        $this->assertNull($order->payment_reservation_expires_at);
        $this->expectException(DomainException::class);
        app(PaymentReceiptUploadService::class)->upload($order, UploadedFile::fake()->image('pago.jpg'));
    }

    public function test_cancelled_order_payment_cannot_be_reviewed(): void
    {
        $order = $this->payOrder(['status' => OrderStatus::Cancelled]);

        $this->actingAs($this->admin)
            ->post(route('admin.orders.payment.validate', $order))
            ->assertSessionHasErrors();

        $this->assertSame(PaymentStatus::Confirming, $order->fresh()->payment_status);
    }

    public function test_deleting_the_order_deletes_its_receipts(): void
    {
        $order = $this->payOrder();
        $path = $order->payment_receipt_path;

        $this->actingAs($this->admin)->delete(route('admin.orders.destroy', $order))->assertRedirect();

        $this->assertModelMissing($order);
        Storage::disk('private')->assertMissing($path);
    }

    public function test_receipt_is_shown_inline_only_for_safe_types(): void
    {
        $order = $this->payOrder();

        $inline = $this->actingAs($this->admin)->get(route('admin.orders.payment.receipt', $order).'?inline=1');
        $inline->assertOk()->assertHeader('Content-Type', 'image/jpeg')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('inline', (string) $inline->headers->get('Content-Disposition'));

        $order->update(['payment_receipt_path' => 'orders/payment-receipts/'.$order->id.'/a.html']);
        Storage::disk('private')->put($order->payment_receipt_path, '<script></script>');
        $download = $this->get(route('admin.orders.payment.receipt', $order).'?inline=1');
        $this->assertStringStartsWith('attachment', (string) $download->headers->get('Content-Disposition'));

        $this->actingAs(User::factory()->create())
            ->get(route('admin.orders.payment.receipt', $order).'?inline=1')
            ->assertForbidden();
    }

    public function test_receipt_queue_lists_oldest_first_without_closed_orders(): void
    {
        $recent = $this->payOrder(['oc_number' => 'CTC-RECIENTE', 'payment_receipt_uploaded_at' => now()->subHour()]);
        $old = $this->payOrder(['oc_number' => 'CTC-ANTIGUO', 'payment_receipt_uploaded_at' => now()->subDays(3)]);
        $this->payOrder(['oc_number' => 'CTC-CANCELADO', 'status' => OrderStatus::Cancelled]);

        $this->actingAs($this->admin)
            ->get(route('admin.orders.index', ['payment_status' => 'confirming']))
            ->assertOk()
            ->assertSeeInOrder([$old->oc_number, $recent->oc_number])
            ->assertDontSee('CTC-CANCELADO');

        $this->get(route('admin.dashboard'))->assertSeeInOrder(['>2<', 'comprobantes por revisar'], false);
    }

    public function test_search_ignores_case_and_finds_by_nit(): void
    {
        $this->payOrder(['company_name' => 'Clínica Norte', 'company_nit' => '901555777', 'oc_number' => 'CTC-NORTE']);
        $this->payOrder(['oc_number' => 'CTC-OTRO']);

        foreach (['norte', '901555777'] as $term) {
            $this->actingAs($this->admin)
                ->get(route('admin.orders.index', ['q' => $term]))
                ->assertSee('CTC-NORTE')
                ->assertDontSee('CTC-OTRO');
        }
    }

    /** @param array<string, mixed> $attributes */
    private function payOrder(array $attributes = []): Order
    {
        $order = Order::factory()->create(array_merge([
            'status' => OrderStatus::Submitted,
            'payment_method' => PaymentMethod::Nequi,
            'payment_status' => PaymentStatus::Confirming,
            'payment_receipt_uploaded_at' => now(),
            'payment_reservation_expires_at' => now()->addMinutes(30),
        ], $attributes));

        if (! array_key_exists('payment_receipt_path', $attributes)) {
            $path = "orders/payment-receipts/{$order->id}/pago.jpg";
            Storage::disk('private')->put($path, 'x');
            $order->update(['payment_receipt_path' => $path]);
        }

        return $order;
    }
}
