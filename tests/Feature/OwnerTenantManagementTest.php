<?php

namespace Tests\Feature;

use App\Models\TenantProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class OwnerTenantManagementTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
    }

    private function createAvailableRoom(string $number = '105'): int
    {
        $typeId = DB::table('room_types')->insertGetId(['name' => 'Standar', 'price_monthly' => 500000]);

        return DB::table('rooms')->insertGetId([
            'room_type_id' => $typeId,
            'number' => $number,
            'floor' => 1,
            'status' => 'available',
            'is_active' => true,
        ]);
    }

    public function test_owner_can_create_tenant_with_initial_contract_and_one_time_temporary_password(): void
    {
        $owner = $this->owner();
        $roomId = $this->createAvailableRoom('105');

        $response = $this->actingAs($owner)->post('/pemilik/penyewa', [
            'name' => 'Raka Pratama',
            'email' => 'raka@rumahijo.local',
            'phone' => '081234567890',
            'room_id' => $roomId,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'due_day' => 5,
            'monthly_price' => 500000,
            'deposit_amount' => 100000,
        ]);

        $tenant = User::where('email', 'raka@rumahijo.local')->firstOrFail();
        $response->assertRedirect('/pemilik/penyewa/'.$tenant->id);
        $response->assertSessionHas('temporary_password.password');

        $this->assertTrue($tenant->must_change_password);
        $this->assertSame('occupied', DB::table('rooms')->where('id', $roomId)->value('status'));
        $this->assertDatabaseHas('tenancies', ['user_id' => $tenant->id, 'room_id' => $roomId, 'status' => 'active']);
    }

    public function test_owner_can_complete_biodata_and_upload_private_ktp_without_logging_nik(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);

        $this->actingAs($owner)->put('/pemilik/penyewa/'.$tenant->id.'/biodata', [
            'full_name' => 'Sinta Maharani',
            'gender' => 'female',
            'birth_place' => 'Palembang',
            'birth_date' => '2002-03-19',
            'nik' => '1671011903020004',
            'phone' => '081299887766',
            'occupation' => 'Mahasiswi',
            'institution' => 'Unsri',
            'origin_address' => 'Jl. Sudirman No. 12, Palembang',
            'emergency_name' => 'Budi Santoso',
            'emergency_relation' => 'Ayah',
            'emergency_phone' => '081355667788',
        ])->assertRedirect();

        $this->actingAs($owner)->post('/pemilik/penyewa/'.$tenant->id.'/ktp', [
            'ktp' => UploadedFile::fake()->image('ktp-sinta.png', 600, 400),
        ])->assertRedirect();

        $profile = TenantProfile::where('user_id', $tenant->id)->firstOrFail();
        $this->assertSame('1671011903020004', $profile->nik);
        $this->assertNotSame('1671011903020004', $profile->getRawOriginal('nik'));
        $this->assertSame(100, $profile->completion($tenant->fresh()));
        $this->assertNotNull($profile->completed_at);

        // Editing without re-entering NIK keeps the existing encrypted NIK intact
        $this->actingAs($owner)->put('/pemilik/penyewa/'.$tenant->id.'/biodata', [
            'full_name' => 'Sinta Maharani Putri',
            'gender' => 'female',
            'birth_place' => 'Palembang',
            'birth_date' => '2002-03-19',
            'nik' => '',
            'phone' => '081299887766',
            'occupation' => 'Karyawan',
            'institution' => 'PT Maju',
            'origin_address' => 'Jl. Sudirman No. 12, Palembang',
            'emergency_name' => 'Budi Santoso',
            'emergency_relation' => 'Ayah',
            'emergency_phone' => '081355667788',
        ])->assertRedirect();

        $this->assertSame('1671011903020004', $profile->fresh()->nik);
        $this->assertSame('Sinta Maharani Putri', $tenant->fresh()->name);

        $signedUrl = URL::temporarySignedRoute('owner.ktp', now()->addMinutes(10), ['profile' => $profile->id]);
        $this->actingAs($owner)->get($signedUrl)->assertOk();
        $this->actingAs($tenant)->get($signedUrl)->assertForbidden();

        $allLogs = DB::table('audit_logs')->pluck('changed_fields')->implode(' ');
        $this->assertStringNotContainsString('1671011903020004', $allLogs);
    }

    public function test_ending_contract_releases_room_and_reset_password_forces_password_change(): void
    {
        $owner = $this->owner();
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);
        $roomId = $this->createAvailableRoom('109');

        $this->actingAs($owner)->post('/pemilik/penyewa/'.$tenant->id.'/kontrak', [
            'room_id' => $roomId,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'due_day' => 5,
            'monthly_price' => 500000,
            'deposit_amount' => 0,
            'status' => 'active',
        ])->assertRedirect();

        $tenancyId = (int) DB::table('tenancies')->where('user_id', $tenant->id)->value('id');
        $this->assertSame('occupied', DB::table('rooms')->where('id', $roomId)->value('status'));

        $this->actingAs($owner)->patch('/pemilik/kontrak/'.$tenancyId, [
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'due_day' => 5,
            'monthly_price' => 500000,
            'deposit_amount' => 0,
            'status' => 'ended',
        ])->assertRedirect();

        $this->assertSame('available', DB::table('rooms')->where('id', $roomId)->value('status'));

        $this->actingAs($owner)->post('/pemilik/penyewa/'.$tenant->id.'/reset-password')
            ->assertRedirect()
            ->assertSessionHas('temporary_password.password');

        $this->assertTrue($tenant->fresh()->must_change_password);
        $this->actingAs($tenant->fresh())->get('/penyewa/dashboard')->assertRedirect('/penyewa/pengaturan');
    }

    public function test_updating_tenancy_cannot_activate_a_second_active_contract_for_same_tenant(): void
    {
        $owner = $this->owner();
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);
        $roomA = $this->createAvailableRoom('108');
        $roomB = $this->createAvailableRoom('109');

        $this->actingAs($owner)->post('/pemilik/penyewa/'.$tenant->id.'/kontrak', [
            'room_id' => $roomA,
            'start_date' => '2026-11-01',
            'end_date' => '2026-11-30',
            'due_day' => 5,
            'monthly_price' => 650000,
            'deposit_amount' => 0,
            'status' => 'active',
        ])->assertRedirect();

        $this->actingAs($owner)->post('/pemilik/penyewa/'.$tenant->id.'/kontrak', [
            'room_id' => $roomB,
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'due_day' => 5,
            'monthly_price' => 750000,
            'deposit_amount' => 0,
            'status' => 'pending',
        ])->assertRedirect();

        $pendingTenancyId = (int) DB::table('tenancies')->where('room_id', $roomB)->value('id');

        $this->actingAs($owner)->patch('/pemilik/kontrak/'.$pendingTenancyId, [
            'start_date' => '2026-12-01',
            'end_date' => '2026-12-31',
            'due_day' => 5,
            'monthly_price' => 750000,
            'deposit_amount' => 0,
            'status' => 'active',
        ])->assertSessionHasErrors('status');

        $this->assertSame('pending', DB::table('tenancies')->where('id', $pendingTenancyId)->value('status'));
        $this->assertSame('available', DB::table('rooms')->where('id', $roomB)->value('status'));
    }
}
