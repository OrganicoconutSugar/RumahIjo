# Product

<!-- impeccable:product-schema 1 -->

## Platform

web

## Users

- **Calon penyewa:** Pencari kamar kost di sekitar KM 4,5 Palembang yang ingin membandingkan tipe kamar, fasilitas, foto kamar asli, harga bulanan, dan ketersediaan aktual sebelum menghubungi pengelola.
- **Penyewa aktif:** Penghuni kost RumahIjo yang perlu memantau kamar dan masa kontrak, melihat rincian serta membayar tagihan (sewa, air, listrik), mengunggah bukti QRIS, mengunduh kuitansi, melaporkan keluhan fasilitas dengan foto, mencatat agenda pribadi, membaca pengumuman, dan mengakses biodata/KTP miliknya.
- **Pemilik / pengelola kost:** Pengelola langsung properti RumahIjo yang mengatur ketersediaan dan tipe kamar, membuat serta memperbarui akun/biodata/KTP/kontrak penyewa, menerbitkan dan mengoreksi tagihan, memverifikasi pembayaran QRIS secara manual, menanggapi tiket keluhan, mempublikasikan pengumuman, dan meninjau log audit aktivitas.

## Product Purpose

RumahIjo adalah aplikasi web operasional khusus satu properti kost (**RumahIjo, KM 4,5 Palembang**) yang menyatukan etalase publik calon penghuni, portal penyewa, dan portal pemilik dalam satu sistem. Produk ini hadir untuk menggantikan pencatatan terpisah dan alur chat yang tercecer agar informasi ketersediaan kamar, tagihan, bukti pembayaran, keluhan fasilitas, dan dokumen pribadi penyewa selalu rapi, transparan, dan terlindungi. Keberhasilan produk berarti calon penyewa mendapat informasi akurat sebelum bertanya, penyewa bisa menyelesaikan kebutuhan tinggal tanpa menelusuri riwayat chat, dan pemilik dapat memverifikasi pembayaran serta operasional harian dari satu tempat.

## Positioning

Dirancang khusus untuk operasional nyata satu kost yang dikelola langsung oleh pemiliknya — bukan direktori atau marketplace multi-kost. Ketersediaan kamar pada halaman publik dibaca langsung dari data kontrak aktif, akun penyewa hanya dibuat oleh pemilik saat serah terima (tanpa registrasi publik), dokumen pribadi/KTP dan bukti bayar dibatasi secara privat, dan alur QRIS manual jujur mencerminkan verifikasi dana nyata oleh pemilik sebelum kuitansi diterbitkan.

## Operating Context

- **Lokasi & waktu:** Properti kost tunggal di KM 4,5 Palembang, beroperasi penuh dalam **Bahasa Indonesia** (`id`) dan zona waktu `Asia/Jakarta` (WIB).
- **Kategori kamar:** **KamarIjoku** dalam 3 kategori — **Kosongan**, **Isian** (isi furnitur dapat diminta sesuai kebutuhan), dan **Full** (dilengkapi furnitur utama).
- **Siklus sewa & tagihan:** Tagihan sewa bulanan disertai rincian pemakaian utilitas air PDAM (m³) dan listrik token pribadi (kWh), mendukung pembayaran satuan maupun gabungan. Pembayaran berjalan dengan alur QRIS manual: penyewa memindai QRIS, membayar, lalu mengunggah bukti bayar; pemilik mencocokkan dana masuk di aplikasi merchant sebelum menyetujui (status lunas + kuitansi) atau menolak dengan catatan.
- **Onboarding penghuni:** Terjadi secara tatap muka saat serah terima kamar; pemilik membuat akun penyewa, mencatat biodata serta KTP, dan penyewa wajib mengganti password awal saat login pertama.
- **Komunikasi:** Calon penyewa menghubungi pemilik lewat WhatsApp (`6285117473635`) dari formulir pertanyaan; penyewa aktif berkomunikasi lewat sistem tiket dengan lampiran foto privat.

## Capabilities and Constraints

### Kapabilitas Terkonfirmasi
- **Landing page publik (`/`):** Profil kost, tipe kamar dan fasilitas, galeri foto kamar, ketersediaan kamar berbasis database (`/api/kamar/ketersediaan`), lokasi peta, formulir pertanyaan ke WhatsApp, dan widget chat pengunjung (saat ini masih mode demo lokal).
- **Portal penyewa (`/penyewa/*`):** Dashboard ringkasan, kalender agenda pribadi, halaman **Kamar Saya** (detail kamar, kontrak, dan galeri foto kamar), biodata read-only + akses KTP privat + unggah foto profil, daftar & detail tagihan + grafik pemakaian utilitas + pembayaran gabungan + unggah bukti QRIS + kuitansi cetak/PDF, ticketing dengan lampiran gambar privat, notifikasi dalam aplikasi/email, serta pengaturan tema dan password.
- **Portal pemilik (`/pemilik/*`):** Dashboard operasional, manajemen kamar & tipe kamar, manajemen penyewa (buat akun, biodata, KTP, kontrak, reset password, aktif/nonaktif akun), manajemen tagihan & verifikasi pembayaran manual, penanganan tiket keluhan, pengumuman kost, audit aktivitas, dan pengaturan akun pemilik.
- **Otomasi terjadwal:** Penerbitan tagihan berkala, pengingat jatuh tempo H-3, dan penandaan keterlambatan.

