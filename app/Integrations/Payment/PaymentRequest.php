<?php

namespace App\Integrations\Payment;

final class PaymentRequest
{
    public function __construct(
        public readonly string $reference, // order invoice
        public readonly float $amount,
        public readonly string $channel,   // e.g. qris, va_bca, ovo
        public readonly string $customerName,
        public readonly ?string $customerPhone = null,
        public readonly ?string $customerEmail = null,
        public readonly ?string $description = null,
        public readonly ?string $returnUrl = null,
        public readonly int $expiryMinutes = 60,
    ) {}
}
