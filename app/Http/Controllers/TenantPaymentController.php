<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Payment;
use App\Services\DynamicQris;
use App\Services\MayarService;
use App\Services\PortalActivity;
use App\Services\TenantBilling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use InvalidArgumentException;
use RuntimeException;

class TenantPaymentController extends Controller
{
    public function show(Request $request, Invoice $invoice, MayarService $mayar)
    {
        Gate::authorize('view', $invoice);
        $related = $invoice->relatedPayments();
        $activeMayar = $related->first(
            fn (Payment $p): bool => $p->gateway === 'mayar'
                && $p->status === 'pending'
                && is_string($p->snap_token)
                && $p->snap_token !== ''
                && ($p->expires_at === null || $p->expires_at->isFuture())
        );

        $payments = $related->map(fn (Payment $p) => [
            'id' => $p->id,
            'gateway' => $p->gateway,
            'order_id' => $p->order_id,
            'status' => $p->status,
            'gross_amount' => $p->gross_amount,
            'is_simulation' => $p->is_simulation,
            'payment_type' => $p->payment_type,
            'covered_count' => max(1, (int) $p->invoices_count),
            'created_at' => $p->created_at->toIso8601String(),
            'review_note' => $p->review_note,
            'checkout_url' => $p->gateway === 'mayar' && $p->status === 'pending' ? $p->snap_token : null,
            'proof_url' => $p->proof_path ? URL::temporarySignedRoute('tenant.payment.proof', now()->addMinutes(10), ['payment' => $p->id]) : null,
        ]);

        return Inertia::render('PaymentDetail', [
            'invoice' => $invoice,
            'payments' => $payments,
            'qris' => [
                'image' => config('portal.qris_image'),
                'merchant' => config('portal.qris_merchant'),
                'payload' => in_array($invoice->status, ['paid', 'cancelled']) ? null : $this->qrisPayloadForAmount($invoice->amount),
            ],
            'mayar' => [
                'enabled' => $mayar->isConfigured(),
                'sandbox' => $mayar->isSandbox(),
                'active_checkout_url' => $activeMayar?->snap_token,
            ],
            'simulation' => app()->environment('local', 'testing') && config('portal.simulation_enabled'),
        ]);
    }

    public function batchShow(Request $request)
    {
        $rawIds = $request->query('ids');
        $requestedIds = is_array($rawIds)
            ? array_values(array_unique(array_filter(array_map('intval', $rawIds), fn (int $id): bool => $id > 0)))
            : (is_string($rawIds) && trim($rawIds) !== ''
                ? array_values(array_unique(array_filter(array_map('intval', explode(',', $rawIds)), fn (int $id): bool => $id > 0)))
                : []);

        if ($requestedIds !== []) {
            $invoices = Invoice::whereIn('id', $requestedIds)->orderBy('due_date')->orderBy('id')->get();
            abort_unless($invoices->count() === count($requestedIds), 404);
            foreach ($invoices as $invoice) {
                Gate::authorize('view', $invoice);
            }
            $unpayable = $invoices->contains(fn (Invoice $inv): bool => ! in_array($inv->status, ['unpaid', 'overdue']) || $inv->hasPendingPayment());
            if ($unpayable) {
                return redirect('/penyewa/pembayaran')->with('warning', 'Beberapa tagihan yang dipilih sudah lunas atau sedang menunggu verifikasi.');
            }
        } else {
            $invoices = Invoice::query()
                ->select('invoices.*')
                ->join('tenancies', 'tenancies.id', '=', 'invoices.tenancy_id')
                ->where('tenancies.user_id', $request->user()->id)
                ->whereIn('invoices.status', ['unpaid', 'overdue'])
                ->orderBy('invoices.due_date')
                ->orderBy('invoices.id')
                ->get()
                ->filter(fn (Invoice $inv): bool => ! $inv->hasPendingPayment())
                ->values();
        }

        if ($invoices->isEmpty()) {
            return redirect('/penyewa/pembayaran')->with('warning', 'Tidak ada tagihan yang perlu dibayar saat ini.');
        }

        if ($invoices->count() === 1) {
            return redirect('/penyewa/pembayaran/'.$invoices->first()->id);
        }

        $totalAmount = (int) $invoices->sum('amount');

        return Inertia::render('BatchPayment', [
            'invoices' => $invoices->values(),
            'totalAmount' => $totalAmount,
            'qris' => [
                'image' => config('portal.qris_image'),
                'merchant' => config('portal.qris_merchant'),
                'payload' => $this->qrisPayloadForAmount($totalAmount),
            ],
            'simulation' => app()->environment('local', 'testing') && config('portal.simulation_enabled'),
        ]);
    }

