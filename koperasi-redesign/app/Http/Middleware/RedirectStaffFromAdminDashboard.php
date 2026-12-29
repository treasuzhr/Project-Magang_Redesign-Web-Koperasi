<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RedirectStaffFromAdminDashboard
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->hasStaffAccess() && $user->role !== 'admin') {
            return redirect()->to(Filament::getCurrentOrDefaultPanel()->getHomeUrl());
        }

        return $next($request);
    }
}
