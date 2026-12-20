<?php

use App\Http\Controllers\Api\ComputerComponentController;
use App\Http\Controllers\Api\SanctumAuthController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\OwnerAnnouncementController;
use App\Http\Controllers\Api\V1\OwnerBillingController;
use App\Http\Controllers\Api\V1\OwnerDashboardController;
use App\Http\Controllers\Api\V1\OwnerRoomController;
use App\Http\Controllers\Api\V1\OwnerTenantController;
use App\Http\Controllers\Api\V1\OwnerTicketController;
use App\Http\Controllers\Api\V1\PublicRoomController;
use App\Http\Controllers\Api\V1\TenantCalendarEventController;
use App\Http\Controllers\Api\V1\TenantDashboardController;
use App\Http\Controllers\Api\V1\TenantInvoiceController;
use App\Http\Controllers\Api\V1\TenantTicketController;
use App\Http\Controllers\VisitorChatController;
use App\Http\Middleware\EnsureOwner;
use App\Http\Middleware\EnsureTenant;
use Illuminate\Support\Facades\Route;

// REST API & Laravel Sanctum — Katalog Komponen Komputer (nonaktif di produksi)
if (app()->environment('local', 'testing')) {
    Route::post('/register', [SanctumAuthController::class, 'register'])->middleware('throttle:10,1')->name('api.register');
    Route::post('/login', [SanctumAuthController::class, 'login'])->middleware('throttle:10,1')->name('api.login');

    Route::get('/computer-components', [ComputerComponentController::class, 'index'])
        ->name('api.computer-components.index');
    Route::get('/computer-components/{computerComponent}', [ComputerComponentController::class, 'show'])
        ->whereNumber('computerComponent')
        ->name('api.computer-components.show');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/profile', [SanctumAuthController::class, 'profile'])->name('api.profile');
        Route::post('/logout', [SanctumAuthController::class, 'logout'])->name('api.logout');

        Route::post('/computer-components', [ComputerComponentController::class, 'store'])
            ->name('api.computer-components.store');
        Route::put('/computer-components/{computerComponent}', [ComputerComponentController::class, 'update'])
            ->whereNumber('computerComponent')
            ->name('api.computer-components.update');
        Route::patch('/computer-components/{computerComponent}', [ComputerComponentController::class, 'update'])
            ->whereNumber('computerComponent')
            ->name('api.computer-components.patch');
        Route::delete('/computer-components/{computerComponent}', [ComputerComponentController::class, 'destroy'])
            ->whereNumber('computerComponent')
            ->name('api.computer-components.destroy');
    });
}

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    // Public endpoints
    Route::get('/room-types', [PublicRoomController::class, 'roomTypes'])->name('room-types.index');
    Route::get('/rooms/availability', [PublicRoomController::class, 'availability'])->name('rooms.availability');
    Route::post('/chat', [VisitorChatController::class, 'reply'])->middleware('throttle:30,1')->name('chat.reply');

    // Authentication (Sanctum Bearer Token)
    Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('auth.login');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('/auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('/auth/logout', [AuthController::class, 'logout'])->name('auth.logout');

        // Tenant API
        Route::middleware(EnsureTenant::class)->prefix('tenant')->name('tenant.')->group(function (): void {
            Route::get('/dashboard', [TenantDashboardController::class, 'show'])->name('dashboard');
            Route::get('/invoices', [TenantInvoiceController::class, 'index'])->name('invoices.index');
            Route::get('/invoices/{invoice}', [TenantInvoiceController::class, 'show'])->whereNumber('invoice')->name('invoices.show');
            Route::post('/invoices/{invoice}/payments', [TenantInvoiceController::class, 'submitPayment'])->whereNumber('invoice')->middleware('throttle:10,1')->name('invoices.payments.store');

            Route::get('/tickets', [TenantTicketController::class, 'index'])->name('tickets.index');
            Route::post('/tickets', [TenantTicketController::class, 'store'])->name('tickets.store');
            Route::get('/tickets/{ticket}', [TenantTicketController::class, 'show'])->whereNumber('ticket')->name('tickets.show');
            Route::post('/tickets/{ticket}/messages', [TenantTicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:20,1')->name('tickets.messages.store');

            Route::get('/events', [TenantCalendarEventController::class, 'index'])->name('events.index');
            Route::post('/events', [TenantCalendarEventController::class, 'store'])->middleware('throttle:20,1')->name('events.store');
            Route::put('/events/{event}', [TenantCalendarEventController::class, 'update'])->whereNumber('event')->name('events.update');
            Route::delete('/events/{event}', [TenantCalendarEventController::class, 'destroy'])->whereNumber('event')->name('events.destroy');
        });

        // Owner API
        Route::middleware(EnsureOwner::class)->prefix('owner')->name('owner.')->group(function (): void {
            Route::get('/dashboard', [OwnerDashboardController::class, 'show'])->name('dashboard');

            Route::get('/rooms', [OwnerRoomController::class, 'index'])->name('rooms.index');
            Route::patch('/rooms/{room}', [OwnerRoomController::class, 'updateRoom'])->whereNumber('room')->name('rooms.update');
            Route::patch('/room-types/{roomType}', [OwnerRoomController::class, 'updateType'])->whereNumber('roomType')->name('room-types.update');

            Route::get('/tenants', [OwnerTenantController::class, 'index'])->name('tenants.index');
            Route::post('/tenants', [OwnerTenantController::class, 'store'])->name('tenants.store');
            Route::get('/tenants/{user}', [OwnerTenantController::class, 'show'])->whereNumber('user')->name('tenants.show');

            Route::get('/billing', [OwnerBillingController::class, 'index'])->name('billing.index');
            Route::post('/invoices', [OwnerBillingController::class, 'storeInvoice'])->name('invoices.store');
            Route::post('/payments/{payment}/verify', [OwnerBillingController::class, 'reviewPayment'])->whereNumber('payment')->name('payments.verify');

            Route::get('/tickets', [OwnerTicketController::class, 'index'])->name('tickets.index');
            Route::post('/tickets/{ticket}/messages', [OwnerTicketController::class, 'reply'])->whereNumber('ticket')->middleware('throttle:30,1')->name('tickets.messages.store');
            Route::patch('/tickets/{ticket}/status', [OwnerTicketController::class, 'updateStatus'])->whereNumber('ticket')->name('tickets.status.update');

            Route::get('/announcements', [OwnerAnnouncementController::class, 'index'])->name('announcements.index');
            Route::post('/announcements', [OwnerAnnouncementController::class, 'store'])->name('announcements.store');
            Route::delete('/announcements/{announcement}', [OwnerAnnouncementController::class, 'destroy'])->whereNumber('announcement')->name('announcements.destroy');
        });
    });
});
