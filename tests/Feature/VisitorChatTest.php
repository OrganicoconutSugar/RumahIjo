<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VisitorChatTest extends TestCase
{
    use RefreshDatabase;

    private function seedCatalog(): void
    {
        $kosongan = DB::table('room_types')->insertGetId(['name' => 'Kosongan', 'price_monthly' => 680000]);
        $isian = DB::table('room_types')->insertGetId(['name' => 'Isian', 'price_monthly' => 700000]);
        $full = DB::table('room_types')->insertGetId(['name' => 'Full', 'price_monthly' => 750000]);

        DB::table('rooms')->insert([
            ['room_type_id' => $kosongan, 'number' => '101', 'floor' => 1, 'status' => 'occupied', 'is_active' => true],
            ['room_type_id' => $isian, 'number' => '108', 'floor' => 2, 'status' => 'occupied', 'is_active' => true],
            ['room_type_id' => $full, 'number' => '109', 'floor' => 2, 'status' => 'available', 'is_active' => true],
        ]);
    }

    public function test_chat_replies_with_live_vacant_rooms_from_database(): void
    {
        Config::set('services.gemini.api_key', '');
        $this->seedCatalog();

        $response = $this->postJson('/api/chat', ['message' => 'Ada kamar kosong tidak?']);

        $response->assertOk()
            ->assertJsonPath('source', 'assistant');

        $reply = (string) $response->json('reply');
        $this->assertStringContainsString('Kamar 109', $reply);
        $this->assertStringNotContainsString('Kamar 101', $reply);
    }

    public function test_chat_replies_with_live_monthly_prices_from_database(): void
    {
        Config::set('services.gemini.api_key', '');
        $this->seedCatalog();

        $response = $this->postJson('/api/chat', ['message' => 'Berapa harga sewa per bulan?']);

        $response->assertOk();
        $reply = (string) $response->json('reply');
        $this->assertStringContainsString('Rp680.000/bulan', $reply);
        $this->assertStringContainsString('Rp700.000/bulan', $reply);
        $this->assertStringContainsString('Rp750.000/bulan', $reply);
    }

    public function test_chat_replies_for_survey_with_whatsapp_and_maps_actions(): void
    {
        Config::set('services.gemini.api_key', '');
        $this->seedCatalog();

        $response = $this->postJson('/api/chat', ['message' => 'Bisa jadwal survei besok?']);

        $response->assertOk()
            ->assertJsonCount(2, 'actions')
            ->assertJsonPath('actions.0.label', 'Hubungi via WhatsApp')
            ->assertJsonPath('actions.1.label', 'Buka Google Maps');
    }

    public function test_chat_uses_gemini_when_configured_and_falls_back_cleanly_on_failure(): void
    {
        $this->seedCatalog();
        Config::set('services.gemini.api_key', 'test-gemini-key');
        Config::set('services.gemini.model', 'gemini-2.5-flash');

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::sequence()
                ->push([
                    'candidates' => [[
                        'content' => [
                            'parts' => [['text' => 'Halo! Kamar 109 di Lantai 2 masih kosong ya.']],
                        ],
                    ]],
                ], 200)
                ->push(['error' => 'quota'], 429),
        ]);

        $this->postJson('/api/chat', ['message' => 'Kamar kosong mana saja?'])
            ->assertOk()
            ->assertJsonPath('source', 'ai')
            ->assertJsonPath('reply', 'Halo! Kamar 109 di Lantai 2 masih kosong ya.');

        $fallback = $this->postJson('/api/chat', ['message' => 'Kamar kosong mana saja?']);
        $fallback->assertOk()->assertJsonPath('source', 'assistant');
        $this->assertStringContainsString('Kamar 109', (string) $fallback->json('reply'));
    }

    public function test_chat_validates_empty_message(): void
    {
        $this->postJson('/api/chat', ['message' => '   '])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['message']);
    }

    public function test_chat_does_not_misclassify_substring_words_as_gratitude_or_greeting(): void
    {
        Config::set('services.gemini.api_key', '');
        $this->seedCatalog();

        $response = $this->postJson('/api/chat', ['message' => 'Kamar siap huni akhir bulan?']);

        $response->assertOk()->assertJsonPath('source', 'assistant');
        $reply = (string) $response->json('reply');
        $this->assertStringNotContainsString('Sama-sama!', $reply);
        $this->assertStringNotContainsString('Halo! Selamat datang', $reply);
    }
}
