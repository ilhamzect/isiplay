<?php

namespace App\Domain\Ordering;

use RuntimeException;

class InvalidTransition extends RuntimeException
{
    public static function make(string $invoice, OrderStatus $from, OrderStatus $to): self
    {
        return new self("Order {$invoice} cannot go from {$from->value} to {$to->value}.");
    }
}
