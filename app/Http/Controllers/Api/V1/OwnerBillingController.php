<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ReviewPaymentRequest;
use App\Http\Requests\Api\V1\StoreInvoiceRequest;
use App\Http\Resources\V1\InvoiceResource;
use App\Http\Resources\V1\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\PortalActivity;
use App\Services\TenantBilling;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OwnerBillingController extends Controller
{
    public function index(): JsonResponse
    {
        $invoices = Invoice::query()
            ->orderByDesc('due_date')
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        $pendingPayments = Payment::query()
            ->where('status', 'pending')
            ->latest('id')
            ->get();

        return response()->json([
            'data' => [
                'invoices' => InvoiceResource::collection($invoices),
                'pending_payments' => PaymentResource::collection($pendingPayments),
            ],
        ]);
    }

    public function storeInvoice(StoreInvoiceRequest $request): JsonResponse
    {
        $data = $request->validated();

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

        $rentAmount = (int) ($data['rent_amount'] ?? 0);
        $waterAmount = (int) ($data['water_amount'] ?? 0);
        $electricityAmount = (int) ($data['electricity_amount'] ?? 0);
        $lateFeeAmount = (int) ($data['late_fee_amount'] ?? 0);

        if ($data['type'] === 'deposit') {
            $amount = (int) ($data['deposit_total'] ?? 0);
            $rentAmount = 0;
            $waterAmount = 0;
            $electricityAmount = 0;
            $lateFeeAmount = 0;
        } else {
            $amount = $rentAmount + $waterAmount + $electricityAmount + $lateFeeAmount;
        }

        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Total nominal tagihan harus lebih dari Rp0.']);
        }

        $typePrefix = match ($data['type']) {
            'water' => 'AIR',
            'deposit' => 'DEP',
            default => 'SEWA',
        };
        $baseNumber = 'RIJ-'.$tenancy->room_number.'-'.$typePrefix.'-'.Carbon::parse($periodStart)->format('Y-m');
        $number = $baseNumber;
        $suffix = 2;
        while (Invoice::query()->where('number', $number)->exists()) {
            $number = $baseNumber.'-'.$suffix;
            $suffix++;
        }

        $invoice = DB::transaction(function () use ($request, $tenancy, $data, $number, $periodStart, $periodEnd, $dueDate, $amount, $rentAmount, $waterAmount, $electricityAmount, $lateFeeAmount): Invoice {
            $created = Invoice::create([
                'tenancy_id' => $tenancy->id,
                'number' => $number,
                'type' => $data['type'],
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'due_date' => $dueDate,
                'amount' => $amount,
                'rent_amount' => $rentAmount,
                'water_amount' => $waterAmount,
                'water_usage_m3' => $data['water_usage_m3'] ?? null,
                'electricity_amount' => $electricityAmount,
                'electricity_usage_kwh' => $data['electricity_usage_kwh'] ?? null,
                'late_fee_amount' => $lateFeeAmount,
                'status' => Carbon::parse($dueDate)->lt(today()) ? 'overdue' : 'unpaid',
            ]);

            PortalActivity::audit($request->user()->id, 'invoice.created', 'invoice', $created->id, ['number', 'type', 'amount', 'due_date']);
            PortalActivity::notify(
                (int) $tenancy->user_id,
                'invoice-created-'.$created->id,
                'Tagihan baru tersedia',
                'Tagihan '.$created->number.' sebesar Rp'.number_format($amount, 0, ',', '.').' telah diterbitkan.',
                '/penyewa/pembayaran/'.$created->id
            );

            return $created;
        });

        return response()->json([
            'message' => 'Tagihan '.$invoice->number.' berhasil dibuat.',
            'data' => new InvoiceResource($invoice),
        ], 201);
    }

    public function reviewPayment(ReviewPaymentRequest $request, Payment $payment, TenantBilling $billing): JsonResponse
    {
        $data = $request->validated();
        $approve = $data['decision'] === 'approve';

        $updated = $billing->review($payment, $approve, trim((string) ($data['note'] ?? '')), $request->user()->id);

        return response()->json([
            'message' => $approve ? 'Pembayaran disetujui dan tagihan ditandai lunas.' : 'Bukti pembayaran ditolak.',
            'data' => new PaymentResource($updated),
        ]);
    }
}
