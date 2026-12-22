<?php

namespace Tests\Feature;

use App\Domain\Catalog\CatalogImporter;
use App\Models\CatalogSyncLog;
use App\Models\Game;
use App\Models\Integration;
use App\Models\ProductSupplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Admin → Etalase → a game: the Re-sync button and the last sync time. */
class GameSyncTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));
        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'credentials' => ['username' => 'u', 'api_key' => 'k'], 'is_active' => true]);

        $this->travelTo('2026-12-16 21:00:00');
        $this->priceList([['MOBILE LEGENDS', 'ml86', 19500], ['MOBILE LEGENDS', 'ml172', 38000], ['FREE FIRE', 'ff5', 900]]);
        app(CatalogImporter::class)->import('digiflazz');
        $this->travelTo('2026-12-22 21:00:00');
        $this->game = Game::where('slug', 'mobile-legends')->sole();
    }

    private function priceList(array $rows): void
    {
        Http::swap(new Factory);
        Http::fake(['api.digiflazz.com/v1/price-list' => Http::response(['data' => array_map(fn ($r) => ['brand' => $r[0], 'buyer_sku_code' => $r[1], 'price' => $r[2],
            'product_name' => $r[1], 'category' => 'Games', 'buyer_product_status' => true, 'seller_product_status' => true], $rows)])]);
    }

    public function test_resync_updates_only_this_game_and_its_last_sync_time(): void
    {
        $edit = "/admin/games/{$this->game->id}/edit";
        $this->get($edit)->assertOk()->assertSee('Re-sync')->assertSee('16 Dec 2026 21:00');

        $this->priceList([['MOBILE LEGENDS', 'ml86', 20000], ['MOBILE LEGENDS', 'ml257', 50000], ['FREE FIRE', 'ff5', 1000]]);
        $run = $this->postJson("/admin/games/{$this->game->id}/sync")->assertOk()->assertJsonPath('errors', [])->json('runs.0');
        $this->assertSame(2, $run['total']);
        $this->postJson("/admin/games/{$this->game->id}/sync/step", ['token' => $run['token']])->assertOk()
            ->assertJson(['finished' => true, 'created' => 1, 'updated' => 1, 'disabled' => 1]);

        $this->assertSame('20000.00', ProductSupplier::where('supplier_sku', 'ml86')->value('cost_price'));
        $this->assertFalse(ProductSupplier::where('supplier_sku', 'ml172')->sole()->is_available);
        $this->assertSame('900.00', ProductSupplier::where('supplier_sku', 'ff5')->value('cost_price'));
        $this->get($edit)->assertSee('22 Dec 2026 21:00')->assertDontSee('16 Dec 2026');
    }

    public function test_a_distributor_that_is_down_changes_nothing(): void
    {
        Http::swap(new Factory);
        Http::fake(['*' => Http::response(['data' => ['rc' => '45', 'message' => 'IP tidak dikenali']], 400)]);

        $this->assertStringContainsString('Digiflazz', $this->postJson("/admin/games/{$this->game->id}/sync")->assertStatus(502)->json('message'));
        $this->assertSame(3, ProductSupplier::where('is_available', true)->count());
    }

    public function test_a_failed_automatic_sync_is_shown_until_a_newer_one_succeeds(): void
    {
        CatalogSyncLog::create(['distributor' => 'digiflazz', 'status' => 'failed', 'error' => 'IP tidak dikenali', 'started_at' => now(), 'finished_at' => now()]);
        $this->get("/admin/games/{$this->game->id}/edit")->assertSee('Sinkron otomatis terakhir gagal: IP tidak dikenali');

        $this->travel(1)->hours();
        app(CatalogImporter::class)->sync('digiflazz');
        $this->get("/admin/games/{$this->game->id}/edit")->assertDontSee('Sinkron otomatis terakhir gagal');
    }

    public function test_hand_made_games_and_inactive_distributors_have_no_button(): void
    {
        $service = Game::create(['name' => 'Joki', 'slug' => 'joki', 'type' => 'service', 'input_fields' => []]);
        $this->get("/admin/games/{$service->id}/edit")->assertOk()->assertDontSee('id="sync-btn"', false)->assertDontSee('Sinkron terakhir');
        $this->postJson("/admin/games/{$service->id}/sync")->assertStatus(422);

        Integration::where('provider', 'digiflazz')->sole()->update(['is_active' => false]);
        $this->get("/admin/games/{$this->game->id}/edit")->assertSee('distributor nonaktif')->assertDontSee('id="sync-btn"', false);
    }

    public function test_staff_cannot_sync(): void
    {
        $this->actingAs(User::create(['name' => 'Staf', 'email' => 's@x.test', 'password' => 'secret-pass', 'role' => 'staff']));
        $this->postJson("/admin/games/{$this->game->id}/sync")->assertForbidden();
    }

    public function test_each_item_names_the_distributor_checkout_would_use(): void
    {
        Integration::create(['type' => 'distributor', 'provider' => 'vcg', 'credentials' => ['secret_key' => 's', 'access_key' => 'a'], 'is_active' => true]);
        $first = ProductSupplier::where('supplier_sku', 'ml86')->sole();
        $first->product->suppliers()->create(['distributor' => 'vcg', 'supplier_sku' => 'vcg-86', 'cost_price' => 21000, 'is_available' => true, 'priority' => 1]);
        $row = fn () => collect($this->get("/admin/games/{$this->game->id}/edit")->assertOk()->viewData('products'))->firstWhere('id', $first->product_id);

        $this->assertSame(['ml86', 'Digiflazz', ['VCGamers']], [$row()['sku'], $row()['distributor'], $row()['others']]);

        $first->update(['is_available' => false]);
        $this->assertSame(['vcg-86', 'VCGamers', ['Digiflazz'], true], [$row()['sku'], $row()['distributor'], $row()['others'], $row()['available']]);
    }
}
