<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** A banned (or deleted) account is signed out on its next request, wherever it is still signed in. */
class SignOutBanned
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->user()?->banned_at) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['email' => 'This account is closed. Contact info@peytonghalib.com if you think this is a mistake.']);
        }

        return $next($request);
    }
}
