<?php

namespace App\Integrations\Distributor;

final class FulfilmentRequest
{
    /** @param array<string, string> $target checkout form values (user_id, zone, …) */
    public function __construct(
        public readonly string $reference, // our order invoice, used as idempotency key upstream
        public readonly string $supplierSku,
        public readonly array $target,
        public readonly int $quantity = 1,
        public readonly ?string $contactPhone = null,
        public readonly ?string $contactEmail = null,
        /** @var array<string, mixed> product_suppliers.meta */
        public readonly array $supplierMeta = [],
    ) {}
}
