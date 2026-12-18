<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ApiV1AuthAndPublicTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_room_types_availability_and_chat_endpoints_return_json(): void
    {
        $typeId = DB::table('room_types')->insertGetId([
            'name' => 'Standar',
            'price_monthly' => 650000,
            'description' => 'Kamar kosong siap tata',
            'facilities' => json_encode(['WiFi', 'Kamar mandi dalam']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('rooms')->insert([
            ['room_type_id' => $typeId, 'number' => '101', 'floor' => 1, 'status' => 'occupied', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
            ['room_type_id' => $typeId, 'number' => '105', 'floor' => 1, 'status' => 'available', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->getJson('/api/v1/room-types')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Standar')
            ->assertJsonPath('data.0.landing_label', 'Kosongan')
            ->assertJsonPath('data.0.price_monthly', 650000);

        $this->getJson('/api/v1/rooms/availability')
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.available', 1)
            ->assertJsonPath('meta.occupied', 1);

        $this->postJson('/api/v1/chat', ['message' => 'Kamar mana yang kosong?'])
            ->assertOk()
            ->assertJsonStructure(['reply', 'source', 'actions']);
    }

    public function test_user_can_login_with_sanctum_token_inspect_profile_and_logout(): void
    {
        $tenant = User::factory()->create([
            'email' => 'wilda@rumahijo.local',
            'password' => Hash::make('RumahIjo#2026'),
            'role' => 'tenant',
            'is_active' => true,
        ]);

        $login = $this->postJson('/api/v1/auth/login', [
            'email' => 'wilda@rumahijo.local',
            'password' => 'RumahIjo#2026',
            'device_name' => 'postman-test',
        ]);

        $login->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.email', $tenant->email)
            ->assertJsonPath('user.role', 'tenant')
            ->assertJsonMissingPath('user.password');

        $token = (string) $login->json('access_token');
        $this->assertNotSame('', $token);

        $this->withToken($token)
            ->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.id', $tenant->id);

        $this->withToken($token)
            ->postJson('/api/v1/auth/logout')
            ->assertOk();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_invalid_or_inactive_login_is_rejected_and_protected_routes_enforce_roles(): void
    {
        User::factory()->create([
            'email' => 'inactive@rumahijo.local',
            'password' => Hash::make('RumahIjo#2026'),
            'role' => 'tenant',
            'is_active' => false,
        ]);

        $this->postJson('/api/v1/auth/login', [
            'email' => 'inactive@rumahijo.local',
            'password' => 'RumahIjo#2026',
        ])->assertStatus(422);

        $this->getJson('/api/v1/auth/me')->assertUnauthorized();

        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true]);
        $owner = User::factory()->create(['role' => 'owner', 'is_active' => true]);

        $tenantToken = $tenant->createToken('test')->plainTextToken;
        $ownerToken = $owner->createToken('test')->plainTextToken;

        $this->withToken($tenantToken)->getJson('/api/v1/owner/dashboard')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($ownerToken)->getJson('/api/v1/tenant/dashboard')->assertForbidden();
    }
}
