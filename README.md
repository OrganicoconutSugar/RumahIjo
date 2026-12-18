<div align="center">
  <img src="public/icons/3d/rumahijo-portal-logo.png" width="170" alt="Logo RumahIjo">
  <h1>RumahIjo</h1>
  <p><strong>Landing page kost dan portal digital untuk penyewa RumahIjo.</strong></p>
  <p>Cari kamar, kelola masa sewa, pantau tagihan, kirim bukti pembayaran, dan hubungi pengelola dalam satu aplikasi.</p>
  <p>
    <img src="https://img.shields.io/badge/Laravel_13-FF2D20?style=for-the-badge&amp;logo=laravel&amp;logoColor=white" alt="Laravel 13">
    <img src="https://img.shields.io/badge/React_19-20232A?style=for-the-badge&amp;logo=react&amp;logoColor=61DAFB" alt="React 19">
    <img src="https://img.shields.io/badge/Inertia.js_3-6B46C1?style=for-the-badge&amp;logo=inertia&amp;logoColor=white" alt="Inertia.js 3">
    <img src="https://img.shields.io/badge/PHP_8.3+-777BB4?style=for-the-badge&amp;logo=php&amp;logoColor=white" alt="PHP 8.3 atau lebih baru">
    <img src="https://img.shields.io/badge/Vite_7-646CFF?style=for-the-badge&amp;logo=vite&amp;logoColor=white" alt="Vite 7">
  </p>
  <p>
    <a href="#-tentang-rumahijo">Tentang</a> ·
    <a href="#-fitur-utama">Fitur</a> ·
    <a href="#-user-flow">User flow</a> ·
    <a href="#-teknologi-dan-bahasa">Teknologi</a> ·
    <a href="#-menjalankan-proyek-di-lokal">Instalasi</a> ·
    <a href="#-rest-api--laravel-sanctum-katalog-komponen-komputer">REST API &amp; Sanctum</a>
  </p>
</div>

> [!IMPORTANT]
> Proyek ini masih dalam tahap pengembangan. Portal penyewa sudah dapat diuji, sedangkan portal pemilik dan integrasi payment gateway otomatis belum tersedia. Pembayaran QRIS saat ini menggunakan unggah bukti dan verifikasi manual.

---

## 🏡 Tentang RumahIjo

RumahIjo adalah aplikasi web untuk membantu operasional kost RumahIjo sekaligus memberi pengalaman digital yang lebih rapi kepada calon penghuni dan penyewa aktif lengkap dengan fitur nya.

Aplikasi ini dibuat untuk:

- 🔎 membantu calon penghuni melihat tipe, harga, foto, dan ketersediaan kamar;
- 💬 mengarahkan pertanyaan kamar ke WhatsApp dengan pesan yang sudah disiapkan;
- 🏠 memberi penyewa ringkasan kamar dan masa kontrak;
- 💳 mengelola tagihan sewa, bukti QRIS, status verifikasi, dan kuitansi;
- 🎫 menyediakan kanal pelaporan fasilitas, pembayaran, kebersihan, dan kebutuhan kost kost;
- 📅 membantu penyewa menyimpan agenda pribadi;
- 🔐 menjaga biodata, KTP, foto profil, dan lampiran tetap privat sesuai hak akses.

### Pengguna aplikasi

| Pengguna | Kebutuhan | Akses saat ini |
|---|---|---|
| 👋 **Pengunjung** | Melihat informasi kost, pilihan kamar, galeri, harga, lokasi, dan kontak | Landing page publik |
| 🧑‍💼 **Penyewa** | Mengelola kamar, kontrak, biodata, agenda, tagihan, tiket, notifikasi, dan preferensi | Portal penyewa |
| 🛠️ **Pemilik/pengelola** | Mengelola kamar, penyewa, kontrak, tiket, dan pembayaran | Sebagian proses melalui database/seeder dan perintah Artisan; UI penuh masih fase berikutnya |

<div align="center">
  <img src="public/icons/3d/portal-icons.png" width="820" alt="Ikon fitur RumahIjo: rumah, akses, biodata, pembayaran, pesan, dan pengaturan">
</div>

## ✨ Fitur utama

