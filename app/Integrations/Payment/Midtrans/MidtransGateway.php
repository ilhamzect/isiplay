<?php

namespace App\Integrations\Payment\Midtrans;

use App\Integrations\Payment\BaseGateway;
use App\Integrations\Payment\PaymentChannel;
use App\Integrations\Payment\PaymentInstruction;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Midtrans: Core API for channels paid on the store's own page (QRIS, virtual
 * account, outlet, e-wallet) and Snap, Midtrans' hosted page, for the rest
 * (cards, paylater). Channels must be active on the merchant's account.
 * Notification signature = sha512(order_id + status_code + gross_amount + server key).
 */
class MidtransGateway extends BaseGateway
{
    /**
     * Channels and the fee charged to the buyer, from Midtrans' list prices
     * (flat fees include 11% VAT): [our code, name, group, flat fee, percent fee].
     */
    private const CHANNELS = [
        ['QRIS', 'QRIS', 'qris', 0, 0.7],
        ['BCA', 'Bank Central Asia', 'va', 4440, 0],
        ['BRI', 'Bank Rakyat Indonesia', 'va', 4440, 0],
        ['BNI', 'Bank Negara Indonesia', 'va', 4440, 0],
        ['MANDIRI', 'Bank Mandiri', 'va', 4440, 0],
        ['PERMATA', 'Bank Permata', 'va', 4440, 0],
        ['BSI', 'Bank Syariah Indonesia', 'va', 4440, 0],
        ['CIMB', 'Bank CIMB Niaga', 'va', 4440, 0],
        ['INDOMARET', 'Indomaret', 'retail', 5550, 0],
        ['ALFAMART', 'Alfa Group', 'retail', 5550, 0],
        ['GOPAY', 'GoPay', 'ewallet', 0, 2],
        ['SHOPEEPAY', 'ShopeePay', 'ewallet', 0, 2],
    ];

    private const MIN_TRANSFER = 10000;

    private const MAX_QRIS = 10000000;

    public static function key(): string
    {
        return 'midtrans';
    }

