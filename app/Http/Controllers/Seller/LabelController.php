<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\RiskCase;
use App\Models\Shipment;
use App\Services\ShipmentService;
use App\Services\ShippoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Seller Center: buy a shipping label for an order. Its cost comes out of what the seller earns on that order. */
class LabelController extends Controller
{
    public function form(Request $request, int $shipment)
    {
        $s = $this->shipment($request, $shipment);

        return view('seller.center.label', ['seller' => $s->seller, 's' => $s, 'rates' => null]);
    }

    public function rates(Request $request, int $shipment, ShippoService $shippo)
    {
        $s = $this->shipment($request, $shipment);
        $parcel = $request->validate([
            'weight' => ['required', 'numeric', 'min:0.1', 'max:150'],
            'length' => ['required', 'numeric', 'min:1', 'max:108'],
            'width' => ['required', 'numeric', 'min:1', 'max:108'],
            'height' => ['required', 'numeric', 'min:1', 'max:108'],
        ]);
        if (! $s->seller->address || ! $s->seller->zip) {
            return back()->with('error', 'Add your business address first: it is the "ship from" address on the label.');
        }
        [$rates, $why] = $shippo->rates($s, $parcel);
        $rates = array_values(array_filter($rates, fn ($r) => $r['amount'] <= (float) $s->net)); // the label is paid from this order's earnings

        return view('seller.center.label', ['seller' => $s->seller, 's' => $s, 'rates' => $rates, 'why' => $why ?? ($rates ? null : 'Every rate costs more than you earn on this order. Ship it yourself and add the tracking number.'), 'parcel' => $parcel]);
    }

    public function buy(Request $request, int $shipment, ShippoService $shippo, ShipmentService $shipments)
    {
        $s = $this->shipment($request, $shipment);
        $rateId = $request->validate(['rate' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/']])['rate'];

        // One purchase per shipment, even on a double click.
        $lock = cache()->lock("label:{$s->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', 'A label is already being bought for this order.');
        }
        try {
            $rate = $shippo->rate($rateId);
            if (! $rate || $rate['currency'] !== 'USD' || $rate['amount'] > (float) $s->fresh()->net || $s->fresh()->label_url) {
                return redirect()->route('seller.orders.label', $s)->with('error', 'That rate is no longer available. Get rates again.');
            }
            [$label, $why] = $shippo->buy($rateId);
            if (! $label) {
                return redirect()->route('seller.orders.label', $s)->with('error', $why);
            }

            DB::transaction(function () use ($s, $label, $rate) {
                $s->update(['label_url' => $label['url'], 'label_cost' => $rate['amount'], 'net' => round((float) $s->net - $rate['amount'], 2)]);
            });
            $shipments->markShipped($s->fresh(), $rate['carrier'], $label['tracking']);
        } finally {
            $lock->release();
        }

        return redirect()->route('seller.orders', ['tab' => 'shipped'])->with('status', 'Label bought and the order is marked as shipped. Print it from the Shipped tab.');
    }

    // --- Prepaid return labels (buyer -> seller), paid from this order's earnings like outbound labels.

    public function returnForm(Request $request, int $shipment)
    {
        [$s] = $this->returnClaim($request, $shipment);

        return view('seller.center.label', ['seller' => $s->seller, 's' => $s, 'rates' => null, 'return' => true]);
    }

    public function returnRates(Request $request, int $shipment, ShippoService $shippo)
    {
        [$s] = $this->returnClaim($request, $shipment);
        $parcel = $request->validate([
            'weight' => ['required', 'numeric', 'min:0.1', 'max:150'], 'length' => ['required', 'numeric', 'min:1', 'max:108'],
            'width' => ['required', 'numeric', 'min:1', 'max:108'], 'height' => ['required', 'numeric', 'min:1', 'max:108'],
        ]);
        [$rates, $why] = $shippo->rates($s, $parcel, true);
        $rates = array_values(array_filter($rates, fn ($r) => $r['amount'] <= (float) $s->net));

        return view('seller.center.label', ['seller' => $s->seller, 's' => $s, 'rates' => $rates, 'return' => true, 'parcel' => $parcel,
            'why' => $why ?? ($rates ? null : 'Every rate costs more than you earn on this order. Accept the return without a label instead.')]);
    }

    public function returnBuy(Request $request, int $shipment, ShippoService $shippo, \App\Services\DisputeService $disputes)
    {
        [$s, $claim] = $this->returnClaim($request, $shipment);
        $rateId = $request->validate(['rate' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9]+$/']])['rate'];
        $lock = cache()->lock("return-label:{$claim->id}", 60);
        if (! $lock->get()) {
            return back()->with('error', 'A return label is already being bought.');
        }
        try {
            $rate = $shippo->rate($rateId);
            if (! $rate || $rate['currency'] !== 'USD' || $rate['amount'] > (float) $s->fresh()->net || $claim->fresh()->return_label_url) {
                return redirect()->route('seller.orders.return-label', $s)->with('error', 'That rate is no longer available. Get rates again.');
            }
            [$label, $why] = $shippo->buy($rateId);
            if (! $label) {
                return redirect()->route('seller.orders.return-label', $s)->with('error', $why);
            }
            DB::transaction(function () use ($s, $claim, $rate) {
                $s->update(['net' => round((float) $s->net - $rate['amount'], 2)]);
                $claim->update(['return_label_cost' => $rate['amount']]);
            });
            $disputes->acceptReturn($claim->fresh(), $label['url']);
        } finally {
            $lock->release();
        }

        return redirect()->route('seller.orders')->with('status', 'Return accepted and the prepaid label was emailed to the buyer.');
    }

    /** @return array{0: Shipment, 1: \App\Models\Dispute} the seller's shipped order and its open claim, before any return was accepted */
    protected function returnClaim(Request $request, int $id): array
    {
        abort_unless(ShippoService::enabled(), 404);
        $s = Shipment::with('order', 'seller.user')->where('seller_id', $request->user()->seller->id)->whereNull('payout_id')->findOrFail($id);
        $claim = \App\Services\DisputeService::returnable($s);
        abort_unless($claim && ! $claim->return_status, 404);

        return [$s, $claim];
    }

    /** Only the seller's own paid, not-yet-shipped orders that are not on a payment hold. */
    protected function shipment(Request $request, int $id): Shipment
    {
        abort_unless(ShippoService::enabled(), 404);
        $s = Shipment::with('order', 'seller.user')->where('seller_id', $request->user()->seller->id)->where('status', 'pending')
            ->whereNull('label_url')->whereNull('payout_id')->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->findOrFail($id);
        abort_if(RiskCase::holds($s->order_id), 403, 'This order is on hold while the payment is checked.');
        abort_if(\App\Models\Dispute::where('order_id', $s->order_id)->where('seller_id', $s->seller_id)->where('status', 'open')
            ->where('reason', \App\Services\DisputeService::CANCEL)->whereNull('seller_declined_at')->exists(), 403, 'The buyer asked to cancel this order.');

        return $s;
    }
}
