<?php

namespace App\Integrations\Payment\Xendit;

use App\Integrations\Payment\BaseGateway;
use App\Integrations\Payment\PaymentChannel;
use App\Integrations\Payment\PaymentInstruction;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Xendit Payments API v3 (QRIS, virtual account, outlet, e-wallet).
 *
 * One host for everything: the secret key itself is a test or a live key.
 * Webhooks carry the account's fixed verification token in X-CALLBACK-TOKEN.
 * The gateway reference we store is the payment request id ("pr-…").
 */
class XenditGateway extends BaseGateway
{
    private const BASE = 'https://api.xendit.co';

    private const API_VERSION = '2024-11-11';

    /**
     * Channels and the fee charged to the buyer, from Xendit's list prices
     * (flat fees include 11% VAT): [code at Xendit, name, group, flat fee, percent fee].
     */
    private const CHANNELS = [
        ['QRIS', 'QRIS', 'qris', 0, 0.7],
        ['BCA_VIRTUAL_ACCOUNT', 'Bank Central Asia', 'va', 4440, 0],
        ['BRI_VIRTUAL_ACCOUNT', 'Bank Rakyat Indonesia', 'va', 4440, 0],
        ['BNI_VIRTUAL_ACCOUNT', 'Bank Negara Indonesia', 'va', 4440, 0],
        ['MANDIRI_VIRTUAL_ACCOUNT', 'Bank Mandiri', 'va', 4440, 0],
        ['PERMATA_VIRTUAL_ACCOUNT', 'Bank Permata', 'va', 4440, 0],
        ['BSI_VIRTUAL_ACCOUNT', 'Bank Syariah Indonesia', 'va', 4440, 0],
        ['CIMB_VIRTUAL_ACCOUNT', 'Bank CIMB Niaga', 'va', 4440, 0],
        ['MUAMALAT_VIRTUAL_ACCOUNT', 'Bank Muamalat', 'va', 4440, 0],
        ['BNC_VIRTUAL_ACCOUNT', 'Bank Neo Commerce', 'va', 4440, 0],
        ['INDOMARET', 'Indomaret', 'retail', 5550, 0],
        ['ALFAMART', 'Alfa Group', 'retail', 5550, 0],
        ['DANA', 'DANA', 'ewallet', 0, 2],
        ['OVO', 'OVO', 'ewallet', 0, 2],
        ['SHOPEEPAY', 'ShopeePay', 'ewallet', 0, 2],
        ['GOPAY', 'GoPay', 'ewallet', 0, 2],
        ['ASTRAPAY', 'AstraPay', 'ewallet', 0, 2],
    ];

    /** BCA and the outlets refuse smaller amounts. */
    private const MIN_TRANSFER = 10000;

    private const MAX_QRIS = 10000000;

    public static function key(): string
    {
        return 'xendit';
    }

