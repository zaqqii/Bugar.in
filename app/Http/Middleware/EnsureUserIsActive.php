<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    /**
     * Pastikan pengguna yang sedang login masih berstatus aktif.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->routeIs('account.suspended', 'user.logout', 'penyedia-komunitas.logout', 'admin.logout')) {
            return $next($request);
        }

        if (Auth::check() && ! Auth::user()->is_active) {
            return self::handleSuspended($request);
        }

        return $next($request);
    }

    /**
     * Keluarkan akun yang ditangguhkan, invalidasi sesi, dan arahkan ke halaman info penangguhan.
     */
    public static function handleSuspended(Request $request): Response
    {
        $reason = Auth::user()?->suspended_reason;

        Auth::logout();

        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if ($request->ajax() || $request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'Akun Anda sedang ditangguhkan.',
                'reason' => $reason,
            ], 403);
        }

        if ($reason && $request->hasSession()) {
            $request->session()->flash('suspended_reason', $reason);
        }

        return redirect()->route('account.suspended');
    }
}
