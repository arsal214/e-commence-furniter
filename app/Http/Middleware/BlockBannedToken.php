<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** The API twin of SignOutBanned: a banned or deleted account's app token stops working on its next request. */
class BlockBannedToken
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        if ($user?->banned_at) {
            $user->currentAccessToken()?->delete();

            return response()->json(['message' => 'This account is closed. Contact info@peytonghalib.com if you think this is a mistake.'], 401);
        }

        return $next($request);
    }
}
