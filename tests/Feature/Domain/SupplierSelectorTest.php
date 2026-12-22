<?php

namespace Tests\Feature\Domain;

use App\Domain\Catalog\SupplierSelector;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierSelectorTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    public function test_priority_then_cheapest_and_filters(): void
    {
        $product = $this->makeProduct([
            ['distributor' => 'vip', 'cost_price' => 10500],
            ['distributor' => 'tgs', 'cost_price' => 9900],
            ['distributor' => 'vcg', 'cost_price' => 9000, 'is_available' => false],
            ['distributor' => 'digiflazz', 'cost_price' => 8000],
        ]);
        $selector = app(SupplierSelector::class);
        $active = ['vip', 'tgs', 'vcg'];

        // digiflazz inactive, vcg unavailable → vip (priority 0) then tgs
        $this->assertSame(['vip', 'tgs'], $selector->candidates($product, $active)->pluck('distributor')->all());
        $this->assertSame(['tgs'], $selector->candidates($product, $active, exclude: ['vip'])->pluck('distributor')->all());

        app(Settings::class)->set('catalog.supplier_strategy', 'cheapest');
        $this->assertSame('tgs', $selector->primary($product, $active)->distributor);
    }
}
