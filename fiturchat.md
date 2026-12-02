# Rencana Implementasi — Fitur Live Chat Pengunjung (Hybrid Web + Telegram Bot + Dashboard Pemilik)

> **Status:** Disimpan sebagai referensi implementasi. Dieksekusi nanti setelah **Dashboard Pemilik (`/pemilik/dashboard`)** selesai dirancang dan dibangun.

---

## Ringkasan Tujuan

Mengubah widget chat landing page (`src/VisitorChat.jsx`) dari mode **DEMO lokal (`sessionStorage`)** menjadi sistem **Live Chat Hybrid 2 Arah** berbasis Laravel:

1. **Pengunjung** mengirim pesan langsung dari widget chat di landing page tanpa login (diidentifikasi secara aman menggunakan cookie `HttpOnly`).
2. **Pemilik Kost** dapat membalas dari dua kanal yang selalu tersinkronisasi:
   - **Telegram Bot (HP, tanpa login):** Pesan pengunjung diteruskan ke Telegram pemilik; pemilik cukup menekan **Reply** pada pesan tersebut di Telegram dan balasannya otomatis tampil di widget pengunjung.
   - **Dashboard Pemilik (`/pemilik/dashboard`):** Pemilik dapat melihat semua riwayat percakapan, membalas dari web, serta menandai percakapan selesai.
3. **Pembaruan Real-Time Ringan:** Widget pengunjung dan inbox dashboard melakukan *polling* ringan tiap **3 detik** (hanya saat panel terbuka dan tab browser aktif), tanpa memerlukan proses WebSocket/Reverb tambahan.

---

## Arsitektur & Alur Sistem

```mermaid
sequenceDiagram
    actor Pengunjung as Pengunjung (Landing Page)
    participant Laravel as Laravel Backend & Database
    participant Telegram as Telegram Bot API
    actor Pemilik as Pemilik Kost (HP / Dashboard)

    Pengunjung->>Laravel: POST /api/chat/messages (Cookie HttpOnly)
    Laravel->>Laravel: Simpan ke visitor_conversations & visitor_messages
    Laravel-->>Pengunjung: 201 Created (pesan tersimpan)
    Laravel->>Telegram: sendMessage ke TELEGRAM_OWNER_CHAT_ID
    Telegram-->>Laravel: Kembalikan telegram_message_id (disimpan di DB)

    alt Pemilik balas via Telegram (Tanpa Login)
        Pemilik->>Telegram: Reply pesan pengunjung di HP
        Telegram->>Laravel: Webhook POST /api/webhooks/telegram (Prod) / getUpdates (Local)
        Laravel->>Laravel: Cocokkan reply_to_message.message_id -> conversation_id
        Laravel->>Laravel: Simpan balasan (sender_type: owner, source: telegram)
    else Pemilik balas via Dashboard Web
        Pemilik->>Laravel: POST /pemilik/chat/{conversation}/pesan
        Laravel->>Laravel: Simpan balasan (sender_type: owner, source: web)
        Laravel->>Telegram: Sinkron catatan balasan ke Telegram
    end

    loop Polling tiap 3 detik (saat chat dibuka & tab aktif)
        Pengunjung->>Laravel: GET /api/chat/messages?after_id=X
        Laravel-->>Pengunjung: Pesan baru dari pemilik
    end
```

---

## Prasyarat Sebelum Eksekusi

1. **Dashboard Pemilik (`/pemilik/dashboard`)** dan layout/navigasinya sudah tersedia, sehingga halaman Inbox Chat Pemilik bisa langsung menempel sebagai menu/tab di dalamnya.
2. **Konfigurasi Telegram Bot di `.env`** (opsional saat mulai — sistem tetap berjalan penuh antara Landing Page dan Dashboard meski token belum diisi):
   ```env
   TELEGRAM_BOT_TOKEN=
   TELEGRAM_OWNER_CHAT_ID=
   TELEGRAM_WEBHOOK_SECRET=
   ```
   - `TELEGRAM_BOT_TOKEN`: dibuat lewat `@BotFather` di Telegram.
   - `TELEGRAM_OWNER_CHAT_ID`: ID chat pemilik (bisa dicek lewat `@userinfobot`).
   - `TELEGRAM_WEBHOOK_SECRET`: string acak untuk memvalidasi request webhook di produksi.
