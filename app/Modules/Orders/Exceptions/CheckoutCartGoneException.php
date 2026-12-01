<?php

namespace App\Modules\Orders\Exceptions;

use App\Modules\Shared\Exceptions\DomainException;

/**
 * The database cart read by checkout no longer exists when the order locks it:
 * a concurrent checkout consumed it (caller should look for that order) or it
 * was emptied/expired meanwhile.
 */
final class CheckoutCartGoneException extends DomainException
{
    public function __construct()
    {
        parent::__construct('Tu carrito cambió mientras se confirmaba el pedido. Revisa el checkout e intenta de nuevo.');
    }
}
