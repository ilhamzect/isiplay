<?php

namespace Tests\Feature;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SystemLogTest extends TestCase
{
    use RefreshDatabase;

    private string $logs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->logs = sys_get_temp_dir().'/isiplay-logs-'.uniqid();
        mkdir($this->logs, 0777, true);
        $this->app->useStoragePath(dirname($this->logs).'/'.basename($this->logs).'-storage');
        @mkdir(storage_path('logs'), 0777, true);
        $this->logs = storage_path('logs');

        file_put_contents($this->logs.'/laravel.log', implode("\n", [
            '[2026-12-18 12:40:00] production.INFO: Catalog synced {"games":3}',
            '[2026-12-18 12:50:31] production.ERROR: Payment could not be created {"invoice":"IP261218JYUWC1KM","gateway":"winpay","response_status":403,"response_body":"<title>Attention Required! | Cloudflare</title>"}',
            '#0 /app/Foo.php(12): bar()',
            '[2026-12-18 12:51:00] production.WARNING: Slow distributor {"api_key":"sk-live-123456789"}',
            '',
        ]));
    }

    protected function tearDown(): void
    {
        \Illuminate\Support\Facades\File::deleteDirectory(dirname($this->logs));
        parent::tearDown();
    }

    private function as(string $role): static
    {
        return $this->actingAs(User::create(['name' => $role, 'email' => $role.'@x.test', 'password' => 'secret-pass', 'role' => $role]), 'web');
    }

    public function test_owner_reads_filters_downloads_and_clears_logs(): void
    {
        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'credentials' => ['api_key' => 'sk-live-123456789'], 'is_active' => true]);
        $this->as('owner');

        $this->get('/admin/logs')->assertOk()
            ->assertSeeInOrder(['Slow distributor', 'Payment could not be created', 'Catalog synced'])
            ->assertSee('Attention Required! | Cloudflare')
            ->assertSee('#0 /app/Foo.php(12): bar()')
            ->assertDontSee('sk-live-123456789');

        $this->get('/admin/logs?level=error')->assertOk()->assertSee('IP261218JYUWC1KM')->assertDontSee('Catalog synced');
        $this->get('/admin/logs?q=winpay')->assertOk()->assertSee('Payment could not be created')->assertDontSee('Slow distributor');
        $this->get('/admin/logs?file=../../.env')->assertOk()->assertSee('laravel.log'); // only listed files
        $this->get('/admin/logs/download?file=laravel.log')->assertOk()->assertDownload('laravel.log');

        $this->post('/admin/logs/clear', ['file' => 'laravel.log'])->assertRedirect();
        $this->assertSame('', file_get_contents($this->logs.'/laravel.log'));
        $this->get('/admin/logs')->assertOk()->assertSee('Tidak ada entri');
    }

    public function test_only_the_owner_sees_logs(): void
    {
        $this->as('admin');
        $this->get('/admin/logs')->assertForbidden();
        $this->post('/admin/logs/clear', ['file' => 'laravel.log'])->assertForbidden();
    }

    public function test_no_log_files_yet(): void
    {
        unlink($this->logs.'/laravel.log');
        $this->as('owner')->get('/admin/logs')->assertOk()->assertSee('Belum ada file log');
    }

    public function test_clear_all_and_daily_prune_keep_logs_small(): void
    {
        $big = $this->logs.'/laravel.log';
        $line = '[2026-12-18 12:00:00] production.ERROR: boom '.str_repeat('x', 1000)."\n";
        file_put_contents($big, str_repeat($line, 6000)); // ~6 MB
        $old = $this->logs.'/laravel-2026-11-01.log';
        file_put_contents($old, $line);
        touch($old, now()->subDays(20)->getTimestamp());
        $recent = $this->logs.'/laravel-2026-12-17.log';
        file_put_contents($recent, $line);

        $this->artisan('isiplay:logs-prune')->assertSuccessful();

        clearstatcache();
        $this->assertLessThanOrEqual(\App\Support\Logs\LogFiles::KEEP_BYTES + 200, filesize($big));
        $this->assertStringContainsString('Log dipangkas otomatis', file_get_contents($big));
        $this->assertMatchesRegularExpression('/\n\[2026-12-18 12:00:00\] production\.ERROR: boom/', file_get_contents($big)); // whole entries only
        $this->assertFileDoesNotExist($old);
        $this->assertFileExists($recent);

        $this->as('owner')->post('/admin/logs/clear', ['all' => 1])->assertRedirect();
        clearstatcache();
        $this->assertSame(0, filesize($big));
        $this->assertSame(0, filesize($recent));
    }

    public function test_raw_request_and_response_are_shown_as_they_are(): void
    {
        file_put_contents($this->logs.'/laravel.log', '[2026-12-18 14:01:16] production.ERROR: Payment could not be created {"invoice":"IP1","gateway":"winpay","error":"Winpay: HTTP 403","request":"POST https://sandbox-api.bmstaging.id/snap/v1.0/qr/qr-mpm-generate
Content-Type: application/json

{\"partnerReferenceNo\":\"IP1\"}","response":"HTTP/1.1 403 Forbidden
Content-Type: text/html

<!DOCTYPE html>
<title>Attention Required! | Cloudflare</title>"} '."\n");

        $this->as('owner')->get('/admin/logs')->assertOk()
            ->assertSee("request:\nPOST https://sandbox-api.bmstaging.id/snap/v1.0/qr/qr-mpm-generate\nContent-Type: application/json\n\n{&quot;partnerReferenceNo&quot;:&quot;IP1&quot;}", false)
            ->assertSee("response:\nHTTP/1.1 403 Forbidden\nContent-Type: text/html\n\n&lt;!DOCTYPE html&gt;\n&lt;title&gt;Attention Required! | Cloudflare&lt;/title&gt;", false);
    }
}
