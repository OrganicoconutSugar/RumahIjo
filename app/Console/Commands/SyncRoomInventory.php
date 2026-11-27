<?php

namespace App\Console\Commands;

use App\Services\RoomInventory;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SyncRoomInventory extends Command
{
    protected $signature = 'rooms:sync-inventory {--initialize-statuses : Terapkan status awal sesuai daftar pemilik}';

    protected $description = 'Aktifkan kamar 101–110 dan arsipkan nomor lainnya tanpa menghapus riwayat sewa';

    public function handle(): int
    {
        $initialRooms = RoomInventory::initialRooms();
        $numbers = array_column($initialRooms, 'number');
        $existing = DB::table('rooms')->whereIn('number', $numbers)->pluck('number')->all();
        $missing = array_diff($numbers, $existing);
        if ($missing) {
            $this->error('Kamar belum lengkap: '.implode(', ', $missing).'. Tidak ada data yang diubah.');

            return self::FAILURE;
        }

        DB::transaction(function () use ($initialRooms, $numbers): void {
            DB::table('rooms')->whereNotIn('number', $numbers)->update(['is_active' => false, 'updated_at' => now()]);
            DB::table('rooms')->whereIn('number', $numbers)->update(['is_active' => true, 'updated_at' => now()]);
            if ($this->option('initialize-statuses')) {
                foreach ($initialRooms as $room) {
                    DB::table('rooms')->where('number', $room['number'])->update(['status' => $room['status'], 'updated_at' => now()]);
                }
            }
        });

        $this->info('10 kamar aktif. Riwayat kamar yang diarsipkan tetap tersimpan.');

        return self::SUCCESS;
    }
}
