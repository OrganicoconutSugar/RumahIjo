<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\InvoiceResource;
use App\Http\Resources\V1\UserResource;
use App\Models\Invoice;
use App\Models\TenantProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantDashboardController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        $user = $request->user();

        $tenancy = DB::table('tenancies')
            ->join('rooms', 'rooms.id', '=', 'tenancies.room_id')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('tenancies.user_id', $user->id)
            ->orderByRaw("case when tenancies.status = 'active' then 0 else 1 end")
            ->orderByDesc('tenancies.id')
            ->select(
                'tenancies.id',
                'tenancies.status',
                'tenancies.start_date',
                'tenancies.end_date',
                'tenancies.due_day',
                'tenancies.monthly_price',
                'tenancies.deposit_amount',
                'rooms.number as room_number',
                'rooms.floor as room_floor',
                'room_types.name as room_type_name',
                'room_types.facilities as room_facilities'
            )
            ->first();

        $invoices = $tenancy
            ? Invoice::query()
                ->where('tenancy_id', $tenancy->id)
                ->orderByDesc('due_date')
                ->orderByDesc('id')
                ->limit(12)
                ->get()
            : collect();

        $outstanding = $invoices->whereIn('status', ['unpaid', 'overdue', 'pending']);

        $announcements = DB::table('announcements')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>=', now()))
            ->orderByDesc('published_at')
            ->limit(5)
            ->get(['id', 'title', 'body', 'published_at', 'expires_at']);

        $profile = TenantProfile::query()->where('user_id', $user->id)->first();

        return response()->json([
            'data' => [
                'user' => new UserResource($user),
                'profile_completion' => $profile ? $profile->completion($user) : 0,
                'tenancy' => $tenancy ? [
                    'id' => (int) $tenancy->id,
                    'status' => $tenancy->status,
                    'start_date' => $tenancy->start_date,
                    'end_date' => $tenancy->end_date,
                    'due_day' => (int) $tenancy->due_day,
                    'monthly_price' => (int) $tenancy->monthly_price,
                    'deposit_amount' => (int) $tenancy->deposit_amount,
                    'room' => [
                        'number' => $tenancy->room_number,
                        'floor' => (int) $tenancy->room_floor,
                        'type' => $tenancy->room_type_name,
                        'facilities' => is_string($tenancy->room_facilities) ? (json_decode($tenancy->room_facilities, true) ?: []) : [],
                    ],
                ] : null,
                'billing_summary' => [
                    'outstanding_count' => $outstanding->count(),
                    'outstanding_total' => (int) $outstanding->sum('amount'),
                    'overdue_count' => $invoices->where('status', 'overdue')->count(),
                ],
                'recent_invoices' => InvoiceResource::collection($invoices->take(5)),
                'open_tickets_count' => DB::table('tickets')
                    ->where('user_id', $user->id)
                    ->whereIn('status', ['open', 'in_progress'])
                    ->count(),
                'announcements' => $announcements,
            ],
        ]);
    }
}
