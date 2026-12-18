<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Services\PortalSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class OwnerNotificationSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create([
            'role' => 'owner',
            'is_active' => true,
            'must_change_password' => false,
            'email_invoice_notifications' => true,
        ]);
    }

    private function createTenantInvoice(string $dueDate, string $status = 'unpaid', int $amount = 650000): array
    {
        $tenant = User::factory()->create([
            'role' => 'tenant',
            'is_active' => true,
            'email_invoice_notifications' => true,
        ]);
        $typeId = DB::table('room_types')->insertGetId(['name' => 'Kosongan', 'price_monthly' => $amount]);
        $roomId = DB::table('rooms')->insertGetId([
            'room_type_id' => $typeId,
            'number' => '101',
            'floor' => 1,
            'status' => 'occupied',
        ]);
        $tenancyId = DB::table('tenancies')->insertGetId([
            'user_id' => $tenant->id,
            'room_id' => $roomId,
            'start_date' => '2026-10-01',
            'end_date' => '2027-12-31',
            'due_day' => 20,
            'monthly_price' => $amount,
            'deposit_amount' => 0,
            'status' => 'active',
        ]);

        $invoice = Invoice::create([
            'tenancy_id' => $tenancyId,
            'number' => 'RIJ-101-SEWA-2026-12',
            'type' => 'rent',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'due_date' => $dueDate,
            'amount' => $amount,
            'rent_amount' => $amount,
            'water_amount' => 0,
            'electricity_amount' => 0,
            'late_fee_amount' => 0,
            'status' => $status,
        ]);

        return [$tenant, $invoice];
    }

    public function test_owner_can_view_and_update_notification_settings_used_by_scheduler(): void
    {
        Notification::fake();
        $owner = $this->owner();

        $this->actingAs($owner)
            ->get('/pemilik/pengaturan')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Owner/Settings')
                ->where('reminderSettings.reminder_time', '08:00')
                ->where('reminderSettings.reminder_enabled', true)
                ->has('schedulerStatus.schedule_times'));

        $this->actingAs($owner)
            ->patch('/pemilik/pengaturan/notifikasi', [
                'reminder_enabled' => true,
                'owner_digest_enabled' => true,
                'email_invoice_notifications' => false,
                'reminder_time' => '09:30',
                'reminder_days_before' => [7, 2],
                'overdue_reminder_days' => [1, 5],
            ])
            ->assertRedirect();

        $config = PortalSettings::reminderConfig();
        $this->assertSame('09:30', $config['reminder_time']);
        $this->assertSame([7, 2], $config['reminder_days_before']);
        $this->assertSame([1, 5], $config['overdue_reminder_days']);
        $this->assertSame('09:35', PortalSettings::ownerDigestTime());
        $this->assertFalse((bool) $owner->fresh()->email_invoice_notifications);

        // Verify RemindInvoices honors custom H-7 and skips H-5
        $this->createTenantInvoice('2026-12-24');
        $this->travelTo('2026-12-17 09:30:00'); // H-7
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);

        $this->travelTo('2026-12-19 09:30:00'); // H-5 (removed from config)
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);

        // Disabling reminders prevents automatic runs unless --force is passed
        PortalSettings::saveReminderConfig(['reminder_enabled' => false]);
        $this->travelTo('2026-12-22 09:30:00'); // H-2
        $this->artisan('invoices:remind')->assertSuccessful();
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_notification_settings_validate_input_and_reject_tenants(): void
    {
        $owner = $this->owner();
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);

        $this->actingAs($owner)
            ->patch('/pemilik/pengaturan/notifikasi', [
                'reminder_enabled' => true,
                'owner_digest_enabled' => true,
                'email_invoice_notifications' => true,
                'reminder_time' => '25:99',
                'reminder_days_before' => [99],
                'overdue_reminder_days' => [0],
            ])
            ->assertSessionHasErrors(['reminder_time', 'reminder_days_before.0', 'overdue_reminder_days.0']);

        $this->actingAs($tenant)
            ->patch('/pemilik/pengaturan/notifikasi', [])
            ->assertForbidden();

        $this->actingAs($tenant)
            ->post('/pemilik/pengaturan/notifikasi/jalankan', ['mode' => 'dry_run'])
            ->assertForbidden();
    }

    public function test_owner_can_run_dry_run_simulation_then_trigger_live_run_and_read_notification(): void
    {
        Notification::fake();
        $owner = $this->owner();
        $this->travelTo('2026-12-20 08:00:00');
        $this->createTenantInvoice('2026-12-20', 'unpaid', 700000); // due today (H-0)

        // Dry-run simulation must not create any notifications
        $this->actingAs($owner)
            ->post('/pemilik/pengaturan/notifikasi/jalankan', ['mode' => 'dry_run'])
            ->assertRedirect()
            ->assertSessionHas('simulation_result', function (array $result): bool {
                return count($result['reminders']) === 1
                    && $result['reminders'][0]['stage_label'] === 'Hari H'
                    && $result['reminders'][0]['already_sent'] === false
                    && $result['owner_digest'] !== null;
            });

        $this->assertDatabaseCount('notifications', 0);

        // Live manual trigger sends tenant reminder + owner digest without duplicates on retry
        $this->actingAs($owner)
            ->post('/pemilik/pengaturan/notifikasi/jalankan', ['mode' => 'send'])
            ->assertRedirect();
        $this->actingAs($owner)
            ->post('/pemilik/pengaturan/notifikasi/jalankan', ['mode' => 'send'])
            ->assertRedirect();

        $this->assertDatabaseCount('notifications', 2); // 1 tenant + 1 owner digest
        $ownerNotification = DB::table('notifications')->where('notifiable_id', $owner->id)->first();
        $this->assertNotNull($ownerNotification);
        $this->assertNull($ownerNotification->read_at);

        // Owner marks their notification as read
        $this->actingAs($owner)
            ->patch('/pemilik/notifikasi/'.$ownerNotification->id)
            ->assertRedirect();

        $this->assertNotNull(DB::table('notifications')->where('id', $ownerNotification->id)->value('read_at'));
    }
}
