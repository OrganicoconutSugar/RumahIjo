<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class QrisPaymentTest extends TestCase
{
    use RefreshDatabase;

    private const STATIC_PAYLOAD = '00020101021126580013ID.CO.BRI.WWW01189360000200701256220208701256220303UMI51440014ID.CO.QRIS.WWW0215ID10264791656500303UMI5204581453033605802ID590799Foods6009PALEMBANG61053012162070703A0163045663';

    private function invoice(User $user, array $attributes = []): Invoice
    {
        $type = DB::table('room_types')->insertGetId(['name' => 'Standar', 'price_monthly' => 850000]);
        $room = DB::table('rooms')->insertGetId(['room_type_id' => $type, 'number' => 'QRIS-'.random_int(100000, 999999), 'floor' => 1, 'status' => 'occupied']);
        $tenancy = DB::table('tenancies')->insertGetId(['user_id' => $user->id, 'room_id' => $room, 'start_date' => '2026-10-01', 'end_date' => '2027-12-31', 'due_day' => 5, 'monthly_price' => 850000, 'deposit_amount' => 0, 'status' => 'active']);

        return Invoice::create(['tenancy_id' => $tenancy, 'number' => 'QRIS-'.random_int(100000, 999999), 'type' => 'rent', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31', 'amount' => 850000, 'due_date' => '2026-11-05', 'status' => 'unpaid', ...$attributes]);
    }

    private function submission(): array
    {
        return ['proof' => UploadedFile::fake()->image('proof.png')];
    }

    public function test_payment_page_embeds_the_invoice_amount_in_the_qris_payload(): void
    {
        config(['portal.qris_payload' => self::STATIC_PAYLOAD]);
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $invoice = $this->invoice($user);

        $this->actingAs($user)->get('/penyewa/pembayaran/'.$invoice->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('qris.payload', '00020101021226580013ID.CO.BRI.WWW01189360000200701256220208701256220303UMI51440014ID.CO.QRIS.WWW0215ID10264791656500303UMI5204581453033605406850000'.'5802ID590799Foods6009PALEMBANG61053012162070703A0163041026')->where('qris.image', '/payments/qris-rumahijo.jpeg'));
    }

    public function test_payment_page_falls_back_to_the_static_image_when_no_payload_is_configured(): void
    {
        config(['portal.qris_payload' => null]);
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $invoice = $this->invoice($user);

        $this->actingAs($user)->get('/penyewa/pembayaran/'.$invoice->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('qris.payload', null)->where('qris.image', '/payments/qris-rumahijo.jpeg'));
    }

    public function test_payment_page_has_no_payload_for_a_paid_invoice(): void
    {
        config(['portal.qris_payload' => self::STATIC_PAYLOAD]);
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $invoice = $this->invoice($user, ['status' => 'paid']);

        $this->actingAs($user)->get('/penyewa/pembayaran/'.$invoice->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('qris.payload', null));
    }

    public function test_payment_page_reports_an_invalid_payload_and_still_renders_with_the_static_image(): void
    {
        Exceptions::fake();
        config(['portal.qris_payload' => 'bukan-payload-qris']);
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $invoice = $this->invoice($user);

        $this->actingAs($user)->get('/penyewa/pembayaran/'.$invoice->id)
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('qris.payload', null));

        Exceptions::assertReported(InvalidArgumentException::class);
    }

    public function test_proof_only_creates_a_pending_payment_for_the_invoice_amount(): void
    {
        Storage::fake('local');
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $invoice = $this->invoice($user);

        $this->actingAs($user)->post('/penyewa/pembayaran/'.$invoice->id.'/bukti', $this->submission())->assertRedirect();

        $payment = Payment::firstOrFail();
        $this->assertSame(850000, $payment->gross_amount);
        $this->assertNull($payment->transaction_id);
        $this->assertSame('pending', $payment->status);
        $this->assertSame('pending', $invoice->fresh()->status);
        Storage::disk('local')->assertExists($payment->proof_path);
    }

    public function test_proof_is_required(): void
    {
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $invoice = $this->invoice($user);

        $this->actingAs($user)->post('/penyewa/pembayaran/'.$invoice->id.'/bukti', [])->assertSessionHasErrors('proof');
        $this->assertDatabaseCount('payments', 0);
    }
}
