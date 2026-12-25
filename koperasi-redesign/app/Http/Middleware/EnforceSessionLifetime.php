<?php

namespace App\Http\Middleware;

use App\MemberRealtime;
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
        $passiveMember = $user->role === 'anggota'
            && ($request->routeIs('anggota.realtime.auth', 'anggota.realtime.session') || MemberRealtime::isDataRequest($request));
        $passiveStaff = ($user->role === 'admin' || $user->isLoanOfficer()) && $this->isPassiveAdminRequest($request);
        $passive = $passiveMember || $passiveStaff;
        $startedAt = $request->session()->get('auth_session_started_at');
        $lastActivityAt = $request->session()->get('auth_last_activity_at');

        if (! is_numeric($startedAt) || ! is_numeric($lastActivityAt)) {
            if ($passiveMember) {
                return response()->json(['message' => 'Sesi Anda berakhir. Silakan masuk kembali.'], 401);
            }

            $request->session()->put([
                'auth_session_started_at' => $now,
                'auth_last_activity_at' => $now,
            ]);

            return $next($request);
        }

        $idleMinutes = $user->hasStaffAccess()
            ? (int) config('session.idle_timeout_admin', 60)
            : (int) config('session.idle_timeout_member', 120);
        $absoluteMinutes = (int) config('session.absolute_timeout', 480);
        $idleExpired = ($now - (int) $lastActivityAt) >= ($idleMinutes * 60);
        $absoluteExpired = ($now - (int) $startedAt) >= ($absoluteMinutes * 60);
        $invalidTimestamp = (int) $startedAt > $now || (int) $lastActivityAt > $now;

        if ($idleExpired || $absoluteExpired || $invalidTimestamp) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($passive) {
                return response()->json(['message' => 'Sesi Anda berakhir. Silakan masuk kembali.'], 401);
            }

            if ($request->routeIs('login')) {
                return redirect()->route('login')
                    ->with('status', 'Sesi Anda berakhir. Silakan masuk kembali.');
            }

            $request->session()->put('url.intended', $request->getRequestUri());

            return redirect()->route('login')
                ->with('status', 'Sesi Anda berakhir. Silakan masuk kembali.');
        }

        if (! $passive) {
            $request->session()->put('auth_last_activity_at', $now);
        }
        if ($passiveMember) {
            $request->session()->reflash();
        }

        return $next($request);
    }

    private function isPassiveAdminRequest(Request $request): bool
    {
        if ($request->routeIs('admin.queue.session', 'admin.queue.broadcast-auth')) {
            return true;
        }

        // A Livewire batch that also saves state or invokes another action is user activity.
        $components = $request->input('components');
        if (! $request->routeIs('*livewire.update') || ! is_array($components) || $components === []) {
            return false;
        }

        foreach ($components as $component) {
            if (! is_array($component) || ($component['updates'] ?? null) !== []) {
                return false;
            }

            $calls = $component['calls'] ?? [];
            if (! is_array($calls) || $calls === []) {
                return false;
            }

            foreach ($calls as $call) {
                if (! is_array($call) || ($call['method'] ?? null) !== 'refreshAdminQueue' || ($call['params'] ?? null) !== []) {
                    return false;
                }
            }
        }

        return true;
    }
}
