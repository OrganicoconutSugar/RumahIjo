<?php

namespace Tests\Feature;

use App\Models\TenantProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PortalFlowsTest extends TestCase
{
    use RefreshDatabase;

    public function test_tenant_pages_require_an_active_tenant(): void
    {
        $this->get('/penyewa/kamar')->assertRedirect('/login');
        $owner = User::factory()->create(['role' => 'owner'])->refresh();
        $this->actingAs($owner)->get('/penyewa/biodata')->assertForbidden();
        $tenant = User::factory()->create(['role' => 'tenant'])->refresh();
        foreach (['dashboard', 'kalender', 'kamar', 'biodata', 'pembayaran', 'tiket', 'pengaturan'] as $page) {
            $this->actingAs($tenant)->get('/penyewa/'.$page)->assertOk();
        }
    }

    public function test_tenant_can_preview_biodata_but_cannot_edit_it(): void
    {
        $user = User::factory()->create(['role' => 'tenant'])->refresh();
        $profile = new TenantProfile(['user_id' => $user->id, 'full_name' => 'Data Contoh', 'nik' => '0000000000000000']);
        $profile->save();

        $this->actingAs($user)->get('/penyewa/biodata')->assertOk()->assertDontSee('0000000000000000');
        $this->put('/penyewa/biodata', ['full_name' => 'Diubah'])->assertStatus(405);
        $this->post('/penyewa/biodata/ktp', [])->assertNotFound();
        $this->assertSame('Data Contoh', $profile->fresh()->full_name);
        $this->assertNotSame('0000000000000000', DB::table('tenant_profiles')->where('user_id', $user->id)->value('nik'));
    }

    public function test_tickets_are_scoped_to_owner_and_messages_are_saved(): void
    {
        $one = User::factory()->create(['role' => 'tenant'])->refresh();
        $two = User::factory()->create(['role' => 'tenant'])->refresh();
        $this->actingAs($one)->post('/penyewa/tiket', ['subject' => 'Lampu', 'category' => 'Fasilitas', 'priority' => 'normal', 'body' => 'Lampu mati'])->assertRedirect();
        $id = DB::table('tickets')->value('id');
        $this->actingAs($two)->get('/penyewa/tiket/'.$id)->assertNotFound();
        $this->actingAs($two)->post('/penyewa/tiket/'.$id.'/pesan', ['body' => 'Tidak boleh'])->assertNotFound();
        $this->actingAs($one)->post('/penyewa/tiket/'.$id.'/pesan', ['body' => 'Mohon bantu'])->assertRedirect();
        $this->assertDatabaseHas('ticket_messages', ['ticket_id' => $id, 'body' => 'Mohon bantu', 'sender_id' => $one->id]);
        $this->actingAs($one)->patch('/penyewa/tiket/'.$id.'/status', ['status' => 'closed'])->assertRedirect();
        $this->actingAs($one)->post('/penyewa/tiket/'.$id.'/pesan', ['body' => 'Tertutup'])->assertStatus(422);
    }
}
