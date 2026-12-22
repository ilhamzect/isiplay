<?php

namespace Tests\Feature;

use App\Integrations\Payment\PaymentChannel;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** The file cache (the default on shared hosting) only gives back allow-listed classes. */
class CacheHardeningTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['cache.stores.file.path' => sys_get_temp_dir().'/isiplay-cache-test-'.getmypid()]);
    }

    protected function tearDown(): void
    {
        Cache::store('file')->flush();
        parent::tearDown();
    }

    public function test_payment_channels_survive_the_file_cache(): void
    {
        Cache::store('file')->put('channels', [new PaymentChannel('QRIS', 'QRIS', 'qris', feePercent: 0.7)], 60);

        $channels = Cache::store('file')->get('channels');

        $this->assertInstanceOf(PaymentChannel::class, $channels[0]);
        $this->assertSame(700.0, $channels[0]->feeFor(100000));
    }

    public function test_other_classes_are_not_unserialized(): void
    {
        Cache::store('file')->put('object', new \ArrayObject(['x' => 1]), 60);

        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, Cache::store('file')->get('object'));
    }
}
