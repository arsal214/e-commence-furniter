<?php

namespace App\Services;

use App\Models\AdClick;
use App\Models\Product;
use App\Models\Seller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Promoted listings: a seller's live products can be shown first in search and category results.
 * Clicks are free and only counted. While it is on, the seller's sales carry the extra promoted
 * commission (see ShipmentService::createForOrder).
 */
class AdService
{
    public const SLOTS = 2;

    /** Sellers whose products may be shown as promoted right now: switched on and store live. */
    public function activeSellerIds(): array
    {
        return Seller::live()->where('ads_active', true)->pluck('id')->all();
    }

    /** Up to two promoted products that match this listing, most recently active stores rotated by chance. */
    public function pick(Builder $matching): \Illuminate\Support\Collection
    {
        $ids = $this->activeSellerIds();
        if (! $ids) {
            return collect();
        }

        return (clone $matching)->whereIn('products.seller_id', $ids)->where('products.stock', '>', 0)
            ->with('seller:id,uuid,store_name,slug,level', 'variants', 'category.parent')->withAvg('reviews', 'rating')->withCount('reviews')
            ->inRandomOrder()->limit(self::SLOTS)->get();
    }

    /**
     * Counts a click on a promoted listing, once per visitor and product every six hours.
     * Sellers clicking their own ads and visitors without a browser identity are not counted.
     */
    public function click(Product $product, Request $request): bool
    {
        $seller = $product->seller;
        if (! $seller || ! $seller->ads_active || ! in_array($seller->id, $this->activeSellerIds(), true)) {
            return false;
        }
        $ua = strtolower((string) $request->userAgent());
        if ($ua === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit/', $ua)) {
            return false;
        }
        if ($request->user()?->id === $seller->user_id) {
            return false;
        }

        // Add() is atomic, so two taps in a row cannot both pass.
        $who = $request->user()?->id ?: sha1($request->ip() . $ua);
        if (! Cache::add("ad-click:{$who}:{$product->id}", 1, now()->addHours(6))) {
            return false;
        }

        AdClick::create(['seller_id' => $seller->id, 'product_id' => $product->id, 'cost' => 0]);

        return true;
    }
}
