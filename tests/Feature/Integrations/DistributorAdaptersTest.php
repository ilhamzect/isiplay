<?php

namespace Tests\Feature\Integrations;

use App\Integrations\Distributor\Digiflazz\DigiflazzDistributor;
use App\Integrations\Distributor\FulfilmentRequest;
use App\Integrations\Distributor\FulfilmentResult;
use App\Integrations\Distributor\VCGamers\VCGamersDistributor;
use App\Integrations\Distributor\VipReseller\VipResellerDistributor;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DistributorAdaptersTest extends TestCase
{
    public function test_digiflazz_catalog_order_and_webhook(): void
    {
        Http::fake([
            'api.digiflazz.com/v1/price-list' => Http::response(['data' => [
                ['product_name' => 'MOBILE LEGENDS 86 Diamond', 'category' => 'Games', 'brand' => 'MOBILE LEGENDS', 'type' => 'Umum', 'price' => 19500, 'buyer_sku_code' => 'ml86', 'buyer_product_status' => true, 'seller_product_status' => true],
                ['product_name' => 'Telkomsel 5.000', 'category' => 'Pulsa', 'brand' => 'TELKOMSEL', 'price' => 5300, 'buyer_sku_code' => 'tsel5', 'buyer_product_status' => true, 'seller_product_status' => true],
            ]]),
            'api.digiflazz.com/v1/transaction' => Http::response(['data' => ['ref_id' => 'IP1', 'status' => 'Pending', 'sn' => '', 'message' => 'Transaksi Pending']]),
        ]);

        $d = (new DigiflazzDistributor)->configure(['username' => 'user', 'api_key' => 'key', 'webhook_secret' => 's3cret']);

        $items = iterator_to_array($d->catalog());
        $this->assertCount(1, $items);
        $this->assertSame('ml86', $items[0]->sku);
        $this->assertSame(19500.0, $items[0]->cost);

        $result = $d->placeOrder(new FulfilmentRequest('IP1', 'ml86', ['user_id' => '12345', 'zone' => '6789']));
        $this->assertSame(FulfilmentResult::PROCESSING, $result->state);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/transaction')
            && $r['customer_no'] === '123456789'
            && $r['sign'] === md5('userkeyIP1'));

        $body = json_encode(['data' => ['ref_id' => 'IP1', 'status' => 'Sukses', 'sn' => 'SN123']]);
        $webhook = Request::create('/x', 'POST', content: $body, server: ['CONTENT_TYPE' => 'application/json']);
        $webhook->headers->set('X-Hub-Signature', 'sha1='.hash_hmac('sha1', $body, 's3cret'));
        $parsed = $d->parseCallback($webhook);
        $this->assertSame(FulfilmentResult::SUCCESS, $parsed->state);
        $this->assertSame('SN123', $parsed->serialNumber);

        $webhook->headers->set('X-Hub-Signature', 'sha1=forged');
        $this->assertNull($d->parseCallback($webhook));
    }

    public function test_vip_reseller_catalog_and_order(): void
    {
        Http::fake(function (HttpRequest $r) {
            return match ($r['type'] ?? null) {
                'services' => Http::response(['result' => true, 'data' => [
                    ['code' => 'ML86-S1', 'game' => 'Mobile Legends B', 'name' => '86 Diamonds', 'price' => ['basic' => 20000, 'premium' => 19800, 'special' => 19700], 'server' => '1', 'status' => 'available'],
                    ['code' => 'FF70-S1', 'game' => 'Free Fire', 'name' => '70 Diamonds', 'price' => ['basic' => 9000, 'premium' => 8900, 'special' => 8800], 'server' => '1', 'status' => 'empty'],
                ]]),
                'order' => Http::response(['result' => true, 'data' => ['trxid' => 'TRX9', 'status' => 'waiting', 'note' => '']]),
                'status' => Http::response(['result' => true, 'data' => [['trxid' => 'TRX9', 'status' => 'success', 'note' => 'Sukses. RefId 123']]]),
                default => Http::response(['result' => false], 400),
            };
        });

        $d = (new VipResellerDistributor)->configure(['api_id' => 'id', 'api_key' => 'key']);

        $items = iterator_to_array($d->catalog(['Mobile Legends']));
        $this->assertCount(1, $items);
        $this->assertSame('Mobile Legends', $items[0]->gameName);
        $this->assertSame(19800.0, $items[0]->cost);

        $order = $d->placeOrder(new FulfilmentRequest('IP2', 'ML86-S1', ['user_id' => '111', 'zone' => '22']));
        $this->assertSame(FulfilmentResult::PROCESSING, $order->state);
        $this->assertSame('TRX9', $order->supplierRef);

        Http::assertSent(fn (HttpRequest $r) => ($r['type'] ?? '') === 'order'
            && $r['data_no'] === '111' && $r['data_zone'] === '22' && $r['sign'] === md5('idkey'));

        $this->assertSame(FulfilmentResult::SUCCESS, $d->orderStatus('TRX9', 'IP2')->state);
    }

    public function test_vcgamers_catalog_order_and_status(): void
    {
        Http::fake([
            '*/v2/public/brands*' => Http::response(['data' => [
                ['key' => 'ml', 'name' => 'Mobile Legends', 'is_active' => true, 'has_check_id' => true, 'is_voucher' => false, 'image_url' => 'https://cdn.example/ml.png',
                    'forms' => [['key' => 'user_id', 'type' => 'text', 'alias' => 'User ID'], ['key' => 'zone_id', 'type' => 'text', 'alias' => 'Zone ID']]],
                ['key' => 'gi', 'name' => 'Genshin Impact', 'is_active' => true, 'has_check_id' => false,
                    'forms' => [['key' => 'additional_id', 'type' => 'option', 'options' => ['America', 'Asia'], 'alias' => 'Server'], ['key' => 'user_id', 'type' => 'text', 'alias' => 'User ID']]],
                ['key' => 'gp', 'name' => 'Google Play', 'is_active' => true, 'is_voucher' => true, 'forms' => []],
                ['key' => 'old', 'name' => 'Old Game', 'is_active' => false, 'forms' => []],
            ]]),
            '*/v2/public/variations*' => Http::response(['data' => [
                ['key' => 'ml-86', 'brand_name' => 'Mobile Legends', 'variation_name' => '86 Diamonds', 'price' => 19000, 'is_active' => true, 'sla' => 5],
            ]]),
            '*/v2/public/order?*' => Http::response(['code' => 200, 'data' => ['trx_code' => 'VCG-1']]),
            '*/v2/public/order-status*' => Http::response(['code' => 200, 'data' => ['status' => 4, 'detail' => []]]),
        ]);

        $d = (new VCGamersDistributor)->configure(['secret_key' => 'sec', 'access_key' => 'acc']);

        $items = iterator_to_array($d->catalog(['Mobile Legends']), false);
        $this->assertCount(1, $items);
        $this->assertSame(['user_id' => 'user_id', 'zone' => 'zone_id'], $items[0]->meta['field_map']);
        $this->assertSame(['user_id', 'zone'], array_column($items[0]->inputFields, 'key'));
        $this->assertTrue($items[0]->nicknameCheck);
        $this->assertFalse($items[0]->voucher);
        $this->assertSame('https://cdn.example/ml.png', $items[0]->gameImage);
        $this->assertSame(1, $items[0]->slaMinutes); // 5 seconds

        // A select field keeps its options and its own key; a voucher has nothing to fill in.
        $genshin = iterator_to_array($d->catalog(['Genshin Impact']), false)[0];
        $this->assertSame([
            ['key' => 'additional_id', 'label' => 'Server', 'type' => 'select', 'required' => true, 'options' => ['America', 'Asia']],
            ['key' => 'user_id', 'label' => 'User ID', 'type' => 'text', 'required' => true],
        ], $genshin->inputFields);
        $this->assertSame(['additional_id' => 'additional_id', 'user_id' => 'user_id'], $genshin->meta['field_map']);
        $voucher = iterator_to_array($d->catalog(['Google Play']), false)[0];
        $this->assertSame([], $voucher->inputFields);
        $this->assertTrue($voucher->voucher);

        $order = $d->placeOrder(new FulfilmentRequest('IP3', 'ml-86', ['user_id' => '1', 'zone' => '2', 'nickname' => 'x'], supplierMeta: $items[0]->meta));
        $this->assertSame('VCG-1', $order->supplierRef);

        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/order?sign=')
            && $r['data'] === [['key' => 'user_id', 'value' => '1'], ['key' => 'zone_id', 'value' => '2']]
            && $r['ref_id'] === 'IP3'
            && $r->hasHeader('Authorization', 'Bearer acc'));

        $this->assertSame(FulfilmentResult::FAILED, $d->orderStatus('VCG-1', 'IP3')->state);
    }
}
