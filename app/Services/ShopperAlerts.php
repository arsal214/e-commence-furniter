<?php

namespace App\Services;

use App\Http\Controllers\MarketController;
use App\Models\SavedSearch;
use App\Models\Wishlist;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Daily emails to shoppers: new listings for their saved searches, and price drops / restocks on their wishlist. */
class ShopperAlerts
{
    public const MIN_DROP = 0.01; // 1%: smaller moves are noise

    public function run(): int
    {
        return $this->savedSearches() + $this->watchlist();
    }

    public function savedSearches(): int
    {
        $sent = 0;
        SavedSearch::with('user')->where('email_alerts', true)->each(function (SavedSearch $s) use (&$sent) {
            $base = MarketController::baseFor($s->path, $s->params ?? []);
            if (! $base || ! $s->user) {
                return;
            }
            $new = MarketController::filter($base, $s->params ?? [])->where('products.id', '>', $s->last_seen_id)->orderByDesc('products.id')->limit(10)->get();
            if ($new->isEmpty()) {
                return;
            }
            $body = "New listings for your saved search \"{$s->name}\":\n\n" . $new->map(fn ($p) => "- {$p->name}: $" . number_format((float) $p->effective_price, 2) . "\n  " . route('product-details', $p->slug))->implode("\n")
                . "\n\nSee all: {$s->url()}\nManage saved searches: " . url('/my-account/searches');
            if ($this->mail($s->user->email, "New matches for \"{$s->name}\"", $body)) {
                $s->update(['last_seen_id' => $new->max('id')]);
                $sent++;
            }
        });

        return $sent;
    }

    public function watchlist(): int
    {
        $notes = [];
        Wishlist::with('product', 'user')->whereHas('product', fn ($p) => $p->visible())->each(function (Wishlist $w) use (&$notes) {
            $p = $w->product;
            $price = (float) $p->effective_price;
            $inStock = (int) $p->stock > 0;
            $was = $w->alert_price !== null ? (float) $w->alert_price : null;

            if ($was && $price <= $was * (1 - self::MIN_DROP)) {
                $notes[$w->user_id][] = "Price drop: {$p->name} is now $" . number_format($price, 2) . ' (was $' . number_format($was, 2) . ")\n  " . route('product-details', $p->slug);
            }
            if ($w->alert_out && $inStock) {
                $notes[$w->user_id][] = "Back in stock: {$p->name}\n  " . route('product-details', $p->slug);
            }
            // Remember what we told them, so each change is told once (a price rise resets the baseline quietly).
            $w->update(['alert_price' => $price, 'alert_out' => ! $inStock]);
        });

        $sent = 0;
        foreach ($notes as $userId => $lines) {
            $email = \App\Models\User::whereKey($userId)->value('email');
            if ($email && $this->mail($email, 'Good news about your saved items', implode("\n\n", $lines) . "\n\nYour wishlist: " . url('/my-account/wishlist'))) {
                $sent++;
            }
        }

        return $sent;
    }

    protected function mail(string $to, string $subject, string $body): bool
    {
        try {
            Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));

            return true;
        } catch (\Throwable $e) {
            Log::warning("Shopper alert to {$to} failed: " . $e->getMessage());

            return false;
        }
    }
}
