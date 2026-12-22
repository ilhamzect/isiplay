<?php

namespace App\Jobs;

use App\Domain\Fulfilment\FulfilmentService;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class FulfilOrder implements ShouldQueue
{
    use Queueable;

    // Never auto-retry: a second run could send the order to a distributor twice.
    public int $tries = 1;

    public function __construct(public int $orderId) {}

    public function handle(FulfilmentService $fulfilment): void
    {
        if ($order = Order::find($this->orderId)) {
            $fulfilment->fulfil($order);
        }
    }
}
