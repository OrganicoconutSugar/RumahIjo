<?php

namespace Database\Seeders;

use App\Models\TenantProfile;
use App\Services\RoomInventory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    private const TENANT_EMAIL = 'penyewa@rumahijo.local';

    private const TENANT_PASSWORD = 'RumahIjo#2026';

    private const SECOND_TENANT_EMAIL = 'nadia@rumahijo.local';

    private const OWNER_EMAIL = 'pemilik@rumahijo.local';

    public function run(): void
    {
        if (! app()->environment('local', 'staging')) {
            return;
        }
        foreach (RoomInventory::roomTypes() as ['name' => $name, 'price' => $price]) {
            DB::table('room_types')->updateOrInsert(['name' => $name], ['price_monthly' => $price, 'description' => 'Kamar '.$name, 'facilities' => json_encode(['WiFi', 'Kamar mandi dalam']), 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach (RoomInventory::initialRooms() as $room) {
            $i = (int) $room['number'];
            DB::table('rooms')->updateOrInsert(['number' => $room['number']], ['room_type_id' => ($i === 102 ? 2 : ($i > 108 ? 3 : 1)), 'floor' => $i <= 106 ? 1 : 2, 'status' => $room['status'], 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
        }
        DB::table('rooms')->whereNotIn('number', array_column(RoomInventory::initialRooms(), 'number'))->update(['is_active' => false, 'updated_at' => now()]);

        DB::table('users')->updateOrInsert(
            ['email' => self::TENANT_EMAIL],
            ['name' => 'Penyewa RumahIjo', 'password' => Hash::make(self::TENANT_PASSWORD), 'role' => 'tenant', 'is_active' => true, 'must_change_password' => false, 'created_at' => now(), 'updated_at' => now()]
        );

        $userId = DB::table('users')->where('email', self::TENANT_EMAIL)->value('id');
        $roomId = DB::table('rooms')->where('number', '101')->value('id');
        DB::table('rooms')->where('id', $roomId)->update(['status' => 'occupied', 'updated_at' => now()]);

        $periodStart = now()->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $tenancyEnd = $periodStart->copy()->addYear()->subDay();

        DB::table('tenancies')->updateOrInsert(
            ['user_id' => $userId, 'room_id' => $roomId],
            ['start_date' => $periodStart->toDateString(), 'end_date' => $tenancyEnd->toDateString(), 'due_day' => 5, 'monthly_price' => 5000, 'deposit_amount' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]
        );

        $tenancyId = DB::table('tenancies')->where('user_id', $userId)->where('room_id', $roomId)->value('id');

        $utilityHistory = [
            3 => ['water_amount' => 3000, 'water_usage_m3' => 0.6, 'electricity_amount' => 6000, 'electricity_usage_kwh' => 4.0],
            2 => ['water_amount' => 4500, 'water_usage_m3' => 0.9, 'electricity_amount' => 7500, 'electricity_usage_kwh' => 5.0],
            1 => ['water_amount' => 4000, 'water_usage_m3' => 0.8, 'electricity_amount' => 6500, 'electricity_usage_kwh' => 4.3],
        ];

        foreach ($utilityHistory as $monthsAgo => $utility) {
            $historyStart = $periodStart->copy()->subMonths($monthsAgo);
            $historyEnd = $historyStart->copy()->endOfMonth();
            DB::table('invoices')->updateOrInsert(
                ['number' => 'RIJ-PENYEWA-'.$historyStart->format('Y-m')],
                ['tenancy_id' => $tenancyId, 'type' => 'rent', 'period_start' => $historyStart->toDateString(), 'period_end' => $historyEnd->toDateString(), 'amount' => 5000 + $utility['water_amount'] + $utility['electricity_amount'], 'rent_amount' => 5000, 'water_amount' => $utility['water_amount'], 'water_usage_m3' => $utility['water_usage_m3'], 'electricity_amount' => $utility['electricity_amount'], 'electricity_usage_kwh' => $utility['electricity_usage_kwh'], 'late_fee_amount' => 0, 'due_date' => $historyStart->copy()->day(5)->toDateString(), 'status' => 'paid', 'paid_at' => $historyStart->copy()->day(3)->setTime(10, 0)->toDateTimeString(), 'created_at' => now(), 'updated_at' => now()]
            );
        }

        DB::table('invoices')->updateOrInsert(
            ['number' => 'RIJ-PENYEWA-'.$periodStart->format('Y-m')],
            ['tenancy_id' => $tenancyId, 'type' => 'rent', 'period_start' => $periodStart->toDateString(), 'period_end' => $periodEnd->toDateString(), 'amount' => 15000, 'rent_amount' => 5000, 'water_amount' => 5000, 'water_usage_m3' => null, 'electricity_amount' => 5000, 'electricity_usage_kwh' => null, 'late_fee_amount' => 0, 'due_date' => $periodEnd->toDateString(), 'status' => 'unpaid', 'paid_at' => null, 'created_at' => now(), 'updated_at' => now()]
        );

        $this->seedRoom102Tenant($periodStart, $periodEnd);
    }

    private function seedRoom102Tenant(Carbon $periodStart, Carbon $periodEnd): void
    {
        DB::table('users')->updateOrInsert(
            ['email' => self::OWNER_EMAIL],
            ['name' => 'Pemilik RumahIjo', 'password' => Hash::make(self::TENANT_PASSWORD), 'role' => 'owner', 'phone' => '0851-1747-3635', 'is_active' => true, 'must_change_password' => false, 'created_at' => now(), 'updated_at' => now()]
        );
        $ownerId = (int) DB::table('users')->where('email', self::OWNER_EMAIL)->value('id');

        DB::table('announcements')->updateOrInsert(
            ['title' => 'Jadwal pembersihan tandon air bulanan'],
            [
                'author_id' => $ownerId,
                'body' => 'Pembersihan rutin tandon air PDAM dilakukan setiap hari Minggu pekan pertama pukul 09.00–11.00 WIB. Mohon menampung air secukupnya sebelumnya.',
                'published_at' => now()->subDays(2),
                'expires_at' => null,
                'created_at' => now()->subDays(2),
                'updated_at' => now()->subDays(2),
            ]
        );

        DB::table('users')->updateOrInsert(
            ['email' => self::SECOND_TENANT_EMAIL],
            [
                'name' => 'Nadia Kusuma Putri',
                'password' => Hash::make(self::TENANT_PASSWORD),
                'role' => 'tenant',
                'phone' => '0812-7845-3321',
                'avatar_path' => 'avatars/nadia-cat-avatar.jpg',
                'is_active' => true,
                'must_change_password' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $nadiaId = (int) DB::table('users')->where('email', self::SECOND_TENANT_EMAIL)->value('id');

        TenantProfile::updateOrCreate(
            ['user_id' => $nadiaId],
            [
                'full_name' => 'Nadia Kusuma Putri',
                'gender' => 'female',
                'birth_place' => 'Palembang',
                'birth_date' => '2001-05-14',
                'nik' => '1671045405010002',
                'occupation' => 'Mahasiswi',
                'institution' => 'Universitas Sriwijaya',
                'origin_address' => 'Jl. Demang Lebar Daun No. 48, Kel. Lorok Pakjo, Kec. Ilir Barat I, Palembang',
                'emergency_name' => 'Siti Rahmawati',
                'emergency_relation' => 'Ibu',
                'emergency_phone' => '0813-6721-9044',
                'ktp_path' => 'ktp/contoh-ktp-nadia.png',
                'consent_at' => now(),
                'completed_at' => now(),
            ]
        );

        $room102Id = (int) DB::table('rooms')->where('number', '102')->value('id');
        DB::table('rooms')->where('id', $room102Id)->update(['status' => 'occupied', 'updated_at' => now()]);

        $januaryStart = $periodStart->copy()->setMonth(1)->startOfMonth();
        $januaryEnd = $januaryStart->copy()->endOfMonth();

        DB::table('tenancies')->updateOrInsert(
            ['user_id' => $nadiaId, 'room_id' => $room102Id],
            [
                'start_date' => $januaryStart->toDateString(),
                'end_date' => $periodEnd->toDateString(),
                'due_day' => 5,
                'monthly_price' => 30000,
                'deposit_amount' => 0,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
        $tenancyId = (int) DB::table('tenancies')->where('user_id', $nadiaId)->where('room_id', $room102Id)->value('id');

        $invoices = [
            [
                'number' => 'RIJ-102-AIR-'.$januaryStart->format('Y-m'),
                'type' => 'water',
                'period_start' => $januaryStart->toDateString(),
                'period_end' => $januaryEnd->toDateString(),
                'amount' => 15000,
                'rent_amount' => 0,
                'water_amount' => 10000,
                'water_usage_m3' => 2.0,
                'electricity_amount' => 0,
                'electricity_usage_kwh' => null,
                'late_fee_amount' => 5000,
                'due_date' => $januaryStart->copy()->day(5)->toDateString(),
                'status' => 'overdue',
                'paid_at' => null,
            ],
            [
                'number' => 'RIJ-102-SEWA-'.$januaryStart->format('Y-m'),
                'type' => 'rent',
                'period_start' => $januaryStart->toDateString(),
                'period_end' => $januaryEnd->toDateString(),
                'amount' => 35000,
                'rent_amount' => 30000,
                'water_amount' => 0,
                'water_usage_m3' => null,
                'electricity_amount' => 0,
                'electricity_usage_kwh' => null,
                'late_fee_amount' => 5000,
                'due_date' => $januaryStart->copy()->day(5)->toDateString(),
                'status' => 'overdue',
                'paid_at' => null,
            ],
            [
                'number' => 'RIJ-102-AIR-'.$periodStart->format('Y-m'),
                'type' => 'water',
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'amount' => 30000,
                'rent_amount' => 0,
                'water_amount' => 30000,
                'water_usage_m3' => 6.0,
                'electricity_amount' => 0,
                'electricity_usage_kwh' => null,
                'late_fee_amount' => 0,
                'due_date' => $periodEnd->toDateString(),
                'status' => 'unpaid',
                'paid_at' => null,
            ],
            [
                'number' => 'RIJ-102-SEWA-'.$periodStart->format('Y-m'),
                'type' => 'rent',
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'amount' => 30000,
                'rent_amount' => 30000,
                'water_amount' => 0,
                'water_usage_m3' => null,
                'electricity_amount' => 0,
                'electricity_usage_kwh' => null,
                'late_fee_amount' => 0,
                'due_date' => $periodEnd->toDateString(),
                'status' => 'unpaid',
                'paid_at' => null,
            ],
        ];

        foreach ($invoices as $invoice) {
            DB::table('invoices')->updateOrInsert(
                ['number' => $invoice['number']],
                [...$invoice, 'tenancy_id' => $tenancyId, 'created_at' => now(), 'updated_at' => now()]
            );
        }

        $tickets = [
            [
                'subject' => 'Permintaan penambahan gantungan dinding kamar 102',
                'category' => 'Fasilitas',
                'priority' => 'normal',
                'status' => 'approved',
                'last_message_at' => now()->subDays(12),
                'closed_at' => null,
                'messages' => [
                    ['sender_id' => $nadiaId, 'body' => 'Halo Pak/Bu, izin bertanya apakah saya boleh menambah gantungan baju tempel di dinding kamar 102?', 'read_at' => now()->subDays(12), 'created_at' => now()->subDays(13)],
                    ['sender_id' => $ownerId, 'body' => 'Disetujui ya Mbak Nadia. Silakan dipasang menggunakan gantungan tempel agar dinding tetap rapi.', 'read_at' => now()->subDays(12), 'created_at' => now()->subDays(12)],
                ],
            ],
            [
                'subject' => 'Pengajuan penghapusan denda tunggakan Januari',
                'category' => 'Pembayaran',
                'priority' => 'normal',
                'status' => 'rejected',
                'last_message_at' => now()->subDays(6),
                'closed_at' => null,
                'messages' => [
                    ['sender_id' => $nadiaId, 'body' => 'Permisi Pak/Bu, apakah denda keterlambatan Rp5.000 pada tunggakan bulan Januari bisa dihapus jika saya bayar minggu ini?', 'read_at' => now()->subDays(6), 'created_at' => now()->subDays(7)],
                    ['sender_id' => $ownerId, 'body' => 'Mohon maaf belum bisa disetujui ya Mbak Nadia. Sesuai ketentuan kost, denda keterlambatan Rp5.000 per tagihan yang melewati jatuh tempo tetap berlaku.', 'read_at' => now()->subDays(6), 'created_at' => now()->subDays(6)],
                ],
            ],
            [
                'subject' => 'Keran kamar mandi kamar 102 menetes',
                'category' => 'Fasilitas',
                'priority' => 'tinggi',
                'status' => 'in_progress',
                'last_message_at' => now()->subHours(5),
                'closed_at' => null,
                'messages' => [
                    ['sender_id' => $nadiaId, 'body' => 'Halo Pak/Bu, keran air di kamar mandi kamar 102 menetes terus meskipun sudah ditutup rapat. Mohon bantuannya untuk dicek.', 'read_at' => now()->subHours(8), 'created_at' => now()->subDay()],
                    ['sender_id' => $ownerId, 'body' => 'Terima kasih laporannya Mbak Nadia. Saat ini sedang dikerjakan oleh tukang untuk penggantian seal keran kamar 102.', 'read_at' => null, 'created_at' => now()->subHours(5)],
                ],
            ],
        ];

        foreach ($tickets as $ticketData) {
            $messages = $ticketData['messages'];
            unset($ticketData['messages']);
            DB::table('tickets')->updateOrInsert(
                ['user_id' => $nadiaId, 'subject' => $ticketData['subject']],
                [...$ticketData, 'created_at' => $messages[0]['created_at'], 'updated_at' => $ticketData['last_message_at']]
            );
            $ticketId = (int) DB::table('tickets')->where('user_id', $nadiaId)->where('subject', $ticketData['subject'])->value('id');
            foreach ($messages as $message) {
                DB::table('ticket_messages')->updateOrInsert(
                    ['ticket_id' => $ticketId, 'sender_id' => $message['sender_id'], 'body' => $message['body']],
                    ['attachments' => json_encode([]), 'read_at' => $message['read_at'], 'created_at' => $message['created_at'], 'updated_at' => $message['created_at']]
                );
            }
        }
    }
}
