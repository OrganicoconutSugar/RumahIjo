<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use App\Services\DynamicQris;
use App\Services\TenantBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BatchPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const STATIC_PAYLOAD = '00020101021126580013ID.CO.BRI.WWW01189360000200701256220208701256220303UMI51440014ID.CO.QRIS.WWW0215ID10264791656500303UMI5204581453033605802ID590799Foods6009PALEMBANG61053012162070703A0163045663';

    private function createTenancy(User $user): int
    {
        $type = DB::table('room_types')->insertGetId(['name' => 'Deluxe', 'price_monthly' => 700000]);
        $room = DB::table('rooms')->insertGetId(['room_type_id' => $type, 'number' => 'B-'.random_int(100000, 999999), 'floor' => 1, 'status' => 'occupied']);

        return DB::table('tenancies')->insertGetId([
            'user_id' => $user->id,
            'room_id' => $room,
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'due_day' => 5,
            'monthly_price' => 30000,
            'deposit_amount' => 0,
            'status' => 'active',
        ]);
    }

    private function createInvoice(int $tenancyId, array $attributes = []): Invoice
    {
        return Invoice::create([
            'tenancy_id' => $tenancyId,
            'number' => 'BATCH-'.random_int(100000, 999999),
            'type' => 'rent',
            'period_start' => '2026-01-01',
            'period_end' => '2026-01-31',
            'amount' => 35000,
            'rent_amount' => 30000,
            'water_amount' => 0,
            'electricity_amount' => 0,
            'late_fee_amount' => 5000,
            'due_date' => '2026-01-05',
            'status' => 'overdue',
            ...$attributes,
        ]);
    }

    public function test_batch_checkout_embeds_combined_total_in_qris_payload(): void
    {
        config(['portal.qris_payload' => self::STATIC_PAYLOAD]);
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $tenancy = $this->createTenancy($user);
        $overdueWater = $this->createInvoice($tenancy, ['type' => 'water', 'amount' => 15000, 'rent_amount' => 0, 'water_amount' => 10000, 'late_fee_amount' => 5000]);
        $overdueRent = $this->createInvoice($tenancy, ['type' => 'rent', 'amount' => 35000, 'rent_amount' => 30000, 'late_fee_amount' => 5000]);
        $newWater = $this->createInvoice($tenancy, ['type' => 'water', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'due_date' => '2026-11-30', 'amount' => 30000, 'rent_amount' => 0, 'water_amount' => 30000, 'late_fee_amount' => 0, 'status' => 'unpaid']);
        $newRent = $this->createInvoice($tenancy, ['type' => 'rent', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'due_date' => '2026-11-30', 'amount' => 30000, 'rent_amount' => 30000, 'late_fee_amount' => 0, 'status' => 'unpaid']);

        $ids = implode(',', [$overdueWater->id, $overdueRent->id, $newWater->id, $newRent->id]);

        $this->actingAs($user)->get('/penyewa/pembayaran/gabungan?ids='.$ids)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('BatchPayment')
                ->where('totalAmount', 110000)
                ->has('invoices', 4)
                ->where('qris.payload', DynamicQris::forAmount(self::STATIC_PAYLOAD, 110000))
            );
    }

    public function test_batch_submission_creates_one_payment_and_approval_settles_all_selected_invoices(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $tenancy = $this->createTenancy($user);
        $overdueWater = $this->createInvoice($tenancy, ['type' => 'water', 'amount' => 15000, 'rent_amount' => 0, 'water_amount' => 10000, 'late_fee_amount' => 5000]);
        $overdueRent = $this->createInvoice($tenancy, ['type' => 'rent', 'amount' => 35000, 'rent_amount' => 30000, 'late_fee_amount' => 5000]);
        $newRent = $this->createInvoice($tenancy, ['type' => 'rent', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30', 'due_date' => now()->addDays(5)->toDateString(), 'amount' => 30000, 'rent_amount' => 30000, 'late_fee_amount' => 0, 'status' => 'unpaid']);

        $this->actingAs($user)->post('/penyewa/pembayaran/gabungan/bukti', [
            'invoice_ids' => [$overdueWater->id, $overdueRent->id],
            'proof' => UploadedFile::fake()->image('bukti-gabungan.png'),
        ])->assertRedirect('/penyewa/pembayaran');

        $this->assertDatabaseCount('payments', 1);
        $payment = Payment::firstOrFail();
        $this->assertSame(50000, $payment->gross_amount);
        $this->assertSame('pending', $payment->status);
        $this->assertSame([$overdueWater->id, $overdueRent->id], $payment->coveredInvoiceIds());
        $this->assertSame('pending', $overdueWater->fresh()->status);
        $this->assertSame('pending', $overdueRent->fresh()->status);
        $this->assertSame('unpaid', $newRent->fresh()->status);

        // Cannot submit duplicate proof on any invoice already locked in a pending batch
        $this->actingAs($user)->post('/penyewa/pembayaran/'.$overdueRent->id.'/bukti', [
            'proof' => UploadedFile::fake()->image('duplikat.png'),
        ])->assertSessionHasErrors('payment');

        // Approving the single batch payment marks both invoices paid and unlocks both receipts
        app(TenantBilling::class)->review($payment, true, 'Dana cocok Rp50.000');

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $overdueWater->fresh()->status);
        $this->assertSame('paid', $overdueRent->fresh()->status);
        $this->assertSame('unpaid', $newRent->fresh()->status);

        $this->actingAs($user)->get('/penyewa/pembayaran/'.$overdueWater->id.'/kuitansi')->assertOk();
        $this->actingAs($user)->get('/penyewa/pembayaran/'.$overdueRent->id.'/kuitansi')->assertOk();
    }

    public function test_rejecting_batch_payment_restores_each_invoice_status_accurately(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $tenancy = $this->createTenancy($user);
        $overdue = $this->createInvoice($tenancy, ['type' => 'rent', 'due_date' => now()->subDays(10)->toDateString(), 'amount' => 35000, 'status' => 'overdue']);
        $unpaid = $this->createInvoice($tenancy, ['type' => 'water', 'due_date' => now()->addDays(10)->toDateString(), 'amount' => 30000, 'rent_amount' => 0, 'water_amount' => 30000, 'late_fee_amount' => 0, 'status' => 'unpaid']);

        $this->actingAs($user)->post('/penyewa/pembayaran/gabungan/bukti', [
            'invoice_ids' => [$overdue->id, $unpaid->id],
            'proof' => UploadedFile::fake()->image('blur.png'),
        ])->assertRedirect('/penyewa/pembayaran');

        $payment = Payment::firstOrFail();
        app(TenantBilling::class)->review($payment, false, 'Nominal tidak sesuai');

        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertSame('overdue', $overdue->fresh()->status);
        $this->assertSame('unpaid', $unpaid->fresh()->status);
    }

    public function test_tenant_cannot_include_another_tenants_invoice_in_batch_checkout_or_submission(): void
    {
        Storage::fake('local');
        $one = User::factory()->create(['role' => 'tenant'])->refresh();
        $two = User::factory()->create(['role' => 'tenant'])->refresh();
        $mine = $this->createInvoice($this->createTenancy($one), ['amount' => 30000, 'status' => 'unpaid']);
        $theirs = $this->createInvoice($this->createTenancy($two), ['amount' => 30000, 'status' => 'unpaid']);

        $this->actingAs($one)->get('/penyewa/pembayaran/gabungan?ids='.$mine->id.','.$theirs->id)->assertNotFound();

        $this->actingAs($one)->post('/penyewa/pembayaran/gabungan/bukti', [
            'invoice_ids' => [$mine->id, $theirs->id],
            'proof' => UploadedFile::fake()->image('bukti.png'),
        ])->assertNotFound();

        $this->assertDatabaseCount('payments', 0);
    }

    public function test_batch_simulation_settles_all_selected_invoices(): void
    {
        config(['portal.simulation_enabled' => true]);
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $tenancy = $this->createTenancy($user);
        $first = $this->createInvoice($tenancy, ['type' => 'water', 'amount' => 15000, 'rent_amount' => 0, 'water_amount' => 10000, 'late_fee_amount' => 5000]);
        $second = $this->createInvoice($tenancy, ['type' => 'rent', 'amount' => 35000, 'rent_amount' => 30000, 'late_fee_amount' => 5000]);

        $this->actingAs($user)->post('/penyewa/pembayaran/gabungan/simulasi', [
            'invoice_ids' => [$first->id, $second->id],
            'result' => 'paid',
        ])->assertRedirect('/penyewa/pembayaran');

        $this->assertDatabaseCount('payments', 1);
        $this->assertSame(50000, Payment::firstOrFail()->gross_amount);
        $this->assertSame('paid', $first->fresh()->status);
        $this->assertSame('paid', $second->fresh()->status);
    }
}
