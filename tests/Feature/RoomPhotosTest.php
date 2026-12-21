<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RoomPhotosTest extends TestCase
{
    use RefreshDatabase;

    private int $room;

    private int $otherRoom;

    private int $type;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->owner = User::factory()->create(['role' => 'owner', 'is_active' => true, 'must_change_password' => false]);
        $this->type = DB::table('room_types')->insertGetId(['name' => 'Kosongan', 'price_monthly' => 650000]);
        $fields = ['room_type_id' => $this->type, 'floor' => 1, 'status' => 'occupied', 'is_active' => true];
        $this->room = DB::table('rooms')->insertGetId([...$fields, 'number' => '101']);
        $this->otherRoom = DB::table('rooms')->insertGetId([...$fields, 'number' => '102']);
    }

    /** @return array<string, mixed> */
    private function edit(array $photos, int $index = 0): array
    {
        $version = $this->actingAs($this->owner)->get('/pemilik/kamar')->assertOk()->inertiaProps("rooms.$index.photo_version");

        return [
            '_method' => 'patch', 'room_type_id' => $this->type, 'status' => 'occupied',
            'photo_version' => $version, 'photo_count' => count($photos), 'photos' => $photos,
        ];
    }

    public function test_owner_can_mix_uploads_and_shared_photos_then_remove_all_for_just_one_room(): void
    {
        $initial = $this->actingAs($this->owner)->get('/pemilik/kamar')->inertiaProps('rooms.0.photos');
        $this->assertSame(['entrance', 'corner', 'counter', 'bathroom'], array_column($initial, 'id'));
        $data = $this->edit([
            ['id' => 'upload', 'file' => UploadedFile::fake()->image('baru.jpg')],
            $initial[2],
            ['id' => 'upload', 'file' => UploadedFile::fake()->image('lain.png')],
        ]);
        $this->post('/pemilik/kamar/'.$this->room, $data)->assertRedirect()->assertSessionHasNoErrors();

        $gallery = $this->get('/pemilik/kamar')->inertiaProps('rooms.0.photos');
        $this->assertCount(3, $gallery);
        $this->assertSame($initial[2], $gallery[1]);
        $this->assertDatabaseHas('rooms', ['id' => $this->otherRoom, 'photos' => null]);
        $this->assertDatabaseHas('audit_logs', ['subject_id' => $this->room, 'action' => 'room.updated']);

        auth()->logout();
        $this->get('/')->assertInertia(fn ($page) => $page
            ->where('availability.0.photos', $gallery)
            ->missing('availability.0.notes')
            ->missing('availability.1.photos'));
        $this->getJson('/api/kamar/ketersediaan')->assertJsonPath('0.photos', $gallery);
        $this->get($gallery[0]['src'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($gallery[2]['src'])->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->get('/kamar/'.$this->otherRoom.'/foto/'.$gallery[0]['id'])->assertNotFound();

        $this->actingAs($this->owner)->patch('/pemilik/kamar/'.$this->room, [
            'room_type_id' => $this->type, 'status' => 'maintenance',
        ])->assertSessionHasNoErrors();
        $this->getJson('/api/kamar/ketersediaan')->assertJsonPath('0.photos', $gallery);

        $keep = $this->edit([['id' => $gallery[2]['id']]]);
        $this->post('/pemilik/kamar/'.$this->room, $keep)->assertSessionHasNoErrors();
        $this->get($gallery[0]['src'])->assertNotFound();
        $this->get($gallery[2]['src'])->assertOk();
        Storage::disk('local')->assertMissing('room-photos/'.$this->room.'/'.$gallery[0]['id']);

        $empty = $this->edit([]);
        unset($empty['photos']); // An empty multipart list is omitted by browsers.
        $this->post('/pemilik/kamar/'.$this->room, $empty)->assertSessionHasNoErrors();
        $this->getJson('/api/kamar/ketersediaan')->assertJsonPath('0.photos', [])->assertJsonMissingPath('1.photos');
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->post('/pemilik/kamar/'.$this->room, $this->edit($initial))->assertSessionHasNoErrors();
        $this->assertDatabaseHas('rooms', ['id' => $this->room, 'photos' => null]);
    }

    public function test_only_an_active_owner_can_edit_photos_of_an_active_room(): void
    {
        $payload = $this->edit([['id' => 'corner']]);
        auth()->logout();
        $this->post('/pemilik/kamar/'.$this->room, $payload)->assertRedirect('/login');
        $tenant = User::factory()->create(['role' => 'tenant', 'is_active' => true, 'must_change_password' => false]);
        $this->actingAs($tenant)->post('/pemilik/kamar/'.$this->room, $payload)->assertForbidden();
        DB::table('rooms')->where('id', $this->room)->update(['is_active' => false]);
        $this->actingAs($this->owner)->post('/pemilik/kamar/'.$this->room, $payload)->assertNotFound();
        $this->assertDatabaseHas('rooms', ['id' => $this->room, 'photos' => null]);
    }

    public function test_invalid_uploads_and_unknown_or_duplicate_photos_leave_no_files_or_changes(): void
    {
        $payload = $this->edit([['id' => 'upload']]);
        $this->post('/pemilik/kamar/'.$this->room, $payload)->assertSessionHasErrors('photos.0.file');
        $payload['photos'][0]['file'] = UploadedFile::fake()->create('bukan-foto.pdf', 12, 'application/pdf');
        $this->post('/pemilik/kamar/'.$this->room, $payload)->assertSessionHasErrors('photos.0.file');
        $payload['photos'][0]['file'] = UploadedFile::fake()->image('besar.jpg')->size(2049);
        $this->post('/pemilik/kamar/'.$this->room, $payload)->assertSessionHasErrors('photos.0.file');
        $invalid = $this->edit([
            ['id' => 'upload', 'file' => UploadedFile::fake()->image('baru.jpg')],
            ['id' => '../ktp/berkas.jpg'],
        ]);
        $this->post('/pemilik/kamar/'.$this->room, $invalid)->assertSessionHasErrors('photos');
        $this->post('/pemilik/kamar/'.$this->room, $this->edit([['id' => 'corner'], ['id' => 'corner']]))
            ->assertSessionHasErrors('photos');
        $this->assertDatabaseHas('rooms', ['id' => $this->room, 'photos' => null]);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_old_edits_cannot_overwrite_photos_and_archived_photos_are_not_public(): void
    {
        $stale = $this->edit([]);
        $upload = $this->edit([['id' => 'upload', 'file' => UploadedFile::fake()->image('sampul.jpg')]]);
        $this->post('/pemilik/kamar/'.$this->room, $upload)->assertSessionHasNoErrors();
        $this->post('/pemilik/kamar/'.$this->room, $stale)->assertSessionHasErrors('photos');
        $photo = $this->getJson('/api/kamar/ketersediaan')->json('0.photos.0');
        $foreign = $this->edit([['id' => $photo['id']]], 1);
        $this->post('/pemilik/kamar/'.$this->otherRoom, $foreign)->assertSessionHasErrors('photos');
        DB::table('rooms')->where('id', $this->room)->update(['is_active' => false]);
        $this->get($photo['src'])->assertNotFound();
    }
}
