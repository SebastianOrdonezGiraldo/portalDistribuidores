<?php

namespace App\Modules\Orders\Services\Payment;

use App\Models\User;
use App\Modules\Orders\Jobs\SendAdvisorPaymentNoticeJob;
use App\Modules\Orders\Jobs\SendPaymentStatusNotificationJob;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Models\OrderPaymentReview;
use App\Modules\Orders\Services\OrderStatusTransitionService;
use App\Modules\Orders\Support\BusinessHours;
use App\Modules\Orders\Support\OrderLinks;
use App\Modules\Orders\Support\PaymentDeadline;
use App\Modules\Shared\Enums\AdvisorPaymentNotice;
use App\Modules\Shared\Enums\OrderStatus;
use App\Modules\Shared\Enums\PaymentStatus;
use App\Modules\Shared\Exceptions\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Admin and system mutations of payment_status, including expiry + HOLD release.
 */
class OrderPaymentService
{
    public function __construct(
        private readonly OrderStatusTransitionService $statusTransitionService,
        private readonly PaymentUploadTokenService $tokenService,
    ) {}

    public function reservationTtlMinutes(): int
    {
        return max(5, (int) config('commerce.payment.manual_reservation_ttl_minutes', 45));
    }

    /**
     * @throws DomainException
     */
    public function validate(Order $order, ?User $actor = null): Order
    {
        if ($order->payment_status !== PaymentStatus::Confirming) {
            throw new DomainException('Solo se pueden validar pedidos con comprobante en revisión.');
        }

        $validated = DB::transaction(function () use ($order, $actor): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status !== PaymentStatus::Confirming) {
                throw new DomainException('Solo se pueden validar pedidos con comprobante en revisión.');
            }

            $this->assertOpen($locked);

            $locked->update([
                'payment_status' => PaymentStatus::Validated,
            ]);

            $this->recordReview($locked, OrderPaymentReview::VALIDATED, $actor);

            return $locked->refresh();
        });

        $this->dispatchNotification($validated, 'validated');

        return $validated;
    }

    /**
     * @throws DomainException
     */
    public function reject(Order $order, ?User $actor, string $note): Order
    {
        if ($order->payment_status !== PaymentStatus::Confirming) {
            throw new DomainException('Solo se pueden rechazar comprobantes en revisión.');
        }

        $note = trim($note);

        if ($note === '') {
            throw new DomainException('Escribe el motivo del rechazo: el cliente lo recibirá por correo.');
        }

        $receiptPath = null;

        $rejected = DB::transaction(function () use ($order, $actor, $note, &$receiptPath): Order {
            /** @var Order $locked */
            $locked = Order::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->payment_status !== PaymentStatus::Confirming) {
                throw new DomainException('Solo se pueden rechazar comprobantes en revisión.');
            }

            $this->assertOpen($locked);
            $receiptPath = $locked->payment_receipt_path;

            $locked->update([
                'payment_status' => PaymentStatus::Rejected,
                'payment_receipt_path' => null,
                'payment_receipt_filename' => null,
                'payment_receipt_uploaded_at' => null,
                // New upload window with the same reservation TTL.
                'payment_reservation_expires_at' => now()->addMinutes($this->reservationTtlMinutes()),
            ]);

            $this->recordReview($locked, OrderPaymentReview::REJECTED, $actor, $note);

            return $locked->refresh();
        });

        $this->deleteReceiptBestEffort($rejected, $receiptPath);
        $this->dispatchNotification($rejected, 'rejected');

        return $rejected;
    }

    /**
     * Expire a single pending/rejected upload window: mark expired + cancel (releases HOLD).
     * Idempotent: skips if payment_status is no longer in an expirable state.
     */
    public function expirePendingUpload(Order $order): bool
    {
        try {
            $didExpire = DB::transaction(function () use ($order): bool {
                /** @var Order|null $locked */
                $locked = Order::query()->whereKey($order->id)->lockForUpdate()->first();

                if (! $locked) {
                    return false;
                }

                $expirable = in_array($locked->payment_status, [
                    PaymentStatus::PendingUpload,
                    PaymentStatus::Rejected,
                ], true);

                if (! $expirable) {
                    return false;
                }

                if ($locked->payment_reservation_expires_at === null
                    || $locked->payment_reservation_expires_at->isFuture()) {
                    return false;
                }

                $locked->update([
                    'payment_status' => PaymentStatus::Expired,
                    'payment_reservation_expires_at' => null,
                ]);

                if ($locked->status === OrderStatus::Submitted) {
                    $this->statusTransitionService->transition(
                        $locked,
                        OrderStatus::Cancelled,
                        null,
                        'Pago no completado: reserva de stock expirada.',
                    );
                }

                return true;
            });
        } catch (Throwable $exception) {
            Log::error('payment.expire_failed', [
                'order_id' => $order->id,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }

        if ($didExpire) {
            $this->dispatchNotification($order->refresh(), 'expired');

            if ($order->status === OrderStatus::Cancelled) {
                $this->notifyAdvisor($order, AdvisorPaymentNotice::OrderExpired);
            }
        }

        return $didExpire;
    }

    /**
     * Process all overdue pending_upload / rejected reservations.
     *
     * @return array{expired: int, failed: int}
     */
    public function expireOverdueReservations(): array
    {
        $expired = 0;
        $failed = 0;

        Order::query()
            ->whereIn('payment_status', [
                PaymentStatus::PendingUpload->value,
                PaymentStatus::Rejected->value,
            ])
            ->whereNotNull('payment_reservation_expires_at')
            ->where('payment_reservation_expires_at', '<', now())
            ->orderBy('id')
            ->chunkById(50, function ($orders) use (&$expired, &$failed): void {
                foreach ($orders as $order) {
                    try {
                        if ($this->expirePendingUpload($order)) {
                            $expired++;
                        }
                    } catch (Throwable $exception) {
                        $failed++;
                        Log::error('payment.expire_batch_item_failed', [
                            'order_id' => $order->id,
                            'message' => $exception->getMessage(),
                        ]);
                    }
                }
            });

        return ['expired' => $expired, 'failed' => $failed];
    }

    /**
     * Magic link to upload the receipt from another device, or null when the
     * order no longer accepts receipts.
     */
    public function uploadUrlFor(Order $order, ?int $ttlMinutes = null): ?string
    {
        if (! $order->requiresManualPayment() || ! $order->acceptsPaymentReceipt()) {
            return null;
        }

        $token = $this->issueUploadTokenBestEffort($order, $ttlMinutes);

        return $token === null ? null : $this->tokenService->uploadUrl($order, $token);
    }

    /**
     * Link for customer emails. Company users open the order (login required). A
     * guest has no account to come back with, so they get an upload link that
     * lasts until the deadline.
     */
    public function customerActionUrl(Order $order): string
    {
        if ($order->user === null && $order->awaitsPaymentReceipt()) {
            $minutes = (int) ceil(PaymentDeadline::secondsLeft($order) / 60);
            $uploadUrl = $this->uploadUrlFor($order, $minutes > 0 ? $minutes : null);

            if ($uploadUrl !== null) {
                return $uploadUrl;
            }
        }

        return OrderLinks::detail($order, $order->user).'#pago';
    }

    /**
     * @throws DomainException
     */
    private function assertOpen(Order $order): void
    {
        if ($order->isClosed()) {
            throw new DomainException("Este pedido está {$order->status->label()}: su pago ya no se puede revisar.");
        }
    }

    private function recordReview(Order $order, string $decision, ?User $actor, ?string $note = null): void
    {
        $order->paymentReviews()->create([
            'reviewed_by_user_id' => $actor?->id,
            'decision' => $decision,
            'note' => $note,
        ]);
    }

    private function deleteReceiptBestEffort(Order $order, ?string $path): void
    {
        if (! filled($path)) {
            return;
        }

        try {
            Storage::disk(PaymentReceiptUploadService::diskName())->delete($path);
        } catch (Throwable $exception) {
            Log::warning('payment.rejected_receipt_delete_failed', [
                'order_id' => $order->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function issueUploadTokenBestEffort(Order $order, ?int $ttlMinutes = null): ?string
    {
        try {
            return $this->tokenService->issue($order, $ttlMinutes);
        } catch (Throwable $exception) {
            Log::warning('payment.token_issue_failed', [
                'order_id' => $order->id,
                'message' => $exception->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * One reminder per receipt after the configured office time without review.
     * Old backlog is left out so the first run does not flood the advisors.
     */
    public function remindPendingReviews(): int
    {
        if (! BusinessHours::isOpen(now())) {
            return 0;
        }

        $sent = 0;
        $orders = Order::query()
            ->withPaymentToReview()
            ->whereNull('payment_review_reminded_at')
            ->where('payment_receipt_uploaded_at', '>=', now()->subDays(7))
            ->get();

        foreach ($orders as $order) {
            $waited = BusinessHours::minutesBetween($order->payment_receipt_uploaded_at, now());

            if ($waited < (int) config('commerce.payment.review_reminder_minutes', 120)) {
                continue;
            }

            if ($this->notifyAdvisor($order, AdvisorPaymentNotice::ReviewReminder)) {
                $order->update(['payment_review_reminded_at' => now()]);
                $sent++;
            }
        }

        return $sent;
    }

    private function notifyAdvisor(Order $order, AdvisorPaymentNotice $notice): bool
    {
        try {
            SendAdvisorPaymentNoticeJob::dispatch($order->id, $notice);

            return true;
        } catch (Throwable $exception) {
            Log::error('payment.advisor_notice.dispatch_failed', [
                'order_id' => $order->id,
                'notice' => $notice->value,
                'message' => $exception->getMessage(),
            ]);

            return false;
        }
    }

    private function dispatchNotification(Order $order, string $kind): void
    {
        try {
            SendPaymentStatusNotificationJob::dispatch($order->id, $kind);
        } catch (Throwable $exception) {
            Log::warning('payment.notification_dispatch_failed', [
                'order_id' => $order->id,
                'kind' => $kind,
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
