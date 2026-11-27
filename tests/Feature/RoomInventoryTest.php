<?php

namespace Tests\Feature;

use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RoomInventoryTest extends TestCase
{
    use RefreshDatabase;

    private function createRooms(array $numbers): void
    {
        $type = DB::table('room_types')->insertGetId(['name' => 'Standar', 'price_monthly' => 850000]);
        foreach ($numbers as $number) {
            DB::table('rooms')->insert(['room_type_id' => $type, 'number' => (string) $number, 'floor' => 1, 'status' => 'available', 'notes' => 'Catatan internal']);
        }
    }

    public function test_landing_and_api_read_updated_active_room_statuses_from_the_same_database(): void
    {
        $this->createRooms([101, 106, 111]);
        DB::table('rooms')->where('number', '111')->update(['is_active' => false]);
        DB::table('rooms')->where('number', '101')->update(['status' => 'occupied']);
        $initial = [['number' => '101', 'status' => 'occupied'], ['number' => '106', 'status' => 'available']];

        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('availability', $initial));
        $this->getJson('/api/kamar/ketersediaan')->assertOk()->assertExactJson($initial)->assertHeader('Cache-Control', 'no-store, private');

        DB::table('rooms')->where('number', '106')->update(['status' => 'occupied']);

        $updated = [['number' => '101', 'status' => 'occupied'], ['number' => '106', 'status' => 'occupied']];
        $this->get('/')->assertOk()->assertInertia(fn ($page) => $page->where('availability', $updated));
        $this->getJson('/api/kamar/ketersediaan')->assertOk()->assertExactJson($updated);
    }

    public function test_availability_poll_returns_latest_public_room_data_without_reloading_other_props(): void
    {
        $this->createRooms([101, 106]);
        DB::table('rooms')->where('number', '106')->update(['status' => 'occupied']);
        $version = app(HandleInertiaRequests::class)->version(Request::create('/'));

        $this->get('/', ['X-Inertia' => 'true', 'X-Inertia-Version' => $version, 'X-Inertia-Partial-Component' => 'Landing', 'X-Inertia-Partial-Data' => 'availability'])
            ->assertOk()
            ->assertJsonPath('props.availability', [['number' => '101', 'status' => 'available'], ['number' => '106', 'status' => 'occupied']])
            ->assertJsonMissingPath('props.roomTypes')
            ->assertJsonMissingPath('props.availability.0.notes');
    }

    public function test_inventory_sync_initializes_ten_rooms_without_deleting_archived_rental_history(): void
    {
        $this->createRooms(range(101, 112));
        $user = User::factory()->create();
        $historicalRoom = DB::table('rooms')->where('number', '111')->value('id');
        $tenancy = DB::table('tenancies')->insertGetId(['user_id' => $user->id, 'room_id' => $historicalRoom, 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'due_day' => 5, 'monthly_price' => 850000, 'deposit_amount' => 0, 'status' => 'ended']);
        $invoice = DB::table('invoices')->insertGetId(['tenancy_id' => $tenancy, 'number' => 'ARCHIVE-111', 'type' => 'rent', 'period_start' => '2026-01-01', 'period_end' => '2026-01-31', 'amount' => 850000, 'due_date' => '2026-01-05', 'status' => 'paid']);

        $this->artisan('rooms:sync-inventory', ['--initialize-statuses' => true])->assertSuccessful();

        $this->assertSame(['101', '102', '103', '104', '105', '106', '107', '108', '109', '110'], DB::table('rooms')->where('is_active', true)->orderBy('number')->pluck('number')->all());
        $this->assertSame(['101', '102', '103', '104', '106', '107', '108', '110'], DB::table('rooms')->where('is_active', true)->where('status', 'occupied')->orderBy('number')->pluck('number')->all());
        $this->assertSame(['105', '109'], DB::table('rooms')->where('is_active', true)->where('status', 'available')->orderBy('number')->pluck('number')->all());
        $this->assertDatabaseCount('rooms', 12);
        $this->assertDatabaseHas('rooms', ['id' => $historicalRoom, 'is_active' => false]);
        $this->assertDatabaseHas('tenancies', ['id' => $tenancy, 'room_id' => $historicalRoom]);
        $this->assertDatabaseHas('invoices', ['id' => $invoice, 'tenancy_id' => $tenancy, 'status' => 'paid']);
    }

    public function test_inventory_sync_keeps_later_status_changes_unless_initialization_is_explicitly_requested(): void
    {
        $this->createRooms(range(101, 110));
        DB::table('rooms')->where('number', '106')->update(['status' => 'occupied']);

        $this->artisan('rooms:sync-inventory')->assertSuccessful();

        $this->assertDatabaseHas('rooms', ['number' => '106', 'status' => 'occupied']);
    }

    public function test_inventory_sync_refuses_incomplete_rooms_without_changing_other_records(): void
    {
        $this->createRooms([101, 111]);

        $this->artisan('rooms:sync-inventory', ['--initialize-statuses' => true])->assertFailed();

        $this->assertDatabaseHas('rooms', ['number' => '101', 'status' => 'available', 'is_active' => true]);
        $this->assertDatabaseHas('rooms', ['number' => '111', 'status' => 'available', 'is_active' => true]);
    }
}
