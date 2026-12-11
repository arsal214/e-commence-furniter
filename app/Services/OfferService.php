<?php

namespace App\Services;

use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** Best Offer: buyer offers, seller accepts / declines / counters, buyer buys at the agreed price. */
class OfferService
{
    public const MAX_OPEN_PER_BUYER = 3; // offers per listing per buyer in 24h, so a buyer cannot haggle a cent at a time

    public function make(User $buyer, Product $product, float $amount, int $qty, ?string $message): Offer
    {
        $price = (float) $product->effective_price;
        $fail = fn (string $m) => throw ValidationException::withMessages(['amount' => $m]);

        if (! $product->accepts_offers || ! $product->seller) $fail('This listing does not take offers.');
        if ($product->seller->user_id === $buyer->id) $fail('You cannot make an offer on your own listing.');
        if (\App\Models\SellerBlock::blocks($product->seller_id, $buyer->id)) $fail(\App\Models\SellerBlock::MESSAGE);
        if ($amount <= 0 || $amount >= $price) $fail('Your offer must be below the price of $' . number_format($price, 2) . '.');
        if ($qty < 1 || $qty > max(1, (int) $product->stock)) $fail('Choose a quantity that is in stock.');
        if (Offer::where('product_id', $product->id)->where('buyer_id', $buyer->id)->whereIn('status', ['pending', 'countered'])->where('expires_at', '>', now())->exists()) {
            $fail('You already have an open offer on this item.');
        }
        if (Offer::where('product_id', $product->id)->where('buyer_id', $buyer->id)->where('created_at', '>', now()->subDay())->count() >= self::MAX_OPEN_PER_BUYER) {
            $fail('You can make ' . self::MAX_OPEN_PER_BUYER . ' offers on an item per day.');
        }

        $auto = $product->auto_decline_below !== null && $amount < (float) $product->auto_decline_below;
        $offer = Offer::create([
            'product_id' => $product->id, 'seller_id' => $product->seller_id, 'buyer_id' => $buyer->id,
            'amount' => round($amount, 2), 'qty' => $qty, 'message' => $message ? mb_substr(trim($message), 0, 500) : null,
            'status' => $auto ? 'declined' : 'pending', 'seller_note' => $auto ? 'Automatically declined: below the lowest price this seller takes.' : null,
            'expires_at' => now()->addHours(Offer::REPLY_HOURS),
        ]);

        if (! $auto) {
            $this->tell($offer, 'buyer', "I offered $" . number_format($offer->amount, 2) . " each for {$qty} × \"{$product->name}\"." . ($offer->message ? " {$offer->message}" : ''));
        }

        return $offer;
    }

    /** Seller's answer: accept, decline, or counter with a price between the offer and the list price. */
    public function answer(Offer $offer, string $action, ?float $counter, ?string $note): void
    {
        if ($offer->state() !== 'pending') {
            throw ValidationException::withMessages(['offer' => 'This offer is no longer open.']);
        }
        $name = $offer->product->name;
        $money = fn ($n) => '$' . number_format((float) $n, 2);

        match ($action) {
            'accept' => $offer->update(['status' => 'accepted', 'seller_note' => $note, 'expires_at' => now()->addHours(Offer::BUY_HOURS)]),
            'decline' => $offer->update(['status' => 'declined', 'seller_note' => $note]),
            'counter' => (function () use ($offer, $counter, $note) {
                if (! $counter || $counter <= (float) $offer->amount || $counter >= (float) $offer->product->effective_price) {
                    throw ValidationException::withMessages(['counter_amount' => 'A counteroffer must be above the buyer\'s offer and below your price.']);
                }
                $offer->update(['status' => 'countered', 'counter_amount' => round($counter, 2), 'seller_note' => $note, 'expires_at' => now()->addHours(Offer::REPLY_HOURS)]);
            })(),
        };

        $this->tell($offer, 'seller', match ($action) {
            'accept' => "I accepted your offer of {$money($offer->amount)} for \"{$name}\". Buy it within " . Offer::BUY_HOURS . " hours: " . route('product-details', $offer->product->slug),
            'decline' => "I declined your offer for \"{$name}\"." . ($note ? " {$note}" : ''),
            'counter' => "I countered your offer for \"{$name}\" at {$money($offer->counter_amount)} each." . ($note ? " {$note}" : '') . ' ' . route('product-details', $offer->product->slug),
        });
    }

    /** Buyer's answer to a counteroffer. */
    public function answerCounter(Offer $offer, bool $accept): void
    {
        if ($offer->state() !== 'countered') {
            throw ValidationException::withMessages(['offer' => 'This counteroffer is no longer open.']);
        }
        $offer->update($accept ? ['status' => 'accepted', 'expires_at' => now()->addHours(Offer::BUY_HOURS)] : ['status' => 'declined']);
        $this->tell($offer, 'buyer', ($accept ? 'I accepted' : 'I declined') . ' your counteroffer for "' . $offer->product->name . '".');
    }

    public const WATCHER_COOLDOWN_DAYS = 7;

    /**
     * eBay "send offers to interested buyers": every shopper who saved the listing gets a ready-to-buy price for 48 hours.
     * @return int|string how many were sent, or why none were
     */
    public function toWatchers(Product $product, float $percent): int|string
    {
        if (Offer::where('product_id', $product->id)->where('from_seller', true)->where('created_at', '>', now()->subDays(self::WATCHER_COOLDOWN_DAYS))->exists()) {
            return 'You already sent an offer on this listing in the last ' . self::WATCHER_COOLDOWN_DAYS . ' days.';
        }
        $price = round((float) $product->effective_price * (1 - $percent / 100), 2);
        $sent = 0;
        $product->wishlists()->with('user')->get()->each(function ($w) use ($product, $price, $percent, &$sent) {
            if (! $w->user || $w->user_id === $product->seller->user_id
                || Offer::where('product_id', $product->id)->where('buyer_id', $w->user_id)->whereIn('status', ['pending', 'countered', 'accepted'])->where('expires_at', '>', now())->exists()) {
                return;
            }
            Offer::create(['product_id' => $product->id, 'seller_id' => $product->seller_id, 'buyer_id' => $w->user_id, 'amount' => $price, 'qty' => 1,
                'status' => 'accepted', 'from_seller' => true, 'expires_at' => now()->addHours(Offer::BUY_HOURS)]);
            try {
                \Illuminate\Support\Facades\Mail::raw("{$product->seller->store_name} is offering you {$percent}% off \"{$product->name}\", which you saved: $" . number_format($price, 2)
                    . ' for the next ' . Offer::BUY_HOURS . " hours.\n\nBuy it here: " . route('product-details', $product->slug) . '#offer',
                    fn ($m) => $m->to($w->user->email)->subject("An offer on an item you saved: {$product->name}"));
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("Watcher offer email failed: {$e->getMessage()}");
            }
            $sent++;
        });

        return $sent ?: 'Nobody to send it to right now: no shopper has saved this listing, or they all have an open offer.';
    }

    /** Both sides hear about every step in their store conversation (which also emails them). */
    protected function tell(Offer $offer, string $from, string $body): void
    {
        $conversation = app(MessageService::class)->open($offer->buyer, $offer->seller);
        app(MessageService::class)->send($conversation, $from, $from === 'buyer' ? $offer->buyer : $offer->seller->user, '[Offer] ' . $body);
    }
}
