<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Payout;
use App\Models\Shipment;
use App\Services\EmailCodeService;
use App\Services\SellerBilling;
use App\Services\ShipmentService;
use App\Support\SellerViews;
use Illuminate\Http\Request;

/** Seller Center: orders to ship, payouts, levels, fees. */
class MoneyController extends Controller
{
    public function orders(Request $request)
    {
        $seller = $request->user()->seller;

        return view('seller.center.page', ['seller' => $seller, 'page' => 'orders'] + SellerViews::orders($seller, $request->query('tab')));
    }

    /** Printable packing slip: this seller's items only; a gift order has no prices on it. */
    public function packingSlip(Request $request, int $shipment)
    {
        $s = Shipment::with('order')->where('seller_id', $request->user()->seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->findOrFail($shipment);
        $items = $s->order->items()->where('seller_id', $s->seller_id)->get();

        return view('print.order', ['order' => $s->order, 'items' => $items, 'seller' => $request->user()->seller, 'slip' => true,
            'prices' => ! $s->order->is_gift, 'masked' => false, 'back' => route('seller.orders')]);
    }

    public function ship(Request $request, int $shipment, ShipmentService $shipments)
    {
        $seller = $request->user()->seller;
        $s = Shipment::where('seller_id', $seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->findOrFail($shipment);
        $data = $request->validate(['carrier' => 'required|in:USPS,UPS,FedEx,DHL,Other', 'tracking' => ['required', 'string', 'min:6', 'max:60', 'regex:/^[A-Za-z0-9 \-]+$/']],
            ['tracking.regex' => 'A tracking number has only letters, numbers, spaces and dashes.', 'tracking.min' => 'That tracking number looks too short.']);

        if (\App\Models\RiskCase::holds($s->order_id)) {
            return back()->with('error', 'This order is on hold while the payment is checked. Please do not ship it yet.');
        }
        if (\App\Models\Dispute::where('order_id', $s->order_id)->where('seller_id', $s->seller_id)->where('status', 'open')->where('reason', \App\Services\DisputeService::CANCEL)->whereNull('seller_declined_at')->exists()) {
            return back()->with('error', 'The buyer asked to cancel this order. Refund it, or decline the request if it has already shipped.');
        }

        return $shipments->markShipped($s, $data['carrier'], trim($data['tracking']))
            ? redirect()->route('seller.orders', ['tab' => 'shipped'])->with('status', 'Marked as shipped. The buyer has the tracking number.')
            : back()->with('error', 'This order was already marked as shipped.');
    }

    /** Delivery proof photos from the store, seen by staff if the buyer disputes. */
    public function addProof(Request $request, int $shipment)
    {
        $s = Shipment::where('seller_id', $request->user()->seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->findOrFail($shipment);
        $request->validate(['photos' => 'required|array|max:5', 'photos.*' => \App\Models\DeliveryProof::PHOTO_RULE]);
        \App\Models\DeliveryProof::attach($s->order, $request->file('photos'), ['seller_id' => $s->seller_id, 'note' => 'Seller delivery proof', 'uploaded_by' => $request->user()->id]);

        return back()->with('status', 'Delivery proof saved.');
    }

    /** Only this store's files: its own proof and the buyer's claim photos, never staff's internal ones. */
    public function showProof(Request $request, int $shipment, int $proof)
    {
        $s = Shipment::where('seller_id', $request->user()->seller->id)->findOrFail($shipment);
        $p = \App\Models\DeliveryProof::where('order_id', $s->order_id)->where('seller_id', $s->seller_id)->findOrFail($proof);
        $disk = \Illuminate\Support\Facades\Storage::disk($p::DISK);
        abort_unless($disk->exists($p->path), 404);

        return $disk->response($p->path, $p->display_name);
    }

    /** The seller says the parcel arrived; the buyer then has 48 hours to report a problem. */
    public function delivered(Request $request, int $shipment, ShipmentService $shipments)
    {
        $s = Shipment::where('seller_id', $request->user()->seller->id)->findOrFail($shipment);

        return $shipments->markDelivered($s)
            ? redirect()->route('seller.orders', ['tab' => 'delivered'])->with('status', 'Marked as delivered. The buyer has ' . Shipment::CONFIRM_HOURS . ' hours to report a problem.')
            : back()->with('error', 'Only shipped orders can be marked as delivered.');
    }

    /** The seller refunds the buyer for their part of the order, in full. */
    public function refund(Request $request, int $shipment, \App\Services\DisputeService $disputes)
    {
        $s = Shipment::where('seller_id', $request->user()->seller->id)->findOrFail($shipment);
        $result = $disputes->sellerRefund($s);

        return is_string($result) ? back()->with('error', $result) : back()->with('status', 'Refunded. The buyer has been emailed.');
    }

    /** The seller agrees to a return; the buyer sends it back at their own cost (or the seller buys a label instead). */
    public function acceptReturn(Request $request, int $shipment, \App\Services\DisputeService $disputes)
    {
        $s = Shipment::where('seller_id', $request->user()->seller->id)->findOrFail($shipment);
        $claim = \App\Services\DisputeService::returnable($s);
        abort_unless($claim && ! $claim->return_status, 404);
        $disputes->acceptReturn($claim);

        return back()->with('status', 'Return accepted. Refund the buyer when the item arrives.');
    }

    /** The seller refunds part of the order. */
    public function partialRefund(Request $request, int $shipment, \App\Services\DisputeService $disputes)
    {
        $s = Shipment::where('seller_id', $request->user()->seller->id)->findOrFail($shipment);
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01'], 'reason' => ['required', 'string', 'min:5', 'max:300']]);
        $result = $disputes->partialRefund($s, (float) $data['amount'], trim(strip_tags($data['reason'])));

        return is_string($result) ? back()->with('error', $result) : back()->with('status', 'Partial refund sent. The buyer has been emailed.');
    }

    /** The seller declines a buyer's request with a reason; staff then decide. */
    public function declineRefund(Request $request, int $shipment, \App\Services\DisputeService $disputes)
    {
        $s = Shipment::where('seller_id', $request->user()->seller->id)->findOrFail($shipment);
        $data = $request->validate(['note' => 'required|string|min:5|max:1000'], ['note.min' => 'Tell the buyer and our team why in a few words.']);
        $claim = \App\Models\Dispute::where('order_id', $s->order_id)->where('seller_id', $s->seller_id)->where('status', 'open')->latest('id')->firstOrFail();
        $result = $disputes->decline($claim, trim(strip_tags($data['note'])));

        return is_string($result) ? back()->with('error', $result) : back()->with('status', 'Your reply was sent. Our team will review the request.');
    }

    public function payouts(Request $request)
    {
        $seller = $request->user()->seller;

        return view('seller.center.page', ['seller' => $seller, 'page' => 'payouts'] + SellerViews::payouts($seller));
    }

    public function payoutSchedule(Request $request)
    {
        $data = $request->validate(['payout_schedule' => ['required', \Illuminate\Validation\Rule::in(array_keys(\App\Models\Seller::PAYOUT_SCHEDULES))]]);
        $request->user()->seller->update($data);

        return back()->with('status', 'Payout schedule saved.');
    }

    /** The orders tab being viewed (same search) as a spreadsheet. */
    public function ordersCsv(Request $request)
    {
        $tab = in_array($request->query('tab'), ['pending', 'shipped', 'delivered', 'refunded'], true) ? $request->query('tab') : 'pending';
        $seller = $request->user()->seller;
        $rows = SellerViews::orderQuery($seller, $tab, trim((string) $request->query('q')))->limit(5000)->get();

        return response()->streamDownload(function () use ($rows, $seller) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Order', 'Date', 'Status', 'Buyer', 'City', 'State', 'ZIP', 'Items', 'SKUs', 'Sale (USD)', 'Commission (USD)', 'You earn (USD)', 'Carrier', 'Tracking']);
            foreach ($rows as $s) {
                $items = $s->order->items()->where('seller_id', $seller->id)->get();
                // A leading = + - @ would run as a formula in Excel; prefix it so text stays text.
                $safe = fn ($v) => preg_match('/^[=+\-@]/', (string) $v) ? "'" . $v : $v;
                fputcsv($out, array_map($safe, [$s->order->tracking_number, $s->order->created_at->toDateString(), $s->status, $s->order->name, $s->order->city, $s->order->state, $s->order->zip,
                    $items->map(fn ($i) => $i->qty . ' × ' . $i->name)->implode('; '), $items->pluck('sku')->filter()->implode('; '),
                    $s->gross, $s->fee, $s->net, $s->carrier, $s->tracking_number]));
            }
            fclose($out);
        }, "orders-{$tab}.csv", ['Content-Type' => 'text/csv']);
    }

    public function payoutsCsv(Request $request)
    {
        $rows = Payout::where('seller_id', $request->user()->seller->id)->latest('id')->get();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Amount (USD)', 'Status', 'Transfer reference']);
            foreach ($rows as $p) {
                fputcsv($out, [$p->created_at->toDateString(), $p->amount, $p->status, $p->stripe_transfer_id]);
            }
            fclose($out);
        }, 'payouts.csv', ['Content-Type' => 'text/csv']);
    }

