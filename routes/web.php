<?php

use App\Http\Controllers\CalendarEventController;
use App\Http\Controllers\Owner\OwnerBillingController;
use App\Http\Controllers\Owner\OwnerPortalController;
use App\Http\Controllers\Owner\OwnerRoomController;
use App\Http\Controllers\Owner\OwnerTenantController;
use App\Http\Controllers\Owner\OwnerTicketController;
use App\Http\Controllers\RoomPhotoController;
use App\Http\Controllers\TenantPaymentController;
use App\Http\Controllers\TenantPortalController;
use App\Http\Controllers\VisitorChatController;
use App\Http\Middleware\EnsureOwner;
use App\Http\Middleware\EnsurePasswordChanged;
use App\Http\Middleware\EnsureTenant;
use App\Services\RoomInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Landing', ['roomTypes' => fn () => DB::table('room_types')->select('name', 'price_monthly', 'facilities')->orderBy('id')->get(), 'availability' => fn () => RoomInventory::availability(), 'loggedIn' => Auth::check(), 'dashboardUrl' => Auth::check() && Auth::user()->role === 'owner' ? '/pemilik/dashboard' : '/penyewa/dashboard']));
Route::get('/api/kamar/ketersediaan', fn () => response()->json(RoomInventory::availability())->header('Cache-Control', 'no-store'));
Route::get('/kamar/{room}/foto/{filename}', RoomPhotoController::class)
    ->whereNumber('room')
    ->where('filename', '[a-zA-Z0-9]{40}\.(jpg|jpeg|png|webp)')
    ->name('room.photo');
