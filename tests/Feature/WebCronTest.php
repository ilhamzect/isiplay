<?php

namespace Tests\Feature;

use App\Domain\Ordering\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\WebCron;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class WebCronTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/isiplay-webcron-'.getmypid();
        @mkdir($this->dir);
        @unlink($this->dir.'/cron-heartbeat');
        config(['isiplay.state_dir' => $this->dir, 'isiplay.web_cron' => true]);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir.'/cron-heartbeat');
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_visits_run_due_work_once_a_minute_while_there_is_no_cron(): void
    {
        $order = Order::forceCreate([
            'invoice' => 'INV-WEBCRON', 'product_name' => 'Item', 'target' => '123', 'type' => Order::TYPE_PURCHASE, 'status' => OrderStatus::Pending->value,
            'price' => 10000, 'quantity' => 1, 'total' => 10000, 'expires_at' => now()->subMinute(),
        ]);

        $this->assertFalse(WebCron::cronActive());
        $this->get('/')->assertOk();
        $this->assertSame(OrderStatus::Expired, $order->fresh()->status);

        // Same minute: nothing runs again.
        $ran = false;
        Artisan::command('isiplay:orders-tick', function () use (&$ran) {
            $ran = true;
        });
        $this->get('/')->assertOk();
        $this->assertFalse($ran);
    }

    public function test_a_real_cron_switches_web_cron_off_and_the_dashboard_notice_with_it(): void
    {
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));
        $this->get('/admin')->assertOk()->assertSee('Cron belum terpasang')->assertSee('schedule:run');

        WebCron::beat();

        $this->assertTrue(WebCron::cronActive());
        $this->assertFalse(WebCron::shouldRun());
        $this->get('/admin')->assertOk()->assertDontSee('Cron belum terpasang');
    }

    public function test_the_cron_url_runs_the_work_and_counts_as_a_real_cron(): void
    {
        $order = Order::forceCreate([
            'invoice' => 'INV-CRONURL', 'product_name' => 'Item', 'target' => '123', 'type' => Order::TYPE_PURCHASE, 'status' => OrderStatus::Pending->value,
            'price' => 10000, 'quantity' => 1, 'total' => 10000, 'expires_at' => now()->subMinute(),
        ]);
        config(['isiplay.web_cron' => false]);

        $this->get('/cron/wrong-token')->assertNotFound();
        $this->assertSame(OrderStatus::Pending, $order->fresh()->status);

        $url = WebCron::url();
        $this->get($url)->assertOk()->assertSee('OK')->assertCookieMissing(config('session.cookie'));
        $this->assertSame(OrderStatus::Expired, $order->fresh()->status);
        $this->assertTrue(WebCron::cronActive());

        // Services that only POST work too (no CSRF token).
        $this->post($url)->assertOk();
    }

    public function test_admin_sees_the_cron_url_and_can_replace_it(): void
    {
        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));
        $old = WebCron::url();
        $this->get('/admin')->assertOk()->assertSee($old, false);
        $this->get('/admin/settings')->assertOk()->assertSee($old, false);

        $this->post('/admin/settings/cron-token')->assertRedirect();
        $this->assertNotSame($old, WebCron::url());
        $this->get(parse_url($old, PHP_URL_PATH))->assertNotFound();
    }
}
