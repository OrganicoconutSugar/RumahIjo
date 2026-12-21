<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PortalActivity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_owner_sees_only_active_rooms_by_floor_and_the_three_oldest_overdue_bills(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
        $tenant = User::factory()->create(['role' => 'tenant']);
        $type = DB::table('room_types')->insertGetId(['name' => 'Standar', 'price_monthly' => 700000]);
        $roomId = DB::table('rooms')->insertGetId(['room_type_id' => $type, 'number' => '201', 'floor' => 2, 'status' => 'occupied']);
        DB::table('rooms')->insert([
            ['room_type_id' => $type, 'number' => '102', 'floor' => 1, 'status' => 'maintenance', 'is_active' => true],
            ['room_type_id' => $type, 'number' => '101', 'floor' => 1, 'status' => 'available', 'is_active' => true],
            ['room_type_id' => $type, 'number' => '103', 'floor' => 1, 'status' => 'available', 'is_active' => false],
        ]);
        $tenancy = DB::table('tenancies')->insertGetId([
            'user_id' => $tenant->id, 'room_id' => $roomId, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31',
            'due_day' => 5, 'monthly_price' => 700000, 'deposit_amount' => 0, 'status' => 'active',
        ]);
        foreach (['05' => 'overdue', '01' => 'paid', '02' => 'overdue', '03' => 'overdue', '04' => 'overdue'] as $month => $status) {
            DB::table('invoices')->insert([
                'tenancy_id' => $tenancy, 'number' => "INV-{$month}", 'type' => 'rent', 'status' => $status,
                'period_start' => "2026-{$month}-01", 'period_end' => "2026-{$month}-28",
                'due_date' => "2026-{$month}-05", 'amount' => 700000,
            ]);
        }

        $response = $this->actingAs($owner)->get('/pemilik/dashboard');

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->where('rooms', [
                ['number' => '101', 'floor' => 1, 'status' => 'available'],
                ['number' => '102', 'floor' => 1, 'status' => 'maintenance'],
                ['number' => '201', 'floor' => 2, 'status' => 'occupied'],
            ])
            ->where('metrics.rooms_total', 3)
            ->where('metrics.rooms_occupied', 1)
            ->where('metrics.rooms_available', 1)
            ->where('metrics.rooms_maintenance', 1)
            ->where('metrics.overdue_count', 4)
            ->has('overdueInvoices', 3)
            ->where('overdueInvoices.0.room_number', '201')
            ->where('overdueInvoices.0.due_date', '2026-02-05')
            ->where('overdueInvoices.2.due_date', '2026-04-05')
        );
    }

    public function test_activity_preview_only_includes_the_five_latest_events_and_omits_change_details(): void
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
        foreach (range(1, 5) as $roomId) {
            PortalActivity::audit($owner->id, 'room.updated', 'room', $roomId, ['status']);
        }
        PortalActivity::audit(null, 'billing.reminders_run_manually', 'setting', 1, ['remind']);

        $response = $this->actingAs($owner)->get('/pemilik/dashboard');

        $response->assertOk()->assertInertia(fn ($page) => $page
            ->has('recentAudits', 5)
            ->where('recentAudits.0.action', 'billing.reminders_run_manually')
            ->where('recentAudits.0.actor_name', null)
            ->where('recentAudits.1.actor_name', $owner->name)
            ->missing('recentAudits.1.changed_fields')
        );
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
