<?php

namespace Tests\Feature\Domain;

use App\Domain\Fulfilment\FulfilmentService;
use App\Domain\Ordering\CheckoutException;
use App\Domain\Ordering\CheckoutService;
use App\Domain\Ordering\OrderStatus;
use App\Domain\Wallet\WalletService;
use App\Models\Customer;
use App\Models\Integration;
use App\Models\Order;
use App\Models\PriceRule;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use BuildsCatalog, RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'credentials' => ['username' => 'u', 'api_key' => 'k', 'webhook_secret' => 'wh'], 'is_active' => true]);
        Integration::create(['type' => 'distributor', 'provider' => 'vip', 'credentials' => ['api_id' => 'i', 'api_key' => 'k'], 'is_active' => true]);
        Integration::create(['type' => 'payment', 'provider' => 'midtrans', 'credentials' => ['server_key' => 'pk', 'mode' => 'production'], 'is_active' => true]);
        Integration::create(['type' => 'payment', 'provider' => 'wallet', 'is_active' => true]);

        $this->product = $this->makeProduct([
            ['distributor' => 'digiflazz', 'cost_price' => 19500],
            ['distributor' => 'vip', 'cost_price' => 19800],
        ]);
        $this->product->game->update(['input_fields' => config('isiplay.input_presets.with_zone')]);
        PriceRule::create(['scope' => 'global', 'type' => 'flat', 'value' => 1500]);
    }

    private function fakeHttp(string $digiflazzStatus = 'Sukses', string $vipStatus = 'success'): void
    {
        Http::fake(function (HttpRequest $r) use ($digiflazzStatus, $vipStatus) {
            $url = $r->url();

            return match (true) {
                str_contains($url, 'midtrans.com/v2/charge') => Http::response(['status_code' => '201', 'transaction_id' => 'MT-1', 'qr_string' => '000201QR']),
                str_contains($url, 'digiflazz.com/v1/transaction') => Http::response(['data' => ['ref_id' => $r['ref_id'], 'status' => $digiflazzStatus, 'sn' => $digiflazzStatus === 'Sukses' ? 'SN-OK' : '', 'message' => 'x']]),
                str_contains($url, 'vip-reseller') && ($r['type'] ?? '') === 'order' => Http::response(['result' => true, 'data' => ['trxid' => 'VIP-1', 'status' => $vipStatus, 'note' => 'ok']]),
                default => Http::response([], 404),
            };
        });
    }

    private function place(?Customer $customer = null, string $option = 'midtrans:qris_QRIS'): Order
    {
        return app(CheckoutService::class)->place($this->product, ['user_id' => ' 123 ', 'zone' => '45', 'junk' => 'x'], $option, $customer, '0812', 'a@b.test');
    }

    private function midtransCallback(Order $order, string $status = 'settlement', ?float $amount = null): TestResponse
    {
        $gross = number_format($amount ?? (float) $order->total, 2, '.', '');

        return $this->postJson('/webhooks/payment/midtrans', ['order_id' => $order->invoice, 'transaction_id' => 'MT-1', 'transaction_status' => $status,
            'status_code' => '200', 'gross_amount' => $gross, 'signature_key' => hash('sha512', $order->invoice.'200'.$gross.'pk')]);
    }

    public function test_gateway_checkout_then_webhook_fulfils_once(): void
    {
        $this->fakeHttp();
        $order = $this->place();

        $this->assertSame(OrderStatus::Pending, $order->status);
        $this->assertSame(['user_id' => '123', 'zone' => '45'], $order->target);
        $this->assertSame('21000.00', $order->price);          // 19500 + 1500
        $this->assertSame('147.00', $order->fee);              // 0.7%
        $this->assertSame('000201QR', $order->payment_payload['qr_string']);

        $this->midtransCallback($order)->assertOk();
        $this->midtransCallback($order)->assertOk();             // gateway retries its callback

        $order->refresh();
        $this->assertSame(OrderStatus::Success, $order->status);
        $this->assertSame('SN-OK', $order->serial_number);
        $this->assertSame('digiflazz', $order->distributor);

        Http::assertSentCount(2); // charge + ONE distributor order
    }

    public function test_forged_or_underpaid_webhook_does_not_pay(): void
    {
        $this->fakeHttp();
        $order = $this->place();

        $this->postJson('/webhooks/payment/midtrans', ['order_id' => $order->invoice, 'transaction_status' => 'settlement', 'status_code' => '200',
            'gross_amount' => $order->total, 'signature_key' => 'nope'])->assertForbidden();

        $this->midtransCallback($order, 'settlement', 1000)->assertOk();

        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);
    }

    public function test_falls_back_to_next_distributor_when_first_fails(): void
    {
        $this->fakeHttp(digiflazzStatus: 'Gagal', vipStatus: 'waiting');
        $order = $this->place();
        $this->midtransCallback($order);

        $order->refresh();
        $this->assertSame(OrderStatus::Processing, $order->status); // VIP accepted, waiting
        $this->assertSame('vip', $order->distributor);
        $this->assertSame('VIP-1', $order->supplier_ref);
        $this->assertSame(['digiflazz', 'vip'], $order->tried_distributors);
        $this->assertSame('19800.00', $order->cost_price);
    }

    public function test_all_distributors_fail_refunds_customer_balance(): void
    {
        $this->fakeHttp(digiflazzStatus: 'Gagal', vipStatus: 'error');
        $customer = Customer::create(['name' => 'Budi', 'email' => 'budi@x.test']);
        app(WalletService::class)->credit($customer, 'balance', 50000, 'topup');

        $order = $this->place($customer, 'wallet:balance');

        $this->assertSame(OrderStatus::Refunded, $order->fresh()->status);
        $this->assertSame('50000.00', $customer->fresh()->balance);
        $this->assertSame(['credit', 'debit', 'credit'], $customer->walletTransactions()->orderBy('id')->pluck('direction')->all());
    }

    public function test_wallet_checkout_needs_enough_balance(): void
    {
        $this->fakeHttp();
        $customer = Customer::create(['name' => 'Budi', 'email' => 'budi@x.test']);

        try {
            $this->place($customer, 'wallet:balance');
            $this->fail('expected CheckoutException');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('Saldo', $e->getMessage());
        }

        $this->assertSame(OrderStatus::Cancelled, Order::first()->status);
        Http::assertNotSent(fn (HttpRequest $r) => str_contains($r->url(), 'digiflazz.com/v1/transaction'));
    }

    public function test_missing_required_field_and_no_stock_are_rejected(): void
    {
        $this->fakeHttp();

        try {
            app(CheckoutService::class)->place($this->product, ['user_id' => '1'], 'midtrans:qris_QRIS');
            $this->fail('expected CheckoutException');
        } catch (CheckoutException $e) {
            $this->assertStringContainsString('Zone ID', $e->getMessage());
        }

        $this->product->suppliers()->update(['is_available' => false]);
        $this->expectException(CheckoutException::class);
        $this->place();
    }

    public function test_failed_payment_logs_the_providers_actual_answer(): void
    {
        Http::fake(function () {
            return Http::response('<html><title>Attention Required! | Cloudflare</title> blocked</html>', 403, ['Content-Type' => 'text/html']);
        });
        \Illuminate\Support\Facades\Log::spy();

        try {
            $this->place();
            $this->fail('expected a checkout failure');
        } catch (CheckoutException) {
        }

        // The real request and response, nothing added.
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Payment could not be created'
            && str_starts_with($context['request'], 'POST https://api.midtrans.com/v2/charge')
            && str_contains($context['request'], '"order_id":"'.Order::sole()->invoice.'"')
            && str_contains($context['request'], 'Authorization: Basic '.base64_encode('pk:'))
            && str_starts_with($context['response'], 'HTTP/1.1 403 Forbidden')
            && str_contains($context['response'], 'Content-Type: text/html')
            && str_ends_with($context['response'], "\n\n<html><title>Attention Required! | Cloudflare</title> blocked</html>"))->once();

        $this->assertSame(OrderStatus::Cancelled, Order::sole()->status);
    }

    public function test_failed_payment_without_any_answer_says_so(): void
    {
        Http::fake(function () {
            throw new ConnectionException('cURL error 28: timed out');
        });

        \Illuminate\Support\Facades\Log::spy();
        try {
            $this->place();
        } catch (CheckoutException) {
        }

        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->withArgs(fn ($message, $context) => $message === 'Payment could not be created'
            && str_starts_with($context['request'], 'POST https://api.midtrans.com/') && $context['response'] === null)->once();
    }

    public function test_timeout_keeps_order_processing_and_never_resends(): void
    {
        Http::fake(function (HttpRequest $r) {
            if (str_contains($r->url(), 'digiflazz.com/v1/transaction')) {
                throw new ConnectionException('timeout');
            }

            return Http::response(['status_code' => '201', 'transaction_id' => 'MT-1', 'qr_string' => '000201QR']);
        });

        $order = $this->place();
        $this->midtransCallback($order);

        $order->refresh();
        $this->assertSame(OrderStatus::Processing, $order->status);
        $this->assertSame('digiflazz', $order->distributor);

        app(FulfilmentService::class)->fulfil($order); // must be a no-op
        $this->assertSame(1, $order->fresh()->fulfilment_attempts);
    }
}
