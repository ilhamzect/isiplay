<?php

namespace Tests\Feature\Domain;

use App\Models\Game;
use App\Models\GameCategory;
use App\Models\Product;

trait BuildsCatalog
{
    protected function makeProduct(array $suppliers = [['distributor' => 'manual', 'cost_price' => 10000]]): Product
    {
        $category = GameCategory::create(['name' => 'Mobile', 'slug' => 'mobile-'.uniqid()]);
        $game = Game::create(['game_category_id' => $category->id, 'name' => 'Mobile Legends', 'slug' => 'ml-'.uniqid()]);
        $product = Product::create(['game_id' => $game->id, 'name' => '86 Diamonds', 'sku' => 'ML86-'.uniqid()]);

        foreach ($suppliers as $i => $s) {
            $product->suppliers()->create($s + ['supplier_sku' => 'SKU'.$i, 'priority' => $i]);
        }

        return $product->fresh(['game', 'suppliers']);
    }
}