### 🌿 Landing page publik

- Informasi brand, fasilitas, lokasi, dan cara menghubungi RumahIjo.
- Pilihan **KamarIjoku Kosongan, Isian, dan Full**.
- Galeri empat foto kamar dan detail furnitur.
- Pilihan permintaan furnitur untuk kamar Isian.
- Daftar ketersediaan kamar yang dibaca dari database dan diperbarui berkala.
- Formulir pertanyaan yang membuka WhatsApp untuk diperiksa sebelum dikirim.
- Chat pengunjung berlabel **DEMO** yang hanya tersimpan pada tab browser dan belum diteruskan ke pemilik.
- Tampilan responsif untuk desktop dan perangkat bergerak.

### 🧑‍💼 Portal penyewa

| Ikon | Modul | Kemampuan |
|---|---|---|
| 📊 | **Dashboard** | Ringkasan tagihan, kamar, sisa masa sewa, tiket, dan pengumuman |
| 📅 | **Kalender** | Membuat, mengubah, dan menghapus agenda pribadi |
| 🏠 | **Kamar Saya** | Melihat nomor kamar, fasilitas, harga, deposit, dan periode kontrak |
| 🪪 | **Biodata** | Melihat biodata, KTP privat, serta mengganti foto profil |
| 💳 | **Pembayaran** | Melihat tagihan, QRIS, riwayat pembayaran, status, dan kuitansi |
| 🎫 | **Ticketing** | Membuat tiket, membalas percakapan, dan mengirim maksimal tiga gambar |
| 🔔 | **Notifikasi** | Menerima pemberitahuan dalam aplikasi dan menandainya sebagai dibaca |
| ⚙️ | **Preferensi** | Tema terang/gelap, preferensi email, dan perubahan password |

### 🛡️ Keamanan dan kontrol akses

- Autentikasi berbasis sesi dan pembatasan percobaan login.
- Pemisahan peran `tenant` dan `owner`.
- Penyewa wajib mengganti password awal sebelum menggunakan portal.
- Policy kepemilikan untuk profil, tiket, tagihan, dan pembayaran.
- NIK disimpan terenkripsi dan hanya ditampilkan dalam bentuk tersamarkan.
- KTP, bukti pembayaran, avatar, dan lampiran tiket disimpan privat.
- Tautan bertanda tangan untuk mengakses dokumen privat.
- Audit aktivitas tanpa menyimpan isi password atau NIK.
- Validasi jenis, ukuran, dan jumlah berkas unggahan.

## 🧭 User flow

### Alur utama aplikasi

```mermaid
flowchart TD
    A([Mulai]) --> B{Jenis pengguna}

    B -->|Pengunjung| C[Landing page]
    C --> D[Lihat tipe dan galeri kamar]
    D --> E[Cek ketersediaan kamar]
    E --> F[Pilih kamar atau paket sewa]
    F --> G[Isi pesan pertanyaan]
    G --> H[Buka WhatsApp]
    H --> I[Konfirmasi langsung dengan pengelola]

    B -->|Penyewa| J[Login]
    J --> K{Password awal?}
    K -->|Ya| L[Ganti password]
    K -->|Tidak| M[Dashboard penyewa]
    L --> M
    M --> N{Pilih kebutuhan}
    N --> O[Lihat kamar dan kontrak]
    N --> P[Kelola agenda]
    N --> Q[Lihat biodata dan KTP]
    N --> R[Kelola pembayaran]
    N --> S[Buat atau balas tiket]
    N --> T[Atur tema, email, dan password]

    B -->|Pemilik| U[Login pemilik]
    U --> V[Halaman informasi fase 3]
    V --> W[Operasional sementara melalui Artisan dan database]
```

### Alur pembayaran QRIS saat ini

```mermaid
sequenceDiagram
    actor Penyewa
    participant Portal as Portal RumahIjo
    participant Merchant as Aplikasi Merchant
    actor Pengelola

    Portal->>Penyewa: Menampilkan tagihan dan QRIS
    Penyewa->>Merchant: Membayar sesuai nominal tagihan
    Penyewa->>Portal: Mengunggah bukti pembayaran
    Portal->>Portal: Status menjadi menunggu verifikasi
    Pengelola->>Merchant: Memeriksa dana dan referensi transaksi
    alt Dana dan referensi cocok
        Pengelola->>Portal: Menyetujui pembayaran
        Portal->>Penyewa: Tagihan lunas dan kuitansi tersedia
    else Tidak cocok
        Pengelola->>Portal: Menolak dengan catatan
        Portal->>Penyewa: Bukti dapat dikirim ulang
    end
```