    public function bankVerifyForm(Request $request)
    {
        return view('seller.center.bank-verify', ['seller' => $request->user()->seller, 'needsApp' => (bool) $request->user()->two_factor_secret]);
    }

    public function bankVerify(Request $request, SellerBilling $billing, EmailCodeService $codes)
    {
        $user = $request->user();
        $data = $request->validate(['code' => 'required|string', 'app_code' => $user->two_factor_secret ? 'required|string' : 'nullable']);

        if ($user->two_factor_secret && ! $user->passesTwoFactor($data['app_code'])) {
            return back()->withErrors(['app_code' => 'That code is not right. Use the newest code from your app, or a backup code.']);
        }
        $result = $codes->check($user, preg_replace('/\s+/', '', $data['code']));
        if ($result !== 'ok') {
            return back()->withErrors(['code' => [
                'wrong' => 'That email code is not right.',
                'expired' => 'That email code has expired. Press "Send a new code".',
                'locked' => 'Too many wrong tries. Press "Send a new code".',
            ][$result]]);
        }

        $request->session()->put('bank_unlocked', true);

        return $this->bank($request, $billing, $codes);
    }

    public function bank(Request $request, SellerBilling $billing, EmailCodeService $codes)
    {
        $seller = $request->user()->seller;
        if (! $seller->stripe_account_id) {
            return redirect()->route('seller.bank')->with('error', 'Connect your bank first.');
        }

        // One unlock per verified code: every visit to the bank page asks again.
        if (! $request->session()->pull('bank_unlocked')) {
            $codes->issue($request->user(), 'someone asked to view or change the payout bank on your seller account. Your code:');

            return redirect()->route('seller.payouts.bank.verify')->with('status', 'We emailed you a 6-digit code.');
        }

        try {
            if ($secret = $billing->manageSecret($seller)) {
                return view('seller.onboarding.bank', ['clientSecret' => $secret, 'manage' => true]);
            }

            return redirect()->away($billing->bankLoginUrl($seller));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'We could not open your payout account just now. Please try again in a moment.');
        }
    }

    public function levels(Request $request)
    {
        $seller = $request->user()->seller;

        return view('seller.center.page', ['seller' => $seller, 'page' => 'levels'] + SellerViews::levels($seller));
    }

    public function billing(Request $request)
    {
        return view('seller.center.page', ['seller' => $request->user()->seller, 'page' => 'billing']);
    }
}
