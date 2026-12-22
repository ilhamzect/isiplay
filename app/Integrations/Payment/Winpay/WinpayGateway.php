<?php

namespace App\Integrations\Payment\Winpay;

use App\Integrations\Payment\BaseGateway;
use App\Integrations\Payment\PaymentChannel;
use App\Integrations\Payment\PaymentInstruction;
use App\Integrations\Payment\PaymentRequest;
use App\Integrations\Payment\PaymentStatus;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use App\Models\Order;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Winpay SNAP (QRIS, virtual account, outlet, e-wallet).
 *
 * Every request is signed with the merchant's RSA private key:
 *   signature = base64( RSA-SHA256( "POST:{path}:{sha256(body)}:{timestamp}" ) )
 * Winpay signs its callbacks the same way with its own key; we verify them
 * with Winpay's public key.
 *
 * The gateway reference we store carries what the status calls need:
 *   "qris|{contractId}", "va|{contractId}|{channel}|{vaNumber}", "ew|{referenceNo}".
 */
class WinpayGateway extends BaseGateway
{
    private const PRODUCTION = 'https://snap.winpay.id';

    private const SANDBOX = 'https://sandbox-api.bmstaging.id/snap';

    /** Winpay's public key for callback signatures (public, the same for every merchant). */
    private const WINPAY_PUBLIC_KEY = "-----BEGIN PUBLIC KEY-----\n"
        ."MIGfMA0GCSqGSIb3DQEBAQUAA4GNADCBiQKBgQC4r5dGRgnt0sSxFMImDQV1W7IY\n"
        ."CVmlBiZG00DYlMrulnlWQM/4N58GFmkiqIGLJXdQhwCwkoALjGBCOIVCaJi+Ob4h\n"
        ."sf1WRIf2o1nNSmIIYiZEik+IydZWdb9koQ6blgU7k75vhuT9xw+VAeAfDnf3sDqB\n"
        ."K9dbOUPdhfscZ5LPdQIDAQAB\n"
        .'-----END PUBLIC KEY-----';

    /**
     * Channels and the fee charged to the buyer, as the original Isiplay
     * store had them: [code at Winpay, name, group, flat fee, percent fee].
     */
    private const CHANNELS = [
        ['QRIS', 'QRIS', 'qris', 0, 0.7],
        ['BRI', 'Bank Rakyat Indonesia', 'va', 3000, 0],
        ['BNI', 'Bank Negara Indonesia', 'va', 3500, 0],
        ['MANDIRI', 'Bank Mandiri', 'va', 3000, 0],
        ['PERMATA', 'Bank Permata', 'va', 2500, 0],
        ['BSI', 'Bank Syariah Indonesia', 'va', 3500, 0],
        ['MUAMALAT', 'Bank Muamalat', 'va', 3000, 0],
        ['BCA', 'Bank Central Asia', 'va', 5000, 0],
        ['CIMB', 'Bank CIMB Niaga', 'va', 3000, 0],
        ['SINARMAS', 'Bank Sinarmas', 'va', 3000, 0],
        ['BNC', 'Bank Neo Commerce', 'va', 3500, 0],
        ['INDOMARET', 'Indomaret', 'retail', 5000, 0],
        ['ALFAMART', 'Alfa Group', 'retail', 4500, 0],
        ['DANA', 'DANA', 'ewallet', 0, 2],
        ['OVO', 'OVO', 'ewallet', 0, 2],
    ];

    /** Virtual accounts and outlets don't take small amounts. */
    private const MIN_TRANSFER = 10000;

    public static function key(): string
    {
        return 'winpay';
    }