> [!WARNING]
> Bukti gambar bukan jaminan dana telah diterima. Pengelola harus mencocokkan nominal dan referensi pada aplikasi merchant sebelum menyetujui pembayaran.

## 🧰 Teknologi dan bahasa

### Bahasa yang digunakan

| Bahasa | Digunakan untuk |
|---|---|
| **PHP 8.3+** | Backend Laravel, controller, model, policy, service, command, dan pengujian server |
| **JavaScript / JSX** | Antarmuka React, interaksi pengguna, landing page, dan pengujian frontend |
| **CSS** | Layout, responsive design, tema, animasi, dan tampilan komponen |
| **SQL / SQLite** | Penyimpanan data lokal melalui migration, seeder, dan Eloquent ORM |
| **HTML / Blade** | Dokumen awal tempat aplikasi Inertia dimuat |

### Framework dan library

| Lapisan | Teknologi | Fungsi |
|---|---|---|
| Backend | **Laravel 13** | Routing, autentikasi, validasi, queue, scheduler, storage, dan domain aplikasi |
| Bridge | **Inertia.js 3** | Menghubungkan Laravel dan React tanpa API SPA terpisah |
| Frontend | **React 19** | Komponen dan state antarmuka |
| Build tool | **Vite 7** | Development server dan production bundle |
| Visual | **Three.js**, **React Three Fiber**, **GSAP** | Elemen 3D dan animasi landing page |
| Ikon | **Lucide React** | Ikon antarmuka yang konsisten |
| QR | **qrcode.react** | Menampilkan QR pembayaran |
| Database lokal | **SQLite** | Database default untuk pengembangan |
| Testing | **PHPUnit** dan **Node Test Runner** | Pengujian backend dan modul JavaScript |

## 🏗️ Arsitektur singkat

```text
Browser
  ├── Landing page React ────────> Ketersediaan kamar dari database
  └── Portal penyewa React
            │
            ▼
       Inertia.js
            │
            ▼
       Laravel 13
       ├── Routes & Middleware
       ├── Controllers & Policies
       ├── Services & Commands
       ├── Queue & Scheduler
       └── Eloquent ORM
            │
            ▼
          SQLite
```

### Struktur direktori penting

```text
rumahijo/
├── app/
│   ├── Console/Commands/       # Otomasi invoice dan review pembayaran
│   ├── Http/Controllers/       # Alur portal penyewa dan pembayaran
│   ├── Models/                 # Model domain aplikasi
│   ├── Policies/               # Otorisasi data
│   └── Services/               # Billing, QRIS, inventaris, dan audit
├── database/
│   ├── migrations/             # Struktur database
│   └── seeders/                # Data demo lokal
├── public/
│   ├── icons/3d/               # Logo dan aset ikon portal
│   └── payments/               # Aset QRIS statis
├── resources/js/Pages/         # Halaman portal Inertia + React
├── src/                        # Landing page publik
├── routes/web.php              # Rute web aplikasi
└── tests/                      # Pengujian feature dan unit
```

## 🚀 Menjalankan proyek di lokal

### Persyaratan

- PHP 8.3 atau lebih baru
- Composer
- Node.js dan npm
- Ekstensi PHP yang dibutuhkan Laravel dan SQLite

### Instalasi

```bash
git clone <url-repository>
cd rumahijo
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
npm run build
php artisan serve
```

Buka alamat yang ditampilkan oleh Artisan. Saat mengembangkan frontend, jalankan Vite pada terminal lain:

```bash
npm run dev
```

> [!CAUTION]
> Jika `.env` dan `APP_KEY` sudah tersedia, jangan menyalin ulang `.env.example` atau membuat key baru. Perubahan `APP_KEY` dapat membuat data terenkripsi yang sudah tersimpan tidak dapat dibaca.

