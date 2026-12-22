<?php

namespace Tests\Feature\Domain;

use App\Domain\Catalog\CatalogImporter;
use App\Models\Game;
use App\Models\Integration;
use App\Models\Product;
use App\Models\ProductSupplier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogImporterTest extends TestCase
{
    use RefreshDatabase;

    private function fakeDigiflazz(array $rows): void
    {
        Http::fake(['api.digiflazz.com/v1/price-list' => Http::response(['data' => array_map(fn ($r) => $r + [
            'category' => 'Games', 'brand' => 'MOBILE LEGENDS', 'buyer_product_status' => true, 'seller_product_status' => true,
        ], $rows)])]);
    }

    public function test_import_creates_then_updates_then_disables(): void
    {
        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'credentials' => ['username' => 'u', 'api_key' => 'k'], 'is_active' => true]);
        $importer = app(CatalogImporter::class);

        $this->fakeDigiflazz([
            ['product_name' => '86 Diamonds', 'price' => 19500, 'buyer_sku_code' => 'ml86'],
            ['product_name' => '172 Diamonds', 'price' => 38000, 'buyer_sku_code' => 'ml172'],
        ]);
        $log = $importer->import('digiflazz');

        $this->assertSame('success', $log->status, (string) $log->error);
        $this->assertSame(2, $log->created_count);
        $game = Game::where('slug', 'mobile-legends')->firstOrFail();
        $this->assertSame(['user_id', 'zone'], array_column($game->input_fields, 'key'));
        $this->assertSame(2, Product::count());

        // price change + one SKU gone
        Http::swap(new Factory);
        $this->fakeDigiflazz([['product_name' => '86 Diamonds', 'price' => 20000, 'buyer_sku_code' => 'ml86']]);
        $log = $importer->sync('digiflazz');

        $this->assertSame('success', $log->status, (string) $log->error);
        $this->assertSame([0, 1, 1], [$log->created_count, $log->updated_count, $log->disabled_count]);
        $this->assertSame('20000.00', ProductSupplier::where('supplier_sku', 'ml86')->value('cost_price'));
        $this->assertFalse(ProductSupplier::where('supplier_sku', 'ml172')->first()->is_available);
    }

    public function test_second_distributor_attaches_to_same_product(): void
    {
        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'credentials' => ['username' => 'u', 'api_key' => 'k'], 'is_active' => true]);
        Integration::create(['type' => 'distributor', 'provider' => 'vip', 'credentials' => ['api_id' => 'i', 'api_key' => 'k'], 'is_active' => true]);

        Http::fake(function (HttpRequest $r) {
            if (str_contains($r->url(), 'digiflazz')) {
                return Http::response(['data' => [['product_name' => '86 Diamonds', 'category' => 'Games', 'brand' => 'Mobile Legends', 'price' => 19500, 'buyer_sku_code' => 'ml86', 'buyer_product_status' => true, 'seller_product_status' => true]]]);
            }

            return Http::response(['result' => true, 'data' => [['code' => 'ML86-S1', 'game' => 'Mobile Legends B', 'name' => '86  diamonds', 'price' => ['premium' => 19800], 'status' => 'available']]]);
        });

        $importer = app(CatalogImporter::class);
        $importer->import('digiflazz');
        $log = $importer->import('vip');

        $this->assertSame('success', $log->status, (string) $log->error);
        $this->assertSame(1, Product::count());
        $this->assertSame(['digiflazz', 'vip'], Product::first()->suppliers()->orderBy('priority')->pluck('distributor')->all());
    }

    public function test_vcgamers_form_account_check_voucher_and_poster_follow_the_distributor(): void
    {
        Storage::fake('uploads');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==');
        $forms = [['key' => 'additional_id', 'type' => 'option', 'options' => ['America', 'Asia'], 'alias' => 'Server'], ['key' => 'user_id', 'type' => 'text', 'alias' => 'User ID']];

        Http::fake([
            '*/v2/public/brands*' => Http::response(['data' => [
                ['key' => 'GEI', 'name' => 'Genshin Impact', 'is_active' => true, 'has_check_id' => true, 'image_url' => 'https://cdn.example/gi.png', 'forms' => $forms],
                ['key' => 'GP', 'name' => 'Google Play', 'is_active' => true, 'is_voucher' => true, 'image_url' => 'https://cdn.example/broken.png', 'forms' => []],
            ]]),
            '*/v2/public/variations*GEI*' => Http::response(['data' => [['key' => 'gi-60', 'brand_name' => 'Genshin Impact', 'variation_name' => '60 Crystals', 'price' => 12000, 'is_active' => true]]]),
            '*/v2/public/variations*GP*' => Http::response(['data' => [['key' => 'gp-10', 'brand_name' => 'Google Play', 'variation_name' => 'Rp 10.000', 'price' => 10500, 'is_active' => true]]]),
            'cdn.example/gi.png' => Http::response($png),
            'cdn.example/broken.png' => Http::response('<html>not an image</html>'),
        ]);
        Integration::create(['type' => 'distributor', 'provider' => 'vcg', 'is_active' => true, 'credentials' => ['secret_key' => 's', 'access_key' => 'a']]);

        // The game already exists with a hand-made form (e.g. demo data): the distributor's form replaces it.
        $existing = Game::create(['name' => 'Genshin Impact', 'slug' => 'genshin-impact', 'input_fields' => [['key' => 'user_id', 'label' => 'UID']]]);

        $importer = app(CatalogImporter::class);
        $run = $importer->begin('vcg', null, refreshGames: true);
        $importer->step($run['token']);

        $genshin = $existing->fresh();
        $this->assertSame(['additional_id', 'user_id'], array_column($genshin->input_fields, 'key'));
        $this->assertSame('select', $genshin->input_fields[0]['type']);
        $this->assertSame(['America', 'Asia'], $genshin->input_fields[0]['options']);
        $this->assertTrue($genshin->nickname_check);
        Storage::disk('uploads')->assertExists($genshin->image);

        $voucher = Game::where('slug', 'google-play')->firstOrFail();
        $this->assertSame('voucher', $voucher->type);
        $this->assertSame([], $voucher->input_fields);
        $this->assertNull($voucher->image); // not an image: skipped, import still succeeds

        // The hourly sync leaves the admin's account-check choice alone.
        $genshin->update(['nickname_check' => false]);
        $importer->sync('vcg');
        $this->assertFalse($genshin->fresh()->nickname_check);

        // Checkout only accepts one of the listed options.
        Integration::create(['type' => 'payment', 'provider' => 'manual', 'is_active' => true, 'settings' => ['accounts' => [['code' => 'acc1', 'bank' => 'BCA', 'number' => '1', 'holder' => 'x']]]]);
        $product = Product::where('game_id', $genshin->id)->firstOrFail();
        $this->post('/game/genshin-impact/checkout', ['product_id' => $product->id, 'payment' => 'manual:acc1', 'phone' => '081234567890', 'target' => ['additional_id' => 'Mars', 'user_id' => '1']])
            ->assertSessionHasErrors(['checkout' => 'Server tidak valid.']);
        $this->post('/game/genshin-impact/checkout', ['product_id' => $product->id, 'payment' => 'manual:acc1', 'phone' => '081234567890', 'target' => ['additional_id' => 'Asia', 'user_id' => '1']])
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_an_error_from_the_distributor_never_empties_the_store(): void
    {
        $credentials = ['username' => 'u', 'api_key' => 'k', 'api_id' => 'i', 'secret_key' => 's', 'access_key' => 'a'];
        $refusals = [
            'digiflazz' => [Http::response(['data' => ['rc' => '45', 'message' => 'IP ditolak']])],
            'vip' => [Http::response(['result' => false, 'data' => null, 'message' => 'IP ditolak'])],
            'vcg' => [Http::response(['code' => 401, 'status' => 'token invalid', 'data' => null], 401), Http::response('<html>502</html>', 502)],
        ];

        foreach ($refusals as $distributor => $answers) {
            Integration::create(['type' => 'distributor', 'provider' => $distributor, 'credentials' => $credentials, 'is_active' => true]);
            $game = Game::create(['name' => $distributor, 'slug' => $distributor, 'input_fields' => []]);
            $supplier = $game->products()->create(['name' => 'Item', 'sku' => $distributor.'-1'])->suppliers()
                ->create(['distributor' => $distributor, 'supplier_sku' => 'x', 'cost_price' => 1000, 'is_available' => true, 'meta' => ['game_name' => 'Game']]);

            foreach ($answers as $answer) {
                Http::swap(new Factory);
                Http::fake(['*' => $answer]);
                $this->assertSame('failed', app(CatalogImporter::class)->sync($distributor)->status, $distributor);
                $this->assertTrue($supplier->fresh()->is_available, $distributor);
            }
        }
    }
}
