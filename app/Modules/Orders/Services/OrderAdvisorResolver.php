<?php

namespace App\Modules\Orders\Services;

use App\Modules\Orders\DTOs\AdvisorData;
use App\Modules\Orders\Models\Order;

final class OrderAdvisorResolver
{
    public function __construct(
        private readonly AdvisorProvider $provider,
    ) {}

    public function snapshotFor(Order $order): ?AdvisorData
    {
        $advisor = new AdvisorData(
            name: $order->advisor_name_snapshot,
            email: $order->advisor_email_snapshot,
            whatsapp: $order->advisor_whatsapp_snapshot,
        );

        return $advisor->validName() !== null
            || $advisor->validEmail() !== null
            || $advisor->validWhatsapp() !== null
            ? $advisor
            : null;
    }

    public function currentForOrder(Order $order): ?AdvisorData
    {
        return $this->provider->forDistributor($order->distributor);
    }

    public function notificationEmail(Order $order): ?string
    {
        $snapshotEmail = trim((string) $order->advisor_email_snapshot);

        if (filter_var($snapshotEmail, FILTER_VALIDATE_EMAIL)) {
            return $snapshotEmail;
        }

        $currentEmail = $this->currentForOrder($order)?->validEmail();

        if ($currentEmail !== null) {
            return $currentEmail;
        }

        $legacyEmail = trim((string) config('mail.order_notification_to'));

        return filter_var($legacyEmail, FILTER_VALIDATE_EMAIL) ? $legacyEmail : null;
    }

    /**
     * @return array<string, string|null>
     */
    public function snapshotAttributes(?AdvisorData $advisor): array
    {
        return [
            'advisor_name_snapshot' => $advisor?->validName(),
            'advisor_email_snapshot' => $advisor?->validEmail(),
            'advisor_whatsapp_snapshot' => $advisor?->validWhatsapp(),
        ];
    }
}
