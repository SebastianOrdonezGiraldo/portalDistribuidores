<?php

namespace App\Modules\StockAlerts\Jobs;

use App\Modules\StockAlerts\Enums\AlertChannel;
use App\Modules\StockAlerts\Enums\DeliveryStatus;
use App\Modules\StockAlerts\Enums\StockAlertStatus;
use App\Modules\StockAlerts\Exceptions\WhatsAppRejectedException;
use App\Modules\StockAlerts\Mail\BackInStockMail;
use App\Modules\StockAlerts\Models\StockAlert;
use App\Modules\StockAlerts\Services\WhatsAppTemplateSender;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * Delivers one alert through one channel, so a WhatsApp failure never repeats
 * or blocks the email.
 *
 * The channel is claimed (queued -> sending) before sending. If the worker dies
 * mid-send the claim stays: a lost notice is preferred over a repeated one.
 */
class SendStockAlertJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly int $alertId,
        public readonly AlertChannel $channel,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(WhatsAppTemplateSender $whatsapp): void
    {
        $alert = StockAlert::query()
            ->with(['user.distributor.commercialAdvisor', 'product', 'variant.attributeValue'])
            ->find($this->alertId);

        if ($alert === null || $alert->status !== StockAlertStatus::Notified) {
            return;
        }

        if (! $alert->itemIsAvailable() && $this->reopen($alert)) {
            return;
        }

        if (! $this->move(DeliveryStatus::Queued, DeliveryStatus::Sending)) {
            return;
        }

        $user = $alert->user;

        if ($user === null || ! $user->isActive() || ! $user->distributor?->isActive() || ! $alert->itemIsAvailable()) {
            $this->move(DeliveryStatus::Sending, DeliveryStatus::Skipped);

            return;
        }

        try {
            if ($this->channel === AlertChannel::Email) {
                Mail::to($user->email)->send(new BackInStockMail($alert));
                $this->move(DeliveryStatus::Sending, DeliveryStatus::Sent);
            } else {
                $this->sendWhatsapp($alert, $whatsapp);
            }
        } catch (WhatsAppRejectedException $exception) {
            $this->move(DeliveryStatus::Sending, DeliveryStatus::Failed, ['whatsapp_error' => Str::limit($exception->getMessage(), 250)]);
            Log::warning('stock_alert.whatsapp_rejected', ['alert_id' => $alert->id, 'error' => $exception->getMessage()]);
        } catch (Throwable $exception) {
            $this->move(DeliveryStatus::Sending, DeliveryStatus::Queued);

            throw $exception;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $this->move(DeliveryStatus::Queued, DeliveryStatus::Failed);
        Log::error('stock_alert.failed', [
            'alert_id' => $this->alertId,
            'channel' => $this->channel->value,
            'error' => $exception === null ? null : $exception::class,
        ]);
    }

    private function sendWhatsapp(StockAlert $alert, WhatsAppTemplateSender $whatsapp): void
    {
        if (! $whatsapp->mayReceive((string) $alert->whatsapp_phone)) {
            $this->move(DeliveryStatus::Sending, DeliveryStatus::Skipped);

            return;
        }

        $messageId = $whatsapp->sendBackInStock($alert);
        $this->move(DeliveryStatus::Sending, DeliveryStatus::Sent, ['whatsapp_message_id' => $messageId]);
    }

    /** Sold out again before the client was told: wait for the next arrival. */
    private function reopen(StockAlert $alert): bool
    {
        $untouched = fn (string $column) => fn ($query) => $query
            ->whereNull($column)
            ->orWhere($column, DeliveryStatus::Queued->value);

        try {
            return DB::transaction(fn (): int => StockAlert::query()
                ->whereKey($alert->id)
                ->where('status', StockAlertStatus::Notified)
                ->where($untouched('email_status'))
                ->where($untouched('whatsapp_status'))
                ->update([
                    'status' => StockAlertStatus::Pending,
                    'notified_at' => null,
                    'email_status' => null,
                    'whatsapp_status' => null,
                ])) === 1;
        } catch (UniqueConstraintViolationException) {
            // The client already asked again; that newer alert takes over.
            return false;
        }
    }

    /** @param array<string, string> $extra */
    private function move(DeliveryStatus $from, DeliveryStatus $to, array $extra = []): bool
    {
        $column = $this->channel->statusColumn();

        return StockAlert::query()
            ->whereKey($this->alertId)
            ->where($column, $from)
            ->update([$column => $to, ...$extra]) === 1;
    }
}
