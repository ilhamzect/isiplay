<?php

namespace Tests\Feature\Integrations;

use App\Domain\Ordering\OrderStatus;
use App\Domain\Payment\PaymentOption;
use App\Domain\Payment\PaymentOptions;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\Payment\Winpay\WinpayGateway;
use App\Models\Game;
use App\Models\Integration;
use App\Models\Order;
use App\Models\Product;
use App\Models\User;
use App\Support\PaymentLogo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class WinpayGatewayTest extends TestCase
{
    use RefreshDatabase;

    /** Merchant key pair (signs our requests) and a stand-in for Winpay's (signs callbacks). */
    private array $merchant;

    private array $winpay;

    protected function setUp(): void
    {
        parent::setUp();
        $this->merchant = $this->keyPair();
        $this->winpay = $this->keyPair();
    }

    private function keyPair(): array
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $private);

        return ['private' => $private, 'public' => openssl_pkey_get_details($key)['key']];
    }

    private function credentials(): array
    {
        return ['partner_id' => 'P-1', 'channel_id' => 'C-1', 'private_key' => $this->merchant['private'], 'mode' => 'sandbox', 'winpay_public_key' => $this->winpay['public']];
    }

    private function gateway(): WinpayGateway
    {
        return (new WinpayGateway)->configure($this->credentials());
    }

    private function signedByMerchant(HttpRequest $r, string $path): bool
    {
        $string = 'POST:'.$path.':'.hash('sha256', $r->body()).':'.$r->header('X-TIMESTAMP')[0];

        return openssl_verify($string, base64_decode($r->header('X-SIGNATURE')[0]), $this->merchant['public'], OPENSSL_ALGO_SHA256) === 1
            && $r->header('X-PARTNER-ID')[0] === 'P-1' && $r->header('CHANNEL-ID')[0] === 'C-1';
    }

    public function test_connection_test_checks_the_key_and_channels_carry_fees(): void
    {
        $this->assertTrue($this->gateway()->testConnection()->ok);
        $this->assertFalse((new WinpayGateway)->configure(['partner_id' => 'P', 'channel_id' => 'C', 'private_key' => 'not a key'])->testConnection()->ok);
        // A key pasted on one line with literal \n still loads.
        $this->assertTrue((new WinpayGateway)->configure(['partner_id' => 'P', 'channel_id' => 'C', 'private_key' => str_replace("\n", '\n', $this->merchant['private'])])->testConnection()->ok);

        $channels = collect($this->gateway()->channels())->keyBy('code');
        $this->assertEquals(0.7, $channels['qris_QRIS']->feePercent);
        $this->assertEquals(5000, $channels['va_BCA']->feeFlat);
        $this->assertEquals(10000, $channels['va_BCA']->minAmount);
        $this->assertSame('retail', $channels['retail_INDOMARET']->group);
        $this->assertSame('ewallet', $channels['ewallet_DANA']->group);
    }

    public function test_creates_qris_va_and_ewallet_payments_with_signed_requests(): void
    {
        Http::fake([
            '*/v1.0/qr/qr-mpm-generate' => Http::response(['responseCode' => '2004700', 'qrContent' => '000201QR', 'additionalInfo' => ['contractId' => 'ci-q']]),
            '*/v1.0/transfer-va/create-va' => Http::response(['responseCode' => '2002700', 'virtualAccountData' => ['virtualAccountNo' => ' 8808123456 ', 'additionalInfo' => ['contractId' => 'ci-v']]]),
            '*/v1.0/debit/payment-host-to-host' => Http::response(['responseCode' => '2005400', 'referenceNo' => 'ref-e', 'webRedirectUrl' => 'https://pay.example/go']),
        ]);
        $g = $this->gateway();

        $qris = $g->create(new PaymentRequest('IP1', 10070, 'qris_QRIS', 'Budi'));
        $this->assertSame('000201QR', $qris->qrString);
        $this->assertSame('qris|ci-q', $qris->gatewayRef);

        $va = $g->create(new PaymentRequest('IP2', 53000, 'va_BRI', 'Budi', '081234567890'));
        $this->assertSame('8808123456', $va->vaNumber);
        $this->assertSame('va|ci-v|BRI|8808123456', $va->gatewayRef);

        $ew = $g->create(new PaymentRequest('IP3', 20400, 'ewallet_DANA', 'Budi', '081234567890', returnUrl: 'https://toko.test/order/IP3'));
        $this->assertSame('https://pay.example/go', $ew->redirectUrl);
        $this->assertSame('ew|ref-e', $ew->gatewayRef);

        Http::assertSent(fn (HttpRequest $r) => str_starts_with($r->url(), 'https://sandbox-api.bmstaging.id/snap/v1.0/qr/qr-mpm-generate')
            && $this->signedByMerchant($r, '/v1.0/qr/qr-mpm-generate')
            && $r['partnerReferenceNo'] === 'IP1' && $r['amount'] === ['value' => '10070.00', 'currency' => 'IDR']);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1.0/transfer-va/create-va')
            && $this->signedByMerchant($r, '/v1.0/transfer-va/create-va')
            && $r['trxId'] === 'IP2' && $r['additionalInfo']['channel'] === 'BRI' && preg_match('/^\d{8}$/', $r['customerNo']));
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1.0/debit/payment-host-to-host')
            && $r['additionalInfo']['channel'] === 'DANA' && $r['urlParam'][0]['url'] === 'https://toko.test/order/IP3');
    }

    public function test_qris_picture_when_production_gives_no_qr_text(): void
    {
        // Production answers with a picture instead of the QR text.
        Http::fake(['*/v1.0/qr/qr-mpm-generate' => Http::response(['responseCode' => '2004700', 'responseMessage' => 'Success', 'qrContent' => null,
            'qrUrl' => 'https://secure-payment.winpay.id/scqr/get_image_qr?payid=215dd2', 'additionalInfo' => ['contractId' => 'qrc-1', 'isStatic' => false]])]);
        $image = $this->gateway()->create(new PaymentRequest('IP9', 1000, 'qris_QRIS', 'Budi'));
        $this->assertNull($image->qrString);
        $this->assertSame('https://secure-payment.winpay.id/scqr/get_image_qr?payid=215dd2', $image->qrImageUrl);
        $this->assertSame('qris|qrc-1', $image->gatewayRef);
    }

    public function test_unpaid_qr_answered_07_not_found_stays_pending_and_calls_go_over_ipv4(): void
    {
        // Winpay production's answer for a QR made a minute earlier, not paid yet.
        Http::fake(['*/v1.0/qr/qr-mpm-query' => Http::response(['responseCode' => '2005100', 'responseMessage' => 'Success', 'originalPartnerReferenceNo' => 'IP1',
            'serviceCode' => '47', 'latestTransactionStatus' => '07', 'transactionStatusDesc' => 'Not Found', 'paidTime' => null,
            'amount' => ['value' => '21247.00', 'currency' => 'IDR']])]);

        $this->assertSame(\App\Integrations\Payment\PaymentStatus::PENDING, $this->gateway()->status('qris|qrc-1', 'IP1')->state);

        $options = (fn () => $this->http()->getOptions())->call($this->gateway());
        $this->assertSame('v4', $options['force_ip_resolve'] ?? null);
    }

    public function test_rejected_request_throws_and_status_is_read_back(): void
    {
        Http::fake([
            '*/v1.0/qr/qr-mpm-generate' => Http::response(['responseCode' => '4014700', 'responseMessage' => 'Unauthorized Signature']),
            '*/v1.0/qr/qr-mpm-query' => Http::response(['responseCode' => '2005100', 'latestTransactionStatus' => '00', 'amount' => ['value' => '10070.00']]),
            '*/v1.0/transfer-va/status' => Http::response(['responseCode' => '2002600', 'virtualAccountData' => ['paymentFlagStatus' => '01', 'totalAmount' => ['value' => '53000.00']]]),
        ]);
        $g = $this->gateway();

        try {
            $g->create(new PaymentRequest('IP1', 10070, 'qris_QRIS', 'Budi'));
            $this->fail('expected a rejection');
        } catch (\RuntimeException $e) {
            $this->assertSame('Winpay: Unauthorized Signature (4014700)', $e->getMessage());
        }

        $paid = $g->status('qris|ci-q', 'IP1');
        $this->assertSame(PaymentStatus::PAID, $paid->state);
        $this->assertEquals(10070, $paid->amount);
        $this->assertSame(PaymentStatus::PENDING, $g->status('va|ci-v|BRI|8808', 'IP2')->state);
        $this->assertSame(PaymentStatus::PENDING, $g->status('ew|ref-e', 'IP3')->state);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/v1.0/transfer-va/status')
            && $r['virtualAccountNo'] === '8808' && $r['additionalInfo'] === ['contractId' => 'ci-v', 'channel' => 'BRI', 'trxId' => 'IP2']);
    }

    private function winpayCallback(array $payload, ?string $signWith = null, ?string $timestamp = null)
    {
        $timestamp ??= now()->toIso8601String();
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        openssl_sign('POST:/webhooks/payment/winpay:'.hash('sha256', $body).':'.$timestamp, $signature, $signWith ?? $this->winpay['private'], OPENSSL_ALGO_SHA256);

        return $this->call('POST', '/webhooks/payment/winpay', server: [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_TIMESTAMP' => $timestamp, 'HTTP_X_SIGNATURE' => base64_encode($signature),
        ], content: $body);
    }

    public function test_a_reply_that_is_not_json_gives_its_status(): void
    {
        Http::fake(['*' => Http::response('<!DOCTYPE html><title>Attention Required! | Cloudflare</title>', 403, ['Content-Type' => 'text/html'])]);
        $g = $this->gateway();

        try {
            $g->create(new PaymentRequest('IP1', 10070, 'qris_QRIS', 'Budi'));
            $this->fail('expected a failure');
        } catch (\RuntimeException $e) {
            $this->assertSame('Winpay: HTTP 403', $e->getMessage());
        }
        $this->assertStringEndsWith('<title>Attention Required! | Cloudflare</title>', $g->lastExchange()['response']);
    }

    public function test_callbacks_are_verified_and_pay_the_order(): void
    {
        Queue::fake();
        Integration::create(['type' => 'payment', 'provider' => 'winpay', 'is_active' => true, 'credentials' => $this->credentials()]);
        $game = Game::create(['name' => 'ML', 'slug' => 'ml']);
        $product = Product::create(['game_id' => $game->id, 'name' => '86', 'sku' => 'M-1']);
        $make = fn (string $invoice, string $channel, float $total) => Order::create([
            'invoice' => $invoice, 'game_id' => $game->id, 'product_id' => $product->id, 'product_name' => 'ML - 86', 'target' => ['user_id' => '1'],
            'cost_price' => 1000, 'price' => $total, 'total' => $total, 'payment_gateway' => 'winpay', 'payment_channel' => $channel,
        ]);
        $va = $make('IPVA', 'va_BRI', 53000);
        $qris = $make('IPQR', 'qris_QRIS', 10070);
        $ew = $make('IPEW', 'ewallet_DANA', 20400);

        // Signed by someone else, or tampered with after signing: refused, nothing changes.
        $this->winpayCallback(['trxId' => 'IPVA', 'paidAmount' => ['value' => '53000.00']], $this->merchant['private'])->assertStatus(403);
        $this->assertSame(OrderStatus::Pending, $va->fresh()->status);

        // Paid less than the bill: acknowledged, but the order stays unpaid.
        $this->winpayCallback(['trxId' => 'IPVA', 'paidAmount' => ['value' => '1000.00']])->assertOk()->assertExactJson(['responseCode' => '2002500', 'responseMessage' => 'Successful']);
        $this->assertSame(OrderStatus::Pending, $va->fresh()->status);

        $this->winpayCallback(['trxId' => 'IPVA', 'virtualAccountNo' => '8808', 'paidAmount' => ['value' => '53000.00']])
            ->assertOk()->assertExactJson(['responseCode' => '2002500', 'responseMessage' => 'Successful']);
        $this->assertSame(OrderStatus::Paid, $va->fresh()->status);

        $this->winpayCallback(['originalPartnerReferenceNo' => 'IPQR', 'latestTransactionStatus' => '03', 'amount' => ['value' => '10070.00']])->assertOk();
        $this->assertSame(OrderStatus::Pending, $qris->fresh()->status);
        $this->winpayCallback(['originalPartnerReferenceNo' => 'IPQR', 'latestTransactionStatus' => '00', 'amount' => ['value' => '10070.00']])
            ->assertOk()->assertExactJson(['responseCode' => '2005200', 'responseMessage' => 'Successful']);
        $this->assertSame(OrderStatus::Paid, $qris->fresh()->status);

        $this->winpayCallback(['originalPartnerReferenceNo' => 'IPEW', 'latestTransactionStatus' => '00', 'amount' => ['value' => '20400.00']])
            ->assertOk()->assertExactJson(['responseCode' => '2005600', 'responseMessage' => 'Successful']);
        $this->assertSame(OrderStatus::Paid, $ew->fresh()->status);

        // The gateway is offered at checkout with the theme's logos.
        $this->assertStringEndsWith('/pay/bri.png', PaymentLogo::url(new PaymentOption('winpay', $this->gateway()->channels()[1])));
    }

    public function test_admin_saves_the_private_key_without_echoing_it_back(): void
    {
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));

        $this->get('/admin/integrations/payment')->assertOk()->assertSee('Winpay');
        $this->get('/admin/integrations/payment/winpay')->assertOk()->assertSee('Private Key Merchant (PEM)')->assertDontSee('Public Key Winpay')->assertSee('webhooks/payment/winpay')
            ->assertSee('Belum terhubung')->assertDontSee('Channel Pembayaran');

        // A failed connection: the switch stays off and can't be turned on.
        $this->put('/admin/integrations/payment/winpay', ['credentials' => ['partner_id' => 'P-1', 'channel_id' => 'C-1', 'private_key' => 'garbage', 'mode' => 'sandbox']])
            ->assertSessionHas('error');
        $this->assertFalse(Integration::where('provider', 'winpay')->value('is_active'));
        $this->get('/admin/integrations/payment/winpay')->assertOk()->assertSee('Koneksi gagal')->assertSee('disabled', false)->assertDontSee('Channel Pembayaran');
        $this->postJson('/admin/integrations/payment/winpay/active', ['active' => 1])->assertStatus(422);

        // A working connection: saving does not switch it on by itself; the switch does.
        $this->put('/admin/integrations/payment/winpay', ['credentials' => ['partner_id' => 'P-1', 'channel_id' => 'C-1', 'private_key' => $this->merchant['private'], 'mode' => 'sandbox']])
            ->assertSessionHas('ok');
        $integration = Integration::where('provider', 'winpay')->firstOrFail();
        $this->assertFalse($integration->is_active);
        $this->get('/admin/integrations/payment/winpay')->assertOk()->assertSee('Koneksi berhasil')->assertSee('Channel Pembayaran')
            ->assertSee('Bank Rakyat Indonesia')->assertSee('15 / 15 aktif');
        $this->postJson('/admin/integrations/payment/winpay/active', ['active' => 1])->assertOk()->assertJson(['active' => true]);
        $this->assertTrue($integration->fresh()->is_active);

        // Channels can be switched off one by one; checkout stops offering them.
        $options = fn () => collect(app(PaymentOptions::class)->for(50000))->map->id()->all();
        $this->assertContains('winpay:va_BCA', $options());
        $this->postJson('/admin/integrations/payment/winpay/channels', ['code' => 'va_BCA', 'enabled' => 0])->assertOk()->assertJson(['enabled' => false, 'active' => 14]);
        $this->postJson('/admin/integrations/payment/winpay/channels', ['code' => 'nope', 'enabled' => 0])->assertStatus(422);
        $this->assertNotContains('winpay:va_BCA', $options());
        $this->assertContains('winpay:va_BRI', $options());
        $this->get('/admin/integrations/payment/winpay')->assertSee('14 / 15 aktif');
        $this->postJson('/admin/integrations/payment/winpay/channels', ['code' => 'va_BCA', 'enabled' => 1])->assertOk()->assertJson(['active' => 15]);
        $this->assertContains('winpay:va_BCA', $options());

        // The key never comes back in the form; saving with the box empty keeps it.
        $this->get('/admin/integrations/payment/winpay')->assertOk()->assertDontSee('BEGIN PRIVATE KEY')->assertSee('tersimpan');
        $this->put('/admin/integrations/payment/winpay', ['credentials' => ['partner_id' => 'P-2', 'channel_id' => 'C-1', 'private_key' => '', 'mode' => 'sandbox']])
            ->assertSessionHas('ok');
        $fresh = $integration->fresh();
        $this->assertTrue($fresh->is_active); // saving keeps the switch as it was
        $this->assertSame('P-2', $fresh->credentials['partner_id']);
        $this->assertSame(trim($this->merchant['private']), $fresh->credentials['private_key']);
    }
}
