<?php

namespace Tests\Feature;

use App\Domain\Payment\PaymentOption;
use App\Domain\Pricing\PricingEngine;
use App\Integrations\Payment\PaymentChannel;
use App\Models\Game;
use App\Models\Integration;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Support\PaymentLogo;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class LegacyStorefrontTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(Settings::class)->set('theme.active', 'legacy'); // these tests cover the built-in Legacy views
    }

    private function game(string $name, array $attributes = [], float $cost = 10000): Product
    {
        Integration::firstOrCreate(['type' => 'distributor', 'provider' => 'manual'], ['is_active' => true]);
        $game = Game::create($attributes + ['name' => $name, 'slug' => str($name)->slug(), 'input_fields' => config('isiplay.input_presets.default')]);
        $product = Product::create(['game_id' => $game->id, 'name' => $name.' Item', 'sku' => 'M-'.$game->id]);
        $product->suppliers()->create(['distributor' => 'manual', 'supplier_sku' => $product->sku, 'cost_price' => $cost]);

        return $product;
    }

    public function test_home_lists_favourites_trending_types_and_show_more(): void
    {
        $this->game('Mobile Legends', ['is_featured' => true]);
        $this->game('Steam Wallet', ['type' => 'voucher']);
        $this->game('Hidden Game', ['is_active' => false]);
        foreach (range(1, 12) as $i) {
            $this->game('Game '.$i);
        }

        $this->get('/')->assertOk()
            ->assertSee('FAVOURITE')->assertSee('TRENDING')->assertSee('ALL ITEM')
            ->assertSee('filterGame(\'voucher\')', false)->assertDontSee('filterGame(\'ppob\')', false)
            ->assertSee('voucherItem itemCard', false)
            ->assertSee('Show More')
            ->assertDontSee('Hidden Game');
    }

    public function test_game_page_shows_discount_groups_and_speed(): void
    {
        $product = $this->game('Mobile Legends', ['instructions' => 'Masukkan User ID']);
        $product->update(['discount_price' => 10500, 'group_name' => 'Diamond', 'sla_minutes' => 3]);
        app(Settings::class)->set('pricing.default_markup_percent', 20);

        $this->get('/game/mobile-legends')->assertOk()
            ->assertSee('Account Information')->assertSee('Payment Method')->assertSee('Konfirmasi Pesanan')
            ->assertSee('data-price="10500"', false)->assertSee('Rp 12.000')->assertSee('13% Off')
            ->assertSee('filterCategory(0)', false)->assertSee('Diamond')
            ->assertSee('Instant')->assertSee('Masukkan User ID');
    }

    public function test_tiered_markup_and_discount_rules(): void
    {
        $settings = app(Settings::class);
        $settings->set('pricing.tiers', config('isiplay.markup_tiers'));
        $pricing = app(PricingEngine::class);
        $product = $this->game('ML');

        $this->assertEquals(5400, $pricing->sellPrice($product, 5000));       // 8%
        $this->assertEquals(10600, $pricing->sellPrice($product, 10000));     // 6%
        $this->assertEquals(2030000, $pricing->sellPrice($product, 2000000)); // 1.5%

        // A discount below cost, or not below the regular price, is ignored.
        $product->discount_price = 9000;
        $this->assertEquals(10600, $pricing->sellPrice($product, 10000));
        $product->discount_price = 11000;
        $this->assertEquals(10600, $pricing->sellPrice($product, 10000));
        $product->discount_price = 10300;
        $this->assertEquals(10300, $pricing->sellPrice($product, 10000));
        $this->assertEquals(10600, $pricing->regularPrice($product, 10000));
    }

    public function test_payment_logo_is_matched_by_channel_code_or_name(): void
    {
        $logo = fn (string $gateway, string $code, string $name) => PaymentLogo::url(
            new PaymentOption($gateway, new PaymentChannel($code, $name, 'va'))
        );

        $this->assertStringEndsWith('/pay/bca.png', $logo('xendit', 'BCAVA', 'BCA Virtual Account'));
        $this->assertStringEndsWith('/pay/qris.png', $logo('midtrans', 'snap', 'QRIS, Virtual Account, E-Wallet'));
        $this->assertStringEndsWith('/pay/dana.png', $logo('manual', 'acc2', 'DANA'));
        $this->assertStringEndsWith('/pay/spay.png', $logo('xendit', 'SHOPEEPAY', 'ShopeePay'));
        $this->assertStringEndsWith('/img/coin.png', $logo('wallet', 'balance', 'Saldo Akun'));
        $this->assertNull($logo('xendit', 'DANAMONVA', 'Danamon Virtual Account'));
        $this->assertNull($logo('manual', 'acc3', 'Bank Jago'));
        foreach (glob(public_path('assets/store/legacy/img/pay/*.png')) as $file) {
            $this->assertGreaterThan(500, filesize($file));
        }
    }

    public function test_articles_admin_storefront_and_homepage_block(): void
    {
        Storage::fake('uploads');
        $this->get('/')->assertOk()->assertDontSee('Artikel Terbaru');
        $this->get('/artikel')->assertOk()->assertSee('Belum ada artikel');

        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));
        $this->get('/admin/posts')->assertOk()->assertSee('Belum ada artikel');
        $this->get('/admin/posts/create')->assertOk();

        $this->post('/admin/posts', [
            'title' => 'Tips Push Rank MLBB', 'category' => 'Panduan', 'is_published' => 1,
            'body' => "## Mulai\n\nIsi **artikel**. <script>alert(1)</script> [x](javascript:alert(1))",
            'image' => UploadedFile::fake()->image('a.jpg', 800, 500),
        ])->assertRedirect();
        $post = Post::firstOrFail();
        $this->assertSame('tips-push-rank-mlbb', $post->slug);
        Storage::disk('uploads')->assertExists($post->image);

        $this->post('/admin/posts', ['title' => 'Draf', 'body' => 'x'])->assertRedirect();
        $this->post('/admin/posts', ['title' => 'Nanti', 'is_published' => 1, 'published_at' => now()->addDay()->format('Y-m-d\TH:i')])->assertRedirect();
        $this->post('/admin/posts', ['title' => 'Tips Push Rank MLBB'])->assertSessionHasErrors('slug');
        $this->post('/admin/posts', ['title' => 'x', 'image' => UploadedFile::fake()->create('shell.php', 1, 'application/x-php')])->assertSessionHasErrors('image');

        $this->get('/')->assertOk()->assertSee('Artikel Terbaru')->assertSee('Tips Push Rank MLBB')->assertDontSee('Draf')->assertDontSee('Nanti');
        $this->get('/artikel')->assertOk()->assertSee('Tips Push Rank MLBB')->assertSee('Panduan')->assertDontSee('Nanti');
        $this->get('/artikel/tips-push-rank-mlbb')->assertOk()
            ->assertSee('<strong>artikel</strong>', false)->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('javascript:alert', false);
        $this->get('/artikel/draf')->assertNotFound();
        $this->get('/artikel/nanti')->assertNotFound();

        $this->put("/admin/posts/{$post->id}", ['title' => 'Tips Baru', 'slug' => 'tips-baru'])->assertSessionHas('ok');
        $this->get('/artikel/tips-baru')->assertNotFound(); // unpublished by the unchecked box
        $image = $post->image;
        $this->delete("/admin/posts/{$post->id}")->assertRedirect();
        Storage::disk('uploads')->assertMissing($image);
    }

    public function test_theme_css_search_and_tracking(): void
    {
        $this->game('Mobile Legends');

        $this->get('/theme.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8')
            ->assertSee('--background-primary: #171b1c', false);
        $this->getJson('/cari-game?q=mob')->assertOk()->assertJsonPath('games.0.name', 'Mobile Legends');
        $this->getJson('/cari-game?q=m')->assertOk()->assertJsonCount(0, 'games');
        $this->get('/cek-transaksi')->assertOk()->assertSee('Lacak Pesananmu');
        $this->get('/cek-transaksi?invoice=NOPE')->assertOk()->assertSee('Invoice tidak ditemukan');
    }

    public function test_admin_updates_theme_colours_background_and_slider(): void
    {
        Storage::fake('uploads');
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));

        $this->get('/admin/theme')->assertOk()->assertSee('Background Primary Color');

        $this->put('/admin/theme', [
            'colors' => ['background-primary' => '#101010', 'primary-color' => '#ff0000'],
            'background' => UploadedFile::fake()->image('bg.jpg', 1200, 400),
            'sliders' => [['image' => UploadedFile::fake()->image('s1.jpg', 800, 300), 'url' => '/game/ml']],
        ])->assertSessionHas('ok');

        $settings = app(Settings::class);
        $slide = $settings->get('store.sliders')[0];
        Storage::disk('uploads')->assertExists($slide['image']);
        Storage::disk('uploads')->assertExists($settings->get('theme.background'));

        $this->get('/theme.css')->assertSee('--background-primary: #101010', false)->assertSee('--primary-color: #ff0000', false)
            ->assertSee('--background-secondary: #2a3032', false);
        $this->get('/')->assertOk()->assertSee('legacy-slider')->assertSee('href="/game/ml"', false);

        // A slide can only be kept by a path the store already owns; removing it deletes the file.
        $this->put('/admin/theme', ['colors' => ['background-primary' => '#101010'], 'sliders' => [['keep' => '../.env', 'url' => null]]])->assertSessionHas('ok');
        $this->assertSame([], $settings->get('store.sliders'));
        Storage::disk('uploads')->assertMissing($slide['image']);

        $this->put('/admin/theme', ['colors' => ['background-primary' => 'red;}body{display:none']])->assertSessionHasErrors('colors.background-primary');
        $this->put('/admin/theme', ['colors' => ['primary-color' => '#000000'], 'sliders' => [['image' => UploadedFile::fake()->image('s.jpg'), 'url' => 'javascript:alert(1)']]])
            ->assertSessionHasErrors('sliders.0.url');
    }
}
