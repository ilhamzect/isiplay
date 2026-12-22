<?php

namespace App\Domain\Fulfilment;

use App\Domain\Catalog\SupplierSelector;
use App\Domain\Ordering\InvalidTransition;
use App\Domain\Ordering\OrderStateMachine;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Rewards\RewardService;
use App\Domain\Wallet\WalletService;
use App\Events\OrderCompleted;
use App\Events\OrderFailed;
use App\Events\OrderRefunded;
use App\Integrations\Distributor\FulfilmentRequest;
use App\Integrations\Distributor\FulfilmentResult;
use App\Integrations\ProviderRegistry;
use App\Models\Integration;
use App\Models\Order;
use App\Models\ProductSupplier;
use App\Support\Settings;
use Throwable;

/**
 * Sends paid orders to a distributor and applies the outcome.
 *
 * Double-delivery guard: the order is moved to `processing` (under the state
 * machine's row lock) BEFORE the distributor is called. If the call's outcome
 * is unknown (timeout, crash) the order stays `processing` and is never
 * auto-resent — it's either resolved by polling or flagged for an admin.
 */
class FulfilmentService
{
    public function __construct(
        private ProviderRegistry $registry,
        private SupplierSelector $suppliers,
        private OrderStateMachine $states,
        private WalletService $wallet,
        private Settings $settings,
        private RewardService $rewards,
    ) {}

    /** Entry point after payment, and for admin "retry". Tries suppliers in order until one accepts. */
    public function fulfil(Order $order): void
    {
        $order->refresh();

        if (! $order->isPurchase() || ! in_array($order->status, [OrderStatus::Paid, OrderStatus::Failed], true)) {
            return;
        }

        $product = $order->product()->with('suppliers')->first();
        $active = $this->registry->activeKeys(Integration::TYPE_DISTRIBUTOR);

        while (true) {
            $tried = $order->tried_distributors ?? [];
            $supplier = $product ? $this->suppliers->candidates($product, $active, $tried)->first() : null;

            if (! $supplier) {
                $this->giveUp($order);

                return;
            }

            try {
                $this->states->transition($order, OrderStatus::Processing, 'Dikirim ke '.$supplier->distributor.'.', [
                    'distributor' => $supplier->distributor,
                    'supplier_sku' => $supplier->supplier_sku,
                    'supplier_ref' => null,
                    'cost_price' => $supplier->cost_price,
                    'tried_distributors' => [...$tried, $supplier->distributor],
                ]);
            } catch (InvalidTransition) {
                return; // someone else is already handling this order
            }

            try {
                $result = $this->registry->distributor($supplier->distributor)->placeOrder($this->request($order, $supplier));
            } catch (Throwable $e) {
                $this->states->log($order, 'distributor_unknown', 'Hasil order ke '.$supplier->distributor.' tidak diketahui: '.$e->getMessage());

                return; // stays processing — see class docblock
            }

            $this->apply($order, $result);

            if ($order->status !== OrderStatus::Failed) {
                return;
            }
            // failed → loop to the next supplier
        }
    }

    /** Apply a distributor result (placeOrder answer, poll, or webhook) to a processing order. */
    public function apply(Order $order, FulfilmentResult $result): void
    {
        $this->states->log($order, 'distributor_result', $result->state.($result->message ? ': '.$result->message : ''), $result->raw);

        $attributes = array_filter([
            'supplier_ref' => $result->supplierRef,
            'serial_number' => $result->serialNumber,
        ]);

        try {
            match ($result->state) {
                FulfilmentResult::SUCCESS => $this->complete($order, $attributes),
                FulfilmentResult::FAILED => $this->states->transition($order, OrderStatus::Failed, $result->message ?: 'Ditolak distributor.', $attributes),
                default => $attributes && $order->forceFill($attributes)->save(),
            };
        } catch (InvalidTransition) {
            // late / duplicate callback for an order that already moved on
        }
    }

    /** Poll the distributor for a processing order. */
    public function refresh(Order $order): void
    {
        if ($order->status !== OrderStatus::Processing || ! $order->distributor || $order->distributor === 'manual') {
            return;
        }

        // Digiflazz can be asked by our own reference; the others need theirs.
        if (! $order->supplier_ref && $order->distributor !== 'digiflazz') {
            return;
        }

        $supplier = ProductSupplier::where('product_id', $order->product_id)->where('distributor', $order->distributor)->first();

        try {
            $result = $this->registry->distributor($order->distributor)->orderStatus(
                (string) $order->supplier_ref,
                $order->invoice,
                ['supplier_sku' => $order->supplier_sku, 'target' => $order->target, 'supplier_meta' => $supplier?->meta ?? []],
            );
        } catch (Throwable) {
            return;
        }

        if ($result->state === FulfilmentResult::PROCESSING) {
            return;
        }

        $this->apply($order, $result);

        if ($order->status === OrderStatus::Failed) {
            $this->fulfil($order);
        }
    }

    /** Admin marks a manually-processed order done. */
    public function completeManually(Order $order, ?string $serialNumber, int $userId): void
    {
        $this->complete($order, array_filter(['serial_number' => $serialNumber]), $userId);
    }

    /** Refund a paid-but-undelivered order to the buyer's balance. */
    public function refund(Order $order, ?int $userId = null, string $message = 'Dana dikembalikan ke saldo akun.'): bool
    {
        $customer = $order->customer;
        // Top-ups and upgrades were delivered as balance / a level — nothing to hand back automatically.
        if (! $customer || ! $order->isPurchase()) {
            return false;
        }

        if (! $this->states->transition($order, OrderStatus::Refunded, $message, userId: $userId)) {
            return false;
        }

        $this->wallet->credit($customer, WalletService::BALANCE, (float) $order->total, 'refund', $order, 'Refund '.$order->invoice, $userId);
        $this->afterRefund($order);

        return true;
    }

    /** Admin returned the money outside the system (guest order, bank transfer). */
    public function markRefunded(Order $order, int $userId): bool
    {
        if (! $this->states->transition($order, OrderStatus::Refunded, 'Ditandai sudah direfund manual.', userId: $userId)) {
            return false;
        }

        $this->afterRefund($order);

        return true;
    }

    private function afterRefund(Order $order): void
    {
        $this->rewards->reverse($order);
        OrderRefunded::dispatch($order);
    }

    private function complete(Order $order, array $attributes, ?int $userId = null): void
    {
        if ($this->states->transition($order, OrderStatus::Success, 'Pesanan berhasil.', $attributes, userId: $userId)) {
            OrderCompleted::dispatch($order);
        }
    }

    private function giveUp(Order $order): void
    {
        if ($order->status === OrderStatus::Paid) {
            $this->states->transition($order, OrderStatus::Failed, 'Tidak ada distributor yang tersedia.');
        }

        if ($this->settings->get('order.auto_refund_to_balance', true)) {
            $this->refund($order, message: 'Semua distributor gagal — dana otomatis dikembalikan ke saldo akun.');
        }

        OrderFailed::dispatch($order);
    }

    private function request(Order $order, ProductSupplier $supplier): FulfilmentRequest
    {
        return new FulfilmentRequest(
            // A retry on another distributor must not reuse the reference of the failed attempt.
            reference: $order->fulfilment_attempts > 1 ? $order->invoice.'-'.$order->fulfilment_attempts : $order->invoice,
            supplierSku: $supplier->supplier_sku,
            target: $order->target,
            quantity: $order->quantity,
            contactPhone: $order->contact_phone,
            contactEmail: $order->contact_email,
            supplierMeta: $supplier->meta ?? [],
        );
    }
}
