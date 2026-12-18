<?php

namespace Database\Seeders;

use App\Models\ComputerComponent;
use Illuminate\Database\Seeder;

class ComputerComponentSeeder extends Seeder
{
    /**
     * Data awal katalog komponen komputer (minimal 5 record sesuai ketentuan tugas).
     *
     * @var list<array{name: string, type: string, price: int}>
     */
    private const INITIAL_COMPONENTS = [
        [
            'name' => 'AMD Ryzen 7 7800X3D',
            'type' => 'CPU',
            'price' => 6250000,
        ],
        [
            'name' => 'NVIDIA GeForce RTX 4070 Super',
            'type' => 'GPU',
            'price' => 10450000,
        ],
        [
            'name' => 'Corsair Vengeance DDR5 32GB (2x16GB) 6000MHz',
            'type' => 'RAM',
            'price' => 1850000,
        ],
        [
            'name' => 'Samsung 990 PRO 1TB NVMe M.2',
            'type' => 'Storage',
            'price' => 1750000,
        ],
        [
            'name' => 'ASUS ROG STRIX B650E-F Gaming WiFi',
            'type' => 'Motherboard',
            'price' => 4350000,
        ],
        [
            'name' => 'Seasonic Focus GX-750 80+ Gold',
            'type' => 'PSU',
            'price' => 1950000,
        ],
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach (self::INITIAL_COMPONENTS as $component) {
            ComputerComponent::query()->updateOrCreate(
                ['name' => $component['name']],
                [
                    'type' => $component['type'],
                    'price' => $component['price'],
                ],
            );
        }
    }
}
