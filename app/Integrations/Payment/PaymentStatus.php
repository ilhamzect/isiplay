<?php

namespace App\Integrations\Payment;

final class PaymentStatus
{
    public const PENDING = 'pending';

    public const PAID = 'paid';

    public const EXPIRED = 'expired';

    public const FAILED = 'failed';

    public function __construct(
        public readonly string $state,
        public readonly string $reference,   // our invoice
        public readonly ?string $gatewayRef = null,
        public readonly ?float $amount = null,
        public readonly array $raw = [],
    ) {}
}
