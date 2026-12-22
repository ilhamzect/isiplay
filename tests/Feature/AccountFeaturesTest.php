<?php

namespace Tests\Feature;

use App\Domain\Fulfilment\FulfilmentService;
use App\Domain\Ordering\CheckoutException;
use App\Domain\Ordering\CheckoutService;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Payment\PaymentService;
use App\Domain\Wallet\WalletService;
use App\Events\OrderCompleted;
use App\Integrations\ProviderRegistry;
use App\Models\AffiliateCommission;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\MembershipLevel;
use App\Models\Order;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\Domain\BuildsCatalog;
use Tests\Support\FakeNotification;
use Tests\TestCase;

class AccountFeaturesTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        Integration::create(['type' => 'distributor', 'provider' => 'manual', 'is_active' => true]);
        Integration::create(['type' => 'payment', 'provider' => 'wallet', 'is_active' => true]);
        Integration::create(['type' => 'payment', 'provider' => 'manual', 'is_active' => true,
            'settings' => ['accounts' => [['code' => 'acc1', 'bank' => 'BCA', 'number' => '123', 'holder' => 'Toko']]]]);

        $this->customer = Customer::create(['name' => 'Budi', 'email' => 'budi@example.com', 'phone' => '081200000001', 'password' => 'password123', 'referral_code' => 'BUDI0001']);

        FakeNotification::$sent = [];
        FakeNotification::$fail = false;
    }

    private function fakeNotifications(): void
    {
        app(ProviderRegistry::class)->register(Integration::TYPE_NOTIFICATION, FakeNotification::class);
        Integration::create(['type' => 'notification', 'provider' => 'fake', 'is_active' => true]);
    }

    /** Buy a game product with balance and have the admin complete it. */
    private function completedPurchase(Customer $customer, float $cost = 10000): Order
    {
        $product = $this->makeProduct([['distributor' => 'manual', 'cost_price' => $cost]]);
        app(WalletService::class)->credit($customer, 'balance', 1000000, 'topup');

        $order = app(CheckoutService::class)->place($product, [], 'wallet:balance', $customer);
        app(FulfilmentService::class)->completeManually($order, 'SN-1', User::factory()->create()->id);

        return $order->fresh();
    }

    public function test_topup_credits_balance_once(): void
    {
        $this->actingAs($this->customer, 'customer');

        $this->get('/akun/topup')->assertOk()->assertSee('BCA')->assertDontSee('Saldo Akun');
        $this->post('/akun/topup', ['amount' => 50000, 'payment' => 'manual:acc1'])->assertRedirect();

        $order = Order::firstOrFail();
        $this->assertSame(Order::TYPE_TOPUP, $order->type);
        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertEquals(0, $this->customer->fresh()->balance);

        $payments = app(PaymentService::class);
        $this->assertTrue($payments->markPaid($order));
        $this->assertFalse($payments->markPaid($order->fresh()));

        $this->assertSame(OrderStatus::Success, $order->fresh()->status);
        $this->assertEquals(50000, $this->customer->fresh()->balance);
        // A top-up is not a purchase: no spend progress, nothing to refund automatically.
        $this->assertEquals(0, $this->customer->fresh()->total_spend);
        $this->assertFalse(app(FulfilmentService::class)->refund($order->fresh()));
    }

    public function test_topup_cannot_be_paid_with_balance_and_respects_limits(): void
    {
        app(WalletService::class)->credit($this->customer, 'balance', 100000, 'topup');
        $checkout = app(CheckoutService::class);

        foreach ([[50000, 'wallet:balance'], [500, 'manual:acc1'], [999999999, 'manual:acc1']] as [$amount, $payment]) {
            try {
                $checkout->placeTopup($this->customer, $amount, $payment);
                $this->fail('expected CheckoutException');
            } catch (CheckoutException) {
            }
        }

        $this->assertSame(0, Order::count());
    }

    public function test_membership_upgrade_paid_with_balance(): void
    {
        $basic = MembershipLevel::create(['name' => 'Member', 'slug' => 'member', 'rank' => 0, 'is_default' => true]);
        $vip = MembershipLevel::create(['name' => 'VIP', 'slug' => 'vip', 'rank' => 1, 'upgrade_price' => 75000]);
        $this->customer->update(['membership_level_id' => $basic->id]);
        app(WalletService::class)->credit($this->customer, 'balance', 100000, 'topup');

        $this->actingAs($this->customer, 'customer');
        $this->get('/akun/membership')->assertOk()->assertSee('Upgrade ke VIP');
        $this->post("/akun/membership/{$vip->id}", ['payment' => 'wallet:balance'])->assertRedirect();

        $this->assertSame($vip->id, $this->customer->fresh()->membership_level_id);
        $this->assertEquals(25000, $this->customer->fresh()->balance);
        $this->assertSame(OrderStatus::Success, Order::firstOrFail()->status);

        // Already there: buying the same level again is refused.
        $this->actingAs($this->customer->fresh(), 'customer');
        $this->post("/akun/membership/{$vip->id}", ['payment' => 'wallet:balance'])->assertSessionHasErrors('payment');
        $this->assertSame(1, Order::count());
    }

    public function test_purchase_rewards_and_their_reversal(): void
    {
        app(Settings::class)->setMany([
            'pricing.default_markup_percent' => 20,
            'rewards.coin_percent' => 5,
            'affiliate.enabled' => true,
            'affiliate.percent' => 50,
            'affiliate.base' => 'profit',
        ]);
        MembershipLevel::create(['name' => 'Gold', 'slug' => 'gold', 'rank' => 2, 'min_total_spend' => 10000]);

        $buyer = Customer::create(['name' => 'Ani', 'email' => 'ani@example.com', 'phone' => '081200000002', 'password' => 'password123', 'referred_by' => $this->customer->id]);
        $order = $this->completedPurchase($buyer);

        $this->assertSame(OrderStatus::Success, $order->status);
        $this->assertEquals(12000, $order->price);

        $buyer->refresh();
        $this->assertEquals(12000, $buyer->total_spend);
        $this->assertEquals(600, $buyer->coin);
        $this->assertSame('Gold', $buyer->membershipLevel->name);
        $this->assertEquals(1000, $this->customer->fresh()->balance); // 50% of 2000 profit
        $this->assertSame('paid', AffiliateCommission::firstOrFail()->status);

        // Replayed completion event doesn't pay twice.
        OrderCompleted::dispatch($order);
        $this->assertEquals(600, $buyer->fresh()->coin);
        $this->assertEquals(1000, $this->customer->fresh()->balance);

        $this->assertTrue(app(FulfilmentService::class)->refund($order));

        $buyer->refresh();
        $this->assertEquals(0, $buyer->total_spend);
        $this->assertEquals(0, $buyer->coin);
        $this->assertEquals(1000000, $buyer->balance);
        $this->assertEquals(0, $this->customer->fresh()->balance);
        $this->assertSame('cancelled', AffiliateCommission::firstOrFail()->status);
    }

    public function test_referral_code_from_link_is_kept_until_registration(): void
    {
        $this->get('/?ref=budi0001')->assertOk();
        $this->post('/daftar', ['name' => 'Ani', 'email' => 'ani@example.com', 'phone' => '081200000002', 'password' => 'password123', 'password_confirmation' => 'password123'])
            ->assertRedirect('/akun');

        $this->assertSame($this->customer->id, Customer::where('email', 'ani@example.com')->value('referred_by'));
    }

    public function test_coin_redeem(): void
    {
        app(WalletService::class)->credit($this->customer, 'coin', 2500, 'reward');
        $this->actingAs($this->customer, 'customer');

        $this->post('/akun/koin', ['coin' => 500])->assertSessionHasErrors('coin');
        $this->post('/akun/koin', ['coin' => 9000])->assertSessionHasErrors('coin');
        $this->post('/akun/koin', ['coin' => 2000])->assertSessionHasNoErrors();

        $this->assertEquals(500, $this->customer->fresh()->coin);
        $this->assertEquals(2000, $this->customer->fresh()->balance);
    }

    public function test_order_notifications_are_sent_and_never_break_orders(): void
    {
        $this->fakeNotifications();
        $order = $this->completedPurchase($this->customer);

        $subjects = array_column(FakeNotification::$sent, 'subject');
        $this->assertContains('Pembayaran diterima '.$order->invoice, $subjects);
        $this->assertContains('Pesanan berhasil '.$order->invoice, $subjects);
        $this->assertSame('081200000001', FakeNotification::$sent[0]['to']);
        $this->assertStringContainsString('SN-1', collect(FakeNotification::$sent)->firstWhere('subject', 'Pesanan berhasil '.$order->invoice)['body']);

        // Switched-off template, and a provider that throws.
        app(Settings::class)->set('notify.templates', ['order_paid' => ['enabled' => false, 'body' => '']]);
        FakeNotification::$sent = [];
        FakeNotification::$fail = true;
        $second = $this->completedPurchase($this->customer);

        $this->assertSame(OrderStatus::Success, $second->status);
        $this->assertSame([], FakeNotification::$sent);
    }

    public function test_admin_can_resend_the_invoice_for_the_current_status(): void
    {
        $this->fakeNotifications();
        $order = $this->completedPurchase($this->customer);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        FakeNotification::$sent = [];

        $this->get("/admin/orders/{$order->id}")->assertOk()->assertSee('Kirim Ulang Invoice')->assertDontSee('Cek Ulang Status');
        $this->post("/admin/orders/{$order->id}/resend")->assertSessionHas('ok', 'Invoice dikirim ulang lewat fake.');

        $this->assertCount(1, FakeNotification::$sent); // buyer only, no admin copy
        $this->assertSame('Pesanan berhasil '.$order->invoice, FakeNotification::$sent[0]['subject']);
        $this->assertDatabaseHas('order_logs', ['order_id' => $order->id, 'message' => 'Kirim ulang order_success → fake']);

        app(Settings::class)->set('notify.templates', ['order_success' => ['enabled' => false, 'body' => '']]);
        $this->post("/admin/orders/{$order->id}/resend")->assertSessionHas('ok', fn ($m) => str_contains($m, 'templatenya dimatikan'));
    }

    public function test_customer_password_reset(): void
    {
        $this->get('/lupa-password')->assertOk()->assertSee('belum tersedia');

        $this->fakeNotifications();
        $this->post('/lupa-password', ['email' => 'nobody@example.com'])->assertSessionHas('ok');
        $this->assertSame([], FakeNotification::$sent);

        $this->post('/lupa-password', ['email' => 'budi@example.com'])->assertSessionHas('ok');
        $this->assertCount(1, FakeNotification::$sent);
        preg_match('#reset-password/([a-f0-9]+)#', FakeNotification::$sent[0]['body'], $m);

        $this->post('/reset-password', ['token' => 'wrong', 'email' => 'budi@example.com', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1'])
            ->assertSessionHasErrors('email');
        $this->post('/reset-password', ['token' => $m[1], 'email' => 'budi@example.com', 'password' => 'newpassword1', 'password_confirmation' => 'newpassword1'])
            ->assertRedirect('/masuk');

        $this->post('/masuk', ['email' => 'budi@example.com', 'password' => 'newpassword1'])->assertRedirect('/akun');
    }

    public function test_pricelist_and_profile(): void
    {
        $product = $this->makeProduct();
        $this->get('/daftar-harga?game='.$product->game->slug)->assertOk()->assertSee('86 Diamonds')->assertSee('10.000');

        $this->actingAs($this->customer, 'customer');
        $this->get('/akun')->assertOk()->assertSee('Top Up Saldo');
        $this->get('/akun/affiliate')->assertNotFound();
        app(Settings::class)->setMany(['affiliate.enabled' => true, 'affiliate.percent' => 10]);
        $this->get('/akun/affiliate')->assertOk()->assertSee('ref=BUDI0001');
        $this->put('/akun/profil', ['name' => 'Budi S', 'phone' => '081200000009', 'password' => 'another-pass1', 'password_confirmation' => 'another-pass1'])
            ->assertSessionHasErrors('current_password');
        $this->put('/akun/profil', ['name' => 'Budi S', 'phone' => '081200000009'])->assertSessionHasNoErrors();
        $this->assertSame('Budi S', $this->customer->fresh()->name);
    }

    public function test_admin_roles(): void
    {
        $owner = User::factory()->create(['role' => 'owner']);
        $staff = User::factory()->create(['role' => 'staff']);

        $this->actingAs($staff);
        $this->get('/admin/orders')->assertOk();
        $this->get('/admin/settings')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->post("/admin/customers/{$this->customer->id}/adjust", ['wallet' => 'balance', 'direction' => 'credit', 'amount' => 1000])->assertForbidden();

        $this->actingAs($owner);
        foreach (['/admin/membership', '/admin/notifications', '/admin/users', '/admin/integrations/notification', '/admin/integrations/notification/fonnte', '/admin/settings'] as $url) {
            $this->get($url)->assertOk();
        }

        $this->post('/admin/membership', ['name' => 'Reseller', 'rank' => 1, 'upgrade_price' => 50000, 'is_active' => 1])->assertSessionHas('ok');
        $this->assertTrue(MembershipLevel::where('slug', 'reseller')->value('is_default'));

        $this->put("/admin/users/{$owner->id}", ['name' => 'Owner', 'role' => 'staff', 'is_active' => 1])->assertSessionHas('error');
        $this->put("/admin/users/{$staff->id}", ['name' => 'Staf', 'role' => 'admin', 'is_active' => 1])->assertSessionHas('ok');
        $this->assertSame('admin', $staff->fresh()->role);

        $this->put('/admin/notifications', ['admin_whatsapp' => '0812', 'templates' => ['order_paid' => ['body' => 'Lunas {invoice}', 'enabled' => 1]]])->assertSessionHas('ok');
        $stored = app(Settings::class)->get('notify.templates');
        $this->assertSame('Lunas {invoice}', $stored['order_paid']['body']);
        $this->assertFalse($stored['order_success']['enabled']);
    }
}
