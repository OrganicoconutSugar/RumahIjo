<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\StoreCalendarEventRequest;
use App\Services\PortalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TenantCalendarEventController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $events = DB::table('calendar_events')
            ->where('user_id', $request->user()->id)
            ->orderBy('starts_at')
            ->get(['id', 'title', 'category', 'starts_at', 'ends_at', 'location', 'notes', 'status', 'created_at', 'updated_at']);

        return response()->json([
            'data' => $events,
        ]);
    }

    public function store(StoreCalendarEventRequest $request): JsonResponse
    {
        $data = $request->validated();

        $id = DB::transaction(function () use ($request, $data): int {
            $eventId = DB::table('calendar_events')->insertGetId([
                ...$data,
                'user_id' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            PortalActivity::audit($request->user()->id, 'calendar.created', 'calendar_event', $eventId, array_keys($data));

            return $eventId;
        });

        $event = DB::table('calendar_events')->where('id', $id)->first();

        return response()->json([
            'message' => 'Agenda berhasil ditambahkan.',
            'data' => $event,
        ], 201);
    }

    public function update(StoreCalendarEventRequest $request, int $event): JsonResponse
    {
        $existing = DB::table('calendar_events')
            ->where('id', $event)
            ->where('user_id', $request->user()->id)
            ->first();
        abort_unless($existing !== null, 404);

        $data = $request->validated();

        DB::transaction(function () use ($request, $event, $data): void {
            DB::table('calendar_events')
                ->where('id', $event)
                ->where('user_id', $request->user()->id)
                ->update([
                    ...$data,
                    'updated_at' => now(),
                ]);

            PortalActivity::audit($request->user()->id, 'calendar.updated', 'calendar_event', $event, array_keys($data));
        });

        return response()->json([
            'message' => 'Agenda berhasil diperbarui.',
            'data' => DB::table('calendar_events')->where('id', $event)->first(),
        ]);
    }

    public function destroy(Request $request, int $event): JsonResponse
    {
        $existing = DB::table('calendar_events')
            ->where('id', $event)
            ->where('user_id', $request->user()->id)
            ->first();
        abort_unless($existing !== null, 404);

        DB::transaction(function () use ($request, $event): void {
            DB::table('calendar_events')
                ->where('id', $event)
                ->where('user_id', $request->user()->id)
                ->delete();

            PortalActivity::audit($request->user()->id, 'calendar.deleted', 'calendar_event', $event, []);
        });

        return response()->json([
            'message' => 'Agenda berhasil dihapus.',
        ]);
    }
}
