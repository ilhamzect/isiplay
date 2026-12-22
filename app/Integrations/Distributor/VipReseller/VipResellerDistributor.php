<?php

namespace App\Integrations\Distributor\VipReseller;

use App\Integrations\Distributor\BaseDistributor;
use App\Integrations\Distributor\FulfilmentRequest;
use App\Integrations\Distributor\FulfilmentResult;
use App\Integrations\Distributor\SupplierProduct;
use App\Integrations\Support\CredentialField;
use App\Integrations\Support\TestResult;
use Throwable;

/**
 * VIP Reseller game-feature API (https://vip-reseller.co.id/page/api/game-feature).
 * Every call is a form POST with key + sign, sign = md5(API ID + API Key).
 */
class VipResellerDistributor extends BaseDistributor
{
    private const BASE = 'https://vip-reseller.co.id/api';

    /** VIP spells some games differently from everyone else. */
    private const GAME_ALIASES = [
        'Mobile Legends B' => 'Mobile Legends',
    ];

    public static function key(): string
    {
        return 'vip';
    }

    public static function label(): string
    {
        return 'VIP Reseller';
    }

    public static function credentialFields(): array
    {
        return [
            new CredentialField('api_id', 'API ID'),
            new CredentialField('api_key', 'API Key', 'password'),
            new CredentialField('price_tier', 'Level Harga', 'select', required: false, options: [
                'basic' => 'Basic', 'premium' => 'Premium', 'special' => 'Special',
            ]),
        ];
    }

    /** @return array<string, string> */
    private function auth(): array
    {
        return [
            'key' => $this->cred('api_key'),
            'sign' => md5($this->cred('api_id').$this->cred('api_key')),
        ];
    }

    private function call(string $path, array $params): array
    {
        return (array) $this->http()->asForm()->post(self::BASE.$path, $this->auth() + $params)->json();
    }

    public function testConnection(): TestResult
    {
        try {
            $res = $this->call('/profile', []);
        } catch (Throwable $e) {
            return TestResult::fail($e->getMessage());
        }

        return ($res['result'] ?? false)
            ? TestResult::ok('Terhubung', ['balance' => (float) ($res['data']['balance'] ?? 0)])
            : TestResult::fail((string) ($res['message'] ?? 'VIP Reseller menolak kredensial ini.'));
    }

    public function balance(): ?float
    {
        $balance = $this->call('/profile', [])['data']['balance'] ?? null;

        return is_numeric($balance) ? (float) $balance : null;
    }

    public function games(): array
    {
        return collect($this->services())
            ->pluck('game')->map(fn ($g) => self::GAME_ALIASES[$g] ?? $g)
            ->unique()->sort()->values()->all();
    }

    public function catalog(?array $games = null): iterable
    {
        $tier = $this->cred('price_tier') ?: 'premium';

        foreach ($this->services() as $row) {
            $game = self::GAME_ALIASES[$row['game']] ?? $row['game'];
            if ($games !== null && ! in_array($game, $games, true)) {
                continue;
            }

            yield new SupplierProduct(
                sku: (string) $row['code'],
                name: (string) $row['name'],
                gameName: (string) $game,
                cost: (float) ($row['price'][$tier] ?? $row['price']['basic'] ?? 0),
                available: ($row['status'] ?? '') === 'available',
                meta: ['server' => $row['server'] ?? null],
            );
        }
    }

    /** @return list<array<string, mixed>> */
    private function services(): array
    {
        $res = $this->call('/game-feature', ['type' => 'services']);
        $data = ($res['result'] ?? false) ? ($res['data'] ?? null) : null;

        return $this->listFrom(is_array($data) ? array_values($data) : null, $res['message'] ?? null);
    }

    public function checkNickname(string $supplierSku, array $target, array $supplierMeta = []): ?string
    {
        $code = $supplierMeta['nickname_code'] ?? null;
        if (! $code) {
            return null;
        }

        $res = $this->call('/game-feature', [
            'type' => 'get-nickname',
            'code' => $code,
            'target' => $this->userId($target),
            'additional_target' => $this->zone($target),
        ]);

        return ($res['result'] ?? false) && is_string($res['data'] ?? null) ? $res['data'] : null;
    }

    public function placeOrder(FulfilmentRequest $request): FulfilmentResult
    {
        $res = $this->call('/game-feature', [
            'type' => 'order',
            'service' => $request->supplierSku,
            'data_no' => $this->userId($request->target),
            'data_zone' => $this->zone($request->target),
        ]);

        if (! ($res['result'] ?? false)) {
            return new FulfilmentResult(FulfilmentResult::FAILED, message: $res['message'] ?? 'Order ditolak VIP Reseller.', raw: $res);
        }

        return $this->toResult((array) ($res['data'] ?? []), $res);
    }

    public function orderStatus(string $supplierRef, string $reference, array $context = []): FulfilmentResult
    {
        $res = $this->call('/game-feature', ['type' => 'status', 'trxid' => $supplierRef]);
        $row = (array) ($res['data'][0] ?? $res['data'] ?? []);

        // A failed lookup says nothing about the order itself — keep waiting.
        if (! ($res['result'] ?? false) || $row === []) {
            return new FulfilmentResult(FulfilmentResult::PROCESSING, $supplierRef, message: $res['message'] ?? null, raw: $res);
        }

        return $this->toResult($row + ['trxid' => $supplierRef], $res);
    }

    private function toResult(array $row, array $raw): FulfilmentResult
    {
        $state = match (strtolower((string) ($row['status'] ?? ''))) {
            'success' => FulfilmentResult::SUCCESS,
            'error' => FulfilmentResult::FAILED,
            default => FulfilmentResult::PROCESSING, // waiting | processing
        };

        return new FulfilmentResult(
            state: $state,
            supplierRef: isset($row['trxid']) ? (string) $row['trxid'] : null,
            serialNumber: ($row['note'] ?? '') !== '' && $state === FulfilmentResult::SUCCESS ? (string) $row['note'] : null,
            message: $row['note'] ?? null,
            raw: $raw,
        );
    }
}
