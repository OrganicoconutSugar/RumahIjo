<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PortalActivity;
use App\Services\TenantBilling;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class OwnerBillingController extends Controller
{
    public function index(): Response
    {
        $tenancyContext = DB::table('tenancies')
            ->join('users', 'users.id', '=', 'tenancies.user_id')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->select('tenancies.id', 'tenancies.user_id', 'tenancies.status as tenancy_status', 'tenancies.monthly_price', 'tenancies.due_day', 'users.name as tenant_name', 'users.phone as tenant_phone', 'rooms.number as room_number')
            ->get()
            ->keyBy('id');

        $pendingModels = Payment::with(['invoice', 'invoices'])
            ->where('status', 'pending')
            ->latest('id')
            ->get();

        $lockedInvoiceIds = [];
        foreach ($pendingModels as $p) {
            foreach ($p->coveredInvoiceIds() as $coveredId) {
                $lockedInvoiceIds[$coveredId] = true;
            }
        }

        $pendingPayments = $pendingModels->map(function (Payment $payment) use ($tenancyContext): array {
            $covered = $payment->invoices->isNotEmpty()
                ? $payment->invoices
                : collect([$payment->invoice])->filter();
            $firstInvoice = $covered->first();
            $ctx = $firstInvoice ? $tenancyContext->get($firstInvoice->tenancy_id) : null;
            $rawProof = $payment->getRawOriginal('proof_path');

            return [
                'id' => $payment->id,
                'order_id' => $payment->order_id,
                'gross_amount' => (int) $payment->gross_amount,
                'payment_type' => $payment->payment_type,
                'is_simulation' => (bool) $payment->is_simulation,
                'submitted_at' => ($payment->submitted_at ?? $payment->created_at)?->toIso8601String(),
                'tenant_name' => $ctx?->tenant_name ?? 'Penyewa',
                'room_number' => $ctx?->room_number,
                'is_batch' => $covered->count() > 1,
                'covered_invoices' => $covered->map(fn (Invoice $inv): array => [
                    'id' => $inv->id,
                    'number' => $inv->number,
                    'type' => $inv->type,
                    'period_start' => $inv->period_start?->format('Y-m-d'),
                    'amount' => (int) $inv->amount,
                    'rent_amount' => (int) ($inv->rent_amount ?? 0),
                    'water_amount' => (int) ($inv->water_amount ?? 0),
                    'electricity_amount' => (int) ($inv->electricity_amount ?? 0),
                    'late_fee_amount' => (int) ($inv->late_fee_amount ?? 0),
                ])->values()->all(),
                'proof_url' => $rawProof
                    ? URL::temporarySignedRoute('owner.payment.proof', now()->addMinutes(10), ['payment' => $payment->id])
                    : null,
                'proof_is_image' => $rawProof && in_array(strtolower(pathinfo($rawProof, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png'], true),
            ];
        });

        $invoices = Invoice::query()
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(function (Invoice $inv) use ($tenancyContext, $lockedInvoiceIds): array {
                $ctx = $tenancyContext->get($inv->tenancy_id);
                $locked = in_array($inv->status, ['paid', 'pending', 'cancelled'], true) || isset($lockedInvoiceIds[$inv->id]);

                return [
                    'id' => $inv->id,
                    'tenancy_id' => (int) $inv->tenancy_id,
                    'number' => $inv->number,
                    'type' => $inv->type,
                    'period_start' => $inv->period_start?->format('Y-m-d'),
                    'period_end' => $inv->period_end?->format('Y-m-d'),
                    'due_date' => $inv->due_date?->format('Y-m-d'),
                    'amount' => (int) $inv->amount,
                    'rent_amount' => (int) ($inv->rent_amount ?? 0),
                    'water_amount' => (int) ($inv->water_amount ?? 0),
                    'water_usage_m3' => $inv->water_usage_m3 !== null ? (float) $inv->water_usage_m3 : null,
                    'electricity_amount' => (int) ($inv->electricity_amount ?? 0),
                    'electricity_usage_kwh' => $inv->electricity_usage_kwh !== null ? (float) $inv->electricity_usage_kwh : null,
                    'late_fee_amount' => (int) ($inv->late_fee_amount ?? 0),
                    'status' => $inv->status,
                    'paid_at' => $inv->paid_at?->format('Y-m-d H:i:s'),
                    'tenant_name' => $ctx?->tenant_name ?? 'Penyewa',
                    'tenant_phone' => $ctx?->tenant_phone,
                    'room_number' => $ctx?->room_number,
                    'can_edit' => ! $locked,
                ];
            });

        $activeTenancies = $tenancyContext
            ->filter(fn (object $t): bool => $t->tenancy_status === 'active')
            ->sortBy('room_number')
            ->values()
            ->map(fn (object $t): array => [
                'id' => (int) $t->id,
                'tenant_name' => $t->tenant_name,
                'room_number' => $t->room_number,
                'monthly_price' => (int) $t->monthly_price,
                'due_day' => (int) $t->due_day,
            ]);

        return Inertia::render('Owner/Billing', [
            'pendingPayments' => $pendingPayments,
            'invoices' => $invoices,
            'activeTenancies' => $activeTenancies,
        ]);
    }

    public function storeInvoice(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tenancy_id' => 'required|integer|exists:tenancies,id',
            'type' => 'required|in:rent,water,electricity,deposit',
            'period_start' => 'required|date',
            'period_end' => 'required|date|after_or_equal:period_start',
            'due_date' => 'required|date',
            'rent_amount' => 'nullable|integer|min:0|max:50000000',
            'water_amount' => 'nullable|integer|min:0|max:50000000',
            'water_usage_m3' => 'nullable|numeric|min:0|max:9999',
            'electricity_amount' => 'nullable|integer|min:0|max:50000000',
            'electricity_usage_kwh' => 'nullable|numeric|min:0|max:99999',
            'late_fee_amount' => 'nullable|integer|min:0|max:50000000',
            'deposit_total' => 'nullable|integer|min:0|max:50000000',
        ]);

        $periodStart = Carbon::parse($data['period_start'])->toDateString();
        $periodEnd = Carbon::parse($data['period_end'])->toDateString();
        $dueDate = Carbon::parse($data['due_date'])->toDateString();
        $tenancyId = (int) $data['tenancy_id'];

        $tenancy = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->where('tenancies.id', $tenancyId)
            ->select('tenancies.*', 'rooms.number as room_number')
            ->first();
        abort_unless($tenancy !== null, 404);

        if (DB::table('invoices')->where('tenancy_id', $tenancyId)->where('type', $data['type'])->whereDate('period_start', $periodStart)->exists()) {
            throw ValidationException::withMessages([
                'period_start' => 'Tagihan jenis ini untuk periode tersebut sudah terdaftar. Silakan koreksi tagihan yang sudah ada.',
            ]);
        }

        $rentAmount = $data['type'] === 'rent' ? (int) ($data['rent_amount'] ?? 0) : 0;
        $waterAmount = in_array($data['type'], ['rent', 'water'], true) ? (int) ($data['water_amount'] ?? 0) : 0;
        $electricityAmount = in_array($data['type'], ['rent', 'electricity'], true) ? (int) ($data['electricity_amount'] ?? 0) : 0;
        $lateFeeAmount = in_array($data['type'], ['rent', 'water', 'electricity'], true) ? (int) ($data['late_fee_amount'] ?? 0) : 0;
        $total = $data['type'] === 'deposit'
            ? (int) ($data['deposit_total'] ?? 0)
            : ($rentAmount + $waterAmount + $electricityAmount + $lateFeeAmount);

        if ($total < 1000) {
            throw ValidationException::withMessages(['amount' => 'Total tagihan minimal Rp1.000.']);
        }

        $prefix = match ($data['type']) {
            'water' => 'AIR',
            'electricity' => 'LISTRIK',
            'deposit' => 'DEP',
            default => 'SEWA',
        };
        $number = 'RIJ-'.$tenancy->room_number.'-'.$prefix.'-'.Carbon::parse($periodStart)->format('Y-m').'-'.random_int(100, 999);
        $status = Carbon::parse($dueDate)->lt(today()) ? 'overdue' : 'unpaid';

        $invoice = DB::transaction(function () use ($request, $tenancy, $tenancyId, $data, $number, $periodStart, $periodEnd, $dueDate, $rentAmount, $waterAmount, $electricityAmount, $lateFeeAmount, $total, $status): Invoice {
            $created = Invoice::create([
                'tenancy_id' => $tenancyId,
                'number' => $number,
                'type' => $data['type'],
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'due_date' => $dueDate,
                'amount' => $total,
                'rent_amount' => $rentAmount,
                'water_amount' => $waterAmount,
                'water_usage_m3' => in_array($data['type'], ['rent', 'water'], true) && isset($data['water_usage_m3']) && $data['water_usage_m3'] !== '' ? (float) $data['water_usage_m3'] : null,
                'electricity_amount' => $electricityAmount,
                'electricity_usage_kwh' => in_array($data['type'], ['rent', 'electricity'], true) && isset($data['electricity_usage_kwh']) && $data['electricity_usage_kwh'] !== '' ? (float) $data['electricity_usage_kwh'] : null,
                'late_fee_amount' => $lateFeeAmount,
                'status' => $status,
            ]);

            PortalActivity::audit($request->user()->id, 'invoice.created', 'invoice', $created->id, ['type', 'period_start', 'amount', 'due_date', 'status']);
            PortalActivity::notify(
                (int) $tenancy->user_id,
                'owner-invoice-new-'.$created->id,
                'Tagihan baru diterbitkan',
                'Tagihan '.$created->number.' sebesar Rp'.number_format($total, 0, ',', '.').' jatuh tempo '.Carbon::parse($dueDate)->format('d-m-Y').'.',
                '/penyewa/pembayaran/'.$created->id,
                'invoice'
            );

            return $created;
        });

        return back()->with('success', 'Tagihan '.$invoice->number.' berhasil diterbitkan.');
    }

    public function updateInvoice(Request $request, Invoice $invoice): RedirectResponse
    {
        $action = $request->input('action', 'update');
        if (! in_array($action, ['update', 'cancel'], true)) {
            abort(422);
        }

        if ($action === 'cancel') {
            DB::transaction(function () use ($request, $invoice): void {
                $item = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
                if (in_array($item->status, ['paid', 'pending', 'cancelled'], true) || $item->hasPendingPayment()) {
                    throw ValidationException::withMessages(['invoice' => 'Tagihan yang sudah lunas, dibatalkan, atau sedang menunggu verifikasi tidak dapat dibatalkan.']);
                }
                $item->forceFill(['status' => 'cancelled'])->save();
                PortalActivity::audit($request->user()->id, 'invoice.cancelled', 'invoice', $item->id, ['status']);
                if ($tenantId = $item->tenantId()) {
                    PortalActivity::notify($tenantId, 'invoice-cancelled-'.$item->id, 'Tagihan dibatalkan', 'Tagihan '.$item->number.' telah dibatalkan oleh pemilik kost.', '/penyewa/pembayaran', 'invoice');
                }
            });

            return back()->with('success', 'Tagihan '.$invoice->number.' telah dibatalkan.');
        }

        $data = $request->validate([
            'due_date' => 'required|date',
            'rent_amount' => 'nullable|integer|min:0|max:50000000',
            'water_amount' => 'nullable|integer|min:0|max:50000000',
            'water_usage_m3' => 'nullable|numeric|min:0|max:9999',
            'electricity_amount' => 'nullable|integer|min:0|max:50000000',
            'electricity_usage_kwh' => 'nullable|numeric|min:0|max:99999',
            'late_fee_amount' => 'nullable|integer|min:0|max:50000000',
            'deposit_total' => 'nullable|integer|min:0|max:50000000',
        ]);

        DB::transaction(function () use ($request, $invoice, $data): void {
            $item = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (in_array($item->status, ['paid', 'pending', 'cancelled'], true) || $item->hasPendingPayment()) {
                throw ValidationException::withMessages(['invoice' => 'Tagihan yang sudah lunas, dibatalkan, atau sedang menunggu verifikasi tidak dapat dikoreksi.']);
            }

            $rentAmount = $item->type === 'rent' ? (int) ($data['rent_amount'] ?? 0) : 0;
            $waterAmount = in_array($item->type, ['rent', 'water'], true) ? (int) ($data['water_amount'] ?? 0) : 0;
            $electricityAmount = in_array($item->type, ['rent', 'electricity'], true) ? (int) ($data['electricity_amount'] ?? 0) : 0;
            $lateFeeAmount = in_array($item->type, ['rent', 'water', 'electricity'], true) ? (int) ($data['late_fee_amount'] ?? 0) : 0;
            $total = $item->type === 'deposit'
                ? (int) ($data['deposit_total'] ?? 0)
                : ($rentAmount + $waterAmount + $electricityAmount + $lateFeeAmount);

            if ($total < 1000) {
                throw ValidationException::withMessages(['amount' => 'Total tagihan minimal Rp1.000.']);
            }

            $dueDate = Carbon::parse($data['due_date'])->toDateString();
            $status = Carbon::parse($dueDate)->lt(today()) ? 'overdue' : 'unpaid';

            $waterUsage = $item->water_usage_m3;
            if (in_array($item->type, ['rent', 'water'], true) && array_key_exists('water_usage_m3', $data)) {
                $waterUsage = ($data['water_usage_m3'] !== null && $data['water_usage_m3'] !== '') ? (float) $data['water_usage_m3'] : null;
            }
            $electricityUsage = $item->electricity_usage_kwh;
            if (in_array($item->type, ['rent', 'electricity'], true) && array_key_exists('electricity_usage_kwh', $data)) {
                $electricityUsage = ($data['electricity_usage_kwh'] !== null && $data['electricity_usage_kwh'] !== '') ? (float) $data['electricity_usage_kwh'] : null;
            }

            $item->forceFill([
                'due_date' => $dueDate,
                'amount' => $total,
                'rent_amount' => $rentAmount,
                'water_amount' => $waterAmount,
                'water_usage_m3' => $waterUsage,
                'electricity_amount' => $electricityAmount,
                'electricity_usage_kwh' => $electricityUsage,
                'late_fee_amount' => $lateFeeAmount,
                'status' => $status,
            ])->save();

            PortalActivity::audit($request->user()->id, 'invoice.updated', 'invoice', $item->id, ['due_date', 'amount', 'rent_amount', 'water_amount', 'electricity_amount', 'late_fee_amount', 'status']);
            if ($tenantId = $item->tenantId()) {
                PortalActivity::notify(
                    $tenantId,
                    'invoice-updated-'.$item->id.'-'.now()->timestamp,
                    'Rincian tagihan diperbarui',
                    'Tagihan '.$item->number.' diperbarui menjadi Rp'.number_format($total, 0, ',', '.').'.',
                    '/penyewa/pembayaran/'.$item->id,
                    'invoice'
                );
            }
        });

        return back()->with('success', 'Rincian tagihan '.$invoice->number.' berhasil diperbarui.');
    }

    public function review(Request $request, Payment $payment, TenantBilling $billing): RedirectResponse
    {
        $data = $request->validate([
            'decision' => 'required|in:approve,reject',
            'note' => 'required_if:decision,reject|nullable|string|max:500',
        ], [
            'note.required_if' => 'Alasan penolakan wajib diisi agar penyewa mengetahui apa yang perlu diperbaiki.',
        ]);

        $approve = $data['decision'] === 'approve';
        $billing->review($payment, $approve, (string) ($data['note'] ?? ''), $request->user()->id);

        return back()->with('success', $approve
            ? 'Pembayaran disetujui dan seluruh tagihan terkait ditandai lunas.'
            : 'Pembayaran ditolak. Penyewa telah diberi tahu beserta alasannya.');
    }

    public function proof(Payment $payment): StreamedResponse
    {
        $path = $payment->getRawOriginal('proof_path');
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response(
            $path,
            'bukti-pembayaran-'.$payment->id.'.'.pathinfo($path, PATHINFO_EXTENSION),
            ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']
        );
    }
}
