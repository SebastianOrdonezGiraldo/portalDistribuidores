<?php

namespace App\Modules\Orders\Support;

use App\Models\User;
use App\Modules\Orders\Models\Order;

final class OrderLinks
{
    /**
     * Detail page for the given viewer: the "Mis Pedidos" one for company users,
     * the public one (session access) for everybody else.
     */
    public static function detail(Order $order, ?User $viewer): string
    {
        $isCompanyOrder = $viewer !== null
            && $viewer->isDistributor()
            && $viewer->distributor_id !== null
            && $viewer->distributor_id === $order->distributor_id;

        return $isCompanyOrder
            ? route('empresa.orders.show', $order)
            : route('orders.show', $order);
    }
}
