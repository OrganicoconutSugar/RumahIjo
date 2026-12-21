<?php

namespace App\Http\Controllers\Owner;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateOwnerRoomRequest;
use App\Services\PortalActivity;
use App\Services\RoomPhotos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class OwnerRoomController extends Controller
{
    private const LANDING_LABELS = [
        'Standar' => 'Kosongan',
        'Deluxe' => 'Isian',
        'Premium' => 'Full',
    ];

    public function index(): Response
    {
        $roomTypes = DB::table('room_types')
            ->orderBy('id')
            ->get()
            ->map(fn (object $type): array => [
                'id' => (int) $type->id,
                'name' => $type->name,
                'landing_label' => self::LANDING_LABELS[$type->name] ?? $type->name,
                'description' => $type->description,
                'price_monthly' => (int) $type->price_monthly,
                'facilities' => is_string($type->facilities) ? (json_decode($type->facilities, true) ?: []) : [],
            ]);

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
                    'photos' => RoomPhotos::present($room),
                    'photo_version' => RoomPhotos::version($room),
                    'notes' => $room->notes,
                    'occupant' => $occupant ? [
                        'user_id' => (int) $occupant->user_id,
                        'name' => $occupant->user_name,
                        'end_date' => $occupant->end_date,
                    ] : null,
                ];
            });

        return Inertia::render('Owner/Rooms', [
            'roomTypes' => $roomTypes,
            'rooms' => $rooms,
            'photoLimit' => RoomPhotos::LIMIT,
        ]);
    }

    public function updateType(Request $request, int $roomType): RedirectResponse
    {
        $existing = DB::table('room_types')->where('id', $roomType)->first();
        abort_unless($existing !== null, 404);

        $data = $request->validate([
            'price_monthly' => 'required|integer|min:50000|max:50000000',
            'description' => 'nullable|string|max:1000',
            'facilities' => 'nullable|array|max:15',
            'facilities.*' => 'string|max:80',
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

        return back()->with('success', 'Harga dan fasilitas tipe kamar diperbarui.');
    }

    public function updateRoom(UpdateOwnerRoomRequest $request, int $room): RedirectResponse
    {
        $data = $request->validated();

        $number = DB::transaction(function () use ($request, $room, $data): string {
            $existing = DB::table('rooms')->where('id', $room)->where('is_active', true)->lockForUpdate()->first();
            abort_unless($existing, 404);

            if ($data['status'] === 'available' && DB::table('tenancies')->where('room_id', $room)->where('status', 'active')->exists()) {
                throw ValidationException::withMessages([
                    'status' => 'Kamar '.$existing->number.' masih memiliki kontrak sewa aktif. Akhiri kontrak terlebih dahulu sebelum mengosongkan kamar.',
                ]);
            }

            $changes = [
                'room_type_id' => (int) $data['room_type_id'],
                'status' => $data['status'],
                'notes' => $data['notes'] ?? null,
            ];
            if (isset($data['photo_version'])) {
                if ((int) $data['photo_count'] !== count($data['photos'] ?? [])) {
                    throw ValidationException::withMessages(['photos' => 'Ada foto yang belum terunggah. Silakan coba lagi.']);
                }
                $changes['photos'] = RoomPhotos::replace($existing, $data['photo_version'], $data['photos'] ?? []);
            }

            DB::table('rooms')->where('id', $room)->update([...$changes, 'updated_at' => now()]);
            PortalActivity::audit($request->user()->id, 'room.updated', 'room', $room, array_keys($changes));

            return $existing->number;
        });

        return back()->with('success', 'Data kamar '.$number.' berhasil diperbarui.');
    }
}
