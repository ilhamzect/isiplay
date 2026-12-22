<?php

namespace App\Domain\Catalog;

use App\Models\Product;
use App\Models\ProductSupplier;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * Orders a product's suppliers for fulfilment. The first one is used for
 * pricing and the first attempt; the rest are fallbacks when it fails.
 *
 * Strategy (setting `catalog.supplier_strategy`):
 *  - priority (default): lowest `priority`, then cheapest
 *  - cheapest: cheapest, then lowest `priority`
 *
 * Only available suppliers whose distributor integration is active count.
 */
class SupplierSelector
{
    public function __construct(private Settings $settings) {}

    /**
     * @param  list<string>  $activeDistributors  keys of active distributor integrations
     * @param  list<string>  $exclude  distributors already tried for this order
     * @return Collection<int, ProductSupplier>
     */
    public function candidates(Product $product, array $activeDistributors, array $exclude = []): Collection
    {
        $strategy = $this->settings->get('catalog.supplier_strategy', 'priority');

        $suppliers = $product->suppliers
            ->filter(fn (ProductSupplier $s) => $s->is_available
                && in_array($s->distributor, $activeDistributors, true)
                && ! in_array($s->distributor, $exclude, true));

        return $suppliers->sort(function (ProductSupplier $a, ProductSupplier $b) use ($strategy) {
            $byPriority = $a->priority <=> $b->priority;
            $byCost = (float) $a->cost_price <=> (float) $b->cost_price;

            return $strategy === 'cheapest'
                ? ($byCost ?: $byPriority)
                : ($byPriority ?: $byCost);
        })->values();
    }

    public function primary(Product $product, array $activeDistributors): ?ProductSupplier
    {
        return $this->candidates($product, $activeDistributors)->first();
    }
}
