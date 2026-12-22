<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('Masuk ke Admin');
    }

    public function test_owner_can_log_in_and_see_dashboard(): void
    {
        User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'secret-pass', 'role' => 'owner']);

        $this->post('/admin/login', ['email' => 'owner@example.test', 'password' => 'secret-pass'])
            ->assertRedirect('/admin');

        $this->get('/admin')->assertOk()->assertSee('Omzet harian');
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        User::create(['name' => 'Staff', 'email' => 'staff@example.test', 'password' => 'secret-pass', 'is_active' => false]);

        $this->post('/admin/login', ['email' => 'staff@example.test', 'password' => 'secret-pass'])
            ->assertSessionHasErrors('email');
        $this->assertGuest('web');
    }
}
