<?php

namespace Tests\Feature\Integrations;

use App\Integrations\Notification\Gmail\GmailNotification;
use App\Integrations\ProviderRegistry;
use App\Models\Integration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GmailNotificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_gmail_only_needs_the_address_and_an_app_password(): void
    {
        $gmail = new class extends GmailNotification
        {
            public function value(string $key): string
            {
                return $this->cred($key);
            }
        };
        $gmail->configure(['email' => 'toko@gmail.com', 'password' => 'abcd efgh ijkl mnop']);

        $this->assertSame('smtp.gmail.com', $gmail->value('host'));
        $this->assertSame('587', $gmail->value('port'));
        $this->assertSame('toko@gmail.com', $gmail->value('username'));
        $this->assertSame('toko@gmail.com', $gmail->value('from_address'));
        $this->assertSame('abcdefghijklmnop', $gmail->value('password'));
        $this->assertSame(['email', 'password', 'from_name'], array_map(fn ($f) => $f->key, GmailNotification::credentialFields()));
    }

    public function test_gmail_is_offered_under_notifications(): void
    {
        $this->assertArrayHasKey('gmail', app(ProviderRegistry::class)->available(Integration::TYPE_NOTIFICATION));

        $this->actingAs(User::create(['name' => 'Owner', 'email' => 'o@x.test', 'password' => 'secret-pass', 'role' => 'owner']));
        $this->get('/admin/integrations/notification')->assertOk()->assertSee('Gmail');
        $this->get('/admin/integrations/notification/gmail')->assertOk()->assertSee('App Password')->assertSee('apppasswords');
    }
}
