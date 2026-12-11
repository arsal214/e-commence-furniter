<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Models\Product;
use App\Services\CartService;
use App\Services\OfferService;
use Illuminate\Http\Request;

/** The buyer's side of Best Offer. */
class OfferController extends Controller
{
    public function store(Request $request, OfferService $offers)
    {
        $data = $request->validate([
            'product_id' => ['required', 'string'],
            'amount' => ['required', 'numeric', 'min:0.5', 'max:100000'],
            'qty' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $product = Product::visible()->where('uuid', $data['product_id'])->firstOrFail();
        $offer = $offers->make($request->user(), $product, (float) $data['amount'], (int) ($data['qty'] ?? 1), $data['message'] ?? null);

        return back()->with('success', $offer->status === 'declined'
            ? 'Sorry, that offer is below what this seller accepts. Try a higher amount.'
            : 'Offer sent. The seller has ' . Offer::REPLY_HOURS . ' hours to reply; we will message you.');
    }

    public function respond(Request $request, Offer $offer, OfferService $offers)
    {
        abort_unless($offer->buyer_id === $request->user()->id, 404);
        $offers->answerCounter($offer, $request->input('action') === 'accept');

        return back()->with('success', $request->input('action') === 'accept' ? 'Counteroffer accepted. Buy it now to lock in the price.' : 'Counteroffer declined.');
    }

    public function withdraw(Request $request, Offer $offer)
    {
        abort_unless($offer->buyer_id === $request->user()->id && $offer->state() === 'pending', 404);
        $offer->update(['status' => 'withdrawn']);

        return back()->with('success', 'Offer withdrawn.');
    }

    /** Puts the item in the cart at the agreed price; the cart re-checks the offer on every read. */
    public function buy(Request $request, Offer $offer, CartService $cart)
    {
        abort_unless($offer->canBuy($request->user()), 404);
        $cart->addOffer($offer);

        return redirect()->route('cart')->with('success', 'Added to your cart at your offer price.');
    }
}
