<?php

namespace App\View\Composers;

use App\Modules\Orders\DTOs\AdvisorData;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\Services\OrderAdvisorResolver;
use Illuminate\View\View;

/**
 * Who the client writes to after sending a receipt, with the message ready.
 * It is the advisor assigned today, the same one who gets the payment notice.
 */
class ReceiptAdvisorComposer
{
    public function __construct(private readonly OrderAdvisorResolver $advisors) {}

    public function compose(View $view): void
    {
        /** @var Order $order */
        $order = $view->getData()['order'];
        $advisor = $this->advisors->currentForOrder($order) ?? $this->advisors->snapshotFor($order);

        if ($advisor?->validWhatsapp() === null) {
            $advisor = new AdvisorData(null, null, SupportContactData::forView()['supportWhatsappNumber']);
        }

        $name = $advisor->validName();
        $sender = implode(' de ', array_filter([$order->contact_name, $order->company_name]));

        $view->with([
            'receiptAdvisorName' => $name,
            'receiptAdvisorUrl' => $advisor->whatsappUrl(sprintf(
                'Hola%s, soy %s. Ya pagué el pedido %s por $%s con %s y subí el comprobante al portal. ¿Me confirmas cuando lo revises, por favor?',
                $name === null ? '' : ' '.$name,
                $sender,
                $order->oc_number,
                number_format((float) $order->total_amount, 0, ',', '.'),
                $order->payment_method?->label(),
            )),
        ]);
    }
}
