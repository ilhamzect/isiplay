<?php

namespace App\Integrations\Distributor;

use App\Integrations\Support\Provider;
use Illuminate\Http\Request;

interface DistributorProvider extends Provider
{
    public function balance(): ?float;

    /**
     * @param  list<string>|null  $games  limit to these game names (as the distributor spells them); null = everything
     * @return iterable<SupplierProduct>
     */
    public function catalog(?array $games = null): iterable;

    /** Game names this distributor sells — cheap call used by the import picker. @return list<string> */
    public function games(): array;

    /**
     * Returns the in-game nickname, or null when unsupported / not found.
     *
     * @param  array<string, mixed>  $supplierMeta
     */
    public function checkNickname(string $supplierSku, array $target, array $supplierMeta = []): ?string;

    public function placeOrder(FulfilmentRequest $request): FulfilmentResult;

    /**
     * @param  array{supplier_sku?: string, target?: array, supplier_meta?: array}  $context  the original order data, for
     *                                                                                        distributors whose status call needs it (Digiflazz re-sends the transaction)
     */
    public function orderStatus(string $supplierRef, string $reference, array $context = []): FulfilmentResult;

    /** Parse a distributor callback; null when the request isn't a valid callback. */
    public function parseCallback(Request $request): ?FulfilmentResult;
}
