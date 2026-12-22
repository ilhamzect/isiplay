<?php

namespace Tests\Feature\Integrations;

use App\Integrations\Payment\Midtrans\MidtransGateway;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Responses below are what Midtrans' sandbox answered (December 2026). */
class MidtransGatewayTest extends TestCase
{
    private function gateway(): MidtransGateway
    {
        return (new MidtransGateway)->configure(['server_key' => 'SB-key', 'mode' => 'sandbox']);
    }

    private function pay(string $channel, array $answer)
    {
        Http::fake(['*' => Http::response($answer + ['status_code' => '201', 'transaction_id' => 'tx-1', 'expiry_time' => '2026-12-22 23:35:45'])]);

        return $this->gateway()->create(new PaymentRequest('IP1', 15000.4, $channel, 'Budi', '0812', returnUrl: 'https://toko.test/o/IP1'));
    }

    public function test_qris_is_charged_directly_with_the_order_expiry(): void
    {
        $i = $this->pay('qris_QRIS', ['qr_string' => '000201QR', 'actions' => [['name' => 'generate-qr-code', 'url' => 'https://m/qr']]]);

        $this->assertSame('000201QR', $i->qrString);
        $this->assertNull($i->qrImageUrl);
        $this->assertSame('2026-12-22T23:35:45+07:00', $i->expiresAt->setTimezone('Asia/Jakarta')->toIso8601String());
        Http::assertSent(fn ($r) => $r->url() === 'https://api.sandbox.midtrans.com/v2/charge'
            && $r['payment_type'] === 'qris' && $r['transaction_details'] === ['order_id' => 'IP1', 'gross_amount' => 15000]
            && $r['custom_expiry'] === ['expiry_duration' => 60, 'unit' => 'minute']);
    }

    public function test_every_number_format_ends_up_as_the_payment_number(): void
    {
        $this->assertSame('169', $this->pay('va_BCA', ['va_numbers' => [['bank' => 'bca', 'va_number' => '169']]])->vaNumber);
        Http::assertSent(fn ($r) => ($r['bank_transfer'] ?? null) === ['bank' => 'bca']);
    }

    public function test_permata_and_outlet_numbers(): void
    {
        $this->assertSame('1690', $this->pay('va_PERMATA', ['permata_va_number' => '1690'])->vaNumber);
    }

    public function test_outlet_payment_code(): void
    {
        $this->assertSame('7083', $this->pay('retail_INDOMARET', ['payment_code' => '7083'])->vaNumber);
    }

    public function test_mandiri_shows_the_company_code_next_to_the_bill_key(): void
    {
        $i = $this->pay('va_MANDIRI', ['bill_key' => '4751', 'biller_code' => '70012']);
        $this->assertSame('4751', $i->vaNumber);
        $this->assertStringContainsString('70012', $i->note);
    }

    public function test_gopay_gives_a_qr_picture_and_an_app_link(): void
    {
        $i = $this->pay('ewallet_GOPAY', ['qr_string' => '', 'actions' => [
            ['name' => 'generate-qr-code', 'url' => 'https://m/v1'], ['name' => 'generate-qr-code-v2', 'url' => 'https://m/v2'], ['name' => 'deeplink-redirect', 'url' => 'https://m/app']]]);
        $this->assertNull($i->qrString);
        $this->assertSame('https://m/v2', $i->qrImageUrl);
        $this->assertSame('https://m/app', $i->redirectUrl);
    }

    public function test_a_refusal_inside_http_200_is_an_error(): void
    {
        $this->expectExceptionMessage('Midtrans: Payment channel is not activated. (402)');
        $this->pay('va_BRI', ['status_code' => '402', 'status_message' => 'Payment channel is not activated.']);
    }

    public function test_snap_still_works_for_stores_already_using_it(): void
    {
        $i = $this->pay('snap', ['token' => 'tok', 'redirect_url' => 'https://app.sandbox.midtrans.com/snap/x']);
        $this->assertSame('tok', $i->gatewayRef);
        $this->assertSame('https://app.sandbox.midtrans.com/snap/x', $i->redirectUrl);
    }

    public function test_notifications_need_a_valid_signature(): void
    {
        $notify = function (array $p, string $key = 'SB-key') {
            $p += ['order_id' => 'IP1', 'status_code' => '200', 'gross_amount' => '15000.00'];

            return $this->gateway()->parseWebhook(new Request($p + ['signature_key' => hash('sha512', $p['order_id'].$p['status_code'].$p['gross_amount'].$key)]));
        };

        $this->assertNull($notify(['transaction_status' => 'settlement'], 'wrong'));
        $paid = $notify(['transaction_status' => 'settlement']);
        $this->assertSame([PaymentStatus::PAID, 'IP1', 15000.0], [$paid->state, $paid->reference, $paid->amount]);
        $this->assertSame(PaymentStatus::EXPIRED, $notify(['transaction_status' => 'expire'])->state);
        $this->assertSame(PaymentStatus::FAILED, $notify(['transaction_status' => 'deny', 'payment_type' => 'qris'])->state);
        // A refused card can be retried on the Snap page.
        $this->assertSame(PaymentStatus::PENDING, $notify(['transaction_status' => 'deny', 'payment_type' => 'credit_card'])->state);
    }
}