### Batasan Tetap
- **Khusus satu properti:** Hanya untuk operasional RumahIjo sendiri (bukan multi-properti/SaaS).
- **Bahasa Indonesia saja:** Tidak membutuhkan dukungan bilingual Bahasa Inggris.
- **Tanpa registrasi publik:** Seluruh akun penyewa dibuat oleh pemilik; isolasi peran ketat antara `tenant` dan `owner`.
- **Privasi data sensitif:** NIK terenkripsi dan ditampilkan tersamarkan; KTP, foto profil, bukti pembayaran, dan lampiran tiket disimpan privat dan diakses melalui tautan bertanda tangan/otorisasi ketat.
- **Verifikasi pembayaran manual:** Unggahan bukti gambar tidak dianggap dana lunas otomatis sebelum diverifikasi pemilik pada aplikasi merchant.

### Rencana & Keputusan Terbuka
- **Live chat pengunjung (direncanakan resmi):** Mengubah widget chat demo di landing page menjadi live chat hybrid 2 arah (Web + Telegram Bot + Inbox Pemilik), spesifikasi tersimpan di `fiturchat.md`.
- **Payment gateway otomatis (opsional nanti):** Integrasi Midtrans atau BRI Merchant API belum diputuskan dan tetap bersifat opsional di masa depan.
- **Kebijakan operasional & kesiapan produksi yang belum final:** Aturan denda keterlambatan, ketentuan deposit/refund, konfigurasi hosting produksi (MySQL/SMTP/queue worker/scheduler/HTTPS), dan pelengkapan foto furnitur yang masih kosong.

## Brand Commitments

- **Nama produk:** RumahIjo (penamaan unit kamar: KamarIjoku — Kosongan, Isian, Full).
- **Kontak resmi:** WhatsApp `+62 851-1747-3635`, lokasi KM 4,5 Palembang.
- **Nada suara:** Bahasa Indonesia yang hangat, lugas, rapi, dan dapat dipercaya — mencerminkan rasa aman dan nyaman seperti rumah sendiri, tanpa istilah teknis berlebihan untuk penghuni.
- **Aset identitas resmi:** `src/assets/rumahijo-brand-logo.png` dan `public/icons/3d/rumahijo-portal-logo.png`.

## Evidence on Hand

- **Foto asli kamar (4 sudut berbagi pakai):** `src/assets/rooms/kamar-01.jpg`, `kamar-02.jpg`, `kamar-03.jpg`, `kamar-04.jpg` (diekspor melalui `src/roomPhotos.js`).
- **Aset pembayaran:** `public/payments/qris-rumahijo.jpeg` (QRIS statis RumahIjo).
- **Data inventaris kamar nyata dari database:** Nomor kamar, tipe kamar, harga bulanan, dan status ketersediaan yang diambil langsung dari database aplikasi.
- **Yang TIDAK tersedia dan tidak boleh dikarang:** Tidak ada testimoni penghuni nyata, rating bintang, liputan media, atau angka statistik bisnis/okupansi publik; belum ada foto asli untuk slot furnitur Kipas, WiFi, dan Sekring Token; akun dan transaksi lokal (`penyewa@rumahijo.local`, `nadia@rumahijo.local`, `pemilik@rumahijo.local`) adalah data demo pengembangan, bukan bukti operasional publik.

## Product Principles

1. **Kejujuran operasional di atas otomatisasi semu:** Status kamar, pembayaran, dan fasilitas harus selalu mencerminkan kondisi sebenarnya — tidak mengklaim pembayaran lunas atau ketersediaan pasti sebelum terverifikasi.
2. **Satu sumber kebenaran untuk penyewa dan pemilik:** Kontrak, tagihan, tiket, dan pengumuman harus terpusat agar tidak ada lagi pencarian informasi tercecer di chat pribadi.
3. **Privasi dokumen sebagai standar bawaan:** Identitas penghuni, KTP, bukti bayar, dan lampiran keluhan selalu diperlakukan sebagai data privat dengan kontrol akses ketat.
4. **Praktis dipakai harian di ponsel maupun laptop:** Baik calon penyewa, penghuni, maupun pemilik harus dapat menyelesaikan tugas inti (cek kamar, bayar, verifikasi, lapor kerusakan) dengan cepat di layar kecil maupun besar.
5. **Bahasa jelas dan hangat:** Komunikasi antarmuka menggunakan Bahasa Indonesia sehari-hari yang sopan, tenang, dan langsung menjelaskan langkah berikutnya.

## Accessibility & Inclusion

- Antarmuka harus tetap nyaman digunakan dan bebas overflow horizontal hingga lebar layar smartphone kecil (`360px`), mengingat mayoritas calon penyewa, penghuni, dan pemilik mengakses lewat HP.
- Kontrol interaktif, dialog, dan navigasi harus mendukung akses keyboard yang jelas serta menghormati preferensi pengurangan animasi (`prefers-reduced-motion`).
- Seluruh label, status tagihan/tiket, dan pesan error menggunakan Bahasa Indonesia yang mudah dipahami pengguna non-teknis.
