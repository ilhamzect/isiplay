<?php

namespace Tests\Feature;

use App\Domain\Ordering\OrderStatus;
use App\Domain\Wallet\WalletService;
use App\Models\Customer;
use App\Models\Game;
use App\Models\Integration;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StorefrontTest extends TestCase
{
    use RefreshDatabase;

    private Game $game;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Integration::create(['type' => 'distributor', 'provider' => 'manual', 'is_active' => true]);
        Integration::create(['type' => 'payment', 'provider' => 'wallet', 'is_active' => true]);
        Integration::create(['type' => 'payment', 'provider' => 'manual', 'is_active' => true,
            'settings' => ['accounts' => [['code' => 'acc1', 'bank' => 'BCA', 'number' => '1234567890', 'holder' => 'Toko']]]]);

        $this->game = Game::create(['name' => 'Mobile Legends', 'slug' => 'mobile-legends', 'input_fields' => config('isiplay.input_presets.with_zone')]);
        $this->product = Product::create(['game_id' => $this->game->id, 'name' => '86 Diamonds', 'sku' => 'M-86']);
        $this->product->suppliers()->create(['distributor' => 'manual', 'supplier_sku' => 'M-86', 'cost_price' => 20000]);
    }

    public function test_home_game_and_search_pages(): void
    {
        Game::create(['name' => 'Hidden Game', 'slug' => 'hidden', 'is_active' => false]);
        Game::create(['name' => 'No Products', 'slug' => 'empty']);

        $this->get('/')->assertOk()->assertSee('Mobile Legends')->assertDontSee('Hidden Game')->assertDontSee('No Products');
        $this->get('/?q=zzz')->assertOk()->assertSee('Game tidak ditemukan');
        $this->get('/game/mobile-legends')->assertOk()->assertSee('86 Diamonds')->assertSee('Rp 20.000')->assertSee('BCA')->assertDontSee('Saldo Akun');
        $this->get('/game/hidden')->assertNotFound();
    }

    public function test_order_page_shows_a_qr_picture_when_the_gateway_gives_no_qr_text(): void
    {
        $this->post('/game/mobile-legends/checkout', [
            'product_id' => $this->product->id, 'payment' => 'manual:acc1',
            'target' => ['user_id' => '12345', 'zone' => '6789'], 'phone' => '081234567890',
        ]);
        $order = Order::firstOrFail();
        // As Winpay QRIS answers: qrContent null, qrUrl a picture.
        $order->update(['payment_payload' => ['channel_name' => 'QRIS', 'qr_string' => null, 'qr_image_url' => 'https://secure-payment.winpay.id/scqr/get_image_qr?payid=abc']]);

        $this->get('/order/'.$order->invoice)->assertOk()
            ->assertSee('<img src="https://secure-payment.winpay.id/scqr/get_image_qr?payid=abc"', false)
            ->assertDontSee('Payment Now');

        $order->update(['payment_payload' => ['qr_image_url' => 'javascript:alert(1)']]);
        $this->get('/order/'.$order->invoice)->assertOk()->assertDontSee('javascript:alert', false);
    }

    public function test_guest_checkout_with_manual_transfer(): void
    {
        $response = $this->post('/game/mobile-legends/checkout', [
            'product_id' => $this->product->id, 'payment' => 'manual:acc1',
            'target' => ['user_id' => '12345', 'zone' => '6789'], 'phone' => '081234567890',
        ]);

        $order = Order::firstOrFail();
        $response->assertRedirect('/order/'.$order->invoice);
        $this->assertSame(OrderStatus::Pending, $order->status);

        $this->get('/order/'.$order->invoice)->assertOk()->assertSee('1234567890')->assertSee('Selesaikan Pembayaran');
        $this->getJson("/order/{$order->invoice}/status")->assertJson(['status' => 'pending']);
        $this->get('/cek-transaksi?invoice='.strtolower($order->invoice))->assertRedirect('/order/'.$order->invoice);
        $this->get('/cek-transaksi?invoice=NOPE')->assertOk()->assertSee('tidak ditemukan');
        $this->get('/order/NOPE')->assertNotFound();
    }

    public function test_checkout_validation_errors_are_shown(): void
    {
        $this->from('/game/mobile-legends')->post('/game/mobile-legends/checkout', [
            'product_id' => $this->product->id, 'payment' => 'manual:acc1', 'target' => ['user_id' => '1'], 'phone' => '081234567890',
        ])->assertRedirect('/game/mobile-legends')->assertSessionHasErrors('checkout');

        $this->post('/game/mobile-legends/checkout', ['product_id' => $this->product->id, 'payment' => 'manual:acc1', 'target' => ['user_id' => '1', 'zone' => '2'], 'phone' => 'abc'])
            ->assertSessionHasErrors('phone');

        $this->post('/game/mobile-legends/checkout', ['product_id' => $this->product->id, 'payment' => 'wallet:balance', 'target' => ['user_id' => '1', 'zone' => '2'], 'phone' => '081234567890'])
            ->assertSessionHasErrors('checkout'); // wallet needs a logged-in customer

        $this->assertSame(0, Order::count());
    }

    public function test_register_login_and_wallet_purchase(): void
    {
        $this->post('/daftar', ['name' => 'Budi', 'email' => 'budi@x.test', 'phone' => '081234567890', 'password' => 'rahasia-123', 'password_confirmation' => 'rahasia-123'])
            ->assertRedirect('/akun');

        $customer = Customer::firstOrFail();
        $this->assertAuthenticatedAs($customer, 'customer');
        $this->assertNotNull($customer->referral_code);
        $this->assertGuest('web'); // a customer session is never an admin session
        $this->get('/admin')->assertRedirect('/admin/login');

        app(WalletService::class)->credit($customer, 'balance', 50000, 'topup', description: 'Top up');

        $this->get('/game/mobile-legends')->assertOk()->assertSee('Saldo Akun');
        $this->post('/game/mobile-legends/checkout', ['product_id' => $this->product->id, 'payment' => 'wallet:balance', 'target' => ['user_id' => '1', 'zone' => '2'], 'phone' => '081234567890'])
            ->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame(OrderStatus::Processing, $order->status);
        $this->assertSame('30000.00', $customer->fresh()->balance);

        $this->get('/akun')->assertOk()->assertSee('Dashboard')->assertSee('Total Pembelian Bulan Ini');
        $this->get('/akun/transaksi')->assertOk()->assertSee($order->invoice);
        $this->get('/akun/mutasi')->assertOk()->assertSee('Top up')->assertSee('Mutation History');
        $this->get('/akun/mutasi?start_date=2001-01-01&end_date=2001-01-02')->assertOk()->assertSee('Belum ada mutasi pada rentang tanggal ini');
        $this->get('/akun/pengaturan')->assertOk()->assertSee('Change Profile');
        $this->get('/order/'.$order->invoice)->assertOk()->assertSee('Order Tracking')->assertSee('Informasi Processing');

        $this->post('/keluar')->assertRedirect('/');
        $this->get('/akun')->assertRedirect('/masuk');
        $this->post('/masuk', ['email' => 'budi@x.test', 'password' => 'salah'])->assertSessionHasErrors('email');
        $this->post('/masuk', ['email' => 'budi@x.test', 'password' => 'rahasia-123'])->assertRedirect('/akun');
    }
}
