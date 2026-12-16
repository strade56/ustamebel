<?php

namespace App\Domain\Orders;

use RuntimeException;

class OrderTransitionException extends RuntimeException
{
    /** @param string $key tarjima kaliti (order.error.*) */
    public function __construct(public readonly string $key, public readonly string $from, public readonly string $to)
    {
        parent::__construct("{$key}: {$from} → {$to}");
    }
}
