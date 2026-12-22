<?php

namespace Tests\Feature\Integrations;

use App\Domain\Ordering\OrderStatus;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\Payment\Xendit\XenditGateway;
use App\Models\Integration;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Responses below are what Xendit's test mode answered (December 2026). */
class XenditGatewayTest extends TestCase
{
    use RefreshDatabase;

    private const CREDENTIALS = ['secret_key' => 'xnd_development_k', 'callback_token' => 'cb-token'];

    private function gateway(): XenditGateway
    {
        return (new XenditGateway)->configure(self::CREDENTIALS);
    }

    private function pay(string $channel, array $actions, ?string $phone = '081234567890')
    {
        Http::fake(['*' => Http::response(['payment_request_id' => 'pr-1', 'status' => 'REQUIRES_ACTION', 'actions' => $actions,
            'channel_properties' => ['expires_at' => '2026-12-22T16:34:38Z']], 201)]);

        return $this->gateway()->create(new PaymentRequest('IP1', 15000.4, $channel, 'Budi 99', $phone, returnUrl: 'https://toko.test/o/IP1'));
    }

    private function order(string $channel = 'va_BCA_VIRTUAL_ACCOUNT', array $payload = []): Order
    {
        Integration::create(['type' => 'payment', 'provider' => 'xendit', 'is_active' => true, 'credentials' => self::CREDENTIALS]);

        return Order::create(['invoice' => 'IPX', 'product_name' => 'Item', 'target' => [], 'cost_price' => 1000, 'price' => 15000, 'total' => 15000,
            'payment_gateway' => 'xendit', 'payment_channel' => $channel, 'payment_ref' => 'pr-1', 'payment_payload' => $payload, 'expires_at' => now()->addHour()]);
    }

    private function xenditCallback(string $event, array $data, string $token = 'cb-token')
    {
        return $this->postJson('/webhooks/payment/xendit', ['event' => $event, 'data' => $data + ['reference_id' => 'IPX', 'payment_request_id' => 'pr-1', 'request_amount' => 15000]], ['X-CALLBACK-TOKEN' => $token]);
    }

    public function test_connection_test_tells_a_bad_key_from_a_good_one(): void
    {
        Http::fakeSequence()->push(['error_code' => 'DATA_NOT_FOUND'], 404)->push(['error_code' => 'INVALID_API_KEY'], 401)->push(['error_code' => 'REQUEST_FORBIDDEN_ERROR', 'message' => 'No permission'], 403);

        $this->assertSame('Terhubung (mode tes)', $this->gateway()->testConnection()->message);
        $this->assertSame('Secret Key ditolak Xendit.', $this->gateway()->testConnection()->message);
        $this->assertSame('Xendit: No permission (REQUEST_FORBIDDEN_ERROR)', $this->gateway()->testConnection()->message);
        $this->assertFalse((new XenditGateway)->configure(['secret_key' => 'x'])->testConnection()->ok);
    }

    public function test_qris_payment(): void
    {
        $i = $this->pay('qris_QRIS', [['type' => 'PRESENT_TO_CUSTOMER', 'descriptor' => 'QR_STRING', 'value' => '000201QR']]);

        $this->assertSame(['pr-1', '000201QR'], [$i->gatewayRef, $i->qrString]);
        $this->assertSame('2026-12-22T16:34:38+00:00', $i->expiresAt->setTimezone('UTC')->toIso8601String());
        Http::assertSent(fn ($r) => $r->url() === 'https://api.xendit.co/v3/payment_requests' && $r->hasHeader('api-version', '2024-11-11')
            && $r['request_amount'] === 15000 && $r['channel_code'] === 'QRIS' && $r['reference_id'] === 'IP1');
    }

    public function test_virtual_account_payment(): void
    {
        $i = $this->pay('va_BCA_VIRTUAL_ACCOUNT', [['type' => 'PRESENT_TO_CUSTOMER', 'descriptor' => 'VIRTUAL_ACCOUNT_NUMBER', 'value' => '3816']]);
        $this->assertSame('3816', $i->vaNumber);
        Http::assertSent(fn ($r) => $r['channel_code'] === 'BCA_VIRTUAL_ACCOUNT' && $r['channel_properties']['display_name'] === 'Budi');
    }