    public static function label(): string
    {
        return 'Xendit';
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('secret_key', 'Secret Key', 'password', help: 'Dashboard Xendit → Settings → API Keys, izin Money-in: Write. Key xnd_development_ = mode tes, xnd_production_ = transaksi asli.'),
            new CredentialField('callback_token', 'Webhook Verification Token', 'password', help: 'Dashboard Xendit → Settings → Webhooks. Tanpa token yang benar, notifikasi pembayaran ditolak.'),
        ];
    }

    public function testConnection(): TestResult
    {
        if ($this->cred('secret_key') === '' || $this->cred('callback_token') === '') {
            return TestResult::fail('Secret Key dan Webhook Verification Token wajib diisi.');
        }

        try {
            // An unknown payment request answers DATA_NOT_FOUND to a key that may use the Payments API.
            $res = $this->request('get', '/v3/payment_requests/pr-00000000-0000-0000-0000-000000000000');
        } catch (Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        if ($res->status() !== 404 || $res->json('error_code') !== 'DATA_NOT_FOUND') {
            return TestResult::fail($res->status() === 401 ? 'Secret Key ditolak Xendit.' : $this->errorOf($res));
        }

        return TestResult::ok(str_starts_with($this->cred('secret_key'), 'xnd_development_') ? 'Terhubung (mode tes)' : 'Terhubung');
    }

    public function channels(): array
    {
        return array_map(fn (array $c) => new PaymentChannel(
            code: $c[2].'_'.$c[0],
            name: $c[1],
            group: $c[2],
            feeFlat: (float) $c[3],
            feePercent: (float) $c[4],
            minAmount: in_array($c[2], ['va', 'retail'], true) ? self::MIN_TRANSFER : 0,
            maxAmount: $c[2] === 'qris' ? self::MAX_QRIS : null,
        ), self::CHANNELS);
    }

    public function create(PaymentRequest $request): PaymentInstruction
    {
        [$group, $channel] = array_pad(explode('_', $request->channel, 2), 2, '');
        $expiresAt = now()->addMinutes($request->expiryMinutes);
        $expiry = $expiresAt->copy()->utc()->format('Y-m-d\TH:i:s\Z');
        $name = trim(mb_substr(preg_replace('/[^\pL ]+/u', ' ', $request->customerName), 0, 40)) ?: 'Pelanggan';

        $properties = match (true) {
            $group === 'qris' => ['expires_at' => $expiry],
            $group === 'va' => ['display_name' => $name, 'expires_at' => $expiry],
            $group === 'retail' => ['payer_name' => $name, 'expires_at' => $expiry],
            // OVO has no page to open: the bill is pushed to the app of this number.
            $channel === 'OVO' => ['account_mobile_number' => $this->phone($request->customerPhone)],
            $channel === 'GOPAY' => $this->returnUrls($request) + ['cancel_return_url' => (string) $request->returnUrl],
            $group === 'ewallet' => $this->returnUrls($request),
            default => throw new RuntimeException('Xendit: metode pembayaran tidak dikenal.'),
        };

        $response = $this->request('post', '/v3/payment_requests', array_filter([
            'reference_id' => $request->reference,
            'type' => 'PAY',
            'country' => 'ID',
            'currency' => 'IDR',
            'request_amount' => (int) round($request->amount),
            'channel_code' => $channel,
            'channel_properties' => $properties,
            'description' => $request->description,
        ]));
        $res = (array) $response->json();

        if (! $response->successful() || empty($res['payment_request_id'])) {
            throw new RuntimeException($this->errorOf($response));
        }
        if ($this->stateOf((string) ($res['status'] ?? '')) === PaymentStatus::FAILED) {
            throw new RuntimeException('Xendit: pembayaran ditolak ('.($res['failure_code'] ?? $res['status']).')');
        }

        $actions = collect((array) ($res['actions'] ?? []));
        $present = fn (string $descriptor) => $actions->firstWhere('descriptor', $descriptor)['value'] ?? null;
        $redirect = $actions->firstWhere('type', 'REDIRECT_CUSTOMER')['value'] ?? null;
        $qr = $present('QR_STRING');
        $number = $present('VIRTUAL_ACCOUNT_NUMBER') ?? $present('PAYMENT_CODE');

        // Without any of these the buyer would be left with an order they can't pay.
        if (! $qr && ! $number && ! $redirect && $channel !== 'OVO') {
            throw new RuntimeException('Xendit: jawaban tanpa instruksi pembayaran.');
        }

        return new PaymentInstruction(
            gatewayRef: (string) $res['payment_request_id'],
            qrString: $qr,
            vaNumber: $number,
            redirectUrl: $redirect,
            expiresAt: isset($res['channel_properties']['expires_at']) ? Carbon::parse($res['channel_properties']['expires_at'])->setTimezone(config('app.timezone')) : $expiresAt,
            raw: $res,
            note: $channel === 'OVO' ? 'Buka aplikasi OVO di nomor '.$request->customerPhone.' dan setujui tagihannya sekarang. Tagihan OVO hanya berlaku sebentar.' : null,
        );
    }

    public function status(string $gatewayRef, string $reference): PaymentStatus
    {
        $response = $this->request('get', '/v3/payment_requests/'.rawurlencode($gatewayRef));
        $res = (array) $response->json();

        if (! $response->successful() || ($res['reference_id'] ?? null) !== $reference) {
            throw new RuntimeException($this->errorOf($response));
        }

        return new PaymentStatus($this->stateOf((string) ($res['status'] ?? '')), $reference, $gatewayRef, $this->amountOf($res), $res);
    }

    public function parseWebhook(Request $request): ?PaymentStatus
    {
        $token = $this->cred('callback_token');
        if ($token === '' || ! hash_equals($token, (string) $request->header('X-CALLBACK-TOKEN'))) {
            return null;
        }

        $event = (string) $request->input('event');
        $data = (array) $request->input('data', []);
        $state = $this->stateOf((string) ($data['status'] ?? ''));

        // payment.failure is one failed attempt: the bill may still be paid. Whether
        // the bill itself is over is told by payment_request.* and by status().
        if (! str_starts_with($event, 'payment_request.') && ! ($event === 'payment.capture' && $state === PaymentStatus::PAID)) {
            $state = PaymentStatus::PENDING;
        }

        return new PaymentStatus($state, (string) ($data['reference_id'] ?? ''), $data['payment_request_id'] ?? null, $this->amountOf($data), $data);
    }

    // ── Internals ───────────────────────────────────────────────────────────

    private function request(string $method, string $path, array $body = []): Response
    {
        return $this->http()->withBasicAuth($this->cred('secret_key'), '')
            ->withHeaders(['api-version' => self::API_VERSION])
            ->{$method}(self::BASE.$path, $body);
    }

    private function errorOf(Response $response): string
    {
        return 'Xendit: '.($response->json('message') ?: 'permintaan ditolak').' ('.($response->json('error_code') ?: 'HTTP '.$response->status()).')';
    }

    /** @return array<string, string> */
    private function returnUrls(PaymentRequest $request): array
    {
        return ['success_return_url' => (string) $request->returnUrl, 'failure_return_url' => (string) $request->returnUrl];
    }

    /** 0812… / 62812… / +62 812… → +62812… */
    private function phone(?string $phone): string
    {
        $digits = preg_replace('/^(?:62|0)+/', '', preg_replace('/\D/', '', (string) $phone));
        if ($digits === '') {
            throw new RuntimeException('Xendit: OVO butuh nomor HP pembeli.');
        }

        return '+62'.$digits;
    }

    private function stateOf(string $status): string
    {
        return match ($status) {
            'SUCCEEDED' => PaymentStatus::PAID,
            'EXPIRED' => PaymentStatus::EXPIRED,
            'FAILED', 'CANCELED' => PaymentStatus::FAILED,
            default => PaymentStatus::PENDING,
        };
    }

    private function amountOf(array $data): ?float
    {
        $captured = array_filter(array_column((array) ($data['captures'] ?? []), 'capture_amount'), 'is_numeric');
        $amount = $captured !== [] ? array_sum($captured) : ($data['request_amount'] ?? null);

        return is_numeric($amount) ? (float) $amount : null;
    }
}
