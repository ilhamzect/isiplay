<?php

namespace App\Domain\Ordering;

use App\Models\Order;
use App\Models\OrderLog;
use Illuminate\Support\Facades\DB;

/**
 * The only place an order's status changes. Each transition re-reads the row
 * under a lock, so two webhooks (or a webhook and a poller) racing on the same
 * order can't both move it — the loser sees the new status and either no-ops
 * (same target) or gets InvalidTransition.
 */
class OrderStateMachine
{
    /**
     * @param  array<string, mixed>  $attributes  extra columns to write with the transition
     * @param  array<string, mixed>|null  $payload  stored on the log row (raw webhook, distributor response…)
     * @return bool false when the order was already in $to (idempotent replay), true when it moved
     */
    public function transition(
        Order $order,
        OrderStatus $to,
        ?string $message = null,
        array $attributes = [],
        ?array $payload = null,
        ?int $userId = null,
    ): bool {
        return DB::transaction(function () use ($order, $to, $message, $attributes, $payload, $userId) {
            $locked = Order::whereKey($order->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if ($from === $to) {
                $order->setRawAttributes($locked->getAttributes(), true);

                return false;
            }

            if (! $from->canTransitionTo($to)) {
                throw InvalidTransition::make($locked->invoice, $from, $to);
            }

            $locked->forceFill($attributes + $this->timestampsFor($to, $locked));
            $locked->status = $to;
            $locked->save();

            OrderLog::create([
                'order_id' => $locked->id,
                'from_status' => $from->value,
                'to_status' => $to->value,
                'event' => 'status_changed',
                'message' => $message,
                'payload' => $payload,
                'user_id' => $userId,
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }

    /** Append a non-transition entry (webhook received, distributor call, admin note). */
    public function log(Order $order, string $event, ?string $message = null, ?array $payload = null, ?int $userId = null): OrderLog
    {
        return OrderLog::create([
            'order_id' => $order->id,
            'event' => $event,
            'message' => $message,
            'payload' => $payload,
            'user_id' => $userId,
        ]);
    }

    private function timestampsFor(OrderStatus $to, Order $order): array
    {
        return match ($to) {
            OrderStatus::Paid => ['paid_at' => $order->paid_at ?? now()],
            OrderStatus::Processing => ['fulfilment_attempts' => $order->fulfilment_attempts + 1],
            OrderStatus::Success => ['fulfilled_at' => now()],
            default => [],
        };
    }
}
