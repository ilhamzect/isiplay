<?php

namespace App\Domain\Payment;

use App\Domain\Account\AccountOrderService;
use App\Domain\Ordering\InvalidTransition;
use App\Domain\Ordering\OrderStateMachine;
use App\Domain\Ordering\OrderStatus;
use App\Events\OrderPaid;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\ProviderRegistry;
use App\Jobs\FulfilOrder;
use App\Models\Order;
use Throwable;

class PaymentService
{
    public function __construct(
        private OrderStateMachine $states,
        private ProviderRegistry $registry,
        private AccountOrderService $accountOrders,
    ) {}

    /**
     * Move a pending order to paid and queue fulfilment — exactly once, however
     * many times the webhook / poller / admin calls this.
     */
    public function markPaid(Order $order, ?string $message = null, ?array $payload = null, ?int $userId = null): bool
    {
        try {
            $moved = $this->states->transition($order, OrderStatus::Paid, $message, payload: $payload, userId: $userId);
        } catch (InvalidTransition) {
            // Paid notification for an order that already expired / was cancelled:
            // money came in but nothing will be delivered — needs a human.
            $this->states->log($order, 'payment_after_close', 'Pembayaran masuk setelah order '.$order->status->value.'. Perlu refund manual.', $payload);

            return false;
        }

        if ($moved) {
            OrderPaid::dispatch($order);

            if ($order->isPurchase()) {
                FulfilOrder::dispatch($order->id);
            } else {
                $this->accountOrders->complete($order);
            }
        }

        return $moved;
    }

    /** Apply a gateway status (from webhook or polling) to its order. */
    public function apply(PaymentStatus $status, string $gateway): ?Order
    {
        $order = Order::where('invoice', $status->reference)->where('payment_gateway', $gateway)->first();
        if (! $order) {
            return null;
        }

        $this->states->log($order, 'payment_status', $status->state, $status->raw);

        switch ($status->state) {
            case PaymentStatus::PAID:
                // Never accept less than what the order asks for.
                if ($status->amount !== null && $status->amount + 0.5 < (float) $order->total) {
                    $this->states->log($order, 'payment_underpaid', "Dibayar {$status->amount}, tagihan {$order->total}.");
                    break;
                }
                $this->markPaid($order, 'Pembayaran dikonfirmasi '.$gateway.'.');
                break;

            case PaymentStatus::EXPIRED:
                $this->close($order, OrderStatus::Expired, 'Pembayaran kedaluwarsa.');
                break;

            case PaymentStatus::FAILED:
                $this->close($order, OrderStatus::Cancelled, 'Pembayaran gagal / dibatalkan.');
                break;
        }

        return $order;
    }

    /** Ask the gateway about a still-pending order (fallback when webhooks don't arrive). */
    public function refresh(Order $order): void
    {
        if ($order->status !== OrderStatus::Pending || ! $order->payment_ref || in_array($order->payment_gateway, ['manual', 'wallet'], true)) {
            return;
        }

        try {
            $status = $this->registry->payment($order->payment_gateway)->status($order->payment_ref, $order->invoice);
        } catch (Throwable) {
            return;
        }

        if ($status->state !== PaymentStatus::PENDING) {
            $this->apply($status, $order->payment_gateway);
        }
    }

    /** Expire unpaid orders past their deadline. @return int number expired */
    public function expireOverdue(): int
    {
        $count = 0;

        Order::where('status', OrderStatus::Pending->value)->where('expires_at', '<', now())->orderBy('id')
            ->each(function (Order $order) use (&$count) {
                // One last look, in case the buyer paid and the webhook got lost.
                $this->refresh($order);

                if ($order->fresh()->status === OrderStatus::Pending) {
                    $this->close($order, OrderStatus::Expired, 'Tidak dibayar sampai batas waktu.');
                    $count++;
                }
            });

        return $count;
    }

    private function close(Order $order, OrderStatus $to, string $message): void
    {
        try {
            $this->states->transition($order, $to, $message);
        } catch (InvalidTransition) {
            // already paid or closed — ignore late expiry notices
        }
    }
}