    public static function label(): string
    {
        return 'Midtrans';
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('server_key', 'Server Key', 'password', help: 'Dashboard Midtrans → Settings → Access Keys. Key sandbox hanya jalan di mode Sandbox.'),
            new CredentialField('client_key', 'Client Key', required: false),
            new CredentialField('mode', 'Mode', 'select', options: ['production' => 'Production', 'sandbox' => 'Sandbox']),
        ];
    }

    private function snapBase(): string
    {
        return $this->sandbox() ? 'https://app.sandbox.midtrans.com/snap/v1' : 'https://app.midtrans.com/snap/v1';
    }

    private function apiBase(): string
    {
        return $this->sandbox() ? 'https://api.sandbox.midtrans.com/v2' : 'https://api.midtrans.com/v2';
    }

    private function client()
    {
        return $this->http()->withBasicAuth($this->cred('server_key'), '');
    }

    public function testConnection(): TestResult
    {
        try {
            // An unknown order id answers 404 with valid keys and 401 with bad ones.
            $res = $this->client()->get($this->apiBase().'/isiplay-connection-test/status');
        } catch (Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        return $res->status() === 401 || (string) $res->json('status_code') === '401'
            ? TestResult::fail('Server Key ditolak Midtrans.')
            : TestResult::ok('Terhubung');
    }

    public function channels(): array
    {
        $channels = array_map(fn (array $c) => new PaymentChannel(
            code: $c[2].'_'.$c[0],
            name: $c[1],
            group: $c[2],
            feeFlat: (float) $c[3],
            feePercent: (float) $c[4],
            minAmount: in_array($c[2], ['va', 'retail'], true) ? self::MIN_TRANSFER : 0,
            maxAmount: $c[2] === 'qris' ? self::MAX_QRIS : null,
        ), self::CHANNELS);

        $channels[] = new PaymentChannel('snap', 'Kartu & lainnya (halaman Midtrans)', 'lainnya');

        return $channels;
    }

    public function create(PaymentRequest $request): PaymentInstruction
    {
        return $request->channel === 'snap' ? $this->createSnap($request) : $this->charge($request);
    }

    /** Core API: the buyer pays from the store's order page. */
    private function charge(PaymentRequest $request): PaymentInstruction
    {
        [$group, $channel] = array_pad(explode('_', $request->channel, 2), 2, '');

        $method = match (true) {
            $group === 'qris' => ['payment_type' => 'qris'],
            $group === 'va' && $channel === 'MANDIRI' => ['payment_type' => 'echannel', 'echannel' => ['bill_info1' => 'Pembayaran', 'bill_info2' => mb_substr($request->reference, 0, 30)]],
            $group === 'va' && $channel === 'PERMATA' => ['payment_type' => 'permata'],
            $group === 'va' => ['payment_type' => 'bank_transfer', 'bank_transfer' => ['bank' => strtolower($channel)]],
            $group === 'retail' => ['payment_type' => 'cstore', 'cstore' => ['store' => strtolower($channel)]],
            $channel === 'GOPAY' => ['payment_type' => 'gopay', 'gopay' => ['enable_callback' => true, 'callback_url' => (string) $request->returnUrl]],
            $channel === 'SHOPEEPAY' => ['payment_type' => 'shopeepay', 'shopeepay' => ['callback_url' => (string) $request->returnUrl]],
            default => throw new RuntimeException('Midtrans: metode pembayaran tidak dikenal.'),
        };

        $response = $this->client()->post($this->apiBase().'/charge', $method + [
            'transaction_details' => $this->transactionDetails($request),
            'customer_details' => $this->customerDetails($request),
            'custom_expiry' => ['expiry_duration' => $request->expiryMinutes, 'unit' => 'minute'],
        ]);
        $res = (array) $response->json();

        // Refusals come as HTTP 200 with the real code in the body.
        if (! in_array((string) ($res['status_code'] ?? ''), ['200', '201'], true)) {
            throw new RuntimeException('Midtrans: '.($res['status_message'] ?? 'permintaan ditolak').' ('.($res['status_code'] ?? 'HTTP '.$response->status()).')');
        }

        $actions = collect((array) ($res['actions'] ?? []))->pluck('url', 'name');
        $qr = ($res['qr_string'] ?? '') ?: null;
        $number = $res['va_numbers'][0]['va_number'] ?? $res['permata_va_number'] ?? $res['bill_key'] ?? $res['payment_code'] ?? null;
        $qrImage = $qr ? null : ($actions['generate-qr-code-v2'] ?? $actions['generate-qr-code'] ?? null);
        $redirect = $actions['deeplink-redirect'] ?? null;

        // Without any of these the buyer would be left with an order they can't pay.
        if (! $qr && ! $number && ! $qrImage && ! $redirect) {
            throw new RuntimeException('Midtrans: jawaban tanpa instruksi pembayaran.');
        }

        return new PaymentInstruction(
            gatewayRef: (string) ($res['transaction_id'] ?? $request->reference),
            qrString: $qr,
            vaNumber: $number,
            redirectUrl: $redirect,
            // Midtrans writes its times in WIB, without an offset.
            expiresAt: isset($res['expiry_time']) ? Carbon::parse($res['expiry_time'], 'Asia/Jakarta')->setTimezone(config('app.timezone')) : now()->addMinutes($request->expiryMinutes),
            raw: $res,
            qrImageUrl: $qrImage,
            note: isset($res['biller_code']) ? 'Di Livin\' / ATM Mandiri pilih Bayar → Multipayment, isi kode perusahaan '.$res['biller_code'].', lalu nomor di atas sebagai kode bayar.' : null,
        );
    }

    /** Snap: the buyer picks a method on Midtrans' page. */
    private function createSnap(PaymentRequest $request): PaymentInstruction
    {
        $response = $this->client()->post($this->snapBase().'/transactions', [
            'transaction_details' => $this->transactionDetails($request),
            'customer_details' => $this->customerDetails($request),
            'expiry' => ['unit' => 'minutes', 'duration' => $request->expiryMinutes],
            'callbacks' => array_filter(['finish' => $request->returnUrl]),
        ]);
        $res = (array) $response->json();

        if (! $response->successful() || empty($res['redirect_url'])) {
            throw new RuntimeException('Midtrans: '.(implode(' ', (array) ($res['error_messages'] ?? [])) ?: 'permintaan ditolak').' (HTTP '.$response->status().')');
        }

        return new PaymentInstruction(
            gatewayRef: (string) ($res['token'] ?? $request->reference),
            redirectUrl: $res['redirect_url'],
            expiresAt: now()->addMinutes($request->expiryMinutes),
            raw: $res,
        );
    }

    private function transactionDetails(PaymentRequest $request): array
    {
        return ['order_id' => $request->reference, 'gross_amount' => (int) round($request->amount)];
    }

    private function customerDetails(PaymentRequest $request): array
    {
        return array_filter([
            'first_name' => $request->customerName,
            'email' => $request->customerEmail,
            'phone' => $request->customerPhone,
        ]);
    }

    public function status(string $gatewayRef, string $reference): PaymentStatus
    {
        $res = (array) $this->client()->get($this->apiBase().'/'.rawurlencode($reference).'/status')->json();

        return $this->toStatus($res, $reference);
    }

    public function parseWebhook(Request $request): ?PaymentStatus
    {
        $p = $request->all();
        $expected = hash('sha512', ($p['order_id'] ?? '').($p['status_code'] ?? '').($p['gross_amount'] ?? '').$this->cred('server_key'));

        if (! isset($p['order_id'], $p['signature_key']) || ! hash_equals($expected, (string) $p['signature_key'])) {
            return null;
        }

        return $this->toStatus($p, (string) $p['order_id']);
    }

    private function toStatus(array $p, string $reference): PaymentStatus
    {
        $tx = $p['transaction_status'] ?? '';
        $fraud = $p['fraud_status'] ?? 'accept';

        $state = match (true) {
            $tx === 'settlement', $tx === 'capture' && $fraud === 'accept' => PaymentStatus::PAID,
            $tx === 'expire' => PaymentStatus::EXPIRED,
            // Snap lets the buyer try again after a refused card.
            $tx === 'deny' && ($p['payment_type'] ?? '') === 'credit_card' => PaymentStatus::PENDING,
            in_array($tx, ['cancel', 'deny', 'failure'], true) => PaymentStatus::FAILED,
            default => PaymentStatus::PENDING,
        };

        return new PaymentStatus($state, $reference, $p['transaction_id'] ?? null, isset($p['gross_amount']) ? (float) $p['gross_amount'] : null, $p);
    }
}
