<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Integration;
use App\Models\Product;
use App\Models\User;
use App\Support\HomeSections;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class HomeSectionsTest extends TestCase
{
    use RefreshDatabase;

    private function game(string $name, array $attributes = []): Game
    {
        Integration::firstOrCreate(['type' => 'distributor', 'provider' => 'manual'], ['is_active' => true]);
        $game = Game::create($attributes + ['name' => $name, 'slug' => str($name)->slug(), 'input_fields' => config('isiplay.input_presets.default')]);
        $product = Product::create(['game_id' => $game->id, 'name' => $name.' Item', 'sku' => 'M-'.$game->id]);
        $product->suppliers()->create(['distributor' => 'manual', 'supplier_sku' => $product->sku, 'cost_price' => 10000]);

        return $game;
    }

    private function owner(string $role = 'owner'): User
    {
        $user = User::create(['name' => 'Owner', 'email' => $role.'@x.test', 'password' => 'secret-pass', 'role' => $role]);
        $this->actingAs($user);

        return $user;
    }

    /** @param  array<string, array<string, mixed>>  $sections */
    private function saveHome(array $sections, array $files = [])
    {
        return $this->put('/admin/home', ['sections' => array_replace_recursive($sections, $files)]);
    }

    public function test_a_fresh_store_shows_the_default_sections_in_order(): void
    {
        $this->game('Mobile Legends', ['is_featured' => true]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertTrue(strpos($html, 'FAVOURITE') < strpos($html, 'TRENDING'));
        $this->assertTrue(strpos($html, 'TRENDING') < strpos($html, 'ALL ITEM'));
        $this->assertCount(4, HomeSections::defaults());
    }

    public function test_owner_reorders_hides_and_adds_sections(): void
    {
        Storage::fake('uploads');
        $this->game('Mobile Legends', ['is_featured' => true]);
        $this->game('Steam Wallet', ['type' => 'voucher']);
        $this->owner();

        $this->get('/admin/home')->assertOk()->assertSee('Tambah section')->assertSee('Game Favorit');

        $this->saveHome([
            'saaaaaaa1' => ['type' => 'text', 'enabled' => 1, 'title' => 'Selamat Datang', 'align' => 'center',
                'body' => 'Top up **murah**. <script>alert(1)</script> [x](javascript:alert(1))'],
            'saaaaaaa2' => ['type' => 'games', 'enabled' => 1, 'title' => 'SEMUA GAME', 'per_page' => 12, 'filter' => 1],
            'saaaaaaa3' => ['type' => 'favourites', 'title' => 'FAVOURITE'], // hidden: no "enabled"
            'saaaaaaa4' => ['type' => 'game_grid', 'enabled' => 1, 'title' => 'KHUSUS VOUCHER', 'game_type' => 'voucher', 'limit' => 6],
            'saaaaaaa5' => ['type' => 'faq', 'enabled' => 1, 'title' => 'FAQ Toko', 'items' => [
                ['q' => 'Berapa lama prosesnya?', 'a' => "Biasanya 1-3 menit.\nMaksimal 1 jam."],
                ['q' => '', 'a' => 'dibuang karena tanpa pertanyaan'],
            ]],
            'saaaaaaa6' => ['type' => 'banner', 'enabled' => 1, 'url' => '/game/mobile-legends', 'alt' => 'Promo'],
            'saaaaaaa7' => ['type' => 'games', 'enabled' => 1, 'title' => 'DUPLIKAT'], // single-use: dropped
        ], ['saaaaaaa6' => ['image_file' => UploadedFile::fake()->image('promo.jpg', 1200, 300)]])
            ->assertRedirect()->assertSessionHasNoErrors();

        $saved = app(Settings::class)->get(HomeSections::SETTING);
        $this->assertSame(['text', 'games', 'favourites', 'game_grid', 'faq', 'banner'], array_column($saved, 'type'));
        $this->assertSame([['q' => 'Berapa lama prosesnya?', 'a' => "Biasanya 1-3 menit.\nMaksimal 1 jam."]], $saved[4]['items']);
        Storage::disk('uploads')->assertExists($saved[5]['image']);

        $html = $this->get('/')->assertOk()
            ->assertSee('Selamat Datang')->assertSee('<strong>murah</strong>', false)
            ->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('javascript:alert', false)
            ->assertSee('SEMUA GAME')->assertDontSee('FAVOURITE')->assertDontSee('DUPLIKAT')
            ->assertSee('KHUSUS VOUCHER')->assertSee('Berapa lama prosesnya?')->assertSee('Maksimal 1 jam.')
            ->assertSee('href="/game/mobile-legends"', false)->assertSee('alt="Promo"', false)
            ->getContent();
        $this->assertTrue(strpos($html, 'Selamat Datang') < strpos($html, 'SEMUA GAME'));
        $this->assertTrue(strpos($html, 'KHUSUS VOUCHER') < strpos($html, 'FAQ Toko'));

        // Removing the banner deletes its image; the old path can't be smuggled back in.
        $image = $saved[5]['image'];
        $this->saveHome([
            'saaaaaaa2' => ['type' => 'games', 'enabled' => 1, 'title' => 'SEMUA GAME'],
            'sbbbbbbb1' => ['type' => 'banner', 'enabled' => 1, 'image' => '../../.env'],
        ])->assertSessionHasErrors('sections.sbbbbbbb1.image_file');
        $this->saveHome(['saaaaaaa2' => ['type' => 'games', 'enabled' => 1, 'title' => 'SEMUA GAME']])->assertSessionHasNoErrors();
        Storage::disk('uploads')->assertMissing($image);

        $this->post('/admin/home/reset')->assertRedirect();
        $this->assertSame(['favourites', 'trending', 'games', 'posts'], array_column(app(HomeSections::class)->all(), 'type'));
    }

    public function test_invalid_sections_are_rejected_and_typed_input_survives(): void
    {
        $this->owner();

        $this->saveHome(['saaaaaaa1' => ['type' => 'html', 'enabled' => 1]])->assertSessionHasErrors('sections.saaaaaaa1.type');
        $this->saveHome(['saaaaaaa1' => ['type' => 'banner', 'enabled' => 1, 'url' => 'javascript:alert(1)']])->assertSessionHasErrors('sections.saaaaaaa1.url');
        $this->saveHome(['saaaaaaa1' => ['type' => 'game_grid', 'enabled' => 1, 'game_type' => 'nope']])->assertSessionHasErrors('sections.saaaaaaa1.game_type');

        $this->from('/admin/home')->saveHome([
            'saaaaaaa1' => ['type' => 'text', 'enabled' => 1, 'title' => 'Belum tersimpan'],
            'saaaaaaa2' => ['type' => 'trending', 'enabled' => 1, 'limit' => 999],
        ])->assertRedirect('/admin/home')->assertSessionHasErrors('sections.saaaaaaa2.limit');
        $this->get('/admin/home')->assertSee('Belum tersimpan');

        $this->assertNull(app(Settings::class)->get(HomeSections::SETTING));
    }

    public function test_staff_cannot_edit_the_homepage(): void
    {
        $this->owner('staff');

        $this->get('/admin/home')->assertForbidden();
        $this->put('/admin/home', ['sections' => []])->assertForbidden();
    }
}