### Menjalankan layanan latar belakang

Gunakan dua terminal terpisah agar invoice, notifikasi, dan email antrean dapat diproses:

```bash
php artisan schedule:work
```

```bash
php artisan queue:work --tries=3
```

## 🔑 Akun penyewa lokal

Seeder lokal hanya membuat satu akun penyewa dan satu tagihan aktif.

| Peran | Email | Password |
|---|---|---|
| Penyewa | `penyewa@rumahijo.local` | `RumahIjo#2026` |

> [!NOTE]
> Akun lokal memiliki tagihan Rp15.000: sewa Rp5.000, air Rp5.000, dan listrik Rp5.000. Jangan gunakan akun atau password ini di production.

## 💳 Operasional pembayaran manual

Pembayaran QRIS belum memakai Midtrans, webhook, atau settlement otomatis. Nominal tagihan berasal dari server dan otomatis tertanam pada QRIS dinamis, sedangkan bukti pembayaran tetap harus diperiksa oleh pengelola.

> [!WARNING]
> Aset QRIS statis yang saat ini tersimpan di proyek mencantumkan merchant **99FOODS**. Ganti dan verifikasi aset tersebut dengan QRIS resmi RumahIjo sebelum pembayaran sungguhan dibuka.

```bash
# Lihat pembayaran yang menunggu verifikasi
php artisan payments:pending

# Setujui setelah dana dan referensi benar-benar cocok
php artisan payments:review ID --approve --note="Dana dan referensi sudah cocok"

# Tolak dan berikan alasan
php artisan payments:review ID --reject --note="Jelaskan alasan penolakan"
```

Ganti `ID` dengan ID pembayaran. Persetujuan menghasilkan kuitansi yang dapat dicetak atau disimpan sebagai PDF. Penolakan mengembalikan tagihan ke status belum dibayar atau terlambat sehingga penyewa dapat mengirim bukti baru.

### Simulasi pembayaran lokal

Pada environment lokal, detail tagihan menyediakan simulasi pembayaran berhasil, gagal, atau kedaluwarsa. Simulasi tidak memindahkan uang dan seluruh transaksi serta kuitansinya diberi label.

```dotenv
PAYMENT_SIMULATION_ENABLED=true
```

Production tetap menolak simulasi walaupun konfigurasi tersebut bernilai `true`.

## ⏰ Invoice otomatis dan notifikasi

Invoice sewa otomatis hanya dibuat untuk kontrak **aktif** yang telah disepakati. Kontrak berstatus pending tidak akan diterbitkan otomatis.

- invoice diterbitkan tujuh hari sebelum jatuh tempo;
- pengingat dikirim pada H-3;
- invoice yang melewati jatuh tempo ditandai terlambat;
- kunci unik mencegah invoice periode yang sama dibuat dua kali;
- harga berasal dari `monthly_price` kontrak;
- pembelian token listrik tidak dimasukkan ke biaya sewa.

Perintah berikut dapat digunakan untuk pengujian manual:

```bash
php artisan invoices:generate
php artisan invoices:mark-overdue
php artisan invoices:remind
php artisan schedule:list
```

Zona waktu aplikasi adalah `Asia/Jakarta`. Pada konfigurasi development bawaan, email ditulis ke `storage/logs/laravel.log` setelah queue worker memproses antrean.

## 🧪 Pengujian

Jalankan seluruh pengujian backend dan frontend:

```bash
php artisan test --compact
npm test
npm run build
```

Cakupan utama meliputi otorisasi, dokumen privat, audit, password awal, profil, tema, kalender, lampiran tiket, invoice tanpa duplikat, inventaris kamar, QRIS manual, dan simulasi pembayaran.

## 🗺️ Status dan roadmap

### Sudah tersedia

- [x] Landing page dengan detail dan galeri kamar
- [x] Ketersediaan kamar berbasis database
- [x] Kontak WhatsApp dengan pesan otomatis
- [x] Login, role, policy, dan wajib ganti password awal
- [x] Dashboard dan portal penyewa responsif
- [x] Biodata read-only, KTP privat, dan foto profil
- [x] Kalender agenda pribadi
- [x] Ticketing dengan lampiran privat
- [x] Invoice sewa otomatis dan notifikasi
- [x] Pembayaran QRIS dengan verifikasi manual
- [x] Kuitansi cetak/PDF dan simulasi lokal
- [x] Tema terang, gelap, dan mengikuti sistem

