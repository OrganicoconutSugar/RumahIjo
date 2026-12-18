<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class OwnerDashboardController extends Controller
{
    public function show(): JsonResponse
    {
        $roomStats = DB::table('rooms')
            ->where('is_active', true)
            ->selectRaw("
                count(*) as total,
                sum(case when status = 'occupied' then 1 else 0 end) as occupied,
                sum(case when status = 'available' then 1 else 0 end) as available,
                sum(case when status = 'maintenance' then 1 else 0 end) as maintenance
            ")
            ->first();

        $invoiceStats = DB::table('invoices')
            ->whereIn('status', ['unpaid', 'overdue', 'pending'])
            ->selectRaw("
                count(*) as count,
                coalesce(sum(amount), 0) as total,
                sum(case when status = 'overdue' then 1 else 0 end) as overdue_count
            ")
            ->first();

        return response()->json([
            'data' => [
                'metrics' => [
                    'rooms_total' => (int) ($roomStats->total ?? 0),
                    'rooms_occupied' => (int) ($roomStats->occupied ?? 0),
                    'rooms_available' => (int) ($roomStats->available ?? 0),
                    'rooms_maintenance' => (int) ($roomStats->maintenance ?? 0),
                    'pending_payments_count' => Payment::query()->where('status', 'pending')->count(),
                    'pending_payments_total' => (int) Payment::query()->where('status', 'pending')->sum('gross_amount'),
                    'outstanding_count' => (int) ($invoiceStats->count ?? 0),
                    'outstanding_total' => (int) ($invoiceStats->total ?? 0),
                    'overdue_count' => (int) ($invoiceStats->overdue_count ?? 0),
                    'active_tickets_count' => DB::table('tickets')->whereIn('status', ['open', 'in_progress'])->count(),
                ],
            ],
        ]);
    }
}
