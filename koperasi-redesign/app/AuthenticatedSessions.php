<?php

namespace App;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuthenticatedSessions
{
    public function invalidateOtherSessions(User $user, ?string $currentSessionId = null): void
    {
        if (config('session.driver') !== 'database') {
            return;
        }

        $sessions = DB::connection(config('session.connection'))
            ->table(config('session.table', 'sessions'))
            ->where('user_id', $user->getAuthIdentifier());

        if ($currentSessionId !== null) {
            $sessions->where('id', '!=', $currentSessionId);
        }

        $sessions->delete();
    }

    public function rotateRememberToken(User $user): void
    {
        $user->forceFill(['remember_token' => Str::random(60)])->save();
    }

    public function updateCurrentPasswordMarker(User $user): void
    {
        Auth::setUser($user);
        session()->put(
            'password_hash_'.Auth::getDefaultDriver(),
            Auth::guard()->hashPasswordForCookie($user->getAuthPassword()),
        );
    }
}
