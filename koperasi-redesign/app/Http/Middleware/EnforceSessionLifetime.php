<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnforceSessionLifetime
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        $now = now()->timestamp;
        $startedAt = $request->session()->get('auth_session_started_at');
        $lastActivityAt = $request->session()->get('auth_last_activity_at');

        if (! is_numeric($startedAt) || ! is_numeric($lastActivityAt)) {
            $request->session()->put([
                'auth_session_started_at' => $now,
                'auth_last_activity_at' => $now,
            ]);

            return $next($request);
        }

        $idleMinutes = $user->role === 'admin'
            ? (int) config('session.idle_timeout_admin', 30)
            : (int) config('session.idle_timeout_member', 60);
        $absoluteMinutes = (int) config('session.absolute_timeout', 480);
        $idleExpired = ($now - (int) $lastActivityAt) >= ($idleMinutes * 60);
        $absoluteExpired = ($now - (int) $startedAt) >= ($absoluteMinutes * 60);
        $invalidTimestamp = (int) $startedAt > $now || (int) $lastActivityAt > $now;

        if ($idleExpired || $absoluteExpired || $invalidTimestamp) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->routeIs('login')) {
                return redirect()->route('login')
                    ->with('status', 'Sesi Anda berakhir. Silakan masuk kembali.');
            }

            $request->session()->put('url.intended', $request->getRequestUri());

            return redirect()->route('login')
                ->with('status', 'Sesi Anda berakhir. Silakan masuk kembali.');
        }

        $request->session()->put('auth_last_activity_at', $now);

        return $next($request);
    }
}
