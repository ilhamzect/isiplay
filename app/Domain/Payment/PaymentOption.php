<?php

namespace App\Domain\Payment;

use App\Integrations\Payment\PaymentChannel;

/** A channel the buyer can pick at checkout: gateway + channel. */
final class PaymentOption
{
    public function __construct(
        public readonly string $gateway,
        public readonly PaymentChannel $channel,
    ) {}

    /** Value submitted by the checkout form, e.g. "midtrans:qris_QRIS". */
    public function id(): string
    {
        return $this->gateway.':'.$this->channel->code;
    }
}
