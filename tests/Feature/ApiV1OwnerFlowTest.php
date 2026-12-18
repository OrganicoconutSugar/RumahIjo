<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\TenantProfile;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiV1OwnerFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createOwner(): User
    {
        return User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    public function test_owner_can_manage_rooms_tenants_billing_tickets_and_announcements_via_api(): void
    {
        Notification::fake();

        $owner = $this->createOwner();
        $tenant = User::factory()->create([
            'name' => 'Wilda Simbolon',
            'role' => 'tenant',
            'is_active' => true,
        ]);

        TenantProfile::create([
            'user_id' => $tenant->id,
            'full_name' => 'Wilda Simbolon',
            'nik' => '1671045405010002',
            'occupation' => 'Mahasiswi',
        ]);

        $typeId = DB::table('room_types')->insertGetId([
            'name' => 'Standar',
            'price_monthly' => 650000,
            'facilities' => json_encode(['WiFi']),
        ]);

        $occupiedRoomId = DB::table('rooms')->insertGetId([
            'room_type_id' => $typeId,
            'number' => '101',
            'floor' => 1,
            'status' => 'occupied',
            'is_active' => true,
        ]);

        $freeRoomId = DB::table('rooms')->insertGetId([
            'room_type_id' => $typeId,
            'number' => '105',
            'floor' => 1,
            'status' => 'available',
            'is_active' => true,
        ]);

        $tenancyId = DB::table('tenancies')->insertGetId([
            'user_id' => $tenant->id,
            'room_id' => $occupiedRoomId,
            'start_date' => '2026-10-01',
            'end_date' => '2027-09-30',
            'due_day' => 5,
            'monthly_price' => 650000,
            'deposit_amount' => 0,
            'status' => 'active',
        ]);

        Sanctum::actingAs($owner);

        // 1. Dashboard & Rooms
        $this->getJson('/api/v1/owner/dashboard')
            ->assertOk()
            ->assertJsonPath('data.metrics.rooms_total', 2)
            ->assertJsonPath('data.metrics.rooms_occupied', 1)
            ->assertJsonPath('data.metrics.rooms_available', 1);

        $this->getJson('/api/v1/owner/rooms')->assertOk()->assertJsonCount(2, 'data');

        // Cannot set occupied room with active tenancy to available
        $this->patchJson('/api/v1/owner/rooms/'.$occupiedRoomId, [
            'room_type_id' => $typeId,
            'status' => 'available',
        ])->assertStatus(422);

        $this->patchJson('/api/v1/owner/rooms/'.$freeRoomId, [
            'room_type_id' => $typeId,
            'status' => 'maintenance',
            'notes' => 'Cat ulang dinding',
        ])->assertOk()->assertJsonPath('data.status', 'maintenance');

        $this->patchJson('/api/v1/owner/room-types/'.$typeId, [
            'price_monthly' => 700000,
            'description' => 'Kamar standar terbaru',
            'facilities' => ['WiFi', 'Kamar mandi dalam'],
        ])->assertOk()->assertJsonPath('data.price_monthly', 700000);

        // 2. Tenants (NIK must be masked, never raw)
        $this->getJson('/api/v1/owner/tenants')->assertOk()->assertJsonCount(1, 'data');

        $this->getJson('/api/v1/owner/tenants/'.$tenant->id)
            ->assertOk()
            ->assertJsonPath('data.profile.nik_masked', '1671********0002')
            ->assertJsonMissingPath('data.profile.nik');

        $this->postJson('/api/v1/owner/tenants', [
            'name' => 'Penghuni Baru',
            'email' => 'baru@rumahijo.local',
            'phone' => '081234567890',
            'password' => 'Password#2026',
        ])->assertCreated()->assertJsonPath('data.role', 'tenant');

        // 3. Billing: Create Invoice & Verify Payment
        $invoiceResp = $this->postJson('/api/v1/owner/invoices', [
            'tenancy_id' => $tenancyId,
            'type' => 'rent',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => '2026-12-31',
            'rent_amount' => 650000,
            'water_amount' => 30000,
        ]);

        $invoiceResp->assertCreated()->assertJsonPath('data.amount', 680000);
        $invoiceId = (int) $invoiceResp->json('data.id');

        $payment = Payment::create([
            'invoice_id' => $invoiceId,
            'gateway' => 'qris_manual',
            'order_id' => 'QRIS-TEST-001',
            'gross_amount' => 680000,
            'status' => 'pending',
            'payment_type' => 'qris',
            'submitted_at' => now(),
        ]);
        $payment->invoices()->attach($invoiceId, ['amount' => 680000]);

        $this->getJson('/api/v1/owner/billing')->assertOk()->assertJsonCount(1, 'data.pending_payments');

        $this->postJson('/api/v1/owner/payments/'.$payment->id.'/verify', [
            'decision' => 'approve',
            'note' => 'Dana cocok di mutasi',
        ])->assertOk()->assertJsonPath('data.status', 'paid');

        $this->assertSame('paid', Invoice::findOrFail($invoiceId)->status);

        // 4. Tickets
        $ticket = Ticket::create([
            'user_id' => $tenant->id,
            'subject' => 'Keran kamar mandi bocor',
            'category' => 'Fasilitas',
            'priority' => 'tinggi',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $this->getJson('/api/v1/owner/tickets')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson('/api/v1/owner/tickets/'.$ticket->id.'/messages', [
            'body' => 'Tukang segera datang jam 10 pagi.',
        ])->assertCreated();

        $this->patchJson('/api/v1/owner/tickets/'.$ticket->id.'/status', [
            'status' => 'resolved',
        ])->assertOk()->assertJsonPath('data.status', 'resolved');

        // 5. Announcements
        $annResp = $this->postJson('/api/v1/owner/announcements', [
            'title' => 'Jadwal kuras tandon',
            'body' => 'Minggu pagi pukul 09.00 WIB.',
        ]);
        $annResp->assertCreated();
        $annId = (int) $annResp->json('data.id');

        $this->getJson('/api/v1/owner/announcements')->assertOk()->assertJsonCount(1, 'data');
        $this->deleteJson('/api/v1/owner/announcements/'.$annId)->assertOk();
        $this->getJson('/api/v1/owner/announcements')->assertOk()->assertJsonCount(0, 'data');
    }
}
