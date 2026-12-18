<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class InvoiceReminderScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function createInvoice(array $overrides = []): array
    {
        $tenant = User::factory()->create([
            'role' => 'tenant',
            'is_active' => true,
            'email_invoice_notifications' => true,
        ]);
        $typeId = DB::table('room_types')->insertGetId(['name' => 'Kosongan', 'price_monthly' => 650000]);
        $roomId = DB::table('rooms')->insertGetId([
            'room_type_id' => $typeId,
            'number' => $overrides['room_number'] ?? '101',
            'floor' => 1,
            'status' => 'occupied',
        ]);
        $tenancyId = DB::table('tenancies')->insertGetId([
            'user_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => '2026-10-01',
            'end_date' => '2027-12-31',
            'due_day' => 20,
            'monthly_price' => 650000,
            'deposit_amount' => 0,
            'status' => 'active',
        ]);

        $invoice = Invoice::create([
            'tenancy_id' => $tenancyId,
            'number' => $overrides['number'] ?? 'RIJ-101-SEWA-2026-12',
            'type' => 'rent',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => $overrides['due_date'] ?? '2026-12-20',
            'amount' => $overrides['amount'] ?? 650000,
            'rent_amount' => $overrides['amount'] ?? 650000,
            'water_amount' => 0,
            'electricity_amount' => 0,
            'late_fee_amount' => 0,
            'status' => $overrides['status'] ?? 'unpaid',
        ]);

        return [$tenant, $invoice];
    }

    public function test_sends_staged_before_due_reminders_without_duplicates(): void
    {
        Notification::fake();
        [$tenant, $invoice] = $this->createInvoice(['due_date' => '2026-12-20']);

        // H-5 -> sends
        $this->travelTo('2026-12-15 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->artisan('invoices:remind')->assertSuccessful(); // idempotent re-run
        $this->assertDatabaseHas('notification_deliveries', [
            'user_id' => $tenant->id,
            'event_key' => 'invoice-reminder-'.$invoice->id.'-before-5',
        ]);
        $this->assertDatabaseCount('notifications', 1);

        // H-4 -> off-schedule, should not send
        $this->travelTo('2026-12-16 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);

        // H-3 -> sends
        $this->travelTo('2026-12-17 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 2);

        // H-1 -> sends "Besok jatuh tempo"
        $this->travelTo('2026-12-19 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 3);
        $latestH1 = DB::table('notifications')->latest('created_at')->first();
        $this->assertStringContainsString('Besok jatuh tempo', $latestH1->data);
        $this->assertStringContainsString('Rp650.000', $latestH1->data);

        // H-0 -> sends "Jatuh tempo hari ini"
        $this->travelTo('2026-12-20 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 4);
        $latestH0 = DB::table('notifications')->orderByDesc('rowid')->first();
        $this->assertStringContainsString('Jatuh tempo hari ini', $latestH0->data);
    }

    public function test_skips_paid_cancelled_and_pending_payment_invoices(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-17 08:00:00');

        [, $paid] = $this->createInvoice(['number' => 'RIJ-PAID', 'room_number' => '101', 'due_date' => '2026-12-20', 'status' => 'paid']);
        [, $cancelled] = $this->createInvoice(['number' => 'RIJ-CANCEL', 'room_number' => '102', 'due_date' => '2026-12-20', 'status' => 'cancelled']);
        [, $pendingProof] = $this->createInvoice(['number' => 'RIJ-PENDING', 'room_number' => '103', 'due_date' => '2026-12-20', 'status' => 'unpaid']);

        $payment = Payment::create([
            'invoice_id' => $pendingProof->id,
            'gateway' => 'qris_static',
            'order_id' => 'RIJ-TEST-PENDING',
            'gross_amount' => 650000,
            'payment_type' => 'qris',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
        $payment->invoices()->attach([$pendingProof->id => ['amount' => 650000]]);

        $this->artisan('invoices:remind')->assertSuccessful();

        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertSame('cancelled', $cancelled->fresh()->status);
    }

    public function test_overdue_escalation_avoids_h1_duplicate_after_mark_overdue(): void
    {
        Notification::fake();
        [$tenant, $invoice] = $this->createInvoice(['due_date' => '2026-12-20', 'status' => 'unpaid']);

        // H+1 at 00:10 -> invoices:mark-overdue runs
        $this->travelTo('2026-12-21 00:10:00');
        $this->artisan('invoices:mark-overdue')->assertSuccessful();
        $this->assertSame('overdue', $invoice->fresh()->status);
        $this->assertDatabaseCount('notifications', 1);

        // H+1 at 08:00 -> invoices:remind must not double-notify tenant on H+1
        $this->travelTo('2026-12-21 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);

        // H+3 at 08:00 -> escalates with 3-day overdue reminder
        $this->travelTo('2026-12-23 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 2);
        $this->assertDatabaseHas('notification_deliveries', [
            'user_id' => $tenant->id,
            'event_key' => 'invoice-reminder-'.$invoice->id.'-overdue-3',
        ]);

        // H+7 at 08:00 -> escalates with 7-day overdue reminder
        $this->travelTo('2026-12-27 08:00:00');
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 3);
    }

    public function test_dry_run_does_not_create_notifications(): void
    {
        Notification::fake();
        $this->travelTo('2026-12-17 08:00:00');
        $this->createInvoice(['due_date' => '2026-12-20']);

        $this->artisan('invoices:remind --dry-run')->assertSuccessful();

        $this->assertDatabaseCount('notifications', 0);
        $this->assertDatabaseCount('notification_deliveries', 0);
    }

    public function test_owner_daily_digest_summarizes_due_today_and_overdue_once(): void
    {
        Notification::fake();
        $owner = User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
            'email_invoice_notifications' => true,
        ]);

        $this->travelTo('2026-12-20 08:05:00');

        // No due/overdue invoices -> no digest
        $this->createInvoice(['number' => 'RIJ-FUTURE', 'room_number' => '101', 'due_date' => '2026-12-25', 'status' => 'unpaid']);
        $this->artisan('invoices:owner-digest')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 0);

        // Add 1 due today + 1 overdue
        $this->createInvoice(['number' => 'RIJ-TODAY', 'room_number' => '102', 'due_date' => '2026-12-20', 'amount' => 700000, 'status' => 'unpaid']);
        $this->createInvoice(['number' => 'RIJ-LATE', 'room_number' => '103', 'due_date' => '2026-12-18', 'amount' => 750000, 'status' => 'overdue']);

        $this->artisan('invoices:owner-digest')->assertSuccessful();
        $this->artisan('invoices:owner-digest')->assertSuccessful(); // idempotent

        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $owner->id)->count());
        $digest = DB::table('notifications')->where('notifiable_id', $owner->id)->first();
        $this->assertStringContainsString('1 tagihan terlambat', $digest->data);
        $this->assertStringContainsString('1 tagihan jatuh tempo hari ini', $digest->data);
        $this->assertStringContainsString('Rp1.450.000', $digest->data);
    }
}
