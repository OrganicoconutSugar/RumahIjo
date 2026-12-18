<?php

namespace Tests\Feature;

use App\Models\ComputerComponent;
use App\Models\User;
use Database\Seeders\ComputerComponentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ComputerComponentApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_scenario_01_and_02_register_succeeds_and_rejects_duplicate_email(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Fairuz Ad Dailamy Harits',
            'email' => 'fairuz.demo@example.com',
            'password' => 'password123',
        ]);

        $response->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.name', 'Fairuz Ad Dailamy Harits')
            ->assertJsonPath('user.email', 'fairuz.demo@example.com')
            ->assertJsonMissingPath('user.password');

        $this->assertNotEmpty($response->json('access_token'));
        $this->assertDatabaseHas('users', ['email' => 'fairuz.demo@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Duplicate User',
            'email' => 'fairuz.demo@example.com',
            'password' => 'password123',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_scenario_03_and_04_login_succeeds_and_rejects_wrong_password_with_401(): void
    {
        User::factory()->create([
            'name' => 'Fairuz',
            'email' => 'fairuz.login@example.com',
            'password' => 'password123',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => 'fairuz.login@example.com',
            'password' => 'password123',
        ]);

        $login->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.email', 'fairuz.login@example.com')
            ->assertJsonMissingPath('user.password');

        $this->assertNotEmpty($login->json('access_token'));

        $this->postJson('/api/login', [
            'email' => 'fairuz.login@example.com',
            'password' => 'wrong-password',
        ])->assertUnauthorized();
    }

    public function test_scenario_05_06_and_12_public_index_show_and_missing_id_return_expected_statuses(): void
    {
        $this->seed(ComputerComponentSeeder::class);
        $this->seed(ComputerComponentSeeder::class);

        $this->assertGreaterThanOrEqual(5, ComputerComponent::query()->count());

        $indexResponse = $this->getJson('/api/computer-components');
        $indexResponse->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'type', 'price', 'created_at', 'updated_at'],
                ],
            ]);

        $this->getJson('/api/computer-components?type=CPU')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.type', 'CPU');

        $component = ComputerComponent::query()->firstOrFail();

        $this->getJson('/api/computer-components/'.$component->id)
            ->assertOk()
            ->assertJsonPath('data.id', $component->id)
            ->assertJsonPath('data.name', $component->name)
            ->assertJsonPath('data.type', $component->type)
            ->assertJsonPath('data.price', $component->price);

        $this->getJson('/api/computer-components/99999')
            ->assertNotFound();
    }

    public function test_scenario_07_08_and_09_store_requires_token_validates_payload_and_creates_component(): void
    {
        $this->postJson('/api/computer-components', [
            'name' => 'Noctua NH-D15',
            'type' => 'Cooling',
            'price' => 1890000,
        ])->assertUnauthorized();

        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $created = $this->withToken($token)->postJson('/api/computer-components', [
            'name' => 'Noctua NH-D15 chromax.black',
            'type' => 'Cooling',
            'price' => 1890000,
        ]);

        $created->assertCreated()
            ->assertJsonPath('data.name', 'Noctua NH-D15 chromax.black')
            ->assertJsonPath('data.type', 'Cooling')
            ->assertJsonPath('data.price', 1890000);

        $this->assertDatabaseHas('computer_components', [
            'name' => 'Noctua NH-D15 chromax.black',
            'type' => 'Cooling',
            'price' => 1890000,
        ]);

        $this->withToken($token)->postJson('/api/computer-components', [
            'name' => '',
            'type' => 'InvalidCategory',
            'price' => -50000,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name', 'type', 'price']);
    }

    public function test_scenario_10_11_13_and_14_put_patch_delete_and_accessing_deleted_record(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('test-token')->plainTextToken;

        $component = ComputerComponent::factory()->create([
            'name' => 'Noctua NH-D15',
            'type' => 'Cooling',
            'price' => 1890000,
        ]);

        // PUT requires all fields
        $this->withToken($token)->putJson('/api/computer-components/'.$component->id, [
            'name' => 'Incomplete Update Only Name',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['type', 'price']);

        // Scenario 10: PUT full update -> 200
        $this->withToken($token)->putJson('/api/computer-components/'.$component->id, [
            'name' => 'Noctua NH-D15 G2',
            'type' => 'Cooling',
            'price' => 2350000,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Noctua NH-D15 G2')
            ->assertJsonPath('data.type', 'Cooling')
            ->assertJsonPath('data.price', 2350000);

        // Scenario 11: PATCH partial update -> 200
        $this->withToken($token)->patchJson('/api/computer-components/'.$component->id, [
            'price' => 2190000,
        ])->assertOk()
            ->assertJsonPath('data.name', 'Noctua NH-D15 G2')
            ->assertJsonPath('data.price', 2190000);

        // Scenario 13: DELETE -> 204
        $this->withToken($token)->deleteJson('/api/computer-components/'.$component->id)
            ->assertNoContent();

        $this->assertDatabaseMissing('computer_components', ['id' => $component->id]);

        // Scenario 14: GET deleted record -> 404
        $this->getJson('/api/computer-components/'.$component->id)
            ->assertNotFound();
    }

    public function test_scenario_15_16_17_and_18_profile_valid_fake_logout_and_revoked_token(): void
    {
        $user = User::factory()->create([
            'name' => 'Fairuz Profile',
            'email' => 'fairuz.profile@example.com',
        ]);
        $token = $user->createToken('test-token')->plainTextToken;

        // Scenario 15: Profile with valid token -> 200
        $this->withToken($token)->getJson('/api/profile')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonPath('data.email', 'fairuz.profile@example.com');

        // Scenario 16: Profile with fake token -> 401
        Auth::forgetGuards();
        $this->withToken('token-palsu-tidak-valid')->getJson('/api/profile')
            ->assertUnauthorized();

        // Scenario 17: Logout -> 200
        Auth::forgetGuards();
        $this->withToken($token)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logout berhasil.');

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Scenario 18: Profile with revoked token after logout -> 401
        Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/profile')
            ->assertUnauthorized();
    }
}
