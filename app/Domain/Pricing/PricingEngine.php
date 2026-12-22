<?php

namespace App\Domain\Pricing;

use App\Models\MembershipLevel;
use App\Models\PriceRule;
use App\Models\Product;
use App\Support\Settings;
use Illuminate\Support\Collection;

/**
 * Sell price = cost + markup from the most specific active PriceRule.
 *
 * Specificity: product > game > category > global. Within a scope a rule for
 * the customer's membership level beats the level-less rule. No rule at all →
 * the tiered markup in `pricing.tiers` when set, otherwise the
 * `pricing.default_markup_percent` setting (0 = sell at cost).
 *
 * A product's `discount_price` replaces the result when it is above cost; the
 * rule-based price is then the "regular" price shown struck through.
 *
 * The result is rounded UP to `pricing.round_to` (e.g. 100 → Rp 12.345 becomes
 * Rp 12.400) and never goes below cost + min_profit.
 */
class PricingEngine
{
    /** @var Collection<int, PriceRule>|null */
    private ?Collection $rules = null;

    public function __construct(private Settings $settings) {}

    public function sellPrice(Product $product, float $cost, ?MembershipLevel $level = null): float
    {
        $regular = $this->regularPrice($product, $cost, $level);
        $discount = $product->discount_price !== null ? (float) $product->discount_price : 0.0;

        return $discount > $cost && $discount < $regular ? $discount : $regular;
    }

    /** Price before the product's own discount. */
    public function regularPrice(Product $product, float $cost, ?MembershipLevel $level = null): float
    {
        $rule = $this->resolveRule($product, $level);

        if ($rule === null) {
            $price = $cost * (1 + $this->defaultMarkupPercent($cost) / 100);
            $minProfit = (float) $this->settings->get('pricing.default_min_profit', 0);
        } else {
            $price = match ($rule->type) {
                PriceRule::TYPE_PERCENT => $cost * (1 + (float) $rule->value / 100),
                PriceRule::TYPE_FLAT => $cost + (float) $rule->value,
                PriceRule::TYPE_FIXED => (float) $rule->value,
            };
            $minProfit = $rule->min_profit !== null ? (float) $rule->min_profit : null;
        }

        $price = $this->roundUp($price);

        if ($minProfit !== null && $price < $cost + $minProfit) {
            $price = $this->roundUp($cost + $minProfit);
        }

        return $price;
    }

    /**
     * `pricing.tiers` is a list of {max (null = no limit), percent}, ascending;
     * the first tier whose bound is above the cost applies.
     */
    public function defaultMarkupPercent(float $cost): float
    {
        foreach ((array) $this->settings->get('pricing.tiers', []) as $tier) {
            $max = $tier['max'] ?? null;
            if ($max === null || $cost < (float) $max) {
                return (float) ($tier['percent'] ?? 0);
            }
        }

        return (float) $this->settings->get('pricing.default_markup_percent', 0);
    }

    public function resolveRule(Product $product, ?MembershipLevel $level = null): ?PriceRule
    {
        $product->loadMissing('game');

        $scopes = [
            [PriceRule::SCOPE_PRODUCT, $product->id],
            [PriceRule::SCOPE_GAME, $product->game_id],
            [PriceRule::SCOPE_CATEGORY, $product->game?->game_category_id],
            [PriceRule::SCOPE_GLOBAL, null],
        ];

        $rules = $this->rules();

        foreach ($scopes as [$scope, $scopeId]) {
            if ($scope !== PriceRule::SCOPE_GLOBAL && $scopeId === null) {
                continue;
            }

            $inScope = $rules->filter(fn (PriceRule $r) => $r->scope === $scope
                && ($scope === PriceRule::SCOPE_GLOBAL || (int) $r->scope_id === (int) $scopeId));

            if ($level !== null) {
                $forLevel = $inScope->firstWhere('membership_level_id', $level->id);
                if ($forLevel) {
                    return $forLevel;
                }
            }

            $generic = $inScope->first(fn (PriceRule $r) => $r->membership_level_id === null);
            if ($generic) {
                return $generic;
            }
        }

        return null;
    }

    /** Rules are cached per instance; call after editing rules in a long-lived process. */
    public function refresh(): void
    {
        $this->rules = null;
    }

    private function rules(): Collection
    {
        return $this->rules ??= PriceRule::where('is_active', true)->orderByDesc('id')->get();
    }

    private function roundUp(float $price): float
    {
        $step = max(1, (int) $this->settings->get('pricing.round_to', 1));

        return (float) (ceil(round($price, 4) / $step) * $step);
    }
}
