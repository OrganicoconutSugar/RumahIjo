<?php

namespace App\Console\Commands;

use App\Services\RoomInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class InitializeProduction extends Command
{
    protected $signature = 'rumahijo:initialize-production
        {--without-owner : Hanya siapkan tipe dan inventaris kamar}
        {--owner-name= : Nama akun pemilik pertama}
        {--owner-email= : Email akun pemilik pertama}';

    protected $description = 'Siapkan katalog kamar dan akun pemilik produksi tanpa data demo';

    public function handle(): int
    {
        $owner = $this->ownerInput();
        if ($owner === false) {
            return self::FAILURE;
        }

        DB::transaction(function () use ($owner): void {
            $typeIds = $this->initializeRoomTypes();
            $this->initializeRooms($typeIds);

            if (is_array($owner)) {
                DB::table('users')->insert([
                    'name' => $owner['name'],
                    'email' => $owner['email'],
                    'password' => Hash::make($owner['password']),
                    'role' => 'owner',
                    'locale' => 'id',
                    'theme' => 'system',
                    'is_active' => true,
                    'must_change_password' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->info('Tipe kamar dan 10 kamar produksi siap.');
        if (is_array($owner)) {
            $this->info('Akun pemilik dibuat dan wajib mengganti password saat pertama masuk.');
        } else {
            $this->warn('Akun pemilik belum dibuat. Jalankan ulang tanpa --without-owner untuk membuatnya.');
        }

        return self::SUCCESS;
    }

    /** @return array{name: string, email: string, password: string}|false|null */
    private function ownerInput(): array|false|null
    {
        if ($this->option('without-owner')) {
            return null;
        }

        $name = trim((string) ($this->option('owner-name') ?: $this->ask('Nama pemilik')));
        $email = trim((string) ($this->option('owner-email') ?: $this->ask('Email pemilik')));
        $password = (string) $this->secret('Password awal pemilik (minimal 12 karakter)');

        $validator = Validator::make(compact('name', 'email', 'password'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:12'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return false;
        }

        return compact('name', 'email', 'password');
    }

    /** @return array<string, int> */
    private function initializeRoomTypes(): array
    {
        $legacyMap = [
            'Standar' => 'Kosongan',
            'Deluxe' => 'Isian',
            'Premium' => 'Full',
        ];

        foreach ($legacyMap as $oldName => $newName) {
            if (DB::table('room_types')->where('name', $oldName)->exists() && ! DB::table('room_types')->where('name', $newName)->exists()) {
                DB::table('room_types')->where('name', $oldName)->update(['name' => $newName, 'updated_at' => now()]);
            }
        }

        foreach (RoomInventory::roomTypes() as $type) {
            DB::table('room_types')->updateOrInsert(
                ['name' => $type['name']],
                [
                    'price_monthly' => $type['price'],
                    'description' => 'Kamar '.$type['name'],
                    'facilities' => json_encode(['WiFi', 'Kamar mandi dalam']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ],
            );
        }

        return DB::table('room_types')->pluck('id', 'name')->map(fn ($id): int => (int) $id)->all();
    }

    /** @param array<string, int> $typeIds */
    private function initializeRooms(array $typeIds): void
    {
        foreach (RoomInventory::initialRooms() as $room) {
            $number = (int) $room['number'];
            $type = $number === 102 ? 'Isian' : ($number > 108 ? 'Full' : 'Kosongan');
            $existing = DB::table('rooms')->where('number', $room['number'])->exists();
            $values = [
                'room_type_id' => $typeIds[$type],
                'floor' => $number <= 106 ? 1 : 2,
                'is_active' => true,
                'updated_at' => now(),
            ];

            if (! $existing) {
                $values['status'] = $room['status'];
                $values['created_at'] = now();
            }

            DB::table('rooms')->updateOrInsert(['number' => $room['number']], $values);
        }
    }
}
