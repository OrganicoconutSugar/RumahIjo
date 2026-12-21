<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoomInventory
{
    /**
     * Nomor kamar yang masih kosong menurut daftar terakhir dari pemilik kost.
     */
    private const AVAILABLE_ROOM_NUMBERS = [108, 109];

    /**
     * Harga sewa bulanan resmi setiap tipe kamar.
     *
     * @return list<array{name: string, price: int}>
     */
    public static function roomTypes(): array
    {
        return [
            ['name' => 'Kosongan', 'price' => 650000],
            ['name' => 'Isian', 'price' => 700000],
            ['name' => 'Full', 'price' => 750000],
        ];
    }

    /** @return list<array{number: string, status: string}> */
    public static function initialRooms(): array
    {
        return array_map(fn (int $number): array => [
            'number' => (string) $number,
            'status' => in_array($number, self::AVAILABLE_ROOM_NUMBERS, true) ? 'available' : 'occupied',
        ], range(101, 110));
    }

    public static function availability(): Collection
    {
        return DB::table('rooms')
            ->where('is_active', true)
            ->orderBy('number')
            ->get(['id', 'number', 'status', 'photos'])
            ->map(static function (object $room): array {
                $data = ['number' => $room->number, 'status' => $room->status];
                if ($room->photos !== null) {
                    $data['photos'] = RoomPhotos::present($room);
                }

                return $data;
            });
    }
}
