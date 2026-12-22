<?php

namespace App\Jobs;

use App\Domain\Notification\Notifier;
use App\Models\Order;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendOrderNotification implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public int $orderId, public string $event) {}

    public function handle(Notifier $notifier): void
    {
        if ($order = Order::find($this->orderId)) {
            $notifier->order($order, $this->event);
        }
    }
}
