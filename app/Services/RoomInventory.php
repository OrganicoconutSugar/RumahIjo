<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoomInventory
{
    /**
     * Nomor kamar yang masih kosong menurut daftar terakhir dari pemilik kost.
     */
    private const AVAILABLE_ROOM_NUMBERS = [105, 109];

    /**
     * Harga sewa bulanan resmi setiap tipe kamar.
     *
     * @return list<array{name: string, price: int}>
     */
    public static function roomTypes(): array
    {
        return [
            ['name' => 'Standar', 'price' => 500000],
            ['name' => 'Deluxe', 'price' => 700000],
            ['name' => 'Premium', 'price' => 850000],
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
        return DB::table('rooms')->where('is_active', true)->select('number', 'status')->orderBy('number')->get();
    }
}
