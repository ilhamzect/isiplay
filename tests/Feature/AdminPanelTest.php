<?php

namespace Tests\Feature;

use App\Domain\Ordering\OrderStatus;
use App\Models\CatalogSyncLog;
use App\Models\Customer;
use App\Models\Game;
use App\Models\Integration;
use App\Models\Order;
use App\Models\Page;
use App\Models\PriceRule;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));
    }

    public function test_integration_is_saved_tested_and_secret_never_echoed(): void
    {
        Http::fake(['api.digiflazz.com/v1/cek-saldo' => Http::response(['data' => ['deposit' => 150000]])]);

        $this->put('/admin/integrations/distributor/digiflazz', [
            'credentials' => ['username' => 'user1', 'api_key' => 'super-secret-key'],
            'is_active' => 1,
        ])->assertRedirect()->assertSessionHas('ok');

        $integration = Integration::first();
        $this->assertTrue($integration->is_active);
        $this->assertSame('super-secret-key', $integration->credentials['api_key']);
        $this->assertStringNotContainsString('super-secret-key', (string) $integration->getRawOriginal('credentials'));

        $this->get('/admin/integrations/distributor/digiflazz')->assertOk()->assertDontSee('super-secret-key')->assertSee('user1');

        // Blank password keeps the stored secret.
        $this->put('/admin/integrations/distributor/digiflazz', ['credentials' => ['username' => 'user2', 'api_key' => ''], 'is_active' => 1]);
        $this->assertSame('super-secret-key', $integration->fresh()->credentials['api_key']);
        $this->assertSame('user2', $integration->fresh()->credentials['username']);
    }

    public function test_failed_connection_cannot_be_activated(): void
    {
        Http::fake(['*' => Http::response(['data' => ['rc' => '41', 'message' => 'Signature tidak valid']])]);

        $this->put('/admin/integrations/distributor/digiflazz', ['credentials' => ['username' => 'u', 'api_key' => 'bad'], 'is_active' => 1])
            ->assertSessionHas('error');

        $this->assertFalse(Integration::first()->is_active);
    }

    public function test_etalase_service_game_items_prices_and_pos(): void
    {
        Storage::fake('uploads');
        Integration::create(['type' => 'distributor', 'provider' => 'manual', 'is_active' => true]);

        // Hand-made game ("service") with its own checkout form.
        $this->get('/admin/games/create')->assertOk()->assertSee('Buat Layanan Sendiri');
        $this->post('/admin/games', [
            'name' => 'Joki Mobile Legends', 'type' => 'service', 'fields_present' => 1,
            'fields' => [
                ['type' => 'text', 'key' => 'user_id', 'label' => 'User ID'],
                ['type' => 'select', 'key' => 'server', 'label' => 'Server', 'options' => 'Asia, Eropa'],
            ],
            'image' => UploadedFile::fake()->image('ml.png', 64, 64),
        ])->assertRedirect();

        $game = Game::firstOrFail();
        $this->assertSame('joki-mobile-legends', $game->slug);
        $this->assertSame('service', $game->type);
        $this->assertSame(['user_id', 'server'], array_column($game->input_fields, 'key'));
        $this->assertSame(['Asia', 'Eropa'], $game->input_fields[1]['options']);
        Storage::disk('uploads')->assertExists($game->image);

        $this->post('/admin/games', ['name' => 'x', 'type' => 'service', 'image' => UploadedFile::fake()->create('shell.php', 1, 'application/x-php')])
            ->assertSessionHasErrors('image');

        // Items: add, edit in place.
        $row = $this->postJson("/admin/games/{$game->id}/products", ['name' => 'Mythic', 'cost_price' => 50000])->assertOk()->json('row');
        $this->assertTrue($row['manual']);
        $this->assertEquals(50000, $row['price']);
        $product = Product::firstOrFail();

        $this->postJson("/admin/products/{$product->id}", ['price_mode' => 'fixed', 'price_value' => 70000])->assertOk()->assertJsonPath('row.price', 70000);
        $this->postJson("/admin/products/{$product->id}", ['discount_price' => 65000])->assertOk()
            ->assertJsonPath('row.price', 65000)->assertJsonPath('row.regular', 70000);
        $this->postJson("/admin/products/{$product->id}", ['name' => 'Mythic Glory', 'is_active' => 0])->assertOk()->assertJsonPath('row.visible', false);
        $this->assertSame('Mythic Glory', $product->fresh()->name);
        $this->postJson("/admin/products/{$product->id}", ['is_active' => 1, 'discount_price' => ''])->assertOk()->assertJsonPath('row.price', 70000);

        // Bulk: category and profit rule.
        $this->postJson("/admin/games/{$game->id}/products/bulk", ['ids' => [$product->id], 'action' => 'group', 'group' => 'Rank'])->assertOk();
        $this->assertSame('Rank', $product->fresh()->group_name);
        $this->postJson("/admin/games/{$game->id}/products/bulk", ['ids' => [$product->id], 'action' => 'price', 'price_mode' => 'percent', 'price_value' => 10])->assertOk();
        $this->assertSame(1, PriceRule::count());
        $this->get("/admin/games/{$game->id}/edit")->assertOk()->assertSee('Mythic Glory')->assertSee('"price":55000', false);
        $this->postJson("/admin/games/{$game->id}/products/bulk", ['ids' => [$product->id], 'action' => 'price', 'price_mode' => 'default'])->assertOk();
        $this->assertSame(0, PriceRule::count());

        // Etalase grid, star and eye.
        $this->get('/admin/games')->assertOk()->assertSee('Etalase')->assertSee('Joki Mobile Legends');
        $this->postJson("/admin/games/{$game->id}/toggle", ['field' => 'is_featured'])->assertOk()->assertJson(['value' => true]);
        $this->postJson("/admin/games/{$game->id}/toggle", ['field' => 'is_active'])->assertOk()->assertJson(['value' => false]);
        $this->postJson("/admin/games/{$game->id}/toggle", ['field' => 'is_active'])->assertOk()->assertJson(['value' => true]);
        $this->postJson("/admin/games/{$game->id}/toggle", ['field' => 'slug'])->assertStatus(422);

        $this->get('/admin/games/source')->assertOk()->assertSee('Belum ada distributor yang aktif');

        // Pull from a distributor: price list first, then batches with progress.
        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'is_active' => true, 'credentials' => ['username' => 'u', 'api_key' => 'k']]);
        Http::fake(['api.digiflazz.com/v1/price-list' => Http::response(['data' => collect(range(1, 30))->map(fn ($i) => [
            'buyer_sku_code' => 'ff'.$i, 'product_name' => 'Free Fire '.$i.' Diamond', 'brand' => 'FREE FIRE', 'category' => 'Games',
            'price' => 1000 * $i, 'buyer_product_status' => true, 'seller_product_status' => true,
        ])->all()])]);

        $this->get('/admin/games/source?distributor=digiflazz')->assertOk()->assertSee('FREE FIRE');
        $this->postJson('/admin/games/source', ['distributor' => 'digiflazz', 'type' => 'voucher'])->assertStatus(422);
        $run = $this->postJson('/admin/games/source', ['distributor' => 'digiflazz', 'brands' => ['FREE FIRE'], 'type' => 'voucher'])
            ->assertOk()->assertJsonPath('total', 30)->json();

        $this->postJson('/admin/games/source/step', ['token' => str_repeat('x', 40), 'type' => 'voucher'])->assertStatus(422);
        $this->postJson('/admin/games/source/step', ['token' => $run['token'], 'type' => 'voucher'])
            ->assertOk()->assertJson(['done' => 25, 'total' => 30, 'finished' => false, 'redirect' => null]);
        $this->assertSame(25, Product::where('sku', 'like', 'DIGIFLAZZ-%')->count());
        $this->postJson('/admin/games/source/step', ['token' => $run['token'], 'type' => 'voucher'])
            ->assertOk()->assertJson(['done' => 30, 'created' => 30, 'finished' => true]);
        $this->assertSame('voucher', Game::where('slug', 'free-fire')->value('type'));
        $this->assertSame('success', CatalogSyncLog::latest('id')->value('status'));
        $this->postJson('/admin/games/source/step', ['token' => $run['token'], 'type' => 'voucher'])->assertStatus(422); // run is closed
        $this->get('/admin/games/changes')->assertOk();

        // POS: needs the admin's password, creates a paid order.
        $this->get("/admin/games/{$game->id}/pos")->assertOk()->assertSee('Mythic Glory');
        $sale = ['product_id' => $product->id, 'target' => ['user_id' => '123', 'server' => 'Asia'], 'phone' => '081234567890'];
        $this->post("/admin/games/{$game->id}/pos", $sale + ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->assertSame(0, Order::count());
        $this->post("/admin/games/{$game->id}/pos", $sale + ['password' => 'secret-pass'])->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame('pos', $order->source);
        $this->assertEquals(50000, $order->price);
        $this->assertNotSame(OrderStatus::Pending, $order->status);

        // A game with an order still in progress can't be deleted.
        $this->delete("/admin/games/{$game->id}")->assertSessionHas('error');
        $this->assertNotNull(Game::find($game->id));

        // A sold item can only be hidden.
        $this->deleteJson("/admin/products/{$product->id}")->assertStatus(422);
        $other = $this->postJson("/admin/games/{$game->id}/products", ['name' => 'Epic', 'cost_price' => 1000])->json('row.id');
        $this->deleteJson("/admin/products/{$other}")->assertOk();
        $this->assertNull(Product::find($other));

        // Once its orders are finished the game goes, with items, price rules and poster; the order keeps its name.
        $order->forceFill(['status' => OrderStatus::Success])->save();
        $this->postJson("/admin/products/{$product->id}", ['price_mode' => 'percent', 'price_value' => 5])->assertOk();
        $poster = $game->image;
        $this->get("/admin/games/{$game->id}/edit")->assertOk()->assertSee('Hapus Game');
        $this->delete("/admin/games/{$game->id}")->assertRedirect('/admin/games')->assertSessionHas('ok');
        $this->assertNull(Game::find($game->id));
        $this->assertSame(0, Product::where('game_id', $game->id)->count());
        $this->assertSame(30, Product::count()); // the other game is untouched
        $this->assertSame(0, PriceRule::count());
        Storage::disk('uploads')->assertMissing($poster);
        $this->assertSame('Joki Mobile Legends - Mythic Glory', $order->fresh()->product_name);
        $this->assertNull($order->fresh()->game_id);
    }

    public function test_pricing_rules_page(): void
    {
        $game = Game::create(['name' => 'ML', 'slug' => 'ml']);

        $this->post('/admin/pricing', ['scope' => 'game', 'game_id' => $game->id, 'type' => 'percent', 'value' => 10])->assertSessionHas('ok');
        $this->post('/admin/pricing', ['scope' => 'game', 'game_id' => $game->id, 'type' => 'percent', 'value' => 20])->assertSessionHas('ok');
        $this->assertSame(1, PriceRule::count());
        $this->post('/admin/pricing', ['scope' => 'global', 'type' => 'fixed', 'value' => 1000])->assertSessionHasErrors('type');
        $this->get('/admin/pricing')->assertOk()->assertSee('20%');
    }

    public function test_order_actions_follow_the_state_machine(): void
    {
        Integration::create(['type' => 'distributor', 'provider' => 'manual', 'is_active' => true]);
        $game = Game::create(['name' => 'ML', 'slug' => 'ml', 'input_fields' => config('isiplay.input_presets.default')]);
        $product = Product::create(['game_id' => $game->id, 'name' => 'Joki', 'sku' => 'M-1']);
        $product->suppliers()->create(['distributor' => 'manual', 'supplier_sku' => 'M-1', 'cost_price' => 1000]);
        $customer = Customer::create(['name' => 'Budi', 'email' => 'b@x.test']);

        $order = Order::create(['invoice' => 'IPADMIN1', 'customer_id' => $customer->id, 'game_id' => $game->id, 'product_id' => $product->id,
            'product_name' => 'ML - Joki', 'target' => ['user_id' => '1'], 'cost_price' => 1000, 'price' => 2000, 'total' => 2000, 'payment_gateway' => 'manual']);

        $this->get('/admin/orders')->assertOk()->assertSee('IPADMIN1');
        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee('Tandai Lunas');

        $this->assertFalse($order->canRefetch()); // manual transfer: no gateway to ask
        $this->post("/admin/orders/{$order->id}/refetch")->assertSessionHas('error');
        $order->forceFill(['status' => OrderStatus::Processing->value, 'distributor' => 'digiflazz'])->save();
        $this->assertTrue($order->fresh()->canRefetch());
        $order->forceFill(['status' => OrderStatus::Pending->value, 'distributor' => null])->save();

        $this->post("/admin/orders/{$order->id}/complete")->assertSessionHas('error'); // not processing yet
        $this->post("/admin/orders/{$order->id}/paid")->assertSessionHas('ok');
        $this->assertSame(OrderStatus::Processing, $order->fresh()->status); // manual distributor accepted it

        $this->post("/admin/orders/{$order->id}/complete", ['serial_number' => 'DONE-1'])->assertSessionHas('ok');
        $this->assertSame('DONE-1', $order->fresh()->serial_number);
        $this->assertSame('2000.00', $customer->fresh()->total_spend);

        $this->post("/admin/orders/{$order->id}/refund")->assertSessionHas('ok');
        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame('2000.00', $customer->fresh()->balance);

        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee('success → refunded');
        $this->get('/admin/orders?status=refunded&q=IPADMIN')->assertOk()->assertSee('IPADMIN1');
    }

    public function test_customer_and_settings_pages(): void
    {
        $customer = Customer::create(['name' => 'Budi', 'email' => 'b@x.test']);

        $this->post("/admin/customers/{$customer->id}/adjust", ['wallet' => 'balance', 'direction' => 'credit', 'amount' => 25000, 'description' => 'Bonus'])->assertSessionHas('ok');
        $this->post("/admin/customers/{$customer->id}/adjust", ['wallet' => 'balance', 'direction' => 'debit', 'amount' => 99999, 'description' => 'x'])->assertSessionHas('error');
        $this->assertSame('25000.00', $customer->fresh()->balance);

        $this->get('/admin/customers')->assertOk()->assertSee('Budi');
        $this->get("/admin/customers/{$customer->id}")->assertOk()->assertSee('Bonus');

        $this->put('/admin/settings', ['store_name' => 'Toko Gamer', 'invoice_prefix' => 'tg', 'payment_expiry_minutes' => 30,
            'default_markup_percent' => 5, 'round_to' => 100, 'supplier_strategy' => 'cheapest',
            'topup_min' => 10000, 'topup_max' => 1000000, 'coin_percent' => 1, 'coin_redeem_min' => 1000, 'affiliate_percent' => 10, 'affiliate_base' => 'profit'])->assertSessionHas('ok');

        $this->assertSame('TG', setting('order.invoice_prefix'));
        $this->assertFalse(setting('order.auto_refund_to_balance'));
        $this->get('/admin/settings')->assertOk()->assertSee('Toko Gamer');
        $this->get('/admin/integrations/payment')->assertOk()->assertSee('Midtrans')->assertSeeInOrder(['DOKU', 'Segera'])->assertDontSee('Tripay')->assertDontSee('integrations/payment/doku');
        $this->get('/admin/integrations/payment/doku')->assertNotFound();
        $this->get('/admin/integrations/payment/manual')->assertOk()->assertSee('Rekening tujuan');
        $this->get('/admin')->assertOk();
    }

    public function test_static_pages(): void
    {
        $this->post('/admin/pages', ['title' => 'Syarat & Ketentuan', 'body' => "## Pembayaran\n\nTransaksi **final**.\n\n<script>alert(1)</script>\n\n[x](javascript:alert(1))", 'is_published' => 1, 'show_in_footer' => 1])
            ->assertRedirect();

        $page = Page::firstOrFail();
        $this->assertSame('syarat-ketentuan', $page->slug);

        $this->get('/admin/pages')->assertOk()->assertSee('syarat-ketentuan');
        $this->get("/admin/pages/{$page->id}/edit")->assertOk();

        $response = $this->get('/p/syarat-ketentuan')->assertOk()->assertSee('<h2>Pembayaran</h2>', false)->assertSee('<strong>final</strong>', false);
        $response->assertDontSee('<script>alert(1)</script>', false)->assertDontSee('javascript:alert', false);
        $this->get('/')->assertSee('/p/syarat-ketentuan');

        $this->put("/admin/pages/{$page->id}", ['title' => 'S&K', 'slug' => 'syarat-ketentuan', 'body' => 'x'])->assertSessionHas('ok');
        $this->get('/p/syarat-ketentuan')->assertNotFound();
        $this->get('/')->assertDontSee('/p/syarat-ketentuan');
    }

    public function test_dashboard_shows_store_performance_for_the_chosen_period(): void
    {
        $game = Game::create(['name' => 'Mobile Legends', 'slug' => 'ml']);
        $product = Product::create(['game_id' => $game->id, 'name' => '86 Diamonds', 'sku' => 'M-1']);
        $order = fn (string $invoice, string $status, float $price, float $cost, $at) => tap(Order::create([
            'invoice' => $invoice, 'game_id' => $game->id, 'product_id' => $product->id, 'product_name' => 'Mobile Legends - 86 Diamonds',
            'target' => ['user_id' => '1'], 'cost_price' => $cost, 'price' => $price, 'fee' => 500, 'total' => $price + 500,
            'payment_gateway' => 'midtrans', 'payment_channel' => 'QRIS',
        ]), fn (Order $o) => $o->forceFill(['status' => $status, 'created_at' => $at])->save());

        $order('A1', 'success', 22000, 20000, now());
        $order('A2', 'success', 11000, 10000, now()->subDays(2));
        $order('A3', 'failed', 22000, 20000, now());
        $order('OLD', 'success', 10000, 9000, now()->subDays(10)); // previous week: the comparison base

        $this->get('/admin')->assertOk()
            ->assertSee('Rp 33.000')   // sales this week, payment fee excluded
            ->assertSee('Rp 3.000')    // profit
            ->assertSeeText('230,0% dari periode sebelumnya')
            ->assertSee('66,7%')       // 2 of 3 settled orders succeeded
            ->assertSee('Game terlaris')->assertSee('Mobile Legends')
            ->assertSee('Midtrans')->assertSee('1 pesanan gagal menunggu keputusan')
            ->assertDontSee('Payment gateway aktif');

        $this->get('/admin?range=today')->assertOk()->assertSee('Rp 22.000')->assertDontSee('Rp 33.000');
        $this->get('/admin?range=30d')->assertOk()->assertSee('Rp 43.000');
        $this->get('/admin?range=nope')->assertOk()->assertSee('Rp 33.000');
    }

    public function test_admin_theme_can_be_chosen(): void
    {
        $this->get('/admin')->assertSee('data-theme="editorial"', false);
        $settings = ['store_name' => 'Toko', 'invoice_prefix' => 'tg', 'payment_expiry_minutes' => 30, 'default_markup_percent' => 0, 'round_to' => 1,
            'supplier_strategy' => 'priority', 'topup_min' => 10000, 'topup_max' => 100000, 'coin_percent' => 0, 'coin_redeem_min' => 1000,
            'affiliate_percent' => 0, 'affiliate_base' => 'profit'];

        $this->put('/admin/settings', $settings + ['admin_theme' => 'midnight'])->assertSessionHas('ok');
        $this->get('/admin/settings')->assertOk()->assertSee('data-theme="midnight"', false)->assertSee('Tema Admin');
        $this->put('/admin/settings', $settings + ['admin_theme' => 'x"onload="alert(1)'])->assertSessionHasErrors('admin_theme');
    }

    public function test_server_paged_lists_sort_by_whitelisted_columns_only(): void
    {
        foreach ([['INV-SORT-A', 30000], ['INV-SORT-B', 10000], ['INV-SORT-C', 20000]] as [$invoice, $total]) {
            Order::forceCreate([
                'invoice' => $invoice, 'product_name' => 'Item', 'target' => '1', 'type' => Order::TYPE_PURCHASE, 'status' => OrderStatus::Pending->value,
                'price' => $total, 'quantity' => 1, 'total' => $total,
            ]);
        }

        $this->get('/admin/orders?sort=total&dir=asc')->assertOk()->assertSeeInOrder(['INV-SORT-B', 'INV-SORT-C', 'INV-SORT-A']);
        $this->get('/admin/orders?sort=total&dir=desc')->assertOk()->assertSeeInOrder(['INV-SORT-A', 'INV-SORT-C', 'INV-SORT-B']);
        // An unknown column falls back to the date column instead of reaching SQL.
        $this->get('/admin/orders?sort=password&dir=asc')->assertOk()->assertSeeInOrder(['INV-SORT-A', 'INV-SORT-B', 'INV-SORT-C']);
        $this->get('/admin/customers?sort=spend')->assertOk();
        $this->get('/admin/posts?sort=title&q=x')->assertOk();
        $this->get('/admin/activity?sort=ip&dir=asc')->assertOk();
    }
}
