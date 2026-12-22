<?php

namespace App\Integrations\Distributor\VCGamers;

use App\Integrations\Distributor\BaseDistributor;
use App\Integrations\Distributor\FulfilmentRequest;
use App\Integrations\Distributor\FulfilmentResult;
use App\Integrations\Distributor\SupplierProduct;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use Throwable;

/**
 * VCGamers Mitra API. Catalog is brands → variations. Every call carries
 * `sign` = base64(hex hmac-sha512(secret + <action string>, secret)) and a
 * Bearer access key. Ported from api/Plugin/VCG/p_vcg.php.
 */
class VCGamersDistributor extends BaseDistributor
{
    private const BASE = 'https://mitra-api.vcgamers.com';

    private const STATUS_SUCCESS = 2;

    private const STATUS_FAILED = 4;

    public static function key(): string
    {
        return 'vcg';
    }

    public static function label(): string
    {
        return 'VCGamers';
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('secret_key', 'Secret Key', 'password'),
            new CredentialField('access_key', 'Access Key', 'password'),
        ];
    }

    private function sign(string $action): string
    {
        $secret = $this->cred('secret_key');

        return base64_encode(hash_hmac('sha512', $secret.$action, $secret));
    }

    private function client()
    {
        return $this->http()->withToken($this->cred('access_key'));
    }

    public function testConnection(): TestResult
    {
        try {
            $balance = $this->balance();
        } catch (Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        return $balance === null
            ? TestResult::fail('VCGamers menolak kredensial ini.')
            : TestResult::ok('Terhubung', ['balance' => $balance]);
    }

    public function balance(): ?float
    {
        $balance = $this->client()->get(self::BASE.'/v1/public/balance', ['sign' => $this->sign('saldo')])->json('data.balance');

        return is_numeric($balance) ? (float) $balance : null;
    }

    public function games(): array
    {
        return collect($this->brands())->pluck('name')->sort()->values()->all();
    }

    public function catalog(?array $games = null): iterable
    {
        foreach ($this->brands() as $brand) {
            if ($games !== null && ! in_array($brand['name'], $games, true)) {
                continue;
            }

            $fields = $this->inputFields((array) ($brand['forms'] ?? []));

            foreach ($this->variations((string) $brand['key']) as $v) {
                yield new SupplierProduct(
                    sku: (string) $v['key'],
                    name: (string) $v['variation_name'],
                    gameName: (string) ($v['brand_name'] ?? $brand['name']),
                    cost: (float) $v['price'],
                    available: (bool) ($v['is_active'] ?? false),
                    gameCode: (string) $brand['key'],
                    meta: [
                        'brand_key' => (string) $brand['key'],
                        // canonical checkout key → the key VCG expects in `data`
                        'field_map' => collect($fields)->pluck('supplier_key', 'key')->all(),
                    ],
                    inputFields: array_map(fn ($f) => collect($f)->except('supplier_key')->all(), $fields),
                    // VCG reports the average processing time in seconds (0 = unknown).
                    slaMinutes: is_numeric($v['sla'] ?? null) && (int) $v['sla'] > 0 ? (int) ceil($v['sla'] / 60) : null,
                    nicknameCheck: (bool) ($brand['has_check_id'] ?? false),
                    voucher: (bool) ($brand['is_voucher'] ?? false),
                    gameImage: is_string($brand['image_url'] ?? null) ? $brand['image_url'] : null,
                );
            }
        }
    }

    /** @return list<array<string, mixed>> */
    private function brands(): array
    {
        $res = $this->client()->get(self::BASE.'/v2/public/brands', ['sign' => $this->sign('brand')]);

        return collect($this->listFrom($res->json('data'), $res->json('message') ?: $res->json('status'), $res->status()))->where('is_active', true)->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function variations(string $brandKey): array
    {
        $res = $this->client()->get(self::BASE.'/v2/public/variations', [
            'sign' => $this->sign('variation'.$brandKey),
            'brand_key' => $brandKey,
        ]);

        // A brand without items may answer data: null; only a refusal is an error.
        return $this->listFrom(array_values((array) $res->json('data')), $res->json('message') ?: $res->json('status'), $res->status());
    }

    /**
     * VCG brand `forms` → our checkout schema. The first field becomes the
     * canonical `user_id`, a zone/server-looking one becomes `zone`, the rest
     * keep their own key.
     *
     * @return list<array{key:string,label:string,type:string,required:bool,supplier_key:string}>
     */
    /**
     * VCG's form of a brand → checkout fields. Keys are kept as VCG names
     * them (they are sent back in `data`), except `zone_id`, which is `zone`
     * everywhere else in the app.
     */
    private function inputFields(array $forms): array
    {
        $fields = [];

        foreach (array_values($forms) as $i => $form) {
            $supplierKey = (string) ($form['key'] ?? $form['name'] ?? 'field'.$i);
            $options = array_values(array_filter(array_map('strval', (array) ($form['options'] ?? [])), fn ($o) => $o !== ''));
            $select = ($form['type'] ?? 'text') === 'option' && $options !== [];

            $fields[] = array_filter([
                'key' => $supplierKey === 'zone_id' ? 'zone' : $supplierKey,
                'label' => (string) ($form['alias'] ?? $form['label'] ?? $form['name'] ?? $supplierKey),
                'type' => $select ? 'select' : 'text',
                'required' => true,
                'options' => $select ? $options : null,
                'supplier_key' => $supplierKey,
            ], fn ($v) => $v !== null);
        }

        return $fields;
    }

    /** @return list<array{key:string,value:string}> */
    private function formData(array $target, array $supplierMeta): array
    {
        $map = (array) ($supplierMeta['field_map'] ?? []);
        $data = [];

        foreach ($target as $key => $value) {
            if ($key === 'nickname') {
                continue;
            }
            $data[] = ['key' => (string) ($map[$key] ?? $key), 'value' => (string) $value];
        }

        return $data;
    }

    public function checkNickname(string $supplierSku, array $target, array $supplierMeta = []): ?string
    {
        $brand = (string) ($supplierMeta['brand_key'] ?? '');
        if ($brand === '') {
            return null;
        }

        $timestamp = (string) now()->timestamp;
        $res = $this->client()->post(self::BASE.'/v2/public/check-id?sign='.urlencode($this->sign('checkid'.$brand.$supplierSku.$timestamp)), [
            'brand_key' => $brand,
            'variation_key' => $supplierSku,
            'data' => $this->formData($target, $supplierMeta),
            'timestamp' => $timestamp,
        ])->json();

        return ($res['code'] ?? null) == 200 && ($res['data']['is_valid'] ?? false)
            ? ($res['data']['nickname'] ?? null)
            : null;
    }

    public function placeOrder(FulfilmentRequest $request): FulfilmentResult
    {
        $brand = (string) ($request->supplierMeta['brand_key'] ?? '');

        // The price is part of the signature and must be VCG's current one.
        $variation = collect($this->variations($brand))->firstWhere('key', $request->supplierSku);

        if (! $variation || ! ($variation['is_active'] ?? false)) {
            return new FulfilmentResult(FulfilmentResult::FAILED, message: 'Produk tidak tersedia di VCGamers.');
        }

        $price = $variation['price'];
        $timestamp = (string) now()->timestamp;
        $sign = $this->sign('order'.$brand.$request->supplierSku.$price.$request->reference.$timestamp);

        $res = (array) $this->client()->post(self::BASE.'/v2/public/order?sign='.urlencode($sign), [
            'brand_key' => $brand,
            'variation_key' => $request->supplierSku,
            'price' => $price,
            'ref_id' => $request->reference,
            'data' => $this->formData($request->target, $request->supplierMeta),
            'timestamp' => $timestamp,
        ])->json();

        if (($res['code'] ?? null) == 200 && ! empty($res['data']['trx_code'])) {
            return new FulfilmentResult(FulfilmentResult::PROCESSING, (string) $res['data']['trx_code'], raw: $res);
        }

        return new FulfilmentResult(FulfilmentResult::FAILED, message: $res['message'] ?? 'Order ditolak VCGamers.', raw: $res);
    }

    public function orderStatus(string $supplierRef, string $reference, array $context = []): FulfilmentResult
    {
        $res = (array) $this->client()->get(self::BASE.'/v2/public/order-status', [
            'sign' => $this->sign('orderstatus'.$supplierRef),
            'tid' => $supplierRef,
        ])->json();

        if (($res['code'] ?? null) != 200) {
            return new FulfilmentResult(FulfilmentResult::PROCESSING, $supplierRef, message: $res['message'] ?? null, raw: $res);
        }

        $state = match ((int) ($res['data']['status'] ?? 0)) {
            self::STATUS_SUCCESS => FulfilmentResult::SUCCESS,
            self::STATUS_FAILED => FulfilmentResult::FAILED,
            default => FulfilmentResult::PROCESSING,
        };

        return new FulfilmentResult($state, $supplierRef, $res['data']['detail']['voucher_code'] ?? null, raw: $res);
    }
}
