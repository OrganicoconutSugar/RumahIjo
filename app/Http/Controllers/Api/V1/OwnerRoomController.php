<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\PortalActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OwnerRoomController extends Controller
{
    private const LANDING_LABELS = [
        'Standar' => 'Kosongan',
        'Deluxe' => 'Isian',
        'Premium' => 'Full',
    ];

    public function index(): JsonResponse
    {
        $activeTenancies = DB::table('tenancies')
            ->join('users', 'users.id', '=', 'tenancies.user_id')
            ->where('tenancies.status', 'active')
            ->select('tenancies.room_id', 'tenancies.id as tenancy_id', 'tenancies.end_date', 'users.id as user_id', 'users.name as user_name')
            ->get()
            ->keyBy('room_id');

        $rooms = DB::table('rooms')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('rooms.is_active', true)
            ->orderBy('rooms.number')
            ->select('rooms.*', 'room_types.name as room_type_name', 'room_types.price_monthly')
            ->get()
            ->map(function (object $room) use ($activeTenancies): array {
                $occupant = $activeTenancies->get($room->id);

                return [
                    'id' => (int) $room->id,
                    'number' => $room->number,
                    'floor' => (int) $room->floor,
                    'room_type_id' => (int) $room->room_type_id,
                    'room_type_name' => $room->room_type_name,
                    'landing_label' => self::LANDING_LABELS[$room->room_type_name] ?? $room->room_type_name,
                    'price_monthly' => (int) $room->price_monthly,
                    'status' => $room->status,
                    'notes' => $room->notes,
                    'occupant' => $occupant ? [
                        'user_id' => (int) $occupant->user_id,
                        'name' => $occupant->user_name,
                        'end_date' => $occupant->end_date,
                    ] : null,
                ];
            })
            ->values();

        return response()->json([
            'data' => $rooms,
        ]);
    }

    public function updateRoom(Request $request, int $room): JsonResponse
    {
        $existing = DB::table('rooms')->where('id', $room)->where('is_active', true)->first();
        abort_unless($existing !== null, 404);

        $data = $request->validate([
            'room_type_id' => ['required', 'integer', 'exists:room_types,id'],
            'status' => ['required', 'in:available,occupied,maintenance'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($data['status'] === 'available' && DB::table('tenancies')->where('room_id', $room)->where('status', 'active')->exists()) {
            throw ValidationException::withMessages([
                'status' => 'Kamar '.$existing->number.' masih memiliki kontrak sewa aktif. Akhiri kontrak terlebih dahulu sebelum mengosongkan kamar.',
            ]);
        }

        DB::transaction(function () use ($request, $room, $data): void {
            DB::table('rooms')->where('id', $room)->update([
                'room_type_id' => (int) $data['room_type_id'],
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
                'updated_at' => now(),
            ]);

            PortalActivity::audit($request->user()->id, 'room.updated', 'room', $room, ['room_type_id', 'status', 'notes']);
        });

        $updated = DB::table('rooms')->where('id', $room)->first(['id', 'number', 'floor', 'room_type_id', 'status', 'notes']);

        return response()->json([
            'message' => 'Data kamar '.$existing->number.' berhasil diperbarui.',
            'data' => $updated,
        ]);
    }

    public function updateType(Request $request, int $roomType): JsonResponse
    {
        $existing = DB::table('room_types')->where('id', $roomType)->first();
        abort_unless($existing !== null, 404);

        $data = $request->validate([
            'price_monthly' => ['required', 'integer', 'min:50000', 'max:50000000'],
            'description' => ['nullable', 'string', 'max:1000'],
            'facilities' => ['nullable', 'array', 'max:15'],
            'facilities.*' => ['string', 'max:80'],
        ]);

        $facilities = array_values(array_filter(
            array_map(fn (string $item): string => trim($item), $data['facilities'] ?? []),
            fn (string $item): bool => $item !== ''
        ));

        DB::transaction(function () use ($request, $roomType, $data, $facilities): void {
            DB::table('room_types')->where('id', $roomType)->update([
                'price_monthly' => (int) $data['price_monthly'],
                'description' => $data['description'] ?? null,
                'facilities' => json_encode($facilities),
                'updated_at' => now(),
            ]);

            PortalActivity::audit($request->user()->id, 'room_type.updated', 'room_type', $roomType, ['price_monthly', 'description', 'facilities']);
        });

        $updated = DB::table('room_types')->where('id', $roomType)->first();

        return response()->json([
            'message' => 'Harga dan fasilitas tipe kamar diperbarui.',
            'data' => [
                'id' => (int) $updated->id,
                'name' => $updated->name,
                'price_monthly' => (int) $updated->price_monthly,
                'description' => $updated->description,
                'facilities' => is_string($updated->facilities) ? (json_decode($updated->facilities, true) ?: []) : [],
            ],
        ]);
    }
}
