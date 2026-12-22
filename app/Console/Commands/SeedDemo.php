<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\GameCategory;
use App\Models\Integration;
use App\Models\PriceRule;
use App\Support\Settings;
use Illuminate\Console\Command;

/** Local demo data: a few games on the Manual distributor + manual transfer. Not for production. */
class SeedDemo extends Command
{
    protected $signature = 'isiplay:demo';

    protected $description = 'Seed demo games, products and manual payment (local development only)';

    public function handle(Settings $settings): int
    {
        if (app()->isProduction()) {
            $this->error('Refusing to seed demo data in production.');

            return self::FAILURE;
        }

        Integration::updateOrCreate(['type' => 'distributor', 'provider' => 'manual'], ['name' => 'Manual', 'is_active' => true]);
        Integration::updateOrCreate(['type' => 'payment', 'provider' => 'wallet'], ['name' => 'Saldo Akun', 'is_active' => true]);
        Integration::updateOrCreate(['type' => 'payment', 'provider' => 'manual'], ['name' => 'Transfer Manual', 'is_active' => true, 'settings' => ['accounts' => [
            ['code' => 'acc1', 'bank' => 'BCA', 'number' => '1234567890', 'holder' => 'Toko Demo'],
            ['code' => 'acc2', 'bank' => 'DANA', 'number' => '081200000000', 'holder' => 'Toko Demo'],
        ]]]);

        $settings->setMany(['store.name' => 'Isiplay Demo', 'store.tagline' => 'Top up game cepat, aman, dan otomatis 24 jam.', 'pricing.round_to' => 100]);
        PriceRule::firstOrCreate(['scope' => 'global', 'scope_id' => null, 'membership_level_id' => null], ['type' => 'percent', 'value' => 8]);

        $mobile = GameCategory::firstOrCreate(['slug' => 'mobile'], ['name' => 'Game Mobile']);
        $pc = GameCategory::firstOrCreate(['slug' => 'pc'], ['name' => 'Game PC', 'sort' => 1]);

        $catalog = [
            ['Mobile Legends', $mobile, 'with_zone', true, [['86 Diamonds', 19500], ['172 Diamonds', 38500], ['257 Diamonds', 57000], ['Weekly Diamond Pass', 26500], ['706 Diamonds', 152000]]],
            ['Free Fire', $mobile, 'default', true, [['70 Diamonds', 8900], ['140 Diamonds', 17700], ['355 Diamonds', 44000], ['720 Diamonds', 88000]]],
            ['PUBG Mobile', $mobile, 'default', false, [['60 UC', 14000], ['325 UC', 68000], ['660 UC', 135000]]],
            ['Genshin Impact', $mobile, 'with_server', true, [['60 Genesis Crystals', 12500], ['Blessing of the Welkin Moon', 61000], ['980 Genesis Crystals', 189000]]],
            ['Valorant', $pc, 'default', false, [['475 Points', 52000], ['1000 Points', 104000], ['2050 Points', 208000]]],
        ];

        foreach ($catalog as $i => [$name, $category, $preset, $featured, $products]) {
            $game = Game::firstOrCreate(['slug' => str($name)->slug()], [
                'name' => $name, 'game_category_id' => $category->id, 'is_featured' => $featured, 'sort' => $i,
                'input_fields' => config("isiplay.input_presets.$preset"),
                'instructions' => "1. Masukkan data akun\n2. Pilih nominal\n3. Pilih pembayaran\n4. Selesaikan pembayaran, item masuk otomatis",
            ]);

            foreach ($products as [$productName, $cost]) {
                $sku = 'DEMO-'.strtoupper(str($name.' '.$productName)->slug());
                $product = $game->products()->firstOrCreate(['sku' => substr($sku, 0, 60)], ['name' => $productName, 'sort' => $cost]);
                $product->suppliers()->firstOrCreate(['distributor' => 'manual'], ['supplier_sku' => $product->sku, 'cost_price' => $cost]);
            }
        }

        $this->info('Demo data ready.');

        return self::SUCCESS;
    }
}
