<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\Shipment;
use App\Services\ShipmentService;
use App\Services\StoreSale;
use App\Support\SellerViews;
use Illuminate\Http\Request;

/** Seller tools for the mobile app: view listings, orders, payouts and stats; ship; fix price/stock. Adding and editing listings stay in Seller Center on the web. */
class SellerMobileController extends Controller
{
    public function listings(Request $request)
    {
        return $this->seller($request)->products()->where('moderation_status', '!=', 'removed')->latest('id')->paginate(20)
            ->through(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'price' => (float) $p->price, 'stock' => (int) $p->stock,
                'status' => $p->moderation_status, 'active' => (bool) $p->is_active,
                'image' => $p->image ? Product::imageUrl($p->image) : null]);
    }

    /** Quick fix from the phone: price and stock of a plain fixed-price listing. Everything else is edited on the website. */
    public function update(Request $request, int $id)
    {
        $seller = $this->seller($request);
        $p = $seller->products()->with('variants')->findOrFail($id);
        $d = $request->validate(['price' => ['nullable', 'numeric', 'min:0.5', 'max:100000'], 'stock' => ['nullable', 'integer', 'min:0', 'max:1000000']]);
        if ($p->isAuction() || $p->variants->isNotEmpty()) {
            return response()->json(['message' => 'Auctions and listings with colours or sizes are edited on the website.'], 422);
        }

        if (isset($d['price'])) {
            // A sale price at or above the new price would no longer be a sale (same rule as the web bulk edit).
            $p->update(['price' => $d['price']] + ($p->sale_price !== null && (float) $p->sale_price >= (float) $d['price'] ? ['sale_price' => null] : []));
            app(StoreSale::class)->refresh($p->fresh('variants'), $seller);
        }
        if (isset($d['stock'])) {
            $p->update(['stock' => $d['stock']]);
        }

        return ['id' => $p->id, 'price' => (float) $p->fresh()->price, 'stock' => (int) $p->fresh()->stock];
    }

    /** Payout figures, already formatted by the same code the website uses. */
    public function payments(Request $request)
    {
        return collect(SellerViews::payouts($this->seller($request)))->only(['nextLabel', 'nextAmount', 'nextTo', 'holdLine', 'bankLine', 'payoutsUpcoming', 'payoutsHist']);
    }

    public function analytics(Request $request)
    {
        $d = SellerViews::dashboard($this->seller($request));

        return ['kpis' => collect($d['kpis'])->map(fn ($k) => ['title' => $k['h'], 'value' => $k['v'], 'note' => $k['s']]), 'bars' => $d['bars'], 'lowStock' => $d['lowStock']];
    }

    /** This store's parcels. tab: pending (to ship) | shipped | delivered. */
    public function orders(Request $request)
    {
        $tab = in_array($request->query('tab'), ['shipped', 'delivered'], true) ? $request->query('tab') : 'pending';
        return Shipment::with('order')->where('seller_id', $this->seller($request)->id)->where('status', $tab)
            ->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->latest('id')->paginate(20)
            ->through(fn ($s) => [
                'id' => $s->id, 'order' => $s->order->tracking_number, 'status' => $s->status, 'date' => $s->order->created_at->toDateString(),
                'ship_to' => collect([$s->order->name, $s->order->address, $s->order->address2, $s->order->city, $s->order->state, $s->order->zip, $s->order->country])->filter()->implode(', '),
                'phone' => $s->order->phone, 'carrier' => $s->carrier, 'tracking' => $s->tracking_number, 'net' => (float) $s->net,
                'items' => $s->lines()->get()->map(fn ($i) => ['name' => $i->name, 'qty' => (int) $i->qty]),
            ]);
    }

    public function ship(Request $request, int $shipment, ShipmentService $shipments)
    {
        $s = $this->parcel($request, $shipment, true);
        $d = $request->validate(['carrier' => 'required|in:USPS,UPS,FedEx,DHL,Other', 'tracking' => ['required', 'string', 'min:6', 'max:60', 'regex:/^[A-Za-z0-9 \-]+$/']],
            ['tracking.regex' => 'A tracking number has only letters, numbers, spaces and dashes.', 'tracking.min' => 'That tracking number looks too short.']);

        // Same holds as the web Seller Center.
        if (\App\Models\RiskCase::holds($s->order_id)) {
            return response()->json(['message' => 'This order is on hold while the payment is checked. Please do not ship it yet.'], 422);
        }
        if (\App\Models\Dispute::where('order_id', $s->order_id)->where('seller_id', $s->seller_id)->where('status', 'open')->where('reason', \App\Services\DisputeService::CANCEL)->whereNull('seller_declined_at')->exists()) {
            return response()->json(['message' => 'The buyer asked to cancel this order. Refund it on the website, or decline the request if it has already shipped.'], 422);
        }

        return $shipments->markShipped($s, $d['carrier'], trim($d['tracking']))
            ? ['ok' => true] : response()->json(['message' => 'This order was already marked as shipped.'], 422);
    }

    public function delivered(Request $request, int $shipment, ShipmentService $shipments)
    {
        return $shipments->markDelivered($this->parcel($request, $shipment))
            ? ['ok' => true] : response()->json(['message' => 'Only shipped orders can be marked as delivered.'], 422);
    }

    private function parcel(Request $request, int $id, bool $paidOnly = false): Shipment
    {
        $q = Shipment::where('seller_id', $this->seller($request)->id);
        return ($paidOnly ? $q->whereHas('order', fn ($o) => $o->where('payment_status', 'paid')) : $q)->findOrFail($id);
    }

    private function seller(Request $request)
    {
        $seller = $request->user()->seller;
        abort_unless($seller && $seller->onboarding_step === 'done', 403, 'Finish seller sign-up on the website first.');

        return $seller;
    }
}
