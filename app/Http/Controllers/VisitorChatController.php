<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class VisitorChatController extends Controller
{
    private const WHATSAPP_URL = 'https://wa.me/6285117473635';

    private const MAPS_URL = 'https://www.google.com/maps/search/?api=1&query=-2.95780556%2C104.73394444';

    public function reply(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:1000'],
            'history' => ['sometimes', 'array', 'max:10'],
            'history.*.role' => ['required_with:history', 'in:user,assistant'],
            'history.*.text' => ['required_with:history', 'string', 'max:1000'],
        ]);

        $message = trim($validated['message']);
        $history = $validated['history'] ?? [];

        $roomTypes = DB::table('room_types')
            ->select('name', 'price_monthly', 'facilities')
            ->orderBy('id')
            ->get();

        $rooms = DB::table('rooms')
            ->where('is_active', true)
            ->select('number', 'floor', 'status')
            ->orderBy('number')
            ->get();

        $geminiReply = $this->askGemini($message, $history, $roomTypes, $rooms);

        if ($geminiReply !== null) {
            return response()->json([
                'reply' => $geminiReply,
                'source' => 'ai',
                'actions' => $this->suggestActions($message),
            ]);
        }

        return response()->json($this->buildLiveReply($message, $roomTypes, $rooms));
    }

    /**
     * @param  array<int, array{role: string, text: string}>  $history
     */
    private function askGemini(string $message, array $history, Collection $roomTypes, Collection $rooms): ?string
    {
        $apiKey = (string) config('services.gemini.api_key', '');
        if ($apiKey === '') {
            return null;
        }

        $model = (string) config('services.gemini.model', 'gemini-2.5-flash');
        $context = $this->buildLiveContext($roomTypes, $rooms);

        $contents = [];
        foreach (array_slice($history, -8) as $entry) {
            $contents[] = [
                'role' => $entry['role'] === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => $entry['text']]],
            ];
        }
        $contents[] = [
            'role' => 'user',
            'parts' => [['text' => $message]],
        ];

        try {
            $response = Http::timeout(12)
                ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
                    'system_instruction' => [
                        'parts' => [[
                            'text' => "Kamu adalah asisten resmi Kost RumahIjo di Palembang. Jawab dengan bahasa Indonesia yang ramah, ringkas, jelas, dan hanya berdasarkan data faktual berikut (jangan mengarang harga atau nomor kamar kosong):\n{$context}",
                        ]],
                    ],
                    'contents' => $contents,
                    'generationConfig' => [
                        'temperature' => 0.4,
                        'maxOutputTokens' => 350,
                    ],
                ]);

            if (! $response->successful()) {
                return null;
            }

            $text = trim((string) data_get($response->json(), 'candidates.0.content.parts.0.text', ''));

            return $text !== '' ? $text : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array{reply: string, source: string, actions: list<array{label: string, href: string, external: bool}>}
     */
    private function buildLiveReply(string $message, Collection $roomTypes, Collection $rooms): array
    {
        $lower = Str::lower($message);
        $available = $rooms->where('status', 'available')->values();
        $priceLines = $this->formatPriceLines($roomTypes);

        if ($this->matchesAny($lower, ['kosong', 'tersedia', 'available', 'ketersediaan', 'sisa kamar', 'nomor kamar', 'penuh', 'masih ada'])) {
            if ($available->isEmpty()) {
                return [
                    'reply' => "Saat ini seluruh {$rooms->count()} kamar RumahIjo sedang terisi.\n\nKalau mau masuk daftar tunggu atau cek jadwal kamar yang akan segera kosong, kamu bisa langsung hubungi pengelola lewat WhatsApp ya.",
                    'source' => 'assistant',
                    'actions' => [$this->whatsappAction('Halo RumahIjo, saya ingin tanya daftar tunggu kamar kosong.')],
                ];
            }

            $list = $available->map(fn (object $room): string => "Kamar {$room->number} (Lantai {$room->floor})")->implode(', ');
            $count = $available->count();

            return [
                'reply' => "Saat ini tersedia {$count} kamar kosong: {$list}.\n\nKamar tersebut bisa dipilih dalam paket Kosongan, Isian (maks. 2 barang), atau Full. Mau cek harga sewanya atau langsung jadwalkan survei?",
                'source' => 'assistant',
                'actions' => [$this->whatsappAction("Halo RumahIjo, saya tertarik dengan {$list}.")],
            ];
        }

        if ($this->matchesAny($lower, ['harga', 'sewa', 'tarif', 'biaya', 'berapa', 'bulanan', 'kosongan', 'isian', 'full', 'murah'])) {
            $availSummary = $available->isNotEmpty()
                ? 'Kamar kosong saat ini: '.$available->pluck('number')->map(fn (string $num): string => "Kamar {$num}")->implode(', ').'.'
                : 'Saat ini seluruh kamar sedang terisi.';

            return [
                'reply' => "Berikut harga sewa bulanan RumahIjo saat ini:\n{$priceLines}\n\n• Kosongan: ruang siap tata sendiri.\n• Isian: bebas pilih maks. 2 barang (Kasur, Kipas, Gantungan, Lemari).\n• Full: keempat barang sudah lengkap.\n\n{$availSummary}",
                'source' => 'assistant',
                'actions' => [],
            ];
        }

        if ($this->matchesAny($lower, ['survei', 'survey', 'lihat kamar', 'kunjung', 'datang', 'jadwal', 'visit', 'cek kamar', 'cek lokasi'])) {
            return [
                'reply' => "Boleh banget! Kamu bisa survei langsung ke RumahIjo di KM 4,5, Palembang.\n\nSupaya pengelola siap menyambut dan menunjukkan kamar yang tersedia, silakan konfirmasi hari dan jam kedatangan lewat WhatsApp di bawah ini.",
                'source' => 'assistant',
                'actions' => [
                    $this->whatsappAction('Halo RumahIjo, saya ingin menjadwalkan survei kamar.'),
                    $this->mapsAction(),
                ],
            ];
        }

        if ($this->matchesAny($lower, ['lokasi', 'alamat', 'dimana', 'di mana', 'maps', 'peta', 'palembang', 'dekat', 'arah'])) {
            return [
                'reply' => "RumahIjo berlokasi di KM 4,5, Palembang.\n\nKamu bisa langsung buka titik lokasi di Google Maps atau hubungi pengelola bila butuh patokan jalan.",
                'source' => 'assistant',
                'actions' => [
                    $this->mapsAction(),
                    $this->whatsappAction('Halo RumahIjo, boleh minta patokan menuju lokasi kost?'),
                ],
            ];
        }

        if ($this->matchesAny($lower, ['fasilitas', 'furnitur', 'kasur', 'kipas', 'lemari', 'gantungan', 'listrik', 'token', 'air', 'pdam', 'wifi', 'kamar mandi'])) {
            return [
                'reply' => "Info fasilitas & utilitas di RumahIjo:\n• Pilihan kamar: Kosongan (tanpa furnitur), Isian (pilih maks. 2 dari Kasur, Kipas, Gantungan, Lemari), atau Full (keempat barang tersedia).\n• Listrik: menggunakan token pribadi, dibayar terpisah dari sewa.\n• Air PDAM: ketentuan & biaya dikonfirmasi langsung dengan pengelola.",
                'source' => 'assistant',
                'actions' => [],
            ];
        }

        if ($this->matchesAny($lower, ['cara sewa', 'booking', 'daftar', 'pesan', 'bayar', 'pembayaran', 'kontrak', 'portal', 'login', 'whatsapp', 'wa', 'kontak', 'hubungi'])) {
            return [
                'reply' => "Untuk booking atau mulai sewa di RumahIjo:\n1. Pilih nomor kamar kosong & paket (Kosongan / Isian / Full).\n2. Konfirmasi langsung ke pengelola via WhatsApp (0851-1747-3635).\n3. Setelah terdaftar, kamu mendapat akun Portal Penyewa untuk cek tagihan, unggah bukti bayar, kuitansi, dan tiket kendala.",
                'source' => 'assistant',
                'actions' => [$this->whatsappAction('Halo RumahIjo, saya ingin bertanya cara booking kamar.')],
            ];
        }

        if ($this->matchesAny($lower, ['terima kasih', 'makasih', 'thanks', 'thank you']) || preg_match('/^(ok|oke|okay|siap|sip|baik)[!.?\s]*$/u', $lower) === 1) {
            return [
                'reply' => 'Sama-sama! Kalau masih ada yang ingin ditanyakan soal kamar, harga, atau jadwal survei RumahIjo, langsung ketik saja di sini ya.',
                'source' => 'assistant',
                'actions' => [],
            ];
        }

        if ($this->matchesAny($lower, ['halo', 'hello', 'permisi', 'assalam', 'selamat pagi', 'selamat siang', 'selamat sore', 'selamat malam']) || preg_match('/\b(hi|hai|p)\b/u', $lower) === 1) {
            $availNote = $available->isNotEmpty()
                ? "Saat ini ada {$available->count()} kamar kosong (Kamar ".$available->pluck('number')->implode(', ').').'
                : 'Saat ini seluruh kamar sedang terisi.';

            return [
                'reply' => "Halo! Selamat datang di RumahIjo. {$availNote}\n\nKamu bisa tanya soal kamar kosong, harga sewa, fasilitas & listrik/air, lokasi, atau jadwal survei.",
                'source' => 'assistant',
                'actions' => [],
            ];
        }

        $availBrief = $available->isNotEmpty()
            ? 'Kamar kosong: '.$available->pluck('number')->map(fn (string $num): string => "Kamar {$num}")->implode(', ')
            : 'Semua kamar sedang terisi';

        return [
            'reply' => "Saya bisa bantu info soal ketersediaan kamar, harga sewa bulanan, fasilitas & listrik/air, lokasi, serta jadwal survei.\n\nInfo cepat saat ini:\n• {$availBrief}\n• Lokasi: KM 4,5, Palembang\n\nUntuk pertanyaan lebih detail, kamu juga bisa langsung chat pengelola via WhatsApp.",
            'source' => 'assistant',
            'actions' => [$this->whatsappAction("Halo RumahIjo, {$message}")],
        ];
    }

    private function buildLiveContext(Collection $roomTypes, Collection $rooms): string
    {
        $prices = $this->formatPriceLines($roomTypes);
        $available = $rooms->where('status', 'available')
            ->map(fn (object $room): string => "Kamar {$room->number} (Lantai {$room->floor})")
            ->implode(', ');

        $availText = $available !== '' ? $available : 'Tidak ada (semua kamar terisi)';

        return implode("\n", [
            'Nama kost: RumahIjo (KM 4,5, Palembang).',
            'WhatsApp pengelola: 0851-1747-3635.',
            "Kamar kosong saat ini: {$availText}. Total kamar aktif: {$rooms->count()}.",
            "Daftar harga bulanan:\n{$prices}",
            'Paket Kosongan: tanpa furnitur. Paket Isian: pilih maksimal 2 barang dari Kasur, Kipas, Gantungan, Lemari. Paket Full: sudah termasuk Kasur, Kipas, Gantungan, Lemari.',
            'Listrik: token pribadi, dibayar terpisah. Air PDAM: biaya & ketentuan dikonfirmasi ke pengelola.',
        ]);
    }

    private function formatPriceLines(Collection $roomTypes): string
    {
        return $roomTypes->map(function (object $type): string {
            $price = 'Rp'.number_format((int) $type->price_monthly, 0, ',', '.').'/bulan';

            return "• {$type->name}: {$price}";
        })->implode("\n");
    }

    /**
     * @return list<array{label: string, href: string, external: bool}>
     */
    private function suggestActions(string $message): array
    {
        $lower = Str::lower($message);
        $actions = [];

        if ($this->matchesAny($lower, ['survei', 'survey', 'booking', 'sewa', 'whatsapp', 'wa', 'hubungi', 'daftar'])) {
            $actions[] = $this->whatsappAction("Halo RumahIjo, {$message}");
        }

        if ($this->matchesAny($lower, ['lokasi', 'alamat', 'maps', 'peta', 'survei'])) {
            $actions[] = $this->mapsAction();
        }

        return $actions;
    }

    /**
     * @param  list<string>  $keywords
     */
    private function matchesAny(string $text, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (str_contains($text, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return array{label: string, href: string, external: bool}
     */
    private function whatsappAction(string $prefill): array
    {
        return [
            'label' => 'Hubungi via WhatsApp',
            'href' => self::WHATSAPP_URL.'?text='.rawurlencode($prefill),
            'external' => true,
        ];
    }

    /**
     * @return array{label: string, href: string, external: bool}
     */
    private function mapsAction(): array
    {
        return [
            'label' => 'Buka Google Maps',
            'href' => self::MAPS_URL,
            'external' => true,
        ];
    }
}
