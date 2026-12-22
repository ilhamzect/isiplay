<?php

namespace Tests\Feature;

use App\Domain\Ordering\OrderStateMachine;
use App\Models\AdminActivity;
use App\Models\Integration;
use App\Models\Order;
use App\Models\User;
use App\Support\Redactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = 'owner'): User
    {
        return User::create(['name' => ucfirst($role), 'email' => $role.'@x.test', 'password' => 'secret-pass-123', 'role' => $role]);
    }

    public function test_secret_keys_and_saved_credentials_are_masked(): void
    {
        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'credentials' => ['username' => 'shop', 'api_key' => 'dev-abcdef123456'], 'is_active' => true]);

        $masked = Redactor::payload(['sign' => 'x1', 'data' => ['api_key' => 'k', 'sn' => '1234-5678', 'note' => 'echo dev-abcdef123456 back'], 'status' => 'Sukses']);

        $this->assertSame(Redactor::MASK, $masked['sign']);
        $this->assertSame(Redactor::MASK, $masked['data']['api_key']);
        $this->assertSame('1234-5678', $masked['data']['sn']);
        $this->assertSame('echo '.Redactor::MASK.' back', $masked['data']['note']);
        $this->assertSame('Sukses', $masked['status']);
        $this->assertSame('user shop ok', Redactor::text('user shop ok')); // short values are left alone
    }

    public function test_order_logs_never_store_credentials(): void
    {
        Integration::create(['type' => 'payment', 'provider' => 'winpay', 'credentials' => ['private_key' => 'priv-0987654321zz'], 'is_active' => true]);
        $order = Order::forceCreate(['invoice' => 'INV-SEC1', 'product_name' => 'x', 'target' => '1', 'type' => 'purchase', 'status' => 'pending', 'price' => 1000, 'quantity' => 1, 'total' => 1000]);

        $log = app(OrderStateMachine::class)->log($order, 'payment_status', 'signed with priv-0987654321zz', ['signature' => 'abc', 'reference' => 'T1']);

        $raw = $log->fresh();
        $this->assertSame(Redactor::MASK, $raw->payload['signature']);
        $this->assertSame('T1', $raw->payload['reference']);
        $this->assertStringNotContainsString('priv-0987654321zz', $raw->message);
    }

    public function test_test_connection_message_hides_the_credentials_just_saved(): void
    {
        $i = Integration::create(['type' => 'distributor', 'provider' => 'vcgamers', 'credentials' => ['secret_key' => 'brand-new-secret-99'], 'last_test_message' => 'URL ?key=brand-new-secret-99 refused']);

        $this->assertSame('URL ?key='.Redactor::MASK.' refused', $i->fresh()->last_test_message);
    }

    public function test_admin_changes_and_logins_are_recorded_without_passwords(): void
    {
        $owner = $this->user();

        $this->post('/admin/login', ['email' => 'owner@x.test', 'password' => 'wrong-password'])->assertSessionHasErrors();
        $this->post('/admin/login', ['email' => 'owner@x.test', 'password' => 'secret-pass-123'])->assertRedirect();
        $this->post('/admin/users', ['name' => 'Staf', 'email' => 'staf@x.test', 'password' => 'another-pass-123', 'role' => 'staff']);

        $this->assertSame(['login_failed', 'login', 'admin.users.store'], AdminActivity::orderBy('id')->pluck('action')->all());
        $create = AdminActivity::where('action', 'admin.users.store')->first();
        $this->assertSame($owner->id, $create->user_id);
        $this->assertSame('staf@x.test', $create->details['input']['email']);
        $this->assertSame(Redactor::MASK, $create->details['input']['password']);
        $this->assertStringNotContainsString('wrong-password', AdminActivity::all()->toJson());

        $this->get('/admin/activity')->assertOk()->assertSee('admin.users.store')->assertSee('Login gagal');
    }

    public function test_only_the_owner_reads_the_activity_log(): void
    {
        $this->actingAs($this->user('admin'))->get('/admin/activity')->assertForbidden();
    }

    public function test_each_rate_limit_counts_on_its_own(): void
    {
        $this->user();

        // Browsing (search) must not use up the login allowance, as one shared counter did.
        for ($i = 0; $i < 10; $i++) {
            $this->get('/cari-game?q=ml')->assertOk();
        }
        $this->post('/admin/login', ['email' => 'owner@x.test', 'password' => 'secret-pass-123'])->assertRedirect();

        auth('web')->logout();
        for ($i = 0; $i < 6; $i++) {
            $this->post('/admin/login', ['email' => 'owner@x.test', 'password' => 'wrong-'.$i]);
        }
        $this->post('/admin/login', ['email' => 'owner@x.test', 'password' => 'secret-pass-123'])->assertStatus(429);
    }
}