Route::post('/api/chat', [VisitorChatController::class, 'reply'])->middleware('throttle:30,1');
Route::middleware('guest')->group(function () {
    Route::get('/login', fn () => Inertia::render('Login'))->name('login');
    Route::post('/login', function (Request $request) {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $key = Str::lower($data['email']).'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['email' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($key).' detik.']);
        }
        if (! Auth::attempt([...$data, 'is_active' => true], $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);
            throw ValidationException::withMessages(['email' => 'Email atau password salah.']);
        }
        RateLimiter::clear($key);
        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();

        return redirect($request->user()->role === 'tenant' ? '/penyewa/dashboard' : '/pemilik/dashboard');
    });
});
Route::post('/logout', function (Request $request) {
    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    return redirect('/');
})->middleware('auth');
Route::middleware(['auth', EnsureOwner::class, EnsurePasswordChanged::class])->prefix('pemilik')->group(function () {
    Route::get('/dashboard', [OwnerPortalController::class, 'dashboard']);
    Route::get('/kamar', [OwnerRoomController::class, 'index']);
    Route::patch('/kamar/{room}', [OwnerRoomController::class, 'updateRoom'])->whereNumber('room');
    Route::patch('/tipe-kamar/{roomType}', [OwnerRoomController::class, 'updateType'])->whereNumber('roomType');

    Route::get('/penyewa', [OwnerTenantController::class, 'index']);
    Route::post('/penyewa', [OwnerTenantController::class, 'store']);
    Route::get('/penyewa/{user}', [OwnerTenantController::class, 'show'])->whereNumber('user');
    Route::put('/penyewa/{user}/biodata', [OwnerTenantController::class, 'updateProfile'])->whereNumber('user');
    Route::post('/penyewa/{user}/ktp', [OwnerTenantController::class, 'uploadKtp'])->whereNumber('user')->middleware('throttle:10,1');
    Route::post('/penyewa/{user}/kontrak', [OwnerTenantController::class, 'storeTenancy'])->whereNumber('user');
    Route::patch('/kontrak/{tenancy}', [OwnerTenantController::class, 'updateTenancy'])->whereNumber('tenancy');
    Route::post('/penyewa/{user}/reset-password', [OwnerTenantController::class, 'resetPassword'])->whereNumber('user')->middleware('throttle:10,1');
    Route::patch('/penyewa/{user}/status', [OwnerTenantController::class, 'toggleActive'])->whereNumber('user');
    Route::get('/berkas/ktp/{profile}', [OwnerTenantController::class, 'ktp'])->whereNumber('profile')->middleware('signed')->name('owner.ktp');
    Route::get('/berkas/foto/{user}', [OwnerTenantController::class, 'avatar'])->whereNumber('user');

    Route::get('/pembayaran', [OwnerBillingController::class, 'index']);
    Route::post('/tagihan', [OwnerBillingController::class, 'storeInvoice']);
    Route::patch('/tagihan/{invoice}', [OwnerBillingController::class, 'updateInvoice'])->whereNumber('invoice');
    Route::post('/pembayaran/{payment}/verifikasi', [OwnerBillingController::class, 'review'])->whereNumber('payment');
    Route::get('/berkas/pembayaran/{payment}', [OwnerBillingController::class, 'proof'])->whereNumber('payment')->middleware('signed')->name('owner.payment.proof');

    Route::get('/tiket', [OwnerTicketController::class, 'index']);
    Route::get('/tiket/{ticket}', [OwnerTicketController::class, 'show'])->whereNumber('ticket');
    Route::post('/tiket/{ticket}/pesan', [OwnerTicketController::class, 'message'])->whereNumber('ticket')->middleware('throttle:30,1');
    Route::patch('/tiket/{ticket}/status', [OwnerTicketController::class, 'updateStatus'])->whereNumber('ticket');
    Route::get('/tiket/{ticket}/lampiran/{message}/{index}', [OwnerTicketController::class, 'attachment'])->whereNumber(['ticket', 'message', 'index'])->middleware('signed')->name('owner.ticket.attachment');

    Route::get('/pengumuman', [OwnerPortalController::class, 'announcements']);
    Route::post('/pengumuman', [OwnerPortalController::class, 'storeAnnouncement']);
    Route::delete('/pengumuman/{announcement}', [OwnerPortalController::class, 'destroyAnnouncement'])->whereNumber('announcement');

    Route::get('/audit', [OwnerPortalController::class, 'audit']);
    Route::get('/pengaturan', [OwnerPortalController::class, 'settings']);
    Route::patch('/pengaturan/tema', [OwnerPortalController::class, 'theme'])->middleware('throttle:60,1');
    Route::patch('/pengaturan/notifikasi', [OwnerPortalController::class, 'updateNotifications']);
    Route::post('/pengaturan/notifikasi/jalankan', [OwnerPortalController::class, 'runRemindersNow'])->middleware('throttle:10,1');
    Route::put('/pengaturan/password', [OwnerPortalController::class, 'password']);
    Route::patch('/notifikasi/{notification}', [OwnerPortalController::class, 'readNotification']);
});
Route::middleware(['auth', EnsureTenant::class, EnsurePasswordChanged::class])->prefix('penyewa')->group(function () {
    Route::get('/berkas/ktp', [TenantPortalController::class, 'ktp'])->middleware('signed')->name('tenant.ktp');
    Route::post('/tiket', [TenantPortalController::class, 'createTicket']);
    Route::get('/tiket/{ticket}', [TenantPortalController::class, 'ticket'])->whereNumber('ticket');
    Route::post('/tiket/{ticket}/pesan', [TenantPortalController::class, 'message'])->whereNumber('ticket')->middleware('throttle:20,1');
    Route::patch('/tiket/{ticket}/status', [TenantPortalController::class, 'ticketStatus'])->whereNumber('ticket');
    Route::put('/pengaturan/profil', [TenantPortalController::class, 'settings']);
    Route::patch('/pengaturan/tema', [TenantPortalController::class, 'theme'])->middleware('throttle:60,1');
    Route::put('/pengaturan/password', [TenantPortalController::class, 'password']);
    Route::get('/foto', [TenantPortalController::class, 'avatar']);
    Route::post('/pengaturan/foto', [TenantPortalController::class, 'avatarUpload'])->middleware('throttle:10,1');
    Route::get('/tiket/{ticket}/lampiran/{message}/{index}', [TenantPortalController::class, 'attachment'])->whereNumber(['ticket', 'message', 'index'])->middleware('signed')->name('tenant.ticket.attachment');
    Route::patch('/notifikasi/{notification}', [TenantPortalController::class, 'readNotification']);
    Route::get('/pembayaran/gabungan', [TenantPaymentController::class, 'batchShow']);
    Route::post('/pembayaran/gabungan/bukti', [TenantPaymentController::class, 'batchSubmit'])->middleware('throttle:10,1');
    Route::post('/pembayaran/gabungan/simulasi', [TenantPaymentController::class, 'batchSimulate'])->middleware('throttle:10,1');
    Route::get('/pembayaran/{invoice}', [TenantPaymentController::class, 'show'])->whereNumber('invoice');
    Route::post('/pembayaran/{invoice}/mayar', [TenantPaymentController::class, 'payWithMayar'])->whereNumber('invoice')->middleware('throttle:10,1');
    Route::post('/pembayaran/{invoice}/bukti', [TenantPaymentController::class, 'submit'])->middleware('throttle:10,1');
    Route::post('/pembayaran/{invoice}/simulasi', [TenantPaymentController::class, 'simulate'])->middleware('throttle:10,1');
    Route::get('/pembayaran/{invoice}/kuitansi', [TenantPaymentController::class, 'receipt'])->whereNumber('invoice');
    Route::get('/berkas/pembayaran/{payment}', [TenantPaymentController::class, 'proof'])->whereNumber('payment')->middleware('signed')->name('tenant.payment.proof');
    Route::post('/agenda', [CalendarEventController::class, 'store'])->middleware('throttle:20,1');
    Route::put('/agenda/{event}', [CalendarEventController::class, 'update'])->whereNumber('event');
    Route::delete('/agenda/{event}', [CalendarEventController::class, 'destroy'])->whereNumber('event');
    Route::get('/{page}', [TenantPortalController::class, 'show']);
});
