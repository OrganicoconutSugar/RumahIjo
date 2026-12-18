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
    private const DEFAULT_PASSWORD = 'RumahIjo#2026';

    private const OWNER_EMAIL = 'pemilik@rumahijo.local';

    /**
     * Daftar penghuni aktif per nomor kamar sesuai data pemilik kost.
     * Kamar 108 dan 109 dibiarkan kosong.
     *
     * @return list<array{room: string, name: string, email: string, gender: string}>
     */
    private const ROOM_OCCUPANTS = [
        ['room' => '101', 'name' => 'Wilda Simbolon', 'email' => 'wilda@rumahijo.local', 'gender' => 'female'],
        ['room' => '102', 'name' => 'Syafa Juniada', 'email' => 'syafa@rumahijo.local', 'gender' => 'female'],
        ['room' => '103', 'name' => 'Densi Fahruzi', 'email' => 'densi@rumahijo.local', 'gender' => 'male'],
        ['room' => '104', 'name' => 'Pak Erwin', 'email' => 'erwin@rumahijo.local', 'gender' => 'male'],
        ['room' => '105', 'name' => 'Kak Ruli', 'email' => 'ruli@rumahijo.local', 'gender' => 'male'],
        ['room' => '106', 'name' => 'Kak Cindi', 'email' => 'cindi@rumahijo.local', 'gender' => 'female'],
        ['room' => '107', 'name' => 'Kak Mufida', 'email' => 'mufida@rumahijo.local', 'gender' => 'female'],
        ['room' => '110', 'name' => 'Kak Rani', 'email' => 'rani@rumahijo.local', 'gender' => 'female'],
    ];

    public function run(): void
    {
        if (! app()->environment('local', 'staging')) {
            return;
        }

        $this->syncRoomTypesAndRooms();
        $this->removeLegacyDemoTenants();

        DB::table('users')->updateOrInsert(
            ['email' => self::OWNER_EMAIL],
            [
                'name' => 'Pemilik RumahIjo',
                'password' => Hash::make(self::DEFAULT_PASSWORD),
                'role' => 'owner',
                'phone' => '0851-1747-3635',
                'is_active' => true,
                'must_change_password' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]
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

        $periodStart = now()->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $tenancyEnd = $periodStart->copy()->addYear()->subDay();

        $tenancyByRoom = [];
        $userByRoom = [];

        foreach (self::ROOM_OCCUPANTS as $occupant) {
            $room = DB::table('rooms')
                ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
                ->where('rooms.number', $occupant['room'])
                ->select('rooms.id', 'room_types.price_monthly')
                ->first();

            if (! $room) {
                continue;
            }

            $existingUser = DB::table('users')->where('email', $occupant['email'])->first();
            $userPayload = [
                'name' => $occupant['name'],
                'password' => Hash::make(self::DEFAULT_PASSWORD),
                'role' => 'tenant',
                'is_active' => true,
                'must_change_password' => false,
                'updated_at' => now(),
            ];

            if (! $existingUser) {
                $userPayload['created_at'] = now();
                if ($occupant['room'] === '102') {
                    $userPayload['phone'] = '0812-7845-3321';
                    $userPayload['avatar_path'] = 'avatars/nadia-cat-avatar.jpg';
                }
            }

            DB::table('users')->updateOrInsert(['email' => $occupant['email']], $userPayload);
            $userId = (int) DB::table('users')->where('email', $occupant['email'])->value('id');
            $userByRoom[$occupant['room']] = $userId;

            DB::table('rooms')->where('id', $room->id)->update(['status' => 'occupied', 'updated_at' => now()]);

            DB::table('tenancies')->updateOrInsert(
                ['user_id' => $userId, 'room_id' => $room->id],
                [
                    'start_date' => $periodStart->toDateString(),
                    'end_date' => $tenancyEnd->toDateString(),
                    'due_day' => 5,
                    'monthly_price' => (int) $room->price_monthly,
                    'deposit_amount' => 0,
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
            $tenancyByRoom[$occupant['room']] = (int) DB::table('tenancies')
                ->where('user_id', $userId)
                ->where('room_id', $room->id)
                ->value('id');

            TenantProfile::firstOrCreate(
                ['user_id' => $userId],
                [
                    'full_name' => $occupant['name'],
                    'gender' => $occupant['gender'],
                ]
            );
        }

        // Pastikan kamar 108 dan 109 kosong tanpa kontrak aktif.
        $vacantRoomIds = DB::table('rooms')->whereIn('number', ['108', '109'])->pluck('id')->all();
        if ($vacantRoomIds !== []) {
            DB::table('tenancies')->whereIn('room_id', $vacantRoomIds)->where('status', 'active')->update([
                'status' => 'ended',
                'updated_at' => now(),
            ]);
            DB::table('rooms')->whereIn('id', $vacantRoomIds)->update([
                'status' => 'available',
                'updated_at' => now(),
            ]);
        }

        if (isset($tenancyByRoom['101'])) {
            $this->seedRoom101BillingHistory($tenancyByRoom['101'], $periodStart, $periodEnd);
        }

        if (isset($userByRoom['102'], $tenancyByRoom['102'])) {
            $this->seedRoom102SampleActivity($userByRoom['102'], $tenancyByRoom['102'], $ownerId, $periodStart, $periodEnd);
        }

        $this->call(ComputerComponentSeeder::class);
    }

    private function syncRoomTypesAndRooms(): void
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

        foreach (RoomInventory::roomTypes() as ['name' => $name, 'price' => $price]) {
            DB::table('room_types')->updateOrInsert(
                ['name' => $name],
                [
                    'price_monthly' => $price,
                    'description' => 'Kamar '.$name,
                    'facilities' => json_encode(['WiFi', 'Kamar mandi dalam']),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        $typeIds = DB::table('room_types')->pluck('id', 'name')->map(fn ($id): int => (int) $id)->all();

        foreach (RoomInventory::initialRooms() as $room) {
            $number = (int) $room['number'];
            $typeName = $number === 102 ? 'Isian' : ($number > 108 ? 'Full' : 'Kosongan');

            DB::table('rooms')->updateOrInsert(
                ['number' => $room['number']],
                [
                    'room_type_id' => $typeIds[$typeName],
                    'floor' => $number <= 106 ? 1 : 2,
                    'status' => $room['status'],
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        DB::table('rooms')
            ->whereNotIn('number', array_column(RoomInventory::initialRooms(), 'number'))
            ->update(['is_active' => false, 'updated_at' => now()]);
    }

    private function removeLegacyDemoTenants(): void
    {
        $legacyUserIds = DB::table('users')
            ->whereIn('email', ['penyewa@rumahijo.local', 'nadia@rumahijo.local'])
            ->pluck('id')
            ->all();

        if ($legacyUserIds === []) {
            return;
        }

        $tenancyIds = DB::table('tenancies')->whereIn('user_id', $legacyUserIds)->pluck('id')->all();
        if ($tenancyIds !== []) {
            $invoiceIds = DB::table('invoices')->whereIn('tenancy_id', $tenancyIds)->pluck('id')->all();
            if ($invoiceIds !== []) {
                $paymentIds = DB::table('payments')->whereIn('invoice_id', $invoiceIds)->pluck('id')->all();
                if ($paymentIds !== []) {
                    DB::table('invoice_payment')->whereIn('payment_id', $paymentIds)->delete();
                    DB::table('payments')->whereIn('id', $paymentIds)->delete();
                }
                DB::table('invoice_payment')->whereIn('invoice_id', $invoiceIds)->delete();
                DB::table('invoices')->whereIn('id', $invoiceIds)->delete();
            }
            DB::table('tenancies')->whereIn('id', $tenancyIds)->delete();
        }

        $ticketIds = DB::table('tickets')->whereIn('user_id', $legacyUserIds)->pluck('id')->all();
        if ($ticketIds !== []) {
            DB::table('ticket_messages')->whereIn('ticket_id', $ticketIds)->delete();
            DB::table('tickets')->whereIn('id', $ticketIds)->delete();
        }

        DB::table('ticket_messages')->whereIn('sender_id', $legacyUserIds)->delete();
        DB::table('notification_deliveries')->whereIn('user_id', $legacyUserIds)->delete();
        DB::table('audit_logs')->whereIn('actor_id', $legacyUserIds)->update(['actor_id' => null]);
        DB::table('tenant_profiles')->whereIn('user_id', $legacyUserIds)->delete();
        DB::table('notifications')->whereIn('user_id', $legacyUserIds)->delete();
        DB::table('calendar_events')->whereIn('user_id', $legacyUserIds)->delete();
        DB::table('users')->whereIn('id', $legacyUserIds)->delete();
    }

    private function seedRoom101BillingHistory(int $tenancyId, Carbon $periodStart, Carbon $periodEnd): void
    {
        $rent = 650000;
        $utilityHistory = [
            3 => ['water_amount' => 30000, 'water_usage_m3' => 4.2, 'electricity_amount' => 55000, 'electricity_usage_kwh' => 36.0],
            2 => ['water_amount' => 35000, 'water_usage_m3' => 4.9, 'electricity_amount' => 60000, 'electricity_usage_kwh' => 39.5],
            1 => ['water_amount' => 32000, 'water_usage_m3' => 4.5, 'electricity_amount' => 58000, 'electricity_usage_kwh' => 38.0],
        ];

        foreach ($utilityHistory as $monthsAgo => $utility) {
            $historyStart = $periodStart->copy()->subMonths($monthsAgo);
            $historyEnd = $historyStart->copy()->endOfMonth();
            DB::table('invoices')->updateOrInsert(
                ['number' => 'RIJ-101-'.$historyStart->format('Y-m')],
                [
                    'tenancy_id' => $tenancyId,
                    'type' => 'rent',
                    'period_start' => $historyStart->toDateString(),
                    'period_end' => $historyEnd->toDateString(),
                    'amount' => $rent + $utility['water_amount'] + $utility['electricity_amount'],
                    'rent_amount' => $rent,
                    'water_amount' => $utility['water_amount'],
                    'water_usage_m3' => $utility['water_usage_m3'],
                    'electricity_amount' => $utility['electricity_amount'],
                    'electricity_usage_kwh' => $utility['electricity_usage_kwh'],
                    'late_fee_amount' => 0,
                    'due_date' => $historyStart->copy()->day(5)->toDateString(),
                    'status' => 'paid',
                    'paid_at' => $historyStart->copy()->day(3)->setTime(10, 0)->toDateTimeString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        DB::table('invoices')->updateOrInsert(
            ['number' => 'RIJ-101-'.$periodStart->format('Y-m')],
            [
                'tenancy_id' => $tenancyId,
                'type' => 'rent',
                'period_start' => $periodStart->toDateString(),
                'period_end' => $periodEnd->toDateString(),
                'amount' => $rent + 30000,
                'rent_amount' => $rent,
                'water_amount' => 30000,
                'water_usage_m3' => 4.2,
                'electricity_amount' => 0,
                'electricity_usage_kwh' => null,
                'late_fee_amount' => 0,
                'due_date' => $periodEnd->toDateString(),
                'status' => 'unpaid',
                'paid_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]
        );
    }

    private function seedRoom102SampleActivity(int $userId, int $tenancyId, int $ownerId, Carbon $periodStart, Carbon $periodEnd): void
    {
        TenantProfile::updateOrCreate(
            ['user_id' => $userId],
            [
                'full_name' => 'Syafa Juniada',
                'gender' => 'female',
                'birth_place' => 'Palembang',
                'birth_date' => '2001-06-14',
                'nik' => '1671045406010002',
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

        $januaryStart = $periodStart->copy()->setMonth(1)->startOfMonth();
        $januaryEnd = $januaryStart->copy()->endOfMonth();

        $invoices = [
            [
                'number' => 'RIJ-102-AIR-'.$januaryStart->format('Y-m'),
                'type' => 'water',
                'period_start' => $januaryStart->toDateString(),
                'period_end' => $januaryEnd->toDateString(),
                'amount' => 35000,
                'rent_amount' => 0,
                'water_amount' => 30000,
                'water_usage_m3' => 4.5,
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
                'amount' => 705000,
                'rent_amount' => 700000,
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
                'water_usage_m3' => 4.2,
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
                'amount' => 700000,
                'rent_amount' => 700000,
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
                    ['sender_id' => $userId, 'body' => 'Halo Pak/Bu, izin bertanya apakah saya boleh menambah gantungan baju tempel di dinding kamar 102?', 'read_at' => now()->subDays(12), 'created_at' => now()->subDays(13)],
                    ['sender_id' => $ownerId, 'body' => 'Disetujui ya Kak Syafa. Silakan dipasang menggunakan gantungan tempel agar dinding tetap rapi.', 'read_at' => now()->subDays(12), 'created_at' => now()->subDays(12)],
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
                    ['sender_id' => $userId, 'body' => 'Permisi Pak/Bu, apakah denda keterlambatan Rp5.000 pada tunggakan bulan Januari bisa dihapus jika saya bayar minggu ini?', 'read_at' => now()->subDays(6), 'created_at' => now()->subDays(7)],
                    ['sender_id' => $ownerId, 'body' => 'Mohon maaf belum bisa disetujui ya Kak Syafa. Sesuai ketentuan kost, denda keterlambatan Rp5.000 per tagihan yang melewati jatuh tempo tetap berlaku.', 'read_at' => now()->subDays(6), 'created_at' => now()->subDays(6)],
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
                    ['sender_id' => $userId, 'body' => 'Halo Pak/Bu, keran air di kamar mandi kamar 102 menetes terus meskipun sudah ditutup rapat. Mohon bantuannya untuk dicek.', 'read_at' => now()->subHours(8), 'created_at' => now()->subDay()],
                    ['sender_id' => $ownerId, 'body' => 'Terima kasih laporannya Kak Syafa. Saat ini sedang dikerjakan oleh tukang untuk penggantian seal keran kamar 102.', 'read_at' => null, 'created_at' => now()->subHours(5)],
                ],
            ],
        ];

        foreach ($tickets as $ticketData) {
            $messages = $ticketData['messages'];
            unset($ticketData['messages']);
            DB::table('tickets')->updateOrInsert(
                ['user_id' => $userId, 'subject' => $ticketData['subject']],
                [...$ticketData, 'created_at' => $messages[0]['created_at'], 'updated_at' => $ticketData['last_message_at']]
            );
            $ticketId = (int) DB::table('tickets')->where('user_id', $userId)->where('subject', $ticketData['subject'])->value('id');
            foreach ($messages as $message) {
                DB::table('ticket_messages')->updateOrInsert(
                    ['ticket_id' => $ticketId, 'sender_id' => $message['sender_id'], 'body' => $message['body']],
                    ['attachments' => json_encode([]), 'read_at' => $message['read_at'], 'created_at' => $message['created_at'], 'updated_at' => $message['created_at']]
                );
            }
        }
    }
}
