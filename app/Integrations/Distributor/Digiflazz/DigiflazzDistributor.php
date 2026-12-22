<?php

namespace App\Integrations\Distributor\Digiflazz;

use App\Integrations\Distributor\BaseDistributor;
use App\Integrations\Distributor\FulfilmentRequest;
use App\Integrations\Distributor\FulfilmentResult;
use App\Integrations\Distributor\SupplierProduct;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use Illuminate\Http\Request;
use Throwable;

/**
 * Digiflazz buyer API (https://developer.digiflazz.com/api/buyer/).
 * Sign = md5(username + apiKey + <cmd-specific suffix>).
 */
class DigiflazzDistributor extends BaseDistributor
{
    private const BASE = 'https://api.digiflazz.com/v1';

    public static function key(): string
    {
        return 'digiflazz';
    }

    public static function label(): string
    {
        return 'Digiflazz';
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('username', 'Username'),
            new CredentialField('api_key', 'API Key (Production)', 'password'),
            new CredentialField('webhook_secret', 'Webhook Secret', 'password', required: false),
        ];
    }

    private function sign(string $suffix): string
    {
        return md5($this->cred('username').$this->cred('api_key').$suffix);
    }

    public function testConnection(): TestResult
    {
        try {
            $balance = $this->balance();
        } catch (Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        return $balance === null
            ? TestResult::fail('Digiflazz menolak kredensial ini.')
            : TestResult::ok('Terhubung', ['balance' => $balance]);
    }

    public function balance(): ?float
    {
        $res = $this->http()->post(self::BASE.'/cek-saldo', [
            'cmd' => 'deposit',
            'username' => $this->cred('username'),
            'sign' => $this->sign('depo'),
        ]);

        $deposit = $res->json('data.deposit');

        return is_numeric($deposit) ? (float) $deposit : null;
    }

    public function games(): array
    {
        return collect($this->priceList())
            ->where('category', 'Games')
            ->pluck('brand')->unique()->sort()->values()->all();
    }

    public function catalog(?array $games = null): iterable
    {
        foreach ($this->priceList() as $row) {
            if (($row['category'] ?? '') !== 'Games') {
                continue;
            }
            if ($games !== null && ! in_array($row['brand'], $games, true)) {
                continue;
            }

            yield new SupplierProduct(
                sku: (string) $row['buyer_sku_code'],
                name: (string) $row['product_name'],
                gameName: (string) $row['brand'],
                cost: (float) $row['price'],
                available: ($row['buyer_product_status'] ?? false) && ($row['seller_product_status'] ?? false),
                meta: ['type' => $row['type'] ?? null],
            );
        }
    }

    /** @return list<array<string, mixed>> */
    private function priceList(): array
    {
        $res = $this->http()->post(self::BASE.'/price-list', [
            'cmd' => 'prepaid',
            'username' => $this->cred('username'),
            'sign' => $this->sign('pricelist'),
        ]);

        // On error Digiflazz returns data as an object with rc/message.
        return $this->listFrom($res->json('data'), $res->json('data.message'), $res->status());
    }

    public function checkNickname(string $supplierSku, array $target, array $supplierMeta = []): ?string
    {
        return null;
    }

    public function placeOrder(FulfilmentRequest $request): FulfilmentResult
    {
        return $this->transaction($request->supplierSku, $this->userId($request->target).$this->zone($request->target), $request->reference);
    }

    /** Digiflazz has no separate status endpoint: re-sending the same ref_id returns the current state. */
    public function orderStatus(string $supplierRef, string $reference, array $context = []): FulfilmentResult
    {
        $target = (array) ($context['target'] ?? []);

        return $this->transaction((string) ($context['supplier_sku'] ?? ''), $this->userId($target).$this->zone($target), $reference);
    }

    private function transaction(string $sku, string $customerNo, string $refId): FulfilmentResult
    {
        $res = $this->http()->post(self::BASE.'/transaction', [
            'username' => $this->cred('username'),
            'buyer_sku_code' => $sku,
            'customer_no' => $customerNo,
            'ref_id' => $refId,
            'sign' => $this->sign($refId),
        ]);

        return $this->toResult((array) $res->json('data', []), $refId);
    }

    public function parseCallback(Request $request): ?FulfilmentResult
    {
        $secret = $this->cred('webhook_secret');
        if ($secret === '') {
            return null;
        }

        $expected = 'sha1='.hash_hmac('sha1', $request->getContent(), $secret);
        if (! hash_equals($expected, (string) $request->header('X-Hub-Signature'))) {
            return null;
        }

        $data = (array) $request->input('data', []);

        return isset($data['ref_id']) ? $this->toResult($data, (string) $data['ref_id']) : null;
    }

    private function toResult(array $data, string $refId): FulfilmentResult
    {
        $state = match (strtolower((string) ($data['status'] ?? ''))) {
            'sukses' => FulfilmentResult::SUCCESS,
            'pending' => FulfilmentResult::PROCESSING,
            default => FulfilmentResult::FAILED,
        };

        return new FulfilmentResult(
            state: $state,
            supplierRef: (string) ($data['ref_id'] ?? $refId),
            serialNumber: ($data['sn'] ?? '') !== '' ? (string) $data['sn'] : null,
            message: $data['message'] ?? null,
            raw: $data,
        );
    }
}
