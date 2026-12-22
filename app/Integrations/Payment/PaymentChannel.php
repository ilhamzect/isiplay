<?php

namespace App\Integrations\Payment;

final class PaymentChannel
{
    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $group, // qris | va | ewallet | retail | wallet | manual | lainnya
        public readonly float $feeFlat = 0,
        public readonly float $feePercent = 0,
        public readonly float $minAmount = 0,
        public readonly ?float $maxAmount = null,
    ) {}

    public function feeFor(float $amount): float
    {
        return round($this->feeFlat + $amount * $this->feePercent / 100, 2);
    }
}
