<?php

namespace App\Integrations\Distributor;

/**
 * Normalised distributor answer. `state`:
 *  - processing: accepted, final result comes later (poll / webhook)
 *  - success:    delivered (serial number may be set)
 *  - failed:     rejected or failed upstream; safe to retry elsewhere
 */
final class FulfilmentResult
{
    public const PROCESSING = 'processing';

    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public function __construct(
        public readonly string $state,
        public readonly ?string $supplierRef = null,
        public readonly ?string $serialNumber = null,
        public readonly ?string $message = null,
        public readonly array $raw = [],
    ) {}
}
