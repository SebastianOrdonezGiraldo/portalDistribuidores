<?php

namespace App\Modules\StockAlerts\Services;

use App\Models\User;
use App\Modules\Orders\Support\AdvisorWhatsappNormalizer;
use App\Modules\StockAlerts\Enums\StockAlertStatus;
use App\Modules\StockAlerts\Models\StockAlert;
use Illuminate\Support\Facades\DB;

/**
 * Open alerts of a client. Bound as scoped: a catalog page asks once per card
 * and the open alerts are read a single time per request.
 */
class StockAlertService
{
    /** @var array<int, array<string, true>> */
    private array $pendingByUser = [];

    public function __construct(private readonly WhatsAppTemplateSender $whatsapp) {}

    public function isPending(?User $user, int $productId, ?int $variantId = null): bool
    {
        if ($user === null) {
            return false;
        }

        $this->pendingByUser[$user->id] ??= StockAlert::query()
            ->where('user_id', $user->id)
            ->where('status', StockAlertStatus::Pending)
            ->get(['product_id', 'product_variant_id'])
            ->mapWithKeys(fn (StockAlert $alert): array => [$alert->product_id.'-'.$alert->product_variant_id => true])
            ->all();

        return isset($this->pendingByUser[$user->id][$productId.'-'.$variantId]);
    }

    /** WhatsApp is offered only when the client's advisor can actually send it. */
    public function canUseWhatsapp(User $user): bool
    {
        return $this->whatsapp->isEnabled()
            && filled($this->whatsapp->senderIdFor($user->distributor));
    }

    /** Ten-digit mobile from the company profile, when it is a usable one. */
    public function suggestedPhone(User $user): ?string
    {
        $phone = AdvisorWhatsappNormalizer::normalize($user->distributor?->phone);

        return $phone !== null && preg_match('/^573\d{9}$/', $phone) === 1 ? substr($phone, 2) : null;
    }

    public function subscribe(User $user, int $productId, ?int $variantId, bool $byEmail, ?string $whatsappPhone): StockAlert
    {
        return DB::transaction(function () use ($user, $productId, $variantId, $byEmail, $whatsappPhone): StockAlert {
            // Serializes double clicks of the same client, so the second one updates the first.
            User::query()->whereKey($user->id)->lockForUpdate()->first(['id']);

            $alert = StockAlert::query()->firstOrNew([
                'user_id' => $user->id,
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'status' => StockAlertStatus::Pending,
            ]);

            $alert->fill([
                'by_email' => $byEmail,
                'whatsapp_phone' => $whatsappPhone,
                'whatsapp_consented_at' => $whatsappPhone !== null ? now() : null,
            ])->save();

            return $alert;
        });
    }

    public function cancel(User $user, int $productId, ?int $variantId): void
    {
        StockAlert::query()
            ->where('user_id', $user->id)
            ->where('product_id', $productId)
            ->where('product_variant_id', $variantId)
            ->where('status', StockAlertStatus::Pending)
            ->update(['status' => StockAlertStatus::Cancelled]);
    }
}