### Masih direncanakan

- [ ] Portal pemilik lengkap
- [ ] Integrasi payment gateway dan webhook
- [ ] Reset password oleh pemilik
- [ ] Antarmuka berbahasa Inggris
- [ ] Chat pengunjung yang terhubung ke inbox pemilik
- [ ] Finalisasi ketentuan biaya air PDAM
- [ ] Invoice awal setelah pemesanan dan persetujuan barang tambahan
- [ ] Infrastruktur production: HTTPS, SMTP, worker, scheduler, dan backup terjadwal

## 📌 Catatan production

Sebelum digunakan oleh penghuni sungguhan:

1. ganti semua akun, password, dan data demo;
2. gunakan QRIS dan identitas merchant resmi RumahIjo;
3. konfigurasikan HTTPS, SMTP, queue worker, dan scheduler;
4. siapkan backup database dan folder storage;
5. uji pemulihan backup dan akses dokumen privat;
6. verifikasi alur pembayaran dengan aplikasi merchant;
7. jalankan test dan build dari environment deployment.

---

## 🖥️ REST API & Laravel Sanctum — Katalog Komponen Komputer

Modul REST API dengan autentikasi **Laravel Sanctum** ini diimplementasikan untuk studi kasus **Katalog Komponen Komputer** (Tugas Individu #13 — **Fairuz Ad Dailamy Harits**).

### Identitas Studi Kasus & Skema Data

- **Resource Endpoint:** `/api/computer-components`
- **Tabel Database:** `computer_components`
- **Atribut Wajib:**
  | Kolom | Tipe Data | Aturan Validasi |
  |---|---|---|
  | `name` | `string(150)` | Wajib pada `POST`/`PUT`, opsional (`sometimes`) pada `PATCH`, minimal 2 karakter, maksimal 150 karakter |
  | `type` | `string(50)` (indexed) | Wajib pada `POST`/`PUT`, opsional (`sometimes`) pada `PATCH`, harus salah satu kategori: `CPU`, `GPU`, `RAM`, `Motherboard`, `Storage`, `PSU`, `Case`, `Cooling` |
  | `price` | `unsignedBigInteger` | Wajib pada `POST`/`PUT`, opsional (`sometimes`) pada `PATCH`, bilangan bulat (`integer`), minimal `0` (Rupiah) |

- **Validasi Registrasi (`POST /api/register`):**
  - `name`: wajib, string, minimal 2 karakter, maksimal 255 karakter
  - `email`: wajib, format email valid, unik (`users.email`)
  - `password`: wajib, string, minimal 8 karakter

### Instalasi, Migrasi & Seeding Data Awal

```bash
php artisan migrate
php artisan db:seed --class=ComputerComponentSeeder
php artisan serve
```

Seeder `ComputerComponentSeeder` mengisi **6 record data awal** (melebihi syarat minimal 5 record):

| No | Nama Komponen (`name`) | Tipe (`type`) | Harga (`price`) |
|---|---|---|---|
| 1 | AMD Ryzen 7 7800X3D | `CPU` | `6250000` |
| 2 | NVIDIA GeForce RTX 4070 Super | `GPU` | `10450000` |
| 3 | Corsair Vengeance DDR5 32GB (2x16GB) 6000MHz | `RAM` | `1850000` |
| 4 | Samsung 990 PRO 1TB NVMe M.2 | `Storage` | `1750000` |
| 5 | ASUS ROG STRIX B650E-F Gaming WiFi | `Motherboard` | `4350000` |
| 6 | Seasonic Focus GX-750 80+ Gold | `PSU` | `1950000` |

### Daftar Endpoint Wajib

Semua request API menggunakan header `Accept: application/json`. Untuk endpoint **Protected**, tambahkan header:

```http
Authorization: Bearer <YOUR_BEARER_TOKEN>
```

| Method | Endpoint | Hak Akses | Deskripsi | Status Code |
|---|---|---|---|---|
| `POST` | `/api/register` | Public | Registrasi akun baru dan terbitkan Bearer token | `201`, `422` |
| `POST` | `/api/login` | Public | Login dengan email & password, terbitkan Bearer token | `200`, `401`, `422` |
| `GET` | `/api/profile` | Protected (`auth:sanctum`) | Menampilkan profil user yang sedang login | `200`, `401` |
| `POST` | `/api/logout` | Protected (`auth:sanctum`) | Menghapus access token aktif saat ini | `200`, `401` |
| `GET` | `/api/computer-components` | Public | Menampilkan seluruh komponen (mendukung filter `?type=` dan `?search=`) | `200` |
| `GET` | `/api/computer-components/{id}` | Public | Menampilkan detail satu komponen berdasarkan ID | `200`, `404` |
| `POST` | `/api/computer-components` | Protected (`auth:sanctum`) | Menambahkan data komponen baru | `201`, `401`, `422` |
| `PUT` | `/api/computer-components/{id}` | Protected (`auth:sanctum`) | Memperbarui seluruh atribut komponen (`name`, `type`, `price`) | `200`, `401`, `404`, `422` |
| `PATCH` | `/api/computer-components/{id}` | Protected (`auth:sanctum`) | Memperbarui sebagian atribut komponen | `200`, `401`, `404`, `422` |
| `DELETE` | `/api/computer-components/{id}` | Protected (`auth:sanctum`) | Menghapus data komponen | `204`, `401`, `404` |

### Contoh Request & Response

#### 1. Register (`POST /api/register`)

Request:
```json
{
  "name": "Fairuz Ad Dailamy Harits",
  "email": "mahasiswa.demo@example.com",
  "password": "password123"
}
```

Response (`201 Created`):
```json
{
  "message": "Registrasi berhasil.",
  "token_type": "Bearer",
  "access_token": "<YOUR_BEARER_TOKEN>",
  "user": {
    "id": 10,
    "name": "Fairuz Ad Dailamy Harits",
    "email": "mahasiswa.demo@example.com",
    "created_at": "2026-12-18T13:45:00.000000Z"
  }
}
```

#### 2. Login (`POST /api/login`)

Request:
```json
{
  "email": "mahasiswa.demo@example.com",
  "password": "password123"
}
```

Response (`200 OK`):
```json
{
  "message": "Login berhasil.",
  "token_type": "Bearer",
  "access_token": "<YOUR_BEARER_TOKEN>",
  "user": {
    "id": 10,
    "name": "Fairuz Ad Dailamy Harits",
    "email": "mahasiswa.demo@example.com",
    "created_at": "2026-12-18T13:45:00.000000Z"
  }
}
```

Response jika password salah (`401 Unauthorized`):
```json
{
  "message": "Email atau password salah."
}
```

#### 3. Tambah Komponen (`POST /api/computer-components`) — Protected

Request:
```json
{
  "name": "Noctua NH-D15 chromax.black",
  "type": "Cooling",
  "price": 1890000
}
```

Response (`201 Created`):
```json
{
  "data": {
    "id": 7,
    "name": "Noctua NH-D15 chromax.black",
    "type": "Cooling",
    "price": 1890000,
    "created_at": "2026-12-18T13:46:00.000000Z",
    "updated_at": "2026-12-18T13:46:00.000000Z"
  }
}
```

#### 4. Perbarui Sebagian (`PATCH /api/computer-components/{id}`) — Protected

Request:
```json
{
  "price": 2190000
}
```

Response (`200 OK`):
```json
{
  "data": {
    "id": 7,
    "name": "Noctua NH-D15 G2",
    "type": "Cooling",
    "price": 2190000,
    "created_at": "2026-12-18T13:46:00.000000Z",
    "updated_at": "2026-12-18T13:47:00.000000Z"
  }
}
```

#### 5. Hapus Komponen (`DELETE /api/computer-components/{id}`) — Protected

Response: `204 No Content` (body kosong).

### Pengujian API (Postman & PHPUnit)

- **Postman Collection:** [`postman/Katalog-Komponen-Komputer.postman_collection.json`](postman/Katalog-Komponen-Komputer.postman_collection.json)
- **Folder Screenshot Postman:** [`postman/screenshots/`](postman/screenshots/)
- **Pengujian Otomatis (PHPUnit):**
  ```bash
  php artisan test --compact tests/Feature/ComputerComponentApiTest.php
  ```

| No | Skenario Pengujian | Method & Endpoint | Expected Status | Bukti Screenshot |
|---|---|---|---|---|
| 1 | Registrasi berhasil | `POST /api/register` | `201` | [01-register-berhasil.png](postman/screenshots/01-register-berhasil.png) |
| 2 | Registrasi email duplikat | `POST /api/register` | `422` | [02-register-email-duplikat.png](postman/screenshots/02-register-email-duplikat.png) |
| 3 | Login berhasil | `POST /api/login` | `200` | [03-login-berhasil.png](postman/screenshots/03-login-berhasil.png) |
| 4 | Login dengan password salah | `POST /api/login` | `401` | [04-login-password-salah.png](postman/screenshots/04-login-password-salah.png) |
| 5 | Menampilkan seluruh data | `GET /api/computer-components` | `200` | [05-menampilkan-seluruh-data.png](postman/screenshots/05-menampilkan-seluruh-data.png) |
| 6 | Menampilkan detail data | `GET /api/computer-components/{id}` | `200` | [06-menampilkan-detail-data.png](postman/screenshots/06-menampilkan-detail-data.png) |
| 7 | Menambahkan data tanpa token | `POST /api/computer-components` | `401` | [07-tambah-data-tanpa-token.png](postman/screenshots/07-tambah-data-tanpa-token.png) |
| 8 | Menambahkan data dengan token | `POST /api/computer-components` | `201` | [08-tambah-data-dengan-token.png](postman/screenshots/08-tambah-data-dengan-token.png) |
| 9 | Menambahkan data tidak valid dengan token | `POST /api/computer-components` | `422` | [09-tambah-data-tidak-valid.png](postman/screenshots/09-tambah-data-tidak-valid.png) |
| 10 | Memperbarui seluruh data dengan token | `PUT /api/computer-components/{id}` | `200` | [10-update-put-dengan-token.png](postman/screenshots/10-update-put-dengan-token.png) |
| 11 | Memperbarui sebagian data dengan token | `PATCH /api/computer-components/{id}` | `200` | [11-update-patch-dengan-token.png](postman/screenshots/11-update-patch-dengan-token.png) |
| 12 | Mengakses ID yang tidak tersedia | `GET /api/computer-components/99999` | `404` | [12-akses-id-tidak-tersedia.png](postman/screenshots/12-akses-id-tidak-tersedia.png) |
| 13 | Menghapus data dengan token | `DELETE /api/computer-components/{id}` | `204` | [13-hapus-data-dengan-token.png](postman/screenshots/13-hapus-data-dengan-token.png) |
| 14 | Mengakses data yang telah dihapus | `GET /api/computer-components/{id}` | `404` | [14-akses-data-setelah-dihapus.png](postman/screenshots/14-akses-data-setelah-dihapus.png) |
| 15 | Mengakses profile dengan token valid | `GET /api/profile` | `200` | [15-profile-token-valid.png](postman/screenshots/15-profile-token-valid.png) |
| 16 | Mengakses profile dengan token palsu | `GET /api/profile` | `401` | [16-profile-token-palsu.png](postman/screenshots/16-profile-token-palsu.png) |
| 17 | Logout | `POST /api/logout` | `200` | [17-logout.png](postman/screenshots/17-logout.png) |
| 18 | Mengakses profile menggunakan token setelah logout | `GET /api/profile` | `401` | [18-profile-setelah-logout.png](postman/screenshots/18-profile-setelah-logout.png) |

> [!CAUTION]
> Jangan pernah meng-commit file `.env`, password akun asli, maupun access token Sanctum asli ke repository GitHub. Variabel `token` di Postman Collection sengaja dikosongkan (`""`).

---

<div align="center">
  <strong>RumahIjo.</strong><br>
  <sub>Dibuat untuk membuat pengalaman tinggal terasa lebih teratur dan tetap seperti di rumah.</sub>
</div>
