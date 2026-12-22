<?php

namespace App\Domain\Account;

use App\Domain\Ordering\InvalidTransition;
use App\Domain\Ordering\OrderStateMachine;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Wallet\WalletService;
use App\Events\OrderCompleted;
use App\Events\OrderFailed;
use App\Models\MembershipLevel;
use App\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Delivers paid orders that don't involve a distributor: wallet top-ups and
 * membership upgrades. Same guard as game orders — the order is moved to
 * `processing` under the state machine's lock first, so a replayed payment
 * notification can't credit twice.
 */
class AccountOrderService
{
    public function __construct(
        private OrderStateMachine $states,
        private WalletService $wallet,
    ) {}

    public function complete(Order $order): void
    {
        try {
            if (! $this->states->transition($order, OrderStatus::Processing, 'Pembayaran diterima, memproses.')) {
                return;
            }
        } catch (InvalidTransition) {
            return;
        }

        $customer = $order->customer;
        $level = $order->type === Order::TYPE_MEMBERSHIP ? MembershipLevel::find($order->meta['level_id'] ?? null) : null;

        if (! $customer || ($order->type === Order::TYPE_MEMBERSHIP && ! $level)) {
            $this->fail($order, $customer ? 'Level membership sudah tidak tersedia.' : 'Akun pelanggan tidak ditemukan.');

            return;
        }

        DB::transaction(function () use ($order, $customer, $level) {
            if ($order->type === Order::TYPE_TOPUP) {
                $this->wallet->credit($customer, WalletService::BALANCE, (float) $order->price, 'topup', $order, 'Top up '.$order->invoice);
            } elseif (($customer->membershipLevel?->rank ?? -1) < $level->rank) {
                $customer->update(['membership_level_id' => $level->id]);
            }

            $this->states->transition($order, OrderStatus::Success, 'Selesai.');
        });

        OrderCompleted::dispatch($order);
    }

    private function fail(Order $order, string $reason): void
    {
        $this->states->transition($order, OrderStatus::Failed, $reason);

        if ($order->customer) {
            DB::transaction(function () use ($order) {
                $this->states->transition($order, OrderStatus::Refunded, 'Dana dikembalikan ke saldo akun.');
                $this->wallet->credit($order->customer, WalletService::BALANCE, (float) $order->total, 'refund', $order, 'Refund '.$order->invoice);
            });
        }

        OrderFailed::dispatch($order);
    }
}
