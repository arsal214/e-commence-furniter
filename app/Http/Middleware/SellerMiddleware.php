<?php

namespace App\Http\Middleware;

use App\Models\Seller;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SellerMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // Staff work inside the store they belong to, limited to what their role opens.
        // Checked first, so a store already set on the user object can never skip the role check (staff never own a store).
        $member = $user ? \App\Models\SellerMember::with('seller')->where('user_id', $user->id)->first() : null;
        $seller = $member ? null : $user?->seller;
        if ($member) {
            $seller = $member->seller;
            $user->setRelation('seller', $seller);
            $request->attributes->set('sellerMember', $member);
            if (! $member->allows((string) $request->route()?->getName())) {
                abort(403, 'Your role on this store does not include this page. Ask the store owner.');
            }
        }
        if (! $seller) {
            return redirect()->route('login')->with('error', 'Seller account required.');
        }

        // Seller Center opens once the application is submitted; before that, finish sign-up.
        if ($seller->onboarding_step !== 'done' && ! $request->routeIs('seller.landing')) {
            return redirect()->route('seller.' . $seller->onboarding_step);
        }

        return $next($request);
    }
}
