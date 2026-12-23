<?php

namespace App\Services;

use App\Models\Bid;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * eBay-style auctions with proxy bidding: each bidder gives their maximum, and the price shown is just enough
 * to beat the runner-up. The winner buys through the Best Offer checkout (an accepted, seller-made offer).
 */
class AuctionService
{
    public const DURATIONS = ['1', '3', '5', '7', '10'];

    /** Anti-sniping: a bid this close to the end pushes the end out to this many minutes from now. */
    public const EXTEND_MINUTES = 5;

    /** At most this many extensions (one hour), so two bidders cannot keep an auction open forever. */
    public const MAX_EXTENSIONS = 12;

    public static function increment(float $price): float
    {
        return match (true) {
            $price < 25 => 1.0,
            $price < 100 => 2.5,
            $price < 500 => 5.0,
            default => 10.0,
        };
    }

    /** The leading bid per bidder, highest first; ties go to whoever bid first. */
    public static function standings(Product $p)
    {
        return Bid::where('product_id', $p->id)->orderByDesc('max_amount')->orderBy('id')->get()->unique('user_id')->values();
    }

    /** [current price, leader user id|null, bid count] */
    public static function state(Product $p): array
    {
        $top = self::standings($p);
        $start = (float) $p->start_price;
        if ($top->isEmpty()) {
            return [$start, null, 0];
        }
        $price = $top->count() === 1 ? $start : min((float) $top[0]->max_amount, (float) $top[1]->max_amount + self::increment((float) $top[1]->max_amount));

        return [round($price, 2), $top[0]->user_id, Bid::where('product_id', $p->id)->count()];
    }

    public static function minimumBid(Product $p): float
    {
        [$price, $leader] = self::state($p);

        return $leader ? round($price + self::increment($price), 2) : $price;
    }

    public static function live(Product $p): bool
    {
        return $p->listing_type === 'auction' && ! $p->auction_closed_at && $p->auction_ends_at?->isFuture()
            && (! $p->starts_at || $p->starts_at->isPast());
    }

    /** @return true|string */
    public function bid(Product $product, User $user, float $max): true|string
    {
        return DB::transaction(function () use ($product, $user, $max) {
            $p = Product::whereKey($product->id)->lockForUpdate()->with('seller')->first();
            if (! self::live($p) || ! $p->is_active || $p->moderation_status !== 'approved') {
                return 'This auction has ended.';
            }
            if (\App\Models\SellerBlock::blocks($p->seller_id, $user->id)) {
                return \App\Models\SellerBlock::MESSAGE;
            }
            if ($p->seller?->user_id === $user->id) {
                return 'You cannot bid on your own listing.';
            }
            [, $leader] = self::state($p);
            $own = Bid::where('product_id', $p->id)->where('user_id', $user->id)->max('max_amount');
            if ($leader === $user->id && $max <= (float) $own) {
                return 'You are already the highest bidder. To raise your maximum, bid more than $' . number_format((float) $own, 2) . '.';
            }
            $min = self::minimumBid($p);
            if ($leader !== $user->id && $max < $min) {
                return 'Bid at least $' . number_format($min, 2) . '.';
            }
            if ($max > 1000000) {
                return 'That bid is too high.';
            }
            $outbid = $leader && $leader !== $user->id ? $leader : null;
            Bid::create(['product_id' => $p->id, 'user_id' => $user->id, 'max_amount' => round($max, 2)]);
            [$price, $newLeader] = self::state($p);
            $extend = $p->auction_ends_at->lt(now()->addMinutes(self::EXTEND_MINUTES)) && (int) $p->auction_extensions < self::MAX_EXTENSIONS;
            // Listings and search show the current bid; a last-minute bid gives everyone time to answer.
            $p->update(['price' => $price] + ($extend ? ['auction_ends_at' => now()->addMinutes(self::EXTEND_MINUTES), 'auction_extensions' => (int) $p->auction_extensions + 1] : []));

            if ($outbid && $newLeader !== $outbid) {
                app(PushService::class)->send($outbid, "You've been outbid", "Someone bid more on \"{$p->name}\". Bid again to stay in.", ['screen' => 'detail', 'slug' => $p->slug, 'mode' => 'buyer']);
                $this->mail(User::find($outbid)?->email, "You've been outbid on {$p->name}", "Someone bid more than your maximum on \"{$p->name}\". The current bid is $" . number_format($price, 2) . ".\n\nBid again: " . route('product-details', $p->slug));
            }

            return $newLeader === $user->id ? true : 'Another bidder\'s maximum is higher. The price rose to $' . number_format($price, 2) . '. Try a higher bid.';
        });
    }