    private function qrisPayloadForAmount(int $amount): ?string
    {
        $static = config('portal.qris_payload');
        if (! $static) {
            return null;
        }
        try {
            return DynamicQris::forAmount($static, $amount);
        } catch (InvalidArgumentException $e) {
            report($e);

            return null;
        }
    }

    public function submit(Request $request, Invoice $invoice)
    {
        Gate::authorize('update', $invoice);
        $request->validate(['proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:3072']);
        DB::transaction(function () use ($request, $invoice) {
            $item = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (in_array($item->status, ['paid', 'cancelled'])) {
                throw ValidationException::withMessages(['payment' => 'Tagihan ini sudah lunas atau dibatalkan.']);
            }
            if ($item->hasPendingPayment()) {
                throw ValidationException::withMessages(['payment' => 'Bukti pembayaran masih menunggu verifikasi.']);
            }
            $path = $request->file('proof')->store('payment-proofs', 'local');
            try {
                $payment = Payment::create(['invoice_id' => $item->id, 'gateway' => 'qris_static', 'order_id' => 'RIJ-'.Str::uuid(), 'gross_amount' => $item->amount, 'payment_type' => 'qris', 'status' => 'pending', 'proof_path' => $path, 'submitted_at' => now()]);
                $payment->invoices()->attach([$item->id => ['amount' => $item->amount]]);
                $item->forceFill(['status' => 'pending'])->save();
                PortalActivity::audit($request->user()->id, 'payment.submitted', 'payment', $payment->id, ['proof_path', 'status']);
                PortalActivity::notify($request->user()->id, 'payment-submitted-'.$payment->id, 'Bukti pembayaran diterima', 'Pembayaran tagihan '.$item->number.' menunggu verifikasi pemilik.', '/penyewa/pembayaran/'.$item->id);
            } catch (\Throwable $e) {
                Storage::disk('local')->delete($path);
                throw $e;
            }
        });

        return back()->with('success', 'Bukti diterima. Menunggu verifikasi pemilik.');
    }