3. **Testing di `localhost`:** Karena Telegram Webhook tidak bisa mengirim request ke `127.0.0.1:8000`, gunakan command `php artisan telegram:poll` saat development lokal (tanpa perlu ngrok/tunnel). Di produksi (HTTPS), cukup jalankan `php artisan telegram:webhook` sekali.

---

## Rencana Perubahan Kode

### 1. Database & Models

- **[NEW] `database/migrations/xxxx_xx_xx_create_visitor_chat_tables.php`**
  - Tabel `visitor_conversations`:
    - `id`, `token` (`string(64)`, unique), `visitor_name` (`string(80)`, nullable), `status` (`string(20)`, default `'open'`, indexed), `unread_by_owner` (`unsignedInteger`, default `0`), `last_message_at` (`timestamp`, nullable, indexed), `timestamps`.
  - Tabel `visitor_messages`:
    - `id`, `conversation_id` (`foreignId` cascade delete), `sender_type` (`string(16)`: `'visitor'` | `'owner'`), `source` (`string(16)`: `'web'` | `'telegram'`), `sender_user_id` (`foreignId` nullable -> `users.id`, nullOnDelete), `body` (`text`), `telegram_message_id` (`bigInteger`, nullable, indexed), `timestamps`.
- **[NEW] `app/Models/VisitorConversation.php`** & **`app/Models/VisitorMessage.php`**
  - Menggunakan konvensi Laravel 13 (`#[Fillable([...])]`, explicit return types).
  - Relasi `messages()` (`HasMany`) dan `conversation()` (`BelongsTo`).
  - Helper `displayLabel()` (default: `Pengunjung #{id}` bila nama kosong).

---

### 2. Telegram Bridge Service & Artisan Commands

- **[MODIFY] `config/services.php`** & **`.env.example`**
  - Menambahkan blok konfigurasi `services.telegram` (`bot_token`, `owner_chat_id`, `webhook_secret`).
- **[NEW] `app/Services/TelegramChatBridge.php`**
  - `isConfigured(): bool` — cek apakah `bot_token` dan `owner_chat_id` terisi.
  - `forwardVisitorMessage(VisitorConversation $conversation, VisitorMessage $message): ?int` — meneruskan pesan pengunjung ke Telegram pemilik dan menyimpan `telegram_message_id`. Kegagalan API dicatat ke log dan tidak menggagalkan penyimpanan pesan pengunjung.
  - `mirrorOwnerWebReply(VisitorConversation $conversation, VisitorMessage $message): ?int` — meneruskan catatan balasan dari dashboard ke Telegram agar riwayat tetap sinkron.
  - `handleIncomingUpdate(array $update): ?VisitorMessage`:
    - Memverifikasi `message.chat.id` sama dengan `owner_chat_id`.
    - Mencocokkan `reply_to_message.message_id` ke `visitor_messages.telegram_message_id` untuk menemukan `conversation_id`.
    - Menyimpan balasan (`sender_type: 'owner'`, `source: 'telegram'`, `telegram_message_id`) dan mencegah duplikasi.
    - Jika pemilik mengirim teks tanpa *Reply* ke pesan pengunjung, bot membalas singkat mengingatkan untuk menggunakan fitur **Reply**.
- **[NEW] `app/Console/Commands/TelegramPollCommand.php`** (`php artisan telegram:poll`)
  - Long-polling `getUpdates` untuk pengujian 2 arah di `localhost`.
- **[NEW] `app/Console/Commands/TelegramWebhookCommand.php`** (`php artisan telegram:webhook`)
  - Mendaftarkan webhook `{APP_URL}/api/webhooks/telegram` + `secret_token` di server produksi.

---

### 3. Controllers, Middleware, & Routes

- **[NEW] `app/Http/Middleware/EnsureOwner.php`** (jika belum dibuat saat pembangunan Dashboard Pemilik)
  - Memastikan `auth`, `role === 'owner'`, dan `is_active === true` (selain itu `403`).
- **[NEW] `app/Http/Controllers/VisitorChatController.php`**
  - `GET /api/chat/messages` (`throttle:60,1`): mengambil pesan milik cookie `HttpOnly` `rumahijo_visitor_chat` (mendukung `?after_id=` untuk polling efisien).
  - `POST /api/chat/messages` (`throttle:20,1`): validasi `body` (`required|string|max:1000`), `visitor_name` (`nullable|string|max:80`), batas 50 pesan per percakapan, set cookie `HttpOnly`, simpan pesan, naikkan `unread_by_owner`, dan teruskan ke Telegram.
