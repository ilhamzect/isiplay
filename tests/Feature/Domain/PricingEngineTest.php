<?php

namespace Tests\Feature\Domain;

use App\Domain\Pricing\PricingEngine;
use App\Models\MembershipLevel;
use App\Models\PriceRule;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PricingEngineTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private function engine(): PricingEngine
    {
        return app(PricingEngine::class);
    }

    public function test_no_rule_uses_default_markup_setting(): void
    {
        $product = $this->makeProduct();
        $this->assertSame(10000.0, $this->engine()->sellPrice($product, 10000));

        app(Settings::class)->set('pricing.default_markup_percent', 5);
        $this->assertSame(10500.0, $this->engine()->sellPrice($product, 10000));
    }

    public function test_most_specific_scope_wins(): void
    {
        $product = $this->makeProduct();
        PriceRule::create(['scope' => 'global', 'type' => 'percent', 'value' => 10]);
        PriceRule::create(['scope' => 'category', 'scope_id' => $product->game->game_category_id, 'type' => 'percent', 'value' => 8]);
        PriceRule::create(['scope' => 'game', 'scope_id' => $product->game_id, 'type' => 'flat', 'value' => 700]);

        $this->assertSame(10700.0, $this->engine()->sellPrice($product, 10000));

        PriceRule::create(['scope' => 'product', 'scope_id' => $product->id, 'type' => 'fixed', 'value' => 12000]);
        $this->assertSame(12000.0, $this->engine()->sellPrice($product, 10000));
    }

    public function test_level_specific_rule_beats_generic_in_same_scope(): void
    {
        $product = $this->makeProduct();
        $vip = MembershipLevel::create(['name' => 'VIP', 'slug' => 'vip', 'rank' => 2]);
        PriceRule::create(['scope' => 'global', 'type' => 'percent', 'value' => 10]);
        PriceRule::create(['scope' => 'global', 'membership_level_id' => $vip->id, 'type' => 'percent', 'value' => 3]);

        $this->assertSame(11000.0, $this->engine()->sellPrice($product, 10000));
        $this->assertSame(10300.0, $this->engine()->sellPrice($product, 10000, $vip));
    }

    public function test_rounding_up_and_min_profit(): void
    {
        $product = $this->makeProduct();
        app(Settings::class)->set('pricing.round_to', 100);
        PriceRule::create(['scope' => 'global', 'type' => 'percent', 'value' => 1, 'min_profit' => 500]);

        // 12345 * 1.01 = 12468.45 → rounds to 12500, but min profit needs 12845 → 12900
        $this->assertSame(12900.0, $this->engine()->sellPrice($product, 12345));
    }

    public function test_inactive_rules_are_ignored(): void
    {
        $product = $this->makeProduct();
        PriceRule::create(['scope' => 'global', 'type' => 'flat', 'value' => 1000, 'is_active' => false]);

        $this->assertSame(10000.0, $this->engine()->sellPrice($product, 10000));
    }
}
