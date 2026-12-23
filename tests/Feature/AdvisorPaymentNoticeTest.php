<?php

namespace Tests\Feature;

use App\Modules\AuthAccess\Models\Distributor;
use App\Modules\Orders\Jobs\SendAdvisorPaymentNoticeJob;
use App\Modules\Orders\Mail\AdvisorPaymentNoticeMail;
use App\Modules\Orders\Mail\OrderCreatedNotificationMail;
use App\Modules\Orders\Models\CommercialAdvisor;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\Payment\OrderPaymentService;
use App\Modules\Orders\Services\Payment\PaymentReceiptUploadService;
use App\Modules\Orders\Support\BusinessHours;
use App\Modules\Shared\Enums\AdvisorPaymentNotice;
use App\Modules\Shared\Enums\DistributorTier;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentMethod;
use App\Modules\Shared\Enums\PaymentStatus;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdvisorPaymentNoticeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('private');
        config([
            'filesystems.order_pdfs_disk' => 'private',
            'mail.gold_payment_receipt_notification_to' => 'oro@example.test',
            'mail.silver_payment_receipt_notification_to' => 'plata@example.test',
        ]);
    }

    public function test_only_the_assigned_advisor_is_notified_whatever_the_tier(): void
    {
        foreach ([DistributorTier::Gold, DistributorTier::Silver] as $tier) {
            Mail::fake();
            $order = $this->order(['distributor_tier_snapshot' => $tier, 'advisor_email_snapshot' => 'anterior@example.test']);

            app(PaymentReceiptUploadService::class)->upload($order, UploadedFile::fake()->image('pago.jpg', 400, 400));

            Mail::assertSentCount(1);
            Mail::assertSent(AdvisorPaymentNoticeMail::class, fn ($mail) => $mail->hasTo($order->distributor->commercialAdvisor->email)
                && ! $mail->hasTo('oro@example.test') && ! $mail->hasTo('plata@example.test')
                && count($mail->attachments()) === 1
                && str_starts_with($mail->envelope()->subject, 'Revisar pago: '.$order->oc_number));
        }
    }

    public function test_tier_inbox_is_used_only_without_an_active_advisor(): void
    {
        Mail::fake();
        $order = $this->order(['payment_status' => PaymentStatus::Confirming, 'distributor_tier_snapshot' => DistributorTier::Gold]);
        $order->distributor->commercialAdvisor->update(['is_active' => false]);

        SendAdvisorPaymentNoticeJob::dispatchSync($order->id, AdvisorPaymentNotice::ReceiptReceived);

        Mail::assertSent(AdvisorPaymentNoticeMail::class, fn ($mail) => $mail->hasTo('oro@example.test'));
    }

    public function test_upload_queues_the_notice_instead_of_making_the_client_wait(): void
    {
        Queue::fake();
        Mail::fake();

        app(PaymentReceiptUploadService::class)->upload($this->order(), UploadedFile::fake()->image('pago.jpg', 400, 400));

        Mail::assertNothingSent();
        Queue::assertPushed(SendAdvisorPaymentNoticeJob::class, fn ($job) => $job instanceof ShouldQueue && $job->tries === 5);
    }

    public function test_missing_file_still_notifies_and_says_so(): void
    {
        Mail::fake();
        $order = $this->order(['payment_status' => PaymentStatus::Confirming, 'payment_receipt_path' => 'no/existe.jpg']);

        SendAdvisorPaymentNoticeJob::dispatchSync($order->id, AdvisorPaymentNotice::ReceiptReceived);

        Mail::assertSent(AdvisorPaymentNoticeMail::class, function ($mail) {
            $mail->assertSeeInHtml('No pudimos adjuntar');

            return $mail->attachments() === [];
        });
    }

    public function test_reviewed_payment_is_not_announced_late(): void
    {
        Mail::fake();
        $order = $this->order(['payment_status' => PaymentStatus::Validated]);

        SendAdvisorPaymentNoticeJob::dispatchSync($order->id, AdvisorPaymentNotice::ReceiptReceived);

        Mail::assertNothingSent();
    }

    public function test_advisor_is_told_when_the_order_expires(): void
    {
        Mail::fake();
        $order = $this->order(['payment_reservation_expires_at' => now()->subMinute()]);

        app(OrderPaymentService::class)->expirePendingUpload($order);

        Mail::assertSent(AdvisorPaymentNoticeMail::class, fn ($mail) => $mail->hasTo($order->distributor->commercialAdvisor->email)
            && str_starts_with($mail->envelope()->subject, 'Cancelado por falta de pago'));
    }

    public function test_reminder_is_sent_once_after_two_office_hours(): void
    {
        Mail::fake();
        // Friday 16:00: one office hour that day, the rest counts from Monday 8:00.
        $order = $this->order([
            'payment_status' => PaymentStatus::Confirming,
            'payment_receipt_uploaded_at' => CarbonImmutable::parse('2026-12-18 16:00'),
        ]);

        foreach (['2026-12-18 16:59' => 0, '2026-12-19 11:00' => 0, '2026-12-21 08:30' => 0, '2026-12-21 09:00' => 1, '2026-12-21 12:00' => 1] as $moment => $expected) {
            $this->travelTo(CarbonImmutable::parse($moment));
            $this->artisan('payments:remind-review')->assertSuccessful();
            Mail::assertSentCount($expected);
        }

        $this->assertNotNull($order->fresh()->payment_review_reminded_at);
    }

    public function test_reminder_ignores_old_backlog(): void
    {
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2026-12-21 10:00'));
        $this->order(['payment_status' => PaymentStatus::Confirming, 'payment_receipt_uploaded_at' => now()->subMonths(2)]);

        $this->artisan('payments:remind-review')->assertSuccessful();

        Mail::assertNothingSent();
    }

    public function test_business_minutes_skip_nights_and_weekends(): void
    {
        $minutes = fn (string $from, string $to) => BusinessHours::minutesBetween(CarbonImmutable::parse($from), CarbonImmutable::parse($to));

        $this->assertSame(60, $minutes('2026-12-21 10:00', '2026-12-21 11:00'));
        $this->assertSame(90, $minutes('2026-12-21 16:00', '2026-12-22 08:30'));
        $this->assertSame(0, $minutes('2026-12-19 08:00', '2026-12-20 20:00'));
    }

    public function test_new_order_mail_says_if_it_waits_for_payment(): void
    {
        $pay = new OrderCreatedNotificationMail($this->order(), 'pdf');
        $quote = new OrderCreatedNotificationMail($this->order(['payment_method' => null, 'payment_status' => PaymentStatus::NotApplicable]), 'pdf');

        $this->assertStringStartsWith('Pedido nuevo, espera pago', $pay->envelope()->subject);
        $pay->assertSeeInHtml('Te avisaremos cuando envíe el comprobante');
        $this->assertStringStartsWith('Cotización nueva', $quote->envelope()->subject);
        $quote->assertSeeInText('pidió una cotización');
    }

    /** @param array<string, mixed> $attributes */
    private function order(array $attributes = []): Order
    {
        $distributor = Distributor::factory()->create(['commercial_advisor_id' => CommercialAdvisor::factory()]);

        return Order::factory()->create(array_merge([
            'distributor_id' => $distributor->id,
            'status' => OrderStatus::Submitted,
            'payment_method' => PaymentMethod::Nequi,
            'payment_status' => PaymentStatus::PendingUpload,
            'payment_reservation_expires_at' => now()->addMinutes(30),
        ], $attributes));
    }
}
