<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TenantBilling
{
    public function review(Payment $payment, bool $approve, string $note = '', ?int $actorId = null): Payment
    {
        return DB::transaction(function () use ($payment, $approve, $note, $actorId) {
            $item = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $invoiceIds = $item->coveredInvoiceIds();
            $invoices = Invoice::whereIn('id', $invoiceIds)->orderBy('id')->lockForUpdate()->get();
            abort_if($invoices->isEmpty(), 404);

            if ($item->status === 'paid' && $approve) {
                return $item;
            }
            if ($item->status !== 'pending' || $invoices->contains(fn (Invoice $inv): bool => $inv->status === 'paid')) {
                throw ValidationException::withMessages(['payment' => 'Pembayaran ini sudah diproses.']);
            }

            $now = now();
            $item->forceFill([
                'status' => $approve ? 'paid' : 'failed',
                'paid_at' => $approve ? $now : null,
                'reviewed_at' => $now,
                'review_note' => $note,
            ])->save();

            foreach ($invoices as $invoice) {
                $invoice->forceFill([
                    'status' => $approve ? 'paid' : ($invoice->due_date->lt(today()) ? 'overdue' : 'unpaid'),
                    'paid_at' => $approve ? $now : null,
                ])->save();
            }

            PortalActivity::audit($actorId, $approve ? 'payment.approved' : 'payment.rejected', 'payment', $item->id, ['status', 'reviewed_at', 'review_note']);

            $primary = $invoices->first();
            $isBatch = $invoices->count() > 1;
            $numbers = $invoices->pluck('number')->implode(', ');
            $body = $isBatch
                ? ($approve
                    ? 'Pembayaran gabungan '.$invoices->count().' tagihan ('.$numbers.') sudah lunas.'
                    : 'Bukti pembayaran gabungan '.$invoices->count().' tagihan belum disetujui. '.($note ?: 'Silakan hubungi pemilik.'))
                : ($approve
                    ? 'Tagihan '.$primary->number.' sudah lunas.'
                    : 'Bukti tagihan '.$primary->number.' belum disetujui. '.($note ?: 'Silakan hubungi pemilik.'));

            PortalActivity::notify(
                $primary->tenantId(),
                'payment-review-'.$item->id,
                $approve ? 'Pembayaran terverifikasi' : 'Bukti pembayaran perlu diperbaiki',
                $body,
                $isBatch ? '/penyewa/pembayaran' : '/penyewa/pembayaran/'.$primary->id
            );

            return $item;
        });
    }

    public function simulate(Invoice $invoice, string $result): Payment
    {
        return $this->simulateMany(collect([$invoice]), $result);
    }

    /** @param Collection<int, Invoice> $invoices */
    public function simulateMany(Collection $invoices, string $result): Payment
    {
        abort_unless(app()->environment('local', 'testing') && config('portal.simulation_enabled'), 404);

        return DB::transaction(function () use ($invoices, $result) {
            $ids = $invoices->pluck('id')->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
            $items = Invoice::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_if($items->isEmpty() || $items->count() !== count($ids), 404);

            foreach ($items as $item) {
                if (in_array($item->status, ['paid', 'cancelled']) || $item->hasPendingPayment()) {
                    throw ValidationException::withMessages(['payment' => 'Tagihan sudah lunas atau masih menunggu verifikasi.']);
                }
            }

            $payment = Payment::create([
                'invoice_id' => $items->first()->id,
                'gateway' => 'fake',
                'order_id' => 'SIM-'.Str::uuid(),
                'gross_amount' => (int) $items->sum('amount'),
                'status' => 'pending',
                'payment_type' => 'simulation',
                'is_simulation' => true,
                'submitted_at' => now(),
            ]);

            $payment->invoices()->attach(
                $items->mapWithKeys(fn (Invoice $inv): array => [$inv->id => ['amount' => $inv->amount]])->all()
            );

            if ($result === 'paid') {
                return $this->review($payment, true, 'Simulasi lokal, bukan pembayaran nyata.');
            }

            $payment->forceFill(['status' => $result === 'expired' ? 'expired' : 'failed'])->save();
            PortalActivity::audit(null, 'payment.simulated', 'payment', $payment->id, ['status']);

            return $payment;
        });
    }
}
