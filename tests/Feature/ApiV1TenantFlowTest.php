<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiV1TenantFlowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Invoice}
     */
    private function seedTenantWithInvoice(string $roomNumber = '101'): array
    {
        $tenant = User::factory()->create([
            'role' => 'tenant',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $typeId = DB::table('room_types')->insertGetId([
            'name' => 'Standar',
            'price_monthly' => 650000,
            'facilities' => json_encode(['WiFi', 'Kamar mandi dalam']),
        ]);

        $roomId = DB::table('rooms')->insertGetId([
            'room_type_id' => $typeId,
            'number' => $roomNumber,
            'floor' => 1,
            'status' => 'occupied',
            'is_active' => true,
        ]);

        $tenancyId = DB::table('tenancies')->insertGetId([
            'user_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => '2026-10-01',
            'end_date' => '2027-09-30',
            'due_day' => 5,
            'monthly_price' => 650000,
            'deposit_amount' => 0,
            'status' => 'active',
        ]);

        $invoice = Invoice::create([
            'tenancy_id' => $tenancyId,
            'number' => 'RIJ-'.$roomNumber.'-SEWA-2026-12',
            'type' => 'rent',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => '2026-12-31',
            'amount' => 650000,
            'rent_amount' => 650000,
            'water_amount' => 0,
            'electricity_amount' => 0,
            'late_fee_amount' => 0,
            'status' => 'unpaid',
        ]);

        return [$tenant, $invoice];
    }

    public function test_tenant_can_view_dashboard_invoices_and_submit_payment_proof(): void
    {
        Storage::fake('local');
        Notification::fake();

        [$tenant, $invoice] = $this->seedTenantWithInvoice('101');
        [$otherTenant, $otherInvoice] = $this->seedTenantWithInvoice('102');

        Sanctum::actingAs($tenant);

        $this->getJson('/api/v1/tenant/dashboard')
            ->assertOk()
            ->assertJsonPath('data.tenancy.room.number', '101')
            ->assertJsonPath('data.billing_summary.outstanding_total', 650000);

        $this->getJson('/api/v1/tenant/invoices')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.number', $invoice->number);

        $this->getJson('/api/v1/tenant/invoices/'.$invoice->id)
            ->assertOk()
            ->assertJsonPath('data.invoice.id', $invoice->id);

        // Cross-tenant isolation check (policy intentionally denies as 404 to avoid ID enumeration)
        $this->getJson('/api/v1/tenant/invoices/'.$otherInvoice->id)->assertNotFound();

        // Submit QRIS proof
        $proof = UploadedFile::fake()->create('bukti.jpg', 120, 'image/jpeg');
        $this->postJson('/api/v1/tenant/invoices/'.$invoice->id.'/payments', ['proof' => $proof])
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.has_proof', true)
            ->assertJsonMissingPath('data.proof_path');

        $this->assertSame('pending', $invoice->fresh()->status);

        // Duplicate submission while pending is rejected
        $proof2 = UploadedFile::fake()->create('bukti2.jpg', 120, 'image/jpeg');
        $this->postJson('/api/v1/tenant/invoices/'.$invoice->id.'/payments', ['proof' => $proof2])
            ->assertStatus(422);

        $this->assertNotNull($otherTenant->id);
    }

    public function test_tenant_can_manage_tickets_and_calendar_events_with_isolation(): void
    {
        Storage::fake('local');
        Notification::fake();

        [$tenant] = $this->seedTenantWithInvoice('103');
        [$otherTenant] = $this->seedTenantWithInvoice('104');

        $otherTicket = Ticket::create([
            'user_id' => $otherTenant->id,
            'subject' => 'Tiket orang lain',
            'category' => 'Fasilitas',
            'priority' => 'normal',
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        Sanctum::actingAs($tenant);

        // Ticket create, show, reply
        $createdTicket = $this->postJson('/api/v1/tenant/tickets', [
            'subject' => 'Lampu kamar redup',
            'category' => 'Fasilitas',
            'priority' => 'normal',
            'body' => 'Lampu kamar 103 mulai redup sejak semalam.',
        ]);

        $createdTicket->assertCreated()->assertJsonPath('data.subject', 'Lampu kamar redup');
        $ticketId = (int) $createdTicket->json('data.id');

        $this->getJson('/api/v1/tenant/tickets/'.$ticketId)
            ->assertOk()
            ->assertJsonCount(1, 'data.messages');

        $this->postJson('/api/v1/tenant/tickets/'.$ticketId.'/messages', [
            'body' => 'Mohon dicek besok pagi ya Pak.',
        ])->assertCreated();

        $this->getJson('/api/v1/tenant/tickets/'.$otherTicket->id)->assertNotFound();

        // Calendar events CRUD
        $createdEvent = $this->postJson('/api/v1/tenant/events', [
            'title' => 'Bayar sewa kost',
            'category' => 'personal',
            'starts_at' => '2026-12-20T09:00',
            'ends_at' => '2026-12-20T10:00',
            'location' => 'Kamar 103',
            'notes' => 'Siapkan QRIS',
            'status' => 'planned',
        ]);

        $createdEvent->assertCreated()->assertJsonPath('data.title', 'Bayar sewa kost');
        $eventId = (int) $createdEvent->json('data.id');

        $this->getJson('/api/v1/tenant/events')->assertOk()->assertJsonCount(1, 'data');

        $this->putJson('/api/v1/tenant/events/'.$eventId, [
            'title' => 'Bayar sewa kost selesai',
            'category' => 'personal',
            'starts_at' => '2026-12-20T09:00',
            'ends_at' => '2026-12-20T10:00',
            'status' => 'completed',
        ])->assertOk()->assertJsonPath('data.status', 'completed');

        $this->deleteJson('/api/v1/tenant/events/'.$eventId)->assertOk();
        $this->getJson('/api/v1/tenant/events')->assertOk()->assertJsonCount(0, 'data');
    }
}
