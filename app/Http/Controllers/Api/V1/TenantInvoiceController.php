<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\InvoiceResource;
use App\Http\Resources\V1\PaymentResource;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\DynamicQris;
use App\Services\MayarService;
use App\Services\PortalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;

class TenantInvoiceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $invoices = Invoice::query()
            ->select('invoices.*')
            ->join('tenancies', 'tenancies.id', '=', 'invoices.tenancy_id')
            ->where('tenancies.user_id', $request->user()->id)
            ->orderByDesc('invoices.due_date')
            ->orderByDesc('invoices.id')
            ->get();

        return response()->json([
            'data' => InvoiceResource::collection($invoices),
        ]);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        $payments = $invoice->relatedPayments();

        return response()->json([
            'data' => [
                'invoice' => new InvoiceResource($invoice),
                'payments' => PaymentResource::collection($payments),
                'qris' => [
                    'merchant' => config('portal.qris_merchant'),
                    'image' => config('portal.qris_image'),
                    'payload' => in_array($invoice->status, ['paid', 'cancelled'], true)
                        ? null
                        : $this->qrisPayloadForAmount((int) $invoice->amount),
                ],
            ],
        ]);
    }

    public function submitPayment(Request $request, Invoice $invoice): JsonResponse
    {
        Gate::authorize('update', $invoice);

        $request->validate([
            'proof' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:3072'],
        ]);

        $payment = DB::transaction(function () use ($request, $invoice): Payment {
            $item = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if (in_array($item->status, ['paid', 'cancelled'], true)) {
                throw ValidationException::withMessages(['payment' => 'Tagihan ini sudah lunas atau dibatalkan.']);
            }

            if ($item->hasPendingPayment()) {
                throw ValidationException::withMessages(['payment' => 'Bukti pembayaran masih menunggu verifikasi.']);
            }

            $ext = strtolower($request->file('proof')->extension() ?: 'bin');
            $path = 'payments/'.$request->user()->id.'/'.Str::uuid().'.'.$ext;
            Storage::disk('local')->put($path, file_get_contents($request->file('proof')->getRealPath()));

            $created = Payment::create([
                'invoice_id' => $item->id,
                'gateway' => 'qris_manual',
                'order_id' => 'QRIS-'.Str::uuid(),
                'gross_amount' => (int) $item->amount,
                'status' => 'pending',
                'payment_type' => 'qris',
                'proof_path' => $path,
                'submitted_at' => now(),
            ]);

            $created->invoices()->attach($item->id, ['amount' => (int) $item->amount]);

            $item->forceFill(['status' => 'pending'])->save();

            PortalActivity::audit($request->user()->id, 'payment.submitted', 'payment', $created->id, ['status', 'proof_path']);

            return $created;
        });

        return response()->json([
            'message' => 'Bukti pembayaran berhasil dikirim dan menunggu verifikasi pengelola.',
            'data' => new PaymentResource($payment),
        ], 201);
    }

    public function createMayarCheckout(Request $request, Invoice $invoice, MayarService $mayar): JsonResponse
    {
        Gate::authorize('update', $invoice);

        try {
            $redirectUrl = url('/penyewa/pembayaran/'.$invoice->id);
            $payment = $mayar->initiateInvoiceCheckout($invoice, $request->user(), $redirectUrl);
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['payment' => $e->getMessage()]);
        }

        return response()->json([
            'message' => 'Tautan pembayaran Mayar berhasil dibuat.',
            'data' => [
                'checkout_url' => $payment->snap_token,
                'sandbox' => $mayar->isSandbox(),
                'payment' => new PaymentResource($payment),
            ],
        ], 201);
    }

    private function qrisPayloadForAmount(int $amount): ?string
    {
        $static = config('portal.qris_payload');
        if (! $static) {
            return null;
        }

        try {
            return DynamicQris::forAmount((string) $static, $amount);
        } catch (InvalidArgumentException $e) {
            report($e);

            return null;
        }
    }
}
