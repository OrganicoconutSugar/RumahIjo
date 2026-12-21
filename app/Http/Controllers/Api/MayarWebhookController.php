<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Services\MayarService;
use App\Services\PortalActivity;
use App\Services\TenantBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MayarWebhookController extends Controller
{
    public function handle(Request $request, MayarService $mayar, TenantBilling $billing): JsonResponse
    {
        if (! $mayar->verifyWebhookToken($request)) {
            return response()->json([
                'message' => 'Token webhook Mayar tidak valid.',
            ], 401);
        }

        $payload = $request->all();
        $event = Str::lower(trim((string) ($payload['event'] ?? '')));
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];

        $identifiers = array_values(array_unique(array_filter([
            trim((string) ($data['transactionId'] ?? '')),
            trim((string) ($data['transaction_id'] ?? '')),
            trim((string) ($data['id'] ?? '')),
            trim((string) ($data['invoiceId'] ?? '')),
            trim((string) ($data['orderCode'] ?? '')),
        ], fn (string $v): bool => $v !== '')));

        if ($identifiers === []) {
            return response()->json([
                'status' => 'ignored',
                'message' => 'Tidak ada ID transaksi Mayar di payload.',
            ]);
        }

        $payment = Payment::query()
            ->where('gateway', 'mayar')
            ->where(fn ($q) => $q->whereIn('transaction_id', $identifiers)->orWhereIn('order_id', $identifiers))
            ->latest('id')
            ->first();

        if (! $payment) {
            return response()->json([
                'status' => 'ignored',
                'message' => 'Transaksi Mayar tidak ditemukan di sistem.',
            ]);
        }

        $statusStr = Str::lower(trim((string) ($data['status'] ?? '')));
        $isPaidEvent = in_array($event, ['payment.received', 'payment.paid', 'invoice.paid'], true)
            || in_array($statusStr, ['paid', 'success', 'settled', 'completed'], true);

        $isFailedEvent = in_array($event, ['payment.expired', 'payment.failed', 'invoice.expired'], true)
            || in_array($statusStr, ['expired', 'failed', 'cancelled', 'canceled'], true);

        if ($isPaidEvent) {
            if ($payment->status === 'paid') {
                return response()->json([
                    'status' => 'ok',
                    'already_processed' => true,
                ]);
            }

            $method = Str::lower(trim((string) ($data['paymentMethod'] ?? 'qris')));
            $payment->forceFill([
                'payment_type' => $method !== '' ? $method : 'qris',
                'transaction_status' => $statusStr !== '' ? $statusStr : 'paid',
                'raw_notification' => $payload,
            ])->save();

            $billing->review($payment, true, 'Terverifikasi otomatis melalui Mayar ('.strtoupper($payment->payment_type).').', null);

            return response()->json([
                'status' => 'ok',
                'payment_id' => $payment->id,
                'result' => 'paid',
            ]);
        }

        if ($isFailedEvent && $payment->status === 'pending') {
            DB::transaction(function () use ($payment, $payload, $statusStr, $event): void {
                $targetStatus = str_contains($event.$statusStr, 'expir') ? 'expired' : 'failed';

                $payment->forceFill([
                    'status' => $targetStatus,
                    'transaction_status' => $statusStr !== '' ? $statusStr : $targetStatus,
                    'raw_notification' => $payload,
                ])->save();

                $invoices = Invoice::query()->whereIn('id', $payment->coveredInvoiceIds())->lockForUpdate()->get();
                foreach ($invoices as $inv) {
                    if ($inv->status === 'pending') {
                        $inv->forceFill([
                            'status' => $inv->due_date->lt(today()) ? 'overdue' : 'unpaid',
                        ])->save();
                    }
                }

                PortalActivity::audit(null, 'payment.mayar_'.$targetStatus, 'payment', $payment->id, ['status', 'transaction_status']);
            });

            return response()->json([
                'status' => 'ok',
                'payment_id' => $payment->id,
                'result' => $payment->fresh()->status,
            ]);
        }

        return response()->json([
            'status' => 'ignored',
            'event' => $event,
        ]);
    }
}