- **[NEW] `app/Http/Controllers/TelegramWebhookController.php`**
  - `POST /api/webhooks/telegram`: validasi header `X-Telegram-Bot-Api-Secret-Token` dengan `hash_equals()`, lalu panggil `TelegramChatBridge::handleIncomingUpdate()`.
- **[NEW] `app/Http/Controllers/OwnerChatController.php`** (terintegrasi ke grup route `/pemilik`)
  - `GET /pemilik/chat/percakapan`: JSON daftar percakapan untuk polling 3 detik.
  - `GET /pemilik/chat/{conversation}`: JSON detail pesan + reset `unread_by_owner = 0`.
  - `POST /pemilik/chat/{conversation}/pesan` (`throttle:30,1`): kirim balasan dari dashboard (`source: 'web'`) + sinkron ke Telegram.
  - `PATCH /pemilik/chat/{conversation}/status`: ubah status `open` / `closed`.
- **[MODIFY] `bootstrap/app.php`** & **`routes/web.php`**
  - Kecualikan `api/webhooks/telegram` dari CSRF verification di `bootstrap/app.php`.
  - Daftarkan route publik chat, webhook Telegram, dan endpoint chat pemilik di `routes/web.php`.

---

### 4. Frontend — Widget Landing Page & Modul Inbox Dashboard Pemilik

- **[MODIFY] `src/VisitorChat.jsx`** & **`src/visitorChat.css`**
  - Ganti banner `DEMO` menjadi status **Live Chat**.
  - Ganti penyimpanan `sessionStorage` dengan integrasi `GET/POST /api/chat/messages` (dengan CSRF token).
  - Polling tiap **3 detik** hanya saat panel chat dibuka (`open === true`) dan tab aktif (`document.visibilityState === 'visible'`).
  - Render bubble `owner` (`RUMAHIJO`) dan `visitor` secara terpisah, ditambah indikator error/retry.
  - Pertahankan link fallback **WhatsApp** di footer widget.
- **[NEW] Modul/Halaman Inbox Chat di Dashboard Pemilik**
  - Ditempatkan mengikuti struktur halaman Dashboard Pemilik yang sudah dibangun nanti:
    - Daftar percakapan (badge unread, cuplikan pesan terakhir, filter `Semua` / `Terbuka` / `Selesai`).
    - Panel percakapan dengan penanda asal balasan (`via Web` / `via Telegram`), form balas, tombol tutup/buka kembali, indikator status Telegram Bot, dan polling 3 detik.

---

## Rencana Verifikasi

### Automated Tests (`tests/Feature/VisitorChatTest.php`)
- Pengunjung dapat mengirim pesan, menerima cookie `HttpOnly`, dan memuat ulang pesan miliknya.
- Isolasi sesi: pengunjung lain tidak bisa membaca percakapan pengunjung pertama.
- Validasi panjang pesan, pesan kosong, batas 50 pesan, dan rate limit.
- `Http::fake()` memverifikasi pesan diteruskan ke Telegram Bot API dan `telegram_message_id` tersimpan.
- Webhook `POST /api/webhooks/telegram`:
  - Menolak secret token yang salah (`403`).
  - Mengabaikan `chat.id` selain pemilik.
  - Menyimpan balasan `reply_to_message` dari pemilik ke percakapan yang tepat.
- Otorisasi endpoint pemilik (`owner` aktif diizinkan, `tenant` ditolak `403`, `guest` redirect ke `/login`).
- Jalankan:
  ```bash
  php artisan test --compact tests/Feature/VisitorChatTest.php tests/Feature/OwnerDashboardTest.php
  npm test
  npm run build
  vendor/bin/pint --dirty --format agent
  ```

### Manual Verification
1. Buka landing page, klik **Chat RumahIjo**, kirim pesan sebagai pengunjung.
2. Login sebagai pemilik di Dashboard Pemilik → buka menu Inbox Chat → pastikan pesan tampil dan balas → cek balasan muncul otomatis di widget pengunjung dalam ≤ 3 detik.
3. (Jika token Telegram terisi) Jalankan `php artisan telegram:poll`, kirim pesan dari landing page → terima di Telegram HP → **Reply** pesan di Telegram → pastikan balasan muncul otomatis di widget pengunjung dan di Dashboard Pemilik.
