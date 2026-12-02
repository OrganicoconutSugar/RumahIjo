<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class OwnerDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_active_owner_can_open_the_dashboard(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true, 'must_change_password' => false]);

        $this->actingAs($owner)
            ->get('/pemilik/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Owner/Dashboard'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/pemilik/dashboard')->assertRedirect('/login');
    }

    public function test_tenant_is_forbidden_with_403(): void
    {
        $tenant = User::factory()->create(['role' => 'tenant']);

        $this->actingAs($tenant)->get('/pemilik/dashboard')->assertForbidden();
    }

    public function test_inactive_owner_is_forbidden_with_403(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => false]);

        $this->actingAs($owner)->get('/pemilik/dashboard')->assertForbidden();
    }

    public function test_owner_with_initial_password_must_change_it_before_opening_other_menus(): void
    {
        $owner = User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
            'must_change_password' => true,
            'password' => Hash::make('Awal12345'),
        ]);

        $this->actingAs($owner)->get('/pemilik/dashboard')->assertRedirect('/pemilik/pengaturan');
        $this->actingAs($owner)->get('/pemilik/pengaturan')->assertOk();

        $this->actingAs($owner)->put('/pemilik/pengaturan/password', [
            'current_password' => 'Awal12345',
            'password' => 'BaruAman99',
            'password_confirmation' => 'BaruAman99',
        ])->assertRedirect();

        $this->assertFalse($owner->fresh()->must_change_password);
        $this->actingAs($owner->fresh())->get('/pemilik/dashboard')->assertOk();
    }
}
