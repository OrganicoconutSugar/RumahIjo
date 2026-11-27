<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ThemeToggleTest extends TestCase
{
    use RefreshDatabase;

    private function tenant(array $attributes = []): User
    {
        return User::factory()->create(['role' => 'tenant', ...$attributes])->refresh();
    }

    public static function validThemes(): array
    {
        return ['dark' => ['dark'], 'light' => ['light'], 'system' => ['system']];
    }

    #[DataProvider('validThemes')]
    public function test_tenant_saves_the_chosen_theme(string $theme): void
    {
        $user = $this->tenant(['theme' => $theme === 'dark' ? 'light' : 'dark']);

        $this->actingAs($user)->patch('/penyewa/pengaturan/tema', ['theme' => $theme])->assertRedirect();

        $this->assertSame($theme, $user->fresh()->theme);
    }

    public function test_saved_theme_is_shared_with_every_portal_page(): void
    {
        $user = $this->tenant(['theme' => 'dark']);

        $this->actingAs($user)->get('/penyewa/dashboard')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('portal.user.theme', 'dark'));
    }

    public function test_rejects_an_unknown_theme_and_keeps_the_current_one(): void
    {
        $user = $this->tenant(['theme' => 'light']);

        $this->actingAs($user)->patch('/penyewa/pengaturan/tema', ['theme' => 'black'])->assertSessionHasErrors('theme');

        $this->assertSame('light', $user->fresh()->theme);
    }

    public function test_requires_a_theme_value(): void
    {
        $user = $this->tenant();

        $this->actingAs($user)->patch('/penyewa/pengaturan/tema', [])->assertSessionHasErrors('theme');
    }

    public function test_only_changes_the_theme_of_the_signed_in_tenant(): void
    {
        $user = $this->tenant(['theme' => 'light']);
        $other = $this->tenant(['theme' => 'light']);

        $this->actingAs($user)->patch('/penyewa/pengaturan/tema', ['theme' => 'dark', 'user_id' => $other->id, 'role' => 'owner'])->assertRedirect();

        $this->assertSame('light', $other->fresh()->theme);
        $this->assertSame('tenant', $user->fresh()->role);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->patch('/penyewa/pengaturan/tema', ['theme' => 'dark'])->assertRedirect('/login');
    }

    public function test_owner_is_forbidden_with_403(): void
    {
        $owner = $this->tenant(['role' => 'owner', 'theme' => 'light']);

        $this->actingAs($owner)->patch('/penyewa/pengaturan/tema', ['theme' => 'dark'])->assertForbidden();

        $this->assertSame('light', $owner->fresh()->theme);
    }

    public function test_tenant_with_an_initial_password_can_still_change_the_theme(): void
    {
        $user = $this->tenant(['must_change_password' => true, 'password' => Hash::make('Start1234'), 'theme' => 'light']);

        $this->actingAs($user)->patch('/penyewa/pengaturan/tema', ['theme' => 'dark'])->assertRedirect();

        $this->assertSame('dark', $user->fresh()->theme);
    }
}
