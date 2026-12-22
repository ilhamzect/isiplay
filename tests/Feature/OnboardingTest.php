<?php

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Integration;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OnboardingTest extends TestCase
{
    use RefreshDatabase;

    private function login(string $role = 'owner'): void
    {
        $this->actingAs(User::create(['name' => 'Owner', 'email' => $role.'@x.test', 'password' => 'secret-pass-123', 'role' => $role]));
    }

    public function test_a_new_store_sees_the_checklist_and_it_ticks_itself_off(): void
    {
        $this->login();
        Integration::create(['type' => 'distributor', 'provider' => 'manual', 'is_active' => true]); // created by the installer

        $this->get('/admin')->assertOk()->assertSee('Mulai jualan')->assertSee('0 dari 7 langkah');

        Integration::create(['type' => 'distributor', 'provider' => 'digiflazz', 'is_active' => true]);
        Integration::create(['type' => 'payment', 'provider' => 'midtrans', 'is_active' => true]);
        Integration::create(['type' => 'notification', 'provider' => 'fonnte', 'is_active' => true]);
        Game::create(['name' => 'Mobile Legends', 'slug' => 'mobile-legends', 'input_fields' => config('isiplay.input_presets.default')]);

        $this->get('/admin')->assertSee('4 dari 7 langkah');
    }

    public function test_the_checklist_can_be_hidden_and_staff_never_see_it(): void
    {
        $this->login();
        $this->post('/admin/onboarding/hide')->assertRedirect();
        $this->assertTrue(app(Settings::class)->get('admin.onboarding_hidden'));
        $this->get('/admin')->assertDontSee('Mulai jualan');

        app(Settings::class)->forget('admin.onboarding_hidden');
        $this->login('staff');
        $this->get('/admin')->assertOk()->assertDontSee('Mulai jualan');
        $this->post('/admin/onboarding/hide')->assertForbidden();
    }
}
