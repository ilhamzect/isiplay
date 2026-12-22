<?php

namespace App\Domain\Notification;

use App\Events\OrderCompleted;
use App\Events\OrderFailed;
use App\Events\OrderPaid;
use App\Events\OrderPlaced;
use App\Events\OrderRefunded;
use App\Jobs\SendOrderNotification;
use Illuminate\Events\Dispatcher;

class OrderNotificationSubscriber
{
    private const EVENTS = [
        OrderPlaced::class => 'order_created',
        OrderPaid::class => 'order_paid',
        OrderCompleted::class => 'order_success',
        OrderFailed::class => 'order_failed',
        OrderRefunded::class => 'order_refunded',
    ];

    public function handle(object $event): void
    {
        SendOrderNotification::dispatch($event->order->id, self::EVENTS[$event::class]);
    }

    public function subscribe(Dispatcher $events): array
    {
        return array_fill_keys(array_keys(self::EVENTS), 'handle');
    }
}