    /** Settles every auction whose time is up. */
    public function closeEnded(): int
    {
        $closed = 0;
        Product::where('listing_type', 'auction')->whereNull('auction_closed_at')->where('auction_ends_at', '<=', now())->pluck('id')
            ->each(function ($id) use (&$closed) {
                DB::transaction(function () use ($id, &$closed) {
                    $p = Product::whereKey($id)->lockForUpdate()->with('seller.user')->first();
                    if ($p->auction_closed_at) {
                        return;
                    }
                    [$price, $leader] = self::state($p);
                    $met = $leader && ($p->reserve_price === null || $price + 0.00001 >= (float) $p->reserve_price);
                    $p->update(['auction_closed_at' => now()] + ($met ? [] : ['is_active' => false]));
                    $closed++;
                    $sellerEmail = $p->seller?->user?->email;
                    if (! $met) {
                        $p->seller?->wantsEmail('unsold') && $this->mail($sellerEmail, "Your auction ended without a sale: {$p->name}", ($leader ? 'The reserve price was not met.' : 'Nobody bid.') . ' You can relist it from Seller Center › Listings › Unsold.');

                        return;
                    }
                    Offer::create(['product_id' => $p->id, 'seller_id' => $p->seller_id, 'buyer_id' => $leader, 'amount' => $price, 'qty' => 1,
                        'status' => 'accepted', 'from_seller' => true, 'expires_at' => now()->addHours(Offer::BUY_HOURS)]);
                    app(PushService::class)->send($leader, 'You won the auction', "\"{$p->name}\" is yours at $" . number_format($price, 2) . '. Buy it now.', ['screen' => 'detail', 'slug' => $p->slug, 'mode' => 'buyer']);
                    $p->seller?->user_id && app(PushService::class)->send($p->seller->user_id, 'Your auction sold', "\"{$p->name}\" sold for $" . number_format($price, 2) . '.', ['screen' => 'sell', 'mode' => 'seller']);
                    $this->mail(User::find($leader)?->email, "You won: {$p->name}", "You won the auction for \"{$p->name}\" at $" . number_format($price, 2) . '. Please pay within ' . Offer::BUY_HOURS . " hours.\n\nPay now: " . route('product-details', $p->slug) . '#offer');
                    $this->mail($sellerEmail, "Your auction sold: {$p->name}", "It sold for $" . number_format($price, 2) . '. The winner has ' . Offer::BUY_HOURS . ' hours to pay; we will email you the order.');
                });
            });

        return $closed;
    }

    /**
     * eBay "Second Chance Offer": after an ended auction did not sell (reserve not met, or the winner never paid),
     * the seller offers it to the next bidder in line at that bidder's own maximum bid.
     *
     * @return \App\Models\Bid|string the bid it would go to, or why it cannot be sent
     */
    public static function secondChance(Product $p): Bid|string
    {
        if (! $p->isAuction() || ! $p->auction_closed_at) {
            return 'Only ended auctions can get a second chance offer.';
        }
        $offers = Offer::where('product_id', $p->id)->get();
        if ($offers->contains('status', 'purchased')) {
            return 'This item already sold.';
        }
        if ($offers->contains(fn ($o) => $o->state() === 'accepted')) {
            return 'A bidder still has time to pay.';
        }
        if ($p->auction_closed_at->lt(now()->subDays(60))) {
            return 'Second chance offers can be sent up to 60 days after the auction ends.';
        }
        $next = self::standings($p)->first(fn ($b) => ! $offers->contains('buyer_id', $b->user_id));

        return $next ?? 'No other bidders are left to offer it to.';
    }

    /** @return true|string */
    public function sendSecondChance(Product $product): true|string
    {
        return DB::transaction(function () use ($product) {
            $p = Product::whereKey($product->id)->lockForUpdate()->first();
            $bid = self::secondChance($p);
            if (is_string($bid)) {
                return $bid;
            }
            // Only the offer holder can buy: the auction is closed, so the cart refuses everyone else.
            $p->update(['is_active' => true, 'stock' => max(1, (int) $p->stock)]);
            Offer::create(['product_id' => $p->id, 'seller_id' => $p->seller_id, 'buyer_id' => $bid->user_id, 'amount' => $bid->max_amount, 'qty' => 1,
                'status' => 'accepted', 'from_seller' => true, 'expires_at' => now()->addHours(Offer::BUY_HOURS)]);
            $this->mail($bid->user?->email, "Second chance: {$p->name}", "The auction for \"{$p->name}\" ended without a sale to the winner. The seller is offering it to you at your highest bid, $" . number_format((float) $bid->max_amount, 2)
                . ', for the next ' . Offer::BUY_HOURS . " hours.\n\nBuy it here: " . route('product-details', $p->slug) . '#offer');

            return true;
        });
    }

    protected function mail(?string $to, string $subject, string $body): void
    {
        if (! $to) {
            return;
        }
        try {
            Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));
        } catch (\Throwable $e) {
            Log::warning("Auction email failed: {$e->getMessage()}");
        }
    }
}
