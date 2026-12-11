<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SellerMember;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The store owner adds people who help run the store. Staff never open this page (see SellerMember::ACCESS). */
class TeamController extends Controller
{
    public function index(Request $request)
    {
        $seller = $request->user()->seller;

        return view('seller.center.team', ['seller' => $seller, 'members' => $seller->members()->with('user:id,name,email')->get()]);
    }

    public function store(Request $request)
    {
        $seller = $request->user()->seller;
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::in(array_keys(SellerMember::ROLES))]]);
        $user = User::where('email', strtolower(trim($data['email'])))->first();
        $fail = fn (string $m) => throw ValidationException::withMessages(['email' => $m]);
        match (true) {
            ! $user => $fail('No account uses that email. Ask them to create a free buyer account first, then add them.'),
            $user->id === $request->user()->id || $user->seller()->exists() => $fail('That account runs its own store, so it cannot join yours.'),
            SellerMember::where('user_id', $user->id)->exists() => $fail('That person already belongs to a store team.'),
            $seller->members()->count() >= SellerMember::MAX_PER_STORE => $fail('A store can have up to ' . SellerMember::MAX_PER_STORE . ' team members.'),
            default => null,
        };
        $seller->members()->create(['user_id' => $user->id, 'role' => $data['role']]);
        try {
            Mail::raw("{$seller->store_name} added you to their Seller Center team (" . strtok(SellerMember::ROLES[$data['role']], ':') . ").\n\nSign in with this email and open: " . route('seller.dashboard'),
                fn ($m) => $m->to($user->email)->subject("You were added to {$seller->store_name}'s team"));
        } catch (\Throwable $e) {
            Log::warning("Team invite email failed: {$e->getMessage()}");
        }

        return back()->with('status', "{$user->name} was added. They sign in with their own account.");
    }

    public function update(Request $request, SellerMember $member)
    {
        abort_unless($member->seller_id === $request->user()->seller->id, 404);
        $member->update($request->validate(['role' => ['required', Rule::in(array_keys(SellerMember::ROLES))]]));

        return back()->with('status', 'Role updated.');
    }

    public function destroy(Request $request, SellerMember $member)
    {
        abort_unless($member->seller_id === $request->user()->seller->id, 404);
        $member->delete();

        return back()->with('status', 'Removed from your team. Their access ended right away.');
    }
}
