<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class InitializeProductionTest extends TestCase
{
    use RefreshDatabase;

    public function test_initializes_the_production_catalog_without_demo_users(): void
    {
        $this->artisan('rumahijo:initialize-production', ['--without-owner' => true])->assertSuccessful();

        $this->assertDatabaseCount('room_types', 3);
        $this->assertDatabaseCount('rooms', 10);
        $this->assertDatabaseCount('users', 0);
        $this->assertSame(['Standar' => 500000, 'Deluxe' => 700000, 'Premium' => 850000], DB::table('room_types')->orderBy('id')->pluck('price_monthly', 'name')->map(fn ($price): int => (int) $price)->all());
        $this->assertSame(['105', '109'], DB::table('rooms')->where('status', 'available')->orderBy('number')->pluck('number')->all());
    }

    public function test_rerunning_initialization_preserves_an_existing_room_status(): void
    {
        $this->artisan('rumahijo:initialize-production', ['--without-owner' => true])->assertSuccessful();
        DB::table('rooms')->where('number', '101')->update(['status' => 'maintenance']);

        $this->artisan('rumahijo:initialize-production', ['--without-owner' => true])->assertSuccessful();

        $this->assertSame('maintenance', DB::table('rooms')->where('number', '101')->value('status'));
    }
}
