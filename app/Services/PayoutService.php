<?php

namespace App\Services;

use App\Models\Dispute;
use App\Models\Payout;
use App\Models\RiskCase;
use App\Models\Seller;
use App\Models\Shipment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Pays sellers for delivered parcels once the hold has passed, on the days they chose. Run daily. */
class PayoutService
{
    public function __construct(protected StripeTransfers $stripe) {}

    /** @return int number of payouts that reached the bank (sent to Stripe) */
    public function releaseDue(): int
    {
        \App\Support\StoreSettings::apply(); // the admin's auto / manual switch, also when this runs from cron
        $sent = $this->retryUnconfirmed();
        if (! config('marketplace.payouts_auto')) {
            return $sent; // manual mode: staff press Pay in Admin > Finance
        }
        $sellers = Shipment::where('status', 'delivered')->whereNull('payout_id')->where('release_at', '<=', now())->distinct()->pluck('seller_id');

        foreach (Seller::whereIn('id', $sellers)->where('status', '!=', 'suspended')->get() as $seller) { // suspended stores are held
            // A failed transfer is retried the next day, not at the next weekly or monthly date.
            // shortcut: a missed cron run on a Monday / 1st waits for the next one; store a next-payout date if that happens.
            $due = $seller->payoutsOn(now()) || Payout::where('seller_id', $seller->id)->latest('id')->value('status') === 'failed';
            if ($due && $this->releaseFor($seller)) {
                $sent++;
            }
        }

        return $sent;
    }

    /** Confirms transfers Stripe never answered. */
    public function sync(): int
    {
        return $this->retryUnconfirmed();
    }

    public function releaseFor(Seller $seller): bool
    {
        if (! $seller->stripe_account_id) {
            return false; // nothing to send to; the seller sees "add your bank" in Seller Center
        }

        $payout = DB::transaction(function () use ($seller) {
            // A parcel with an open claim waits; the claim decides whether it is paid or refunded.
            $held = Dispute::where('seller_id', $seller->id)->where('status', 'open')->pluck('order_id');
            $due = Shipment::where('seller_id', $seller->id)->where('status', 'delivered')->whereNull('payout_id')->where('release_at', '<=', now())
                ->whereNotIn('order_id', $held)->whereNotIn('order_id', RiskCase::heldOrderIds())->lockForUpdate()->get();
            $amount = round((float) $due->sum('net'), 2);
            if ($due->isEmpty() || $amount < config('marketplace.min_payout')) {
                return null;
            }

            $payout = Payout::create(['seller_id' => $seller->id, 'amount' => $amount, 'status' => 'scheduled', 'release_at' => now()]);
            Shipment::whereIn('id', $due->pluck('id'))->update(['payout_id' => $payout->id]);

            return $payout;
        });

        if (! $payout) {
            return false;
        }

        return $this->send($payout, $seller);
    }

    /** Payouts where Stripe never answered: confirm with Stripe before sending, so nobody is paid twice. */
    protected function retryUnconfirmed(): int
    {
        $sent = 0;
        foreach (Payout::with('seller')->where('status', 'scheduled')->where('updated_at', '<=', now()->subMinutes(10))->get() as $payout) {
            $parcels = Shipment::where('payout_id', $payout->id)->get();
            try {
                if ($id = $this->stripe->find($payout)) {
                    $payout->update(['status' => 'paid', 'paid_at' => now(), 'stripe_transfer_id' => $id]);
                    $sent++;
                    continue;
                }
            } catch (\Throwable $e) {
                Log::warning("Payout {$payout->id} could not be checked: " . $e->getMessage());
                continue;
            }
            if ($parcels->pluck('order_id')->intersect(RiskCase::heldOrderIds())->isNotEmpty() || round((float) $parcels->sum('net'), 2) !== round((float) $payout->amount, 2)) {
                // Held or refunded since: drop this payout and let the next run rebuild it.
                Shipment::where('payout_id', $payout->id)->update(['payout_id' => null]);
                $payout->update(['status' => 'failed', 'failure_reason' => 'Order held or refunded before the transfer was sent.']);
                continue;
            }
            $sent += (int) $this->send($payout, $payout->seller);
        }

        return $sent;
    }

    protected function send(Payout $payout, Seller $seller): bool
    {
        try {
            $id = $this->stripe->transfer($payout, $seller->stripe_account_id);
            $payout->update(['status' => 'paid', 'paid_at' => now(), 'stripe_transfer_id' => $id]);

            return true;
        } catch (\Stripe\Exception\ApiConnectionException $e) {
            // The transfer may have gone through: keep the parcels on this payout until Stripe confirms.
            Log::warning("Payout {$payout->id} unconfirmed: " . $e->getMessage());

            return false;
        } catch (\Throwable $e) {
            // Free the parcels so tomorrow's run tries again; the failed payout stays on record for staff.
            Log::error("Payout {$payout->id} for seller {$seller->id} failed: " . $e->getMessage());
            Shipment::where('payout_id', $payout->id)->update(['payout_id' => null]);
            $payout->update(['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 250)]);

            return false;
        }
    }
}
