<?php

namespace App\Modules\Orders\Exceptions;

use App\Modules\Orders\Models\Order;
use RuntimeException;

/**
 * Raised when a checkout submission reuses an idempotency key that already
 * produced an order for the same owner. Callers should answer with the
 * existing order instead of an error (double click, browser retry, API retry).
 *
 * Deliberately not a DomainException: it is not a user-facing validation error.
 */
final class DuplicateOrderSubmissionException extends RuntimeException
{
    public function __construct(public readonly Order $order)
    {
        parent::__construct("Order submission already processed as order #{$order->id}.");
    }
}
