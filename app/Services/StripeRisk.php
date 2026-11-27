<?php

namespace App\Services;

use App\Mail\SellerNoticeMail;
use App\Models\DeliveryProof;
use App\Models\Order;
use App\Models\RiskCase;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Stripe\StripeClient;

/**
 * Chargebacks, fraud warnings, Radar reviews and refunds reported by Stripe. We charge on the
 * platform account (separate charges and transfers), so Stripe takes disputed money from us:
 * an open case holds the sellers' payout, and a lost one takes their share back.
 */
class StripeRisk
{
    protected const EVENTS = [
        'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed',
        'radar.early_fraud_warning.created', 'review.opened', 'review.closed', 'charge.refunded',
    ];

    public function __construct(protected StripeTransfers $transfers) {}

    protected function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /** @return bool true when the event was one of ours */
    public function handle(object $event): bool
    {
        if (! in_array($event->type, self::EVENTS, true)) {
            return false;
        }
        $obj = $event->data->object;
        $live = (bool) ($event->livemode ?? false);

        match ($event->type) {
            'radar.early_fraud_warning.created' => $this->open('fraud_warning', $obj, $obj->fraud_type ?? null, 0, $live),
            'review.opened' => $this->open('review', $obj, $obj->reason ?? null, 0, $live),
            // Whatever the outcome, the review is over: a refund or dispute arrives as its own event.
            'review.closed' => RiskCase::where('stripe_id', $obj->id)->where('status', 'open')
                ->update(['status' => 'cleared', 'note' => 'Review closed: ' . ($obj->closed_reason ?? 'unknown'), 'resolved_at' => now()]),
            'charge.refunded' => $this->refunded($obj),
            default => $this->chargeback($obj, $live),
        };

        return true;
    }

    protected function order(object $obj): ?Order
    {
        $intent = $obj->payment_intent ?? null;

        return $intent ? Order::where('stripe_payment_intent', is_string($intent) ? $intent : $intent->id)->first() : null;
    }

    protected function open(string $type, object $obj, ?string $reason, float $amount, bool $live): RiskCase
    {
        $order = $this->order($obj);
        $case = RiskCase::firstOrCreate(['stripe_id' => $obj->id], ['type' => $type, 'order_id' => $order?->id, 'reason' => $reason,
            'amount' => $amount ?: (float) ($order?->total ?? 0), 'status' => 'open', 'livemode' => $live]);

        if ($case->wasRecentlyCreated) {
            if (! $order && ($seller = $this->planPayer($obj))) {
                $case->update(['note' => "Seller plan payment from {$seller->store_name} (seller #{$seller->id})."]);
            }
            $this->alert($case);
        }

        return $case;
    }

    protected function planPayer(object $obj): ?Seller
    {
        if (! config('services.stripe.secret') || empty($obj->charge)) {
            return null;
        }
        try {
            $customer = $this->stripe()->charges->retrieve(is_string($obj->charge) ? $obj->charge : $obj->charge->id)->customer;

            return $customer ? Seller::where('stripe_customer_id', $customer)->first() : null;
        } catch (\Throwable $e) {
            Log::warning('Could not match a charge to a seller: ' . $e->getMessage());

            return null;
        }
    }

    protected function chargeback(object $d, bool $live): void
    {
        $case = $this->open('chargeback', $d, $d->reason ?? null, $d->amount / 100, $live);
        $status = match ($d->status) {
            'won', 'warning_closed' => 'won',
            'lost' => 'lost',
            default => 'open',
        };

        DB::transaction(function () use ($case, $d, $status) {
            $c = RiskCase::whereKey($case->id)->lockForUpdate()->first();
            // Events can arrive out of order: a decided dispute never reopens.
            if (in_array($c->status, ['won', 'lost'], true)) {
                return;
            }
            $due = $d->evidence_details->due_by ?? null;
            $c->due_by = $due ? Carbon::createFromTimestamp($due) : $c->due_by;
            $c->status = $status;
            $c->resolved_at = $status === 'open' ? null : now();

            if ($status === 'lost' && $c->order && (float) $c->order->total > 0) {
                $share = min(1.0, (float) $c->amount / (float) $c->order->total);
                $c->note = Shipment::where('order_id', $c->order_id)->get()
                    ->map(fn ($s) => $this->clawBack($s, $share, "chargeback-{$c->id}-{$s->id}"))->filter()->implode(' ') ?: null;
            }
            $c->save();
        });
    }

    /** A full refund, including one made in the Stripe dashboard: nobody gets paid for this order. */
    protected function refunded(object $charge): void
    {
        // shortcut: partial dashboard refunds don't change seller earnings; refund per seller from the app instead.
        if (empty($charge->refunded) || ! ($order = $this->order($charge))) {
            return;
        }
        $notes = DB::transaction(fn () => Shipment::where('order_id', $order->id)->get()
            ->map(fn ($s) => $this->clawBack($s, 1.0, "refund-{$order->id}-{$s->id}"))->filter()->implode(' '));
        if ($notes) {
            Log::critical("Order {$order->id} refunded: {$notes}");
        }
        RiskCase::where('order_id', $order->id)->where('type', '!=', 'chargeback')->where('status', 'open')
            ->update(['status' => 'cleared', 'note' => trim('Order refunded in full. ' . $notes), 'resolved_at' => now()]);
    }

