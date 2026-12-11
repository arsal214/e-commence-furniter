<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Offer;
use App\Services\OfferService;
use Illuminate\Http\Request;

/** Seller Center: offers buyers made on the store's listings. */
class OfferController extends Controller
{
    public function index(Request $request)
    {
        $seller = $request->user()->seller;
        $tab = $request->query('tab', 'open');
        $offers = $seller->offers()->with('product', 'buyer')
            ->when($tab === 'open', fn ($q) => $q->where('status', 'pending')->where('expires_at', '>', now()))
            ->latest()->paginate(20)->withQueryString();

        return view('seller.center.offers', compact('seller', 'offers', 'tab'));
    }

    public function answer(Request $request, Offer $offer, OfferService $offers)
    {
        abort_unless($offer->seller_id === $request->user()->seller->id, 404);
        $data = $request->validate([
            'action' => ['required', 'in:accept,decline,counter'],
            'counter_amount' => ['nullable', 'numeric', 'min:0.5', 'max:100000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $offers->answer($offer->load('product', 'buyer', 'seller.user'), $data['action'], isset($data['counter_amount']) ? (float) $data['counter_amount'] : null, $data['note'] ?? null);

        return back()->with('status', ['accept' => 'Offer accepted. The buyer has ' . Offer::BUY_HOURS . ' hours to pay.', 'decline' => 'Offer declined.', 'counter' => 'Counteroffer sent.'][$data['action']]);
    }
}
