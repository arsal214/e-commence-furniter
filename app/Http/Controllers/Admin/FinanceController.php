<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminAction;
use App\Models\Payout;
use App\Models\Seller;
use App\Models\Shipment;
use App\Services\FinanceService;
use App\Services\PayoutService;
use App\Services\SellerVerification;
use App\Services\StripeTransfers;
use App\Support\StoreSettings;
use Illuminate\Http\Request;

/** Admin > Finance: what we hold, what each seller is owed, and paying it out by hand or automatically. */
class FinanceController extends Controller
{
    public function index(FinanceService $finance, StripeTransfers $stripe)
    {
        $rows = $finance->sellers();
        $balance = $finance->balance();
        try {
            $withdrawals = $balance ? $stripe->withdrawals() : [];
        } catch (\Throwable $e) {
            report($e);
            $withdrawals = [];
        }

        return view('admin.finance.index', [
            'rows' => $rows,
            'balance' => $balance,
            'reserve' => $finance->reserve(),
            'safe' => $balance ? $finance->safeToWithdraw($balance) : null,
            'withdrawals' => $withdrawals,
            'unconfirmed' => Payout::where('status', 'scheduled')->count(),
        ]);
    }

    public function seller(Seller $seller, FinanceService $finance)
    {
        return view('admin.finance.seller', [
            'seller' => $seller,
            'totals' => $finance->sellerTotals($seller),
            'shipments' => Shipment::with('order')->where('seller_id', $seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->latest('id')->paginate(25),
            'payouts' => Payout::where('seller_id', $seller->id)->latest('id')->limit(50)->get(),
        ]);
    }

    /** Pays everything past its hold for one store now, whatever its schedule says. */
    public function pay(Seller $seller, PayoutService $payouts)
    {
        if ($seller->status === 'suspended') {
            return back()->with('error', 'This store is suspended, so its money stays on hold.');
        }
        if (! $seller->stripe_account_id) {
            return back()->with('error', 'This seller has not connected a bank account yet.');
        }

        $last = Payout::where('seller_id', $seller->id)->max('id');
        $sent = $payouts->releaseFor($seller);
        $payout = Payout::where('seller_id', $seller->id)->where('id', '>', (int) $last)->latest('id')->first();
        if ($payout) {
            AdminAction::log('payout.manual', $seller, "Paid {$seller->store_name} \${$payout->amount}: {$payout->status}");
        }

        return $sent
            ? back()->with('success', "Sent \${$payout->amount} to {$seller->store_name}.")
            : back()->with('error', $payout ? 'The transfer did not go through: ' . ($payout->failure_reason ?: 'Stripe has not answered yet, press Sync in a few minutes.') : 'Nothing is ready to pay for this store.');
    }

    public function payAll(PayoutService $payouts, FinanceService $finance)
    {
        $sent = 0;
        $failed = 0;
        foreach ($finance->sellers() as $row) {
            if ($row['ready'] <= 0 || $row['seller']->status === 'suspended' || ! $row['seller']->stripe_account_id) {
                continue;
            }
            $payouts->releaseFor($row['seller']) ? $sent++ : $failed++;
        }
        AdminAction::log('payout.manual_all', auth()->user(), "Paid all ready: {$sent} sent, {$failed} not sent");

        return back()->with($failed ? 'error' : 'success', "{$sent} seller(s) paid" . ($failed ? ", {$failed} not sent. Open each store to see why." : '.'));
    }

    /** Asks Stripe about transfers it never answered, so the books match. */
    public function sync(PayoutService $payouts)
    {
        $n = $payouts->sync();

        return back()->with('success', $n ? "Synced: {$n} payout(s) confirmed or sent." : 'Synced. Everything already matches.');
    }

    /** Reads one store's bank and verification state from Stripe. */
    public function syncSeller(Seller $seller, SellerVerification $verification)
    {
        if (! $seller->stripe_account_id) {
            return back()->with('error', 'This seller has no Stripe account yet.');
        }
        try {
            $verification->syncAccount($seller, (new \Stripe\StripeClient(config('services.stripe.secret')))->accounts->retrieve($seller->stripe_account_id));
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Stripe did not answer: ' . $e->getMessage());
        }

        return back()->with('success', 'Bank and verification status updated from Stripe.');
    }

    public function withdraw(FinanceService $finance)
    {
        try {
            $amount = $finance->withdrawCommission();
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Stripe refused the withdrawal: ' . $e->getMessage());
        }
        if (! $amount) {
            return back()->with('error', 'Nothing is free to withdraw right now.');
        }
        AdminAction::log('commission.withdraw', auth()->user(), 'Withdrew $' . number_format($amount, 2) . ' to our bank');

        return back()->with('success', '$' . number_format($amount, 2) . ' is on its way to our bank.');
    }

    public function settings(Request $request)
    {
        foreach (['payouts_auto', 'commission_auto_withdraw'] as $key) {
            StoreSettings::put($key, $request->boolean($key) ? 'on' : 'off');
        }
        AdminAction::log('finance.settings', auth()->user(), 'Seller payouts ' . ($request->boolean('payouts_auto') ? 'automatic' : 'manual')
            . ', commission withdrawal ' . ($request->boolean('commission_auto_withdraw') ? 'automatic' : 'manual'));

        return back()->with('success', 'Saved.');
    }
}
