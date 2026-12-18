<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\RoomInventory;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class PublicRoomController extends Controller
{
    private const LANDING_LABELS = [
        'Standar' => 'Kosongan',
        'Deluxe' => 'Isian',
        'Premium' => 'Full',
    ];

    public function roomTypes(): JsonResponse
    {
        $types = DB::table('room_types')
            ->orderBy('id')
            ->get()
            ->map(fn (object $type): array => [
                'id' => (int) $type->id,
                'name' => $type->name,
                'landing_label' => self::LANDING_LABELS[$type->name] ?? $type->name,
                'description' => $type->description,
                'price_monthly' => (int) $type->price_monthly,
                'facilities' => is_string($type->facilities) ? (json_decode($type->facilities, true) ?: []) : [],
            ])
            ->values();

        return response()->json([
            'data' => $types,
        ]);
    }

    public function availability(): JsonResponse
    {
        $rooms = RoomInventory::availability();

        return response()->json([
            'data' => $rooms,
            'meta' => [
                'total' => $rooms->count(),
                'available' => $rooms->where('status', 'available')->count(),
                'occupied' => $rooms->where('status', 'occupied')->count(),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
