<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnerBillingTest extends TestCase
{
    use RefreshDatabase;

    private function setupOwnerAndTenancy(): array
    {
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);
        $typeId = DB::table('room_types')->insertGetId(['name' => 'Deluxe', 'price_monthly' => 700000]);
        $roomId = DB::table('rooms')->insertGetId(['room_type_id' => $typeId, 'number' => '102', 'floor' => 1, 'status' => 'occupied', 'is_active' => true]);
        $tenancyId = DB::table('tenancies')->insertGetId([
            'user_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'due_day' => 5,
            'monthly_price' => 30000,
            'deposit_amount' => 0,
            'status' => 'active',
        ]);

        return [$owner, $tenant, $tenancyId];
    }

    public function test_owner_can_create_correct_and_cancel_invoices_with_late_fees(): void
    {
        [$owner, $tenant, $tenancyId] = $this->setupOwnerAndTenancy();

        $this->actingAs($owner)->post('/pemilik/tagihan', [
            'tenancy_id' => $tenancyId,
            'type' => 'water',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'due_date' => '2026-01-05',
            'water_amount' => 10000,
            'water_usage_m3' => 2.5,
            'late_fee_amount' => 5000,
        ])->assertRedirect();

        $invoice = Invoice::firstOrFail();
        $this->assertSame(15000, $invoice->amount);
        $this->assertSame(5000, $invoice->late_fee_amount);
        $this->assertSame('overdue', $invoice->status);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $tenant->id]);

        // Duplicate type + period_start is rejected cleanly
        $this->actingAs($owner)->post('/pemilik/tagihan', [
            'tenancy_id' => $tenancyId,
            'type' => 'water',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'due_date' => '2026-01-05',
            'water_amount' => 12000,
        ])->assertSessionHasErrors('period_start');

        // Correct invoice breakdown
        $this->actingAs($owner)->patch('/pemilik/tagihan/'.$invoice->id, [
            'action' => 'update',
            'due_date' => now()->addDays(7)->toDateString(),
            'water_amount' => 12000,
            'water_usage_m3' => 3.0,
            'late_fee_amount' => 0,
        ])->assertRedirect();

        $this->assertSame(12000, $invoice->fresh()->amount);
        $this->assertSame('unpaid', $invoice->fresh()->status);

        // Cancel invoice
        $this->actingAs($owner)->patch('/pemilik/tagihan/'.$invoice->id, ['action' => 'cancel'])->assertRedirect();
        $this->assertSame('cancelled', $invoice->fresh()->status);
    }

    public function test_owner_can_approve_and_reject_batch_qris_payments_and_locked_invoices_cannot_be_edited(): void
    {
        Storage::fake('local');
        [$owner, $tenant, $tenancyId] = $this->setupOwnerAndTenancy();

        $water = Invoice::create([
            'tenancy_id' => $tenancyId,
            'number' => 'RIJ-102-AIR-01',
            'type' => 'water',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'amount' => 15000,
            'rent_amount' => 0,
            'water_amount' => 10000,
            'late_fee_amount' => 5000,
            'due_date' => '2026-01-05',
            'status' => 'overdue',
        ]);
        $rent = Invoice::create([
            'tenancy_id' => $tenancyId,
            'number' => 'RIJ-102-SEWA-01',
            'type' => 'rent',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'amount' => 35000,
            'rent_amount' => 30000,
            'late_fee_amount' => 5000,
            'due_date' => '2026-01-05',
            'status' => 'overdue',
        ]);

        $this->actingAs($tenant)->post('/penyewa/pembayaran/gabungan/bukti', [
            'invoice_ids' => [$water->id, $rent->id],
            'proof' => UploadedFile::fake()->image('bukti.png'),
        ])->assertRedirect('/penyewa/pembayaran');

        $payment = Payment::firstOrFail();

        // Owner cannot edit or cancel an invoice locked inside a pending batch payment
        $this->actingAs($owner)->patch('/pemilik/tagihan/'.$water->id, ['action' => 'cancel'])
            ->assertSessionHasErrors('invoice');

        // Reject without reason fails validation
        $this->actingAs($owner)->post('/pemilik/pembayaran/'.$payment->id.'/verifikasi', [
            'decision' => 'reject',
            'note' => '',
        ])->assertSessionHasErrors('note');

        // Approve settles both invoices and records owner actor_id in audit_logs
        $this->actingAs($owner)->post('/pemilik/pembayaran/'.$payment->id.'/verifikasi', [
            'decision' => 'approve',
            'note' => 'Mutasi Rp50.000 sesuai',
        ])->assertRedirect();

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $water->fresh()->status);
        $this->assertSame('paid', $rent->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'actor_id' => $owner->id,
            'action' => 'payment.approved',
            'subject_id' => $payment->id,
        ]);
    }

    public function test_owner_can_clear_optional_utility_usage_when_correcting_invoice(): void
    {
        [$owner, , $tenancyId] = $this->setupOwnerAndTenancy();
        $invoice = Invoice::create([
            'tenancy_id' => $tenancyId,
            'number' => 'RIJ-102-SEWA-2026-12',
            'type' => 'rent',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => '2026-12-05',
            'amount' => 730000,
            'rent_amount' => 700000,
            'water_amount' => 30000,
            'water_usage_m3' => 4.5,
            'electricity_amount' => 0,
            'late_fee_amount' => 0,
            'status' => 'unpaid',
        ]);

        $this->actingAs($owner)->patch('/pemilik/tagihan/'.$invoice->id, [
            'action' => 'update',
            'due_date' => '2026-12-10',
            'rent_amount' => 700000,
            'water_amount' => 0,
            'water_usage_m3' => '',
            'electricity_amount' => 0,
            'electricity_usage_kwh' => '',
            'late_fee_amount' => 0,
        ])->assertRedirect();

        $fresh = $invoice->fresh();
        $this->assertSame(700000, (int) $fresh->amount);
        $this->assertNull($fresh->water_usage_m3);
    }
}
