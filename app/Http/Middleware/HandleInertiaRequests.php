<?php

namespace App\Http\Middleware;

use App\Models\Payment;
use App\Models\Ticket;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'warning' => fn () => $request->session()->get('warning'),
                'temporary_password' => fn () => $request->session()->get('temporary_password'),
                'simulation_result' => fn () => $request->session()->get('simulation_result'),
            ],
            'portal' => function () use ($request) {
                $user = $request->user();
                if (! $user || $user->role !== 'tenant') {
                    return null;
                }

                return [
                    'user' => $user->portalData(),
                    'notifications' => $user->notifications()->latest()->limit(25)->get(['id', 'data', 'read_at', 'created_at']),
                    'unread_notifications' => $user->unreadNotifications()->count(),
                ];
            },
            'owner' => function () use ($request) {
                $user = $request->user();
                if (! $user || $user->role !== 'owner' || ! $user->is_active) {
                    return null;
                }

                return [
                    'user' => $user->portalData(),
                    'notifications' => $user->notifications()->latest()->limit(25)->get(['id', 'data', 'read_at', 'created_at']),
                    'unread_notifications' => $user->unreadNotifications()->count(),
                    'badges' => [
                        'pending_payments' => Payment::where('status', 'pending')->count(),
                        'active_tickets' => Ticket::whereIn('status', ['open', 'in_progress'])->count(),
                    ],
                ];
            },
        ];
    }
}