    public function test_ewallet_payment_carries_return_urls(): void
    {
        $i = $this->pay('ewallet_GOPAY', [['type' => 'REDIRECT_CUSTOMER', 'descriptor' => 'DEEPLINK_URL', 'value' => 'https://x/app']]);
        $this->assertSame('https://x/app', $i->redirectUrl);
        Http::assertSent(fn ($r) => $r['channel_properties']['cancel_return_url'] === 'https://toko.test/o/IP1');
    }

    public function test_ovo_is_pushed_to_the_buyers_number(): void
    {
        $this->assertStringContainsString('OVO', $this->pay('ewallet_OVO', [])->note);
        Http::assertSent(fn ($r) => $r['channel_properties'] === ['account_mobile_number' => '+6281234567890']);

        $this->expectExceptionMessage('OVO butuh nomor HP');
        $this->pay('ewallet_OVO', [], null);
    }

    public function test_an_answer_without_payment_details_is_an_error(): void
    {
        $this->expectExceptionMessage('tanpa instruksi pembayaran');
        $this->pay('qris_QRIS', []);
    }

    public function test_status_follows_the_payment_request(): void
    {
        Http::fakeSequence()
            ->push(['reference_id' => 'IP1', 'status' => 'SUCCEEDED', 'request_amount' => 15000])
            ->push(['reference_id' => 'IP1', 'status' => 'EXPIRED', 'request_amount' => 15000])
            ->push(['reference_id' => 'OTHER', 'status' => 'SUCCEEDED', 'request_amount' => 15000]);

        $this->assertSame(PaymentStatus::PAID, $this->gateway()->status('pr-1', 'IP1')->state);
        $this->assertSame(PaymentStatus::EXPIRED, $this->gateway()->status('pr-1', 'IP1')->state);
        $this->expectException(\RuntimeException::class);
        $this->gateway()->status('pr-1', 'IP1');
    }

    public function test_webhooks_move_the_order_only_when_the_token_and_amount_are_right(): void
    {
        Queue::fake();
        $order = $this->order();
        $paid = ['status' => 'SUCCEEDED', 'captures' => [['capture_amount' => 15000]]];

        $this->xenditCallback('payment.capture', $paid, 'wrong')->assertForbidden();
        $this->xenditCallback('payment.capture', ['captures' => [['capture_amount' => 500]]] + $paid)->assertOk();
        // One failed attempt doesn't end the bill; events about something else are just acknowledged.
        $this->xenditCallback('payment.failure', ['status' => 'FAILED'])->assertOk();
        $this->postJson('/webhooks/payment/xendit', ['id' => 'inv-1', 'status' => 'PAID'], ['X-CALLBACK-TOKEN' => 'cb-token'])->assertOk();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $this->xenditCallback('payment.capture', $paid)->assertOk();
        $this->assertSame(OrderStatus::Paid, $order->fresh()->status);
    }

    public function test_an_expired_payment_request_closes_the_order(): void
    {
        $order = $this->order();
        $this->xenditCallback('payment_request.expiry', ['status' => 'EXPIRED'])->assertOk();
        $this->assertSame(OrderStatus::Expired, $order->fresh()->status);
    }

    public function test_order_page_shows_qr_app_link_and_note_for_ewallets(): void
    {
        $this->order('ewallet_SHOPEEPAY', ['qr_string' => '000201QR', 'redirect_url' => 'https://x/app', 'note' => 'Catatan <b>']);
        $this->get('/order/IPX')->assertOk()->assertSee('<svg', false)->assertSee('https://x/app')->assertSee('Catatan &lt;b&gt;', false);
    }

    public function test_admin_can_connect_it(): void
    {
        Http::fake(['*' => Http::response(['error_code' => 'DATA_NOT_FOUND'], 404)]);
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));

        $this->get('/admin/integrations/payment/xendit')->assertOk()->assertSee('Webhook Verification Token')->assertSee('webhooks/payment/xendit');
        $this->put('/admin/integrations/payment/xendit', ['credentials' => self::CREDENTIALS, 'is_active' => 1])->assertRedirect();
        $this->assertTrue(Integration::where('provider', 'xendit')->first()->is_active);
        $this->get('/admin/integrations/payment/xendit')->assertOk()->assertSee('AstraPay')->assertDontSee('xnd_development_k');
    }
}
