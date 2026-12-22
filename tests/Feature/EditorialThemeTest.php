<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Integration;
use App\Models\Product;
use App\Models\User;
use App\Support\Settings;
use App\Support\Themes\ThemeManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditorialThemeTest extends TestCase
{
    use RefreshDatabase;

    private function game(string $name, array $attributes = []): void
    {
        Integration::firstOrCreate(['type' => 'distributor', 'provider' => 'manual'], ['is_active' => true]);
        $game = Game::create($attributes + ['name' => $name, 'slug' => str($name)->slug(), 'input_fields' => config('isiplay.input_presets.default')]);
        $product = Product::create(['game_id' => $game->id, 'name' => $name.' Item', 'sku' => 'M-'.$game->id]);
        $product->suppliers()->create(['distributor' => 'manual', 'supplier_sku' => $product->sku, 'cost_price' => 10000]);
    }

    public function test_new_stores_use_the_editorial_theme(): void
    {
        $this->assertSame('editorial', app(ThemeManager::class)->active()->slug);

        $this->game('Mobile Legends', ['is_featured' => true, 'publisher' => 'Moonton']);
        $this->game('Steam Wallet', ['type' => 'voucher']);
        foreach (range(1, 12) as $i) {
            $this->game('Game '.$i);
        }
        app(Settings::class)->set('store.sliders', [['image' => 'slider/a.jpg', 'url' => '/game/mobile-legends']]);

        $this->get('/')->assertOk()
            ->assertSee('class="ed-header"', false)
            ->assertSee('id="ed-slider"', false)->assertSee('href="/game/mobile-legends"', false)
            ->assertSee('class="ed-trend"', false)
            ->assertSee("filterGame('voucher')", false)
            ->assertSee('voucherItem itemCard', false)
            ->assertSee('Moonton')
            ->assertSee('Lihat semua')
            ->assertSee('/theme-assets/editorial/css/editorial.css', false);

        $this->get('/theme-assets/editorial/css/editorial.css')->assertOk();
        $this->get('/game/mobile-legends')->assertOk()->assertSee('class="ed-header"', false);
    }

    public function test_the_editorial_theme_ships_with_isiplay_and_cannot_be_removed(): void
    {
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass-123', 'role' => 'owner']));

        $this->get('/admin/themes')->assertOk()->assertSee('Editorial')->assertSee('Legacy');
        $this->delete('/admin/themes/editorial')->assertSessionHasErrors('theme');
        $this->assertNotNull(app(ThemeManager::class)->find('editorial'));

        // Switching back to Legacy is one click; a missing theme falls back to Editorial.
        $this->post('/admin/themes/legacy/activate')->assertSessionHas('ok');
        $this->get('/')->assertOk()->assertDontSee('class="ed-header"', false);
        app(Settings::class)->set('theme.active', 'gone');
        $this->assertSame('editorial', (new ThemeManager(app(Settings::class)))->active()->slug);
    }
}
