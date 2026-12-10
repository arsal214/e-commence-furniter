<?php

namespace App\Http\Middleware;

use App\Models\LoginSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Records each signed-in device, and signs out a device the user ended from Login & security. */
class TrackLoginSession
{
    public function handle(Request $request, Closure $next)
    {
        if (($user = $request->user()) && $request->hasSession()) {
            $row = LoginSession::start($request, $user);

            if ($row->ended_at || $row->user_id !== $user->id) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect('/login')->withErrors(['email' => 'You were signed out of this device. Please sign in again.']);
            }
            if ($row->last_seen_at->lt(now()->subMinute())) {
                $row->update(['last_seen_at' => now(), 'ip_address' => $request->ip()]);
            }
        }

        return $next($request);
    }
}
