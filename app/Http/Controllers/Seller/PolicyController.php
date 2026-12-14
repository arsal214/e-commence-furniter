<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\SellerPolicy;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Seller Center: named shipping and return policies, built once and attached to many listings. */
class PolicyController extends Controller
{
    public function index(Request $request)
    {
        $seller = $request->user()->seller;

        return view('seller.center.policies', ['seller' => $seller, 'policies' => $seller->policies()->orderBy('type')->orderByDesc('is_default')->orderBy('name')->get(),
            'handling' => SettingsController::HANDLING, 'windows' => SettingsController::RETURN_WINDOWS]);
    }

    public function store(Request $request)
    {
        $seller = $request->user()->seller;
        $data = $request->validate([
            'type' => ['required', Rule::in(['shipping', 'return'])],
            'name' => ['required', 'string', 'max:80'],
            'handling_days' => ['required_if:type,shipping', 'nullable', Rule::in(array_keys(SettingsController::HANDLING))],
            'services' => ['nullable', 'string', 'max:120'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'shipping_cost_each' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'accepts_returns' => ['nullable', 'boolean'],
            'return_window_days' => ['nullable', Rule::in(SettingsController::RETURN_WINDOWS)],
            'return_shipping_payer' => ['nullable', Rule::in(['buyer', 'seller'])],
        ]);
        $accepts = $request->boolean('accepts_returns');
        if ($data['type'] === 'return' && $accepts && (empty($data['return_window_days']) || empty($data['return_shipping_payer']))) {
            return back()->withErrors(['return_window_days' => 'Choose a return window and who pays return shipping.'])->withInput();
        }

        $first = ! $seller->policies()->where('type', $data['type'])->exists();
        $seller->policies()->create($data + ['accepts_returns' => $accepts, 'is_default' => $first]);

        return redirect()->route('seller.policies')->with('status', 'Policy saved. Pick it on any listing, or make it your default.');
    }

    public function makeDefault(Request $request, SellerPolicy $policy)
    {
        abort_unless($policy->seller_id === $request->user()->seller->id, 404);
        $policy->seller->policies()->where('type', $policy->type)->update(['is_default' => false]);
        $policy->update(['is_default' => true]);

        return back()->with('status', "\"{$policy->name}\" is now your default {$policy->type} policy for new listings.");
    }

    /** Listings using it fall back to the store-wide settings (the foreign key nulls out). */
    public function destroy(Request $request, SellerPolicy $policy)
    {
        abort_unless($policy->seller_id === $request->user()->seller->id, 404);
        $policy->delete();

        return back()->with('status', 'Policy deleted. Listings that used it now show your store settings.');
    }
}
