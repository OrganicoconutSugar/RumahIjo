<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MayarPaymentTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Invoice}
     */
    private function seedTenantInvoice(string $roomNumber = '101'): array
    {
        $tenant = User::factory()->create([
            'name' => 'Wilda Simbolon',
            'phone' => '0812-3456-7890',
            'role' => 'tenant',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $typeId = DB::table('room_types')->insertGetId([
            'name' => 'Standar',
            'price_monthly' => 650000,
            'facilities' => json_encode(['WiFi']),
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

    public function test_tenant_can_create_mayar_checkout_link_and_complete_via_webhook(): void
    {
        Notification::fake();

        config([
            'services.mayar.api_key' => 'test-mayar-sandbox-key',
            'services.mayar.webhook_token' => 'secret-webhook-token',
            'services.mayar.sandbox' => true,
        ]);

        Http::fake([
            'https://api.mayar.io/hl/v1/payment/create' => Http::response([
                'statusCode' => 200,
                'messages' => 'success',
                'data' => [
                    'id' => 'mayar-req-001',
                    'transactionId' => 'mayar-trx-001',
                    'link' => 'https://rumahijo.myr.id/invoices/mayar-trx-001',
                ],
            ], 200),
        ]);

        [$tenant, $invoice] = $this->seedTenantInvoice('101');
        [$otherTenant] = $this->seedTenantInvoice('102');

        // Cross-tenant isolation
        Sanctum::actingAs($otherTenant);
        $this->postJson('/api/v1/tenant/invoices/'.$invoice->id.'/mayar')->assertNotFound();

        // Owner of invoice initiates checkout via API
        Sanctum::actingAs($tenant);
        $first = $this->postJson('/api/v1/tenant/invoices/'.$invoice->id.'/mayar');
        $first->assertCreated()
            ->assertJsonPath('data.checkout_url', 'https://rumahijo.myr.id/invoices/mayar-trx-001')
            ->assertJsonPath('data.sandbox', true)
            ->assertJsonPath('data.payment.gateway', 'mayar')
            ->assertJsonPath('data.payment.status', 'pending');

        // Second call reuses existing active pending Mayar link without calling Mayar API twice
        $second = $this->postJson('/api/v1/tenant/invoices/'.$invoice->id.'/mayar');
        $second->assertCreated()
            ->assertJsonPath('data.payment.id', $first->json('data.payment.id'));
        Http::assertSentCount(1);

        // Webhook with invalid token is rejected
        $this->postJson('/api/webhooks/mayar', [
            'event' => 'payment.received',
            'data' => ['transactionId' => 'mayar-trx-001', 'status' => 'paid'],
        ])->assertUnauthorized();

        // Webhook with valid token marks payment & invoice paid automatically
        $this->withHeader('x-callback-token', 'secret-webhook-token')
            ->postJson('/api/webhooks/mayar', [
                'event' => 'payment.received',
                'data' => [
                    'transactionId' => 'mayar-trx-001',
                    'status' => 'paid',
                    'paymentMethod' => 'QRIS',
                    'amount' => 650000,
                ],
            ])
            ->assertOk()
            ->assertJsonPath('result', 'paid');

        $this->assertSame('paid', $invoice->fresh()->status);
        $payment = Payment::query()->where('transaction_id', 'mayar-trx-001')->firstOrFail();
        $this->assertSame('paid', $payment->status);
        $this->assertSame('qris', $payment->payment_type);

        // Duplicate webhook is handled idempotently
        $this->withHeader('x-callback-token', 'secret-webhook-token')
            ->postJson('/api/webhooks/mayar', [
                'event' => 'payment.received',
                'data' => ['transactionId' => 'mayar-trx-001', 'status' => 'paid'],
            ])
            ->assertOk()
            ->assertJsonPath('already_processed', true);
    }

    public function test_mayar_expired_webhook_releases_invoice_and_missing_key_fails_gracefully(): void
    {
        Notification::fake();

        config([
            'services.mayar.api_key' => '',
            'services.mayar.webhook_token' => 'secret-webhook-token',
            'services.mayar.sandbox' => true,
        ]);

        [$tenant, $invoice] = $this->seedTenantInvoice('105');

        // Unconfigured key fails cleanly with 422
        $this->actingAs($tenant)
            ->post('/penyewa/pembayaran/'.$invoice->id.'/mayar')
            ->assertSessionHasErrors('payment');

        // Expired webhook marks pending payment as expired
        $payment = Payment::create([
            'invoice_id' => $invoice->id,
            'gateway' => 'mayar',
            'order_id' => 'MYR-EXP-001',
            'snap_token' => 'https://rumahijo.myr.id/invoices/exp-001',
            'gross_amount' => 650000,
            'payment_type' => 'mayar_qris',
            'transaction_id' => 'mayar-exp-001',
            'status' => 'pending',
            'submitted_at' => now(),
        ]);
        $payment->invoices()->attach($invoice->id, ['amount' => 650000]);

        $this->withHeader('x-callback-token', 'secret-webhook-token')
            ->postJson('/api/webhooks/mayar', [
                'event' => 'payment.expired',
                'data' => ['transactionId' => 'mayar-exp-001', 'status' => 'expired'],
            ])
            ->assertOk()
            ->assertJsonPath('result', 'expired');

        $this->assertSame('expired', $payment->fresh()->status);
        $this->assertSame('unpaid', $invoice->fresh()->status);
    }
}
