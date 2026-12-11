<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\AuctionService;
use Illuminate\Http\Request;

class BidController extends Controller
{
    public function store(Request $request, Product $product, AuctionService $auctions)
    {
        $data = $request->validate(['max_amount' => ['required', 'numeric', 'min:0.5']]);
        $result = $auctions->bid($product, $request->user(), (float) $data['max_amount']);

        return redirect(route('product-details', $product->slug) . '#bid')->with($result === true ? 'success' : 'error', $result === true ? 'You are the highest bidder.' : $result);
    }
}
