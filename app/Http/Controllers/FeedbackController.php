<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Seller;
use App\Models\SellerFeedback;
use App\Models\Shipment;
use Illuminate\Http\Request;

/** A buyer rates the seller of a delivered order, once per order and seller. */
class FeedbackController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'order' => ['required', 'string', 'max:40'], 'seller' => ['required', 'string', 'max:40'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'], 'comment' => ['nullable', 'string', 'max:500'],
        ]);
        $order = Order::where('user_id', $request->user()->id)->where('tracking_number', strtoupper(trim($data['order'])))->firstOrFail();
        $sellerId = Seller::idFromRef($data['seller']);
        abort_unless($sellerId && Shipment::where('order_id', $order->id)->where('seller_id', $sellerId)->where('status', 'delivered')->exists(), 404);

        $feedback = SellerFeedback::firstOrCreate(['order_id' => $order->id, 'seller_id' => $sellerId],
            ['user_id' => $request->user()->id, 'rating' => $data['rating'], 'comment' => filled($data['comment'] ?? null) ? trim(strip_tags($data['comment'])) : null]);

        return $feedback->wasRecentlyCreated
            ? back()->with('success', 'Thanks! Your seller rating was saved.')
            : back()->with('error', 'You already rated this order. A rating cannot be changed.');
    }
}
