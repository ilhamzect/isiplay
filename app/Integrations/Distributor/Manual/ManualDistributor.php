<?php

namespace App\Integrations\Distributor\Manual;

use App\Integrations\Distributor\DistributorProvider;
use App\Integrations\Distributor\FulfilmentRequest;
use App\Integrations\Distributor\FulfilmentResult;
use App\Integrations\Support\TestResult;
use Illuminate\Http\Request;

/**
 * Fulfilled by a human in the admin panel (joki / services, or products the
 * store tops up by hand). Orders stay `processing` until an admin marks them.
 */
class ManualDistributor implements DistributorProvider
{
    public static function key(): string
    {
        return 'manual';
    }

    public static function label(): string
    {
        return 'Manual (diproses admin)';
    }

    public static function credentialFields(): array
    {
        return [];
    }

    public function configure(array $credentials, array $settings = []): static
    {
        return $this;
    }

    public function testConnection(): TestResult
    {
        return TestResult::ok('Manual fulfilment needs no connection.');
    }

    public function balance(): ?float
    {
        return null;
    }

    public function catalog(?array $games = null): iterable
    {
        return [];
    }

    public function games(): array
    {
        return [];
    }

    public function checkNickname(string $supplierSku, array $target, array $supplierMeta = []): ?string
    {
        return null;
    }

    public function placeOrder(FulfilmentRequest $request): FulfilmentResult
    {
        return new FulfilmentResult(FulfilmentResult::PROCESSING, $request->reference, message: 'Menunggu diproses admin.');
    }

    public function orderStatus(string $supplierRef, string $reference, array $context = []): FulfilmentResult
    {
        return new FulfilmentResult(FulfilmentResult::PROCESSING, $supplierRef);
    }

    public function parseCallback(Request $request): ?FulfilmentResult
    {
        return null;
    }
}