    public static function label(): string
    {
        return 'Winpay';
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('partner_id', 'Partner ID'),
            new CredentialField('channel_id', 'Channel ID'),
            new CredentialField('private_key', 'Private Key Merchant (PEM)', 'secret_text'),
            new CredentialField('mode', 'Mode', 'select', options: ['production' => 'Production', 'sandbox' => 'Sandbox']),
        ];
    }

    public function testConnection(): TestResult
    {
        if ($this->cred('partner_id') === '' || $this->cred('channel_id') === '') {
            return TestResult::fail('Partner ID dan Channel ID wajib diisi.');
        }
        if (! $this->privateKey()) {
            return TestResult::fail('Private Key tidak terbaca. Tempel seluruh isi file PEM, termasuk baris BEGIN dan END.');
        }

        // Winpay has no call that is free of side effects, so the key pair is only proven by the first transaction.
        return TestResult::ok('Private Key terbaca. Koneksi ke Winpay teruji saat transaksi pertama.');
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
        ), self::CHANNELS);
    }

    public function create(PaymentRequest $request): PaymentInstruction
    {
        [$group, $channel] = array_pad(explode('_', $request->channel, 2), 2, '');
        $amount = ['value' => number_format($request->amount, 2, '.', ''), 'currency' => 'IDR'];
        $expiresAt = now()->addMinutes($request->expiryMinutes);

        if ($group === 'qris') {
            $res = $this->call('/v1.0/qr/qr-mpm-generate', [
                'partnerReferenceNo' => $request->reference,
                'amount' => $amount,
                'validityPeriod' => $expiresAt->toIso8601String(),
                'additionalInfo' => ['isStatic' => false],
            ], '2004700');

            return new PaymentInstruction(
                gatewayRef: 'qris|'.($res['additionalInfo']['contractId'] ?? ''),
                qrString: $res['qrContent'] ?? null,
                qrImageUrl: $res['qrUrl'] ?? null,
                expiresAt: $expiresAt,
                raw: $res,
            );
        }

        if ($group === 'va' || $group === 'retail') {
            $res = $this->call('/v1.0/transfer-va/create-va', [
                'customerNo' => substr(preg_replace('/\D/', '', (string) $request->customerPhone).random_int(10000000, 99999999), -8),
                'virtualAccountName' => mb_substr($request->customerName ?: 'Pelanggan', 0, 40),
                'trxId' => $request->reference,
                'totalAmount' => $amount,
                'virtualAccountTrxType' => 'c',
                'expiredDate' => $expiresAt->toIso8601String(),
                'additionalInfo' => ['channel' => $channel],
            ], '2002700');

            $number = (string) ($res['virtualAccountData']['virtualAccountNo'] ?? '');
            $contract = (string) ($res['virtualAccountData']['additionalInfo']['contractId'] ?? $res['additionalInfo']['contractId'] ?? '');

            return new PaymentInstruction(
                gatewayRef: 'va|'.$contract.'|'.$channel.'|'.trim($number),
                vaNumber: trim($number) ?: null,
                expiresAt: $expiresAt,
                raw: $res,
            );
        }

        if ($group === 'ewallet') {
            $res = $this->call('/v1.0/debit/payment-host-to-host', [
                'partnerReferenceNo' => $request->reference,
                'amount' => $amount,
                'urlParam' => [['url' => (string) $request->returnUrl, 'type' => 'PAY_RETURN', 'isDeeplink' => 'N']],
                'validUpTo' => $expiresAt->toIso8601String(),
                'additionalInfo' => [
                    'channel' => $channel,
                    'customerPhone' => (string) $request->customerPhone,
                    'customerName' => $request->customerName ?: 'Pelanggan',
                ],
            ], '2005400');

            return new PaymentInstruction(
                gatewayRef: 'ew|'.($res['referenceNo'] ?? ''),
                redirectUrl: $res['webRedirectUrl'] ?? $res['additionalInfo']['url'] ?? null,
                expiresAt: $expiresAt,
                raw: $res,
            );
        }

        throw new RuntimeException('Winpay: metode pembayaran tidak dikenal.');
    }

    public function status(string $gatewayRef, string $reference): PaymentStatus
    {
        $parts = explode('|', $gatewayRef);

        if ($parts[0] === 'qris') {
            $res = $this->call('/v1.0/qr/qr-mpm-query', [
                'originalPartnerReferenceNo' => $reference,
                'serviceCode' => '47',
                'additionalInfo' => ['contractId' => $parts[1] ?? ''],
            ], '2005100');

            return new PaymentStatus(
                $this->stateOf((string) ($res['latestTransactionStatus'] ?? '')),
                $reference, $gatewayRef, $this->amountOf($res['amount'] ?? null), $res,
            );
        }

        if ($parts[0] === 'va') {
            $res = $this->call('/v1.0/transfer-va/status', [
                'virtualAccountNo' => $parts[3] ?? '',
                'additionalInfo' => ['contractId' => $parts[1] ?? '', 'channel' => $parts[2] ?? '', 'trxId' => $reference],
            ], '2002600');

            $data = (array) ($res['virtualAccountData'] ?? []);

            return new PaymentStatus(
                $this->stateOf((string) ($data['paymentFlagStatus'] ?? '')),
                $reference, $gatewayRef, $this->amountOf($data['paidAmount'] ?? $data['totalAmount'] ?? null), $res,
            );
        }

        // E-wallet payments are confirmed by callback only.
        return new PaymentStatus(PaymentStatus::PENDING, $reference, $gatewayRef);
    }

    public function parseWebhook(Request $request): ?PaymentStatus
    {
        if (! $this->callbackSigned($request)) {
            return null;
        }

        $p = (array) json_decode($request->getContent(), true);

        // Virtual account / outlet payment notification.
        if (isset($p['trxId'])) {
            return new PaymentStatus(PaymentStatus::PAID, (string) $p['trxId'], null, $this->amountOf($p['paidAmount'] ?? $p['totalAmount'] ?? null), $p);
        }

        // QRIS and e-wallet notifications.
        if (isset($p['originalPartnerReferenceNo'])) {
            return new PaymentStatus(
                $this->stateOf((string) ($p['latestTransactionStatus'] ?? '')),
                (string) $p['originalPartnerReferenceNo'], null, $this->amountOf($p['amount'] ?? null), $p,
            );
        }

        return null;
    }

    /** Winpay retries a callback until it gets its own success code back. */
    public function webhookResponse(PaymentStatus $status, ?Order $order): ?array
    {
        $code = match (true) {
            isset($status->raw['trxId']) => '2002500',
            str_starts_with((string) $order?->payment_channel, 'ewallet_') => '2005600',
            default => '2005200',
        };

        return ['responseCode' => $code, 'responseMessage' => 'Successful'];
    }

    // ── Internals ───────────────────────────────────────────────────────────

    /**
     * Winpay only accepts whitelisted IPs, and merchants whitelist the
     * server's IPv4. A server with IPv6 would otherwise reach Winpay over
     * IPv6 and be refused (4034701 "Feature not allowed [Your IP address : …]").
     */
    protected function http(): \Illuminate\Http\Client\PendingRequest
    {
        return parent::http()->withOptions(['force_ip_resolve' => 'v4']);
    }

    private function base(): string
    {
        return $this->sandbox() ? self::SANDBOX : self::PRODUCTION;
    }

    /** @return array<string, mixed> the decoded response; throws unless it carries $successCode */
    private function call(string $path, array $body, string $successCode): array
    {
        $key = $this->privateKey();
        if (! $key) {
            throw new RuntimeException('Winpay: Private Key tidak terbaca.');
        }

        $json = json_encode($body, JSON_UNESCAPED_SLASHES);
        $timestamp = now()->toIso8601String();

        if (! openssl_sign('POST:'.$path.':'.hash('sha256', $json).':'.$timestamp, $signature, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Winpay: gagal menandatangani permintaan.');
        }

        $response = $this->http()->withHeaders([
            'X-TIMESTAMP' => $timestamp,
            'X-SIGNATURE' => base64_encode($signature),
            'X-PARTNER-ID' => $this->cred('partner_id'),
            'X-EXTERNAL-ID' => (string) random_int(1000000000, 9999999999),
            'CHANNEL-ID' => $this->cred('channel_id'),
        ])->withBody($json, 'application/json')->post($this->base().$path);
        $res = $response->json();

        if (! is_array($res)) {
            throw new RuntimeException('Winpay: HTTP '.$response->status());
        }
        if ((string) ($res['responseCode'] ?? '') !== $successCode) {
            // The code says why (e.g. 401xx00 = signature/partner ID, 403xx = IP not whitelisted).
            throw new RuntimeException('Winpay: '.trim(($res['responseMessage'] ?? 'permintaan ditolak').' ('.($res['responseCode'] ?? '?').')'));
        }

        return $res;
    }

    private function privateKey(): \OpenSSLAsymmetricKey|false
    {
        // Pasted keys often lose their line breaks or gain indentation.
        $pem = preg_replace('/^[ \t]+|[ \t]+$/m', '', str_replace(['\n', "\r"], ["\n", ''], $this->cred('private_key')));

        return $pem === '' ? false : @openssl_pkey_get_private($pem);
    }

    /**
     * Winpay's key for callback signatures. `winpay_public_key` is not in the
     * form; it only exists so the signature check can be tested.
     */
    private function winpayKey(): \OpenSSLAsymmetricKey|false
    {
        $pem = preg_replace('/^[ \t]+|[ \t]+$/m', '', str_replace(['\n', "\r"], ["\n", ''], $this->cred('winpay_public_key')));

        return @openssl_pkey_get_public($pem !== '' ? $pem : self::WINPAY_PUBLIC_KEY);
    }

    private function callbackSigned(Request $request): bool
    {
        $signature = base64_decode((string) $request->header('X-SIGNATURE'), true);
        $timestamp = (string) $request->header('X-TIMESTAMP');
        $key = $this->winpayKey();

        if (! $signature || $timestamp === '' || ! $key) {
            return false;
        }

        $raw = $request->getContent();
        $decoded = json_decode($raw, true);
        // Winpay hashes the minified body; accept the bytes as sent too.
        $bodies = array_unique(array_filter([is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_SLASHES) : null, $raw]));

        foreach ($bodies as $body) {
            $string = 'POST:/'.ltrim($request->path(), '/').':'.hash('sha256', $body).':'.$timestamp;
            if (openssl_verify($string, $signature, $key, OPENSSL_ALGO_SHA256) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * SNAP status codes: 00 success, 01 initiated, 02 paying, 03 pending,
     * 04 refunded, 05 cancelled, 06 failed, 07 not found. Winpay answers 07
     * for a QR nobody has paid yet, so it stays pending: the order's own
     * expires_at decides when it expires.
     */
    private function stateOf(string $code): string
    {
        return match ($code) {
            '00' => PaymentStatus::PAID,
            '05', '06' => PaymentStatus::FAILED,
            default => PaymentStatus::PENDING,
        };
    }

    private function amountOf(mixed $amount): ?float
    {
        $value = is_array($amount) ? ($amount['value'] ?? null) : $amount;

        return is_numeric($value) ? (float) $value : null;
    }
}
