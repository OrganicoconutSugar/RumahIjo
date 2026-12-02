<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->must_change_password) {
            return $next($request);
        }

        if ($user->role === 'owner') {
            if (! $request->is('pemilik/pengaturan', 'pemilik/pengaturan/password', 'pemilik/pengaturan/tema')) {
                return redirect('/pemilik/pengaturan')->with('warning', 'Silakan ganti password awal sebelum melanjutkan.');
            }

            return $next($request);
        }

        if (! $request->is('penyewa/pengaturan', 'penyewa/pengaturan/password', 'penyewa/pengaturan/tema', 'penyewa/foto')) {
            return redirect('/penyewa/pengaturan')->with('warning', 'Silakan ganti password awal sebelum melanjutkan.');
        }

        return $next($request);
    }
}
