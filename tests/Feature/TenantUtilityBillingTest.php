<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TenantUtilityBillingTest extends TestCase
{
    use RefreshDatabase;

    private function tenantWithInvoice(): array
    {
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $roomType = DB::table('room_types')->insertGetId(['name' => 'Standar', 'price_monthly' => 850000]);
        $room = DB::table('rooms')->insertGetId(['room_type_id' => $roomType, 'number' => 'UTIL-101', 'floor' => 1, 'status' => 'occupied']);
        $tenancy = DB::table('tenancies')->insertGetId(['user_id' => $user->id, 'room_id' => $room, 'start_date' => '2026-10-01', 'end_date' => '2027-09-30', 'due_day' => 5, 'monthly_price' => 850000, 'deposit_amount' => 850000, 'status' => 'active']);
        $invoice = Invoice::create([
            'tenancy_id' => $tenancy,
            'number' => 'RIJ-UTIL-202611',
            'type' => 'rent',
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'amount' => 1108000,
            'rent_amount' => 850000,
            'water_amount' => 52000,
            'water_usage_m3' => 10.4,
            'electricity_amount' => 206000,
            'electricity_usage_kwh' => 104,
            'due_date' => '2026-11-05',
            'status' => 'unpaid',
        ]);

        return [$user, $invoice];
    }

    public function test_payment_overview_exposes_separate_water_and_electricity_charges(): void
    {
        [$user] = $this->tenantWithInvoice();

        $this->actingAs($user)->get('/penyewa/pembayaran')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Dashboard')
                ->where('page', 'pembayaran')
                ->where('invoices.0.rent_amount', 850000)
                ->where('invoices.0.water_amount', 52000)
                ->where('invoices.0.electricity_amount', 206000)
                ->where('invoices.0.water_usage_m3', fn ($value) => (float) $value === 10.4)
                ->where('invoices.0.electricity_usage_kwh', fn ($value) => (float) $value === 104.0));
    }

    public function test_payment_detail_preserves_the_total_and_utility_breakdown(): void
    {
        [$user, $invoice] = $this->tenantWithInvoice();

        $this->actingAs($user)->get('/penyewa/pembayaran/'.$invoice->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('PaymentDetail')
                ->where('invoice.amount', 1108000)
                ->where('invoice.rent_amount', 850000)
                ->where('invoice.water_amount', 52000)
                ->where('invoice.water_usage_m3', 10.4)
                ->where('invoice.electricity_amount', 206000)
                ->where('invoice.electricity_usage_kwh', 104));
    }
}
