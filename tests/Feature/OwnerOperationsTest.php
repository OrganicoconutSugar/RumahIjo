<?php

namespace Tests\Feature;

use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
    }

    public function test_owner_can_update_room_prices_and_availability_synced_to_public_api(): void
    {
        $owner = $this->owner();
        $typeId = DB::table('room_types')->insertGetId(['name' => 'Standar', 'price_monthly' => 500000]);
        $roomId = DB::table('rooms')->insertGetId(['room_type_id' => $typeId, 'number' => '105', 'floor' => 1, 'status' => 'available', 'is_active' => true]);

        $this->actingAs($owner)->patch('/pemilik/tipe-kamar/'.$typeId, [
            'price_monthly' => 550000,
            'description' => 'Kosongan rapi',
            'facilities' => ['WiFi', 'Kamar mandi dalam'],
        ])->assertRedirect();

        $this->assertSame(550000, (int) DB::table('room_types')->where('id', $typeId)->value('price_monthly'));

        $this->get('/')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('roomTypes.0.price_monthly', 550000));

        $this->actingAs($owner)->patch('/pemilik/kamar/'.$roomId, [
            'room_type_id' => $typeId,
            'status' => 'maintenance',
            'notes' => 'Pengecatan ulang',
        ])->assertRedirect();

        $this->getJson('/api/kamar/ketersediaan')
            ->assertOk()
            ->assertExactJson([['number' => '105', 'status' => 'maintenance']]);
    }

    public function test_owner_can_reply_with_attachment_and_update_ticket_status_with_notification(): void
    {
        Storage::fake('local');
        $owner = $this->owner();
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);

        $ticket = Ticket::create([
            'user_id' => $tenant->id,
            'subject' => 'Izin pasang rak dinding',
            'category' => 'Fasilitas',
            'priority' => 'normal',
            'status' => 'open',
            'last_message_at' => now(),
        ]);
        TicketMessage::create(['ticket_id' => $ticket->id, 'sender_id' => $tenant->id, 'body' => 'Mohon izin pasang rak.']);

        $this->actingAs($owner)->post('/pemilik/tiket/'.$ticket->id.'/pesan', [
            'body' => 'Silakan dipasang di sisi dekat meja.',
            'attachments' => [UploadedFile::fake()->image('panduan.jpg')],
        ])->assertRedirect();

        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $tenant->id)->count());

        $this->actingAs($owner)->patch('/pemilik/tiket/'.$ticket->id.'/status', [
            'status' => 'approved',
        ])->assertRedirect();

        $this->assertSame('approved', $ticket->fresh()->status);
        $this->assertSame(2, DB::table('notifications')->where('notifiable_id', $tenant->id)->count());
    }

    public function test_owner_can_publish_and_delete_announcements_and_view_audit_logs(): void
    {
        $owner = $this->owner();
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);

        $this->actingAs($owner)->post('/pemilik/pengumuman', [
            'title' => 'Perbaikan Pompa Air',
            'body' => 'Sabtu pagi air dimatikan sementara 1 jam.',
        ])->assertRedirect();

        $announcementId = (int) DB::table('announcements')->where('title', 'Perbaikan Pompa Air')->value('id');
        $this->assertGreaterThan(0, $announcementId);

        $this->actingAs($tenant)->get('/penyewa/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('announcements.0.title', 'Perbaikan Pompa Air'));

        $this->actingAs($owner)->get('/pemilik/audit?filter=announcement')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('Owner/Audit')->has('logs', 1));

        $this->actingAs($owner)->delete('/pemilik/pengumuman/'.$announcementId)->assertRedirect();
        $this->assertDatabaseMissing('announcements', ['id' => $announcementId]);
    }

    public function test_owner_dashboard_and_billing_render_pending_payments_with_submitted_at(): void
    {
        $owner = $this->owner();
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);
        $typeId = DB::table('room_types')->insertGetId(['name' => 'Kosongan', 'price_monthly' => 650000]);
        $roomId = DB::table('rooms')->insertGetId(['room_type_id' => $typeId, 'number' => '108', 'floor' => 2, 'status' => 'occupied', 'is_active' => true]);
        $tenancyId = DB::table('tenancies')->insertGetId([
            'user_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => now()->subMonth()->toDateString(),
            'end_date' => now()->addMonths(11)->toDateString(),
            'monthly_price' => 650000,
            'due_day' => 5,
            'status' => 'active',
        ]);
        $invoiceId = DB::table('invoices')->insertGetId([
            'tenancy_id' => $tenancyId,
            'number' => 'RIJ-108-SEWA-2026-11',
            'type' => 'rent',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'due_date' => '2026-11-05',
            'amount' => 650000,
            'rent_amount' => 650000,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('payments')->insert([
            'invoice_id' => $invoiceId,
            'gateway' => 'qris_static',
            'order_id' => 'RIJ-PENDING-108',
            'gross_amount' => 650000,
            'payment_type' => 'qris',
            'status' => 'pending',
            'proof_path' => 'payment-proofs/sample.png',
            'submitted_at' => now()->subHour(),
            'created_at' => now()->subHour(),
            'updated_at' => now()->subHour(),
        ]);

        $this->actingAs($owner)->get('/pemilik/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Owner/Dashboard')
                ->has('pendingPayments', 1)
                ->where('pendingPayments.0.room_number', '108')
            );

        $this->actingAs($owner)->get('/pemilik/pembayaran')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Owner/Billing')
                ->has('pendingPayments', 1)
                ->where('pendingPayments.0.order_id', 'RIJ-PENDING-108')
            );
    }
}