    /**
     * Removes $share (0-1) of what a seller earns on a parcel, reversing the transfer if it was already sent.
     *
     * @return string|null what staff must recover by hand, null when nothing is left to do
     */
    public function clawBack(Shipment $shipment, float $share, string $key): ?string
    {
        return DB::transaction(function () use ($shipment, $share, $key) {
            $s = Shipment::whereKey($shipment->id)->lockForUpdate()->first();
            if ($s->status === 'refunded') {
                return null;
            }
            $take = round((float) $s->net * $share, 2);
            $note = null;
            $payout = $s->payout;

            // An unconfirmed (scheduled) payout is dropped and rebuilt by PayoutService, because the parcel total changes.
            if ($payout && $payout->status === 'paid' && $take > 0) {
                try {
                    $this->transfers->reverse($payout->stripe_transfer_id, $take, $key);
                } catch (\Throwable $e) {
                    Log::error("Transfer reversal for shipment {$s->id} failed: " . $e->getMessage());
                    $note = "Recover \${$take} from seller #{$s->seller_id} by hand (reversal failed).";
                }
            }

            $s->update(['net' => round((float) $s->net - $take, 2)] + ($share >= 1 ? ['status' => 'refunded'] : []));
            if ($share >= 1) {
                app(RewardsService::class)->onRefund($s->fresh());
            }

            return $note;
        });
    }

    /** Evidence we can prove from our own records. @return array<string,string> */
    public function evidence(RiskCase $case, ?string $note = null): array
    {
        $order = $case->order->load('items');
        $parcels = Shipment::where('order_id', $order->id)->whereNotNull('shipped_at')->get();
        $delivered = $parcels->whereNotNull('delivered_at')
            ->map(fn ($p) => "Parcel {$p->tracking_number} marked delivered {$p->delivered_at->toDateString()}.")->implode(' ');

        return array_filter([
            'customer_name' => $order->name,
            'customer_email_address' => $order->email,
            'customer_purchase_ip' => $order->client_ip,
            'product_description' => $order->items->map(fn ($i) => "{$i->qty} x {$i->name}")->implode('; '),
            'shipping_address' => implode(', ', array_filter([$order->address, $order->address2, $order->city, $order->state, $order->zip, $order->country])),
            'shipping_carrier' => $parcels->pluck('carrier')->unique()->implode(', '),
            'shipping_tracking_number' => $parcels->pluck('tracking_number')->implode(', '),
            'shipping_date' => (string) $parcels->min('shipped_at')?->toDateString(),
            'uncategorized_text' => trim("Order {$order->tracking_number} placed {$order->created_at->toDateString()}. {$delivered} {$note}"),
        ]);
    }

    /** $final sends it to the bank, which Stripe allows only once; otherwise it is saved as a draft. */
    public function sendEvidence(RiskCase $case, bool $final, ?string $note = null): true|string
    {
        if ($case->type !== 'chargeback' || $case->status !== 'open' || ! $case->order) {
            return 'Evidence can only be sent for an open chargeback that matches an order.';
        }
        if ($case->evidence_submitted_at) {
            return 'Evidence was already submitted and cannot be changed.';
        }

        try {
            $evidence = $this->evidence($case, $note);
            // A Stripe file can be used in one request only, so the latest delivery proof is uploaded each time.
            if ($proof = DeliveryProof::where('order_id', $case->order_id)->latest('id')->first()) {
                $evidence['shipping_documentation'] = app(SellerDocumentVault::class)->send(Storage::disk(DeliveryProof::DISK)->path($proof->path), 'dispute_evidence');
            }
            $this->stripe()->disputes->update($case->stripe_id, ['evidence' => $evidence, 'submit' => $final]);
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
        if ($final) {
            $case->update(['evidence_submitted_at' => now()]);
        }

        return true;
    }

    /** Chargebacks have a hard deadline, so every admin is told at once. */
    protected function alert(RiskCase $case): void
    {
        $label = RiskCase::TYPES[$case->type];
        $order = $case->order?->tracking_number ?? 'no matching order';
        try {
            foreach (User::where('role', 'admin')->pluck('email') as $email) {
                Mail::to($email)->send(new SellerNoticeMail("{$label}: {$order}", $label, "Stripe reported this on {$order}. Seller payouts for it are on hold. Open Admin > Disputes.", $case->reason));
            }
            if ($case->order_id) {
                foreach (Shipment::with('seller.user')->where('order_id', $case->order_id)->where('status', 'pending')->get() as $s) {
                    Mail::to($s->seller->user->email)->send(new SellerNoticeMail("Do not ship order {$order} yet", 'Payment check on an order', "Order {$order} is on hold while the payment is checked. Please do not ship it yet.", null));
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Risk case {$case->id} email failed: " . $e->getMessage());
        }
    }
}