    public function batchSubmit(Request $request)
    {
        $data = $request->validate([
            'invoice_ids' => 'required|array|min:1',
            'invoice_ids.*' => 'integer|distinct',
            'proof' => 'required|file|mimes:jpg,jpeg,png,pdf|max:3072',
        ]);

        $ids = collect($data['invoice_ids'])->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();

        $count = DB::transaction(function () use ($request, $ids): int {
            $items = Invoice::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($items->count() === count($ids), 404);
            foreach ($items as $item) {
                Gate::authorize('update', $item);
                if (in_array($item->status, ['paid', 'cancelled'])) {
                    throw ValidationException::withMessages(['payment' => 'Salah satu tagihan sudah lunas atau dibatalkan.']);
                }
                if ($item->hasPendingPayment()) {
                    throw ValidationException::withMessages(['payment' => 'Salah satu tagihan masih menunggu verifikasi.']);
                }
            }

            $path = $request->file('proof')->store('payment-proofs', 'local');
            try {
                $payment = Payment::create([
                    'invoice_id' => $items->first()->id,
                    'gateway' => 'qris_static',
                    'order_id' => 'RIJ-'.Str::uuid(),
                    'gross_amount' => (int) $items->sum('amount'),
                    'payment_type' => 'qris',
                    'status' => 'pending',
                    'proof_path' => $path,
                    'submitted_at' => now(),
                ]);
                $payment->invoices()->attach(
                    $items->mapWithKeys(fn (Invoice $inv): array => [$inv->id => ['amount' => $inv->amount]])->all()
                );
                foreach ($items as $item) {
                    $item->forceFill(['status' => 'pending'])->save();
                }
                PortalActivity::audit($request->user()->id, 'payment.submitted', 'payment', $payment->id, ['proof_path', 'status', 'invoice_ids']);
                $label = $items->count() > 1
                    ? 'Pembayaran gabungan '.$items->count().' tagihan menunggu verifikasi pemilik.'
                    : 'Pembayaran tagihan '.$items->first()->number.' menunggu verifikasi pemilik.';
                PortalActivity::notify(
                    $request->user()->id,
                    'payment-submitted-'.$payment->id,
                    'Bukti pembayaran diterima',
                    $label,
                    $items->count() > 1 ? '/penyewa/pembayaran' : '/penyewa/pembayaran/'.$items->first()->id
                );

                return $items->count();
            } catch (\Throwable $e) {
                Storage::disk('local')->delete($path);
                throw $e;
            }
        });

        return redirect('/penyewa/pembayaran')->with('success', $count > 1
            ? 'Bukti pembayaran gabungan untuk '.$count.' tagihan diterima. Menunggu verifikasi pemilik.'
            : 'Bukti diterima. Menunggu verifikasi pemilik.');
    }

    public function proof(Request $request, Payment $payment)
    {
        Gate::authorize('view', $payment);
        abort_unless($payment->proof_path && Storage::disk('local')->exists($payment->proof_path), 404);

        return Storage::disk('local')->download($payment->proof_path, 'bukti-pembayaran.'.pathinfo($payment->proof_path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function simulate(Request $request, Invoice $invoice, TenantBilling $billing)
    {
        Gate::authorize('update', $invoice);
        $data = $request->validate(['result' => 'required|in:paid,failed,expired']);
        $billing->simulate($invoice, $data['result']);

        return back()->with('success', 'Simulasi selesai. Tidak ada uang yang dipindahkan.');
    }

    public function batchSimulate(Request $request, TenantBilling $billing)
    {
        $data = $request->validate([
            'invoice_ids' => 'required|array|min:1',
            'invoice_ids.*' => 'integer|distinct',
            'result' => 'required|in:paid,failed,expired',
        ]);

        $ids = collect($data['invoice_ids'])->map(fn ($id): int => (int) $id)->unique()->sort()->values()->all();
        $items = Invoice::whereIn('id', $ids)->orderBy('id')->get();
        abort_unless($items->count() === count($ids), 404);
        foreach ($items as $item) {
            Gate::authorize('update', $item);
        }

        $billing->simulateMany($items, $data['result']);

        return redirect('/penyewa/pembayaran')->with('success', 'Simulasi pembayaran gabungan selesai. Tidak ada uang yang dipindahkan.');
    }

    public function payWithMayar(Request $request, Invoice $invoice, MayarService $mayar)
    {
        Gate::authorize('update', $invoice);

        try {
            $redirectUrl = url('/penyewa/pembayaran/'.$invoice->id);
            $payment = $mayar->initiateInvoiceCheckout($invoice, $request->user(), $redirectUrl);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }

        return Inertia::location((string) $payment->snap_token);
    }

    public function receipt(Request $request, Invoice $invoice)
    {
        Gate::authorize('view', $invoice);
        abort_unless($invoice->status === 'paid', 404);
        $payment = $invoice->relatedPayments()->firstWhere('status', 'paid');

        return Inertia::render('Receipt', ['invoice' => $invoice, 'payment' => $payment?->only(['order_id', 'payment_type', 'paid_at', 'gross_amount', 'is_simulation']), 'payer' => $request->user()->name]);
    }
}
