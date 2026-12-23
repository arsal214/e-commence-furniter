<?php

namespace App\Services\Channels;

use App\Http\Controllers\Seller\ProductController;
use App\Http\Controllers\Seller\ProductImportController;
use App\Models\ChannelConnection;
use App\Models\ChannelListing;
use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;

/**
 * Brings a seller's eBay / Amazon listings into their store and keeps stock the same on both sides.
 *
 * Stock rule (every few minutes, per linked listing): units the channel lost since our last sync were sold there,
 * so they come off our stock; then the channel is set to our stock. Sales on either side therefore count once.
 */
class ChannelSync
{
    public const MAX_IMPORT = 200;

    /** eBay listings imported per scheduled run (each needs its details and photos fetched). */
    public const EBAY_BATCH = 50;

    public function driver(ChannelConnection $c): EbayChannel|AmazonChannel
    {
        return $c->channel === 'ebay' ? app(EbayChannel::class) : app(AmazonChannel::class);
    }

    /** Imports run in the background (run(), every 10 minutes): Amazon prepares a report, eBay goes in batches. */
    public function startImport(ChannelConnection $c): void
    {
        $c->channel === 'amazon' ? app(AmazonChannel::class)->requestImport($c) : $c->update(['pending_report' => 'ebay']);
    }

    /** One step of a pending import. */
    public function continueImport(ChannelConnection $c): void
    {
        if ($c->channel === 'amazon') {
            if (($rows = app(AmazonChannel::class)->importRows($c)) !== null) {
                $this->import($c, $rows);
            }

            return;
        }
        $made = $this->import($c, app(EbayChannel::class)->listings($c, self::EBAY_BATCH, $c->listings()->pluck('external_id')->flip()->all()));
        if ($made < self::EBAY_BATCH) {
            $c->update(['pending_report' => null]); // nothing new left
        }
    }

    /** @param iterable<array> $rows normalized by the channel driver */
    public function import(ChannelConnection $c, iterable $rows): int
    {
        $c->loadMissing('seller');
        $known = $c->listings()->pluck('external_id')->flip();
        $products = app(ProductController::class);
        $made = 0;
        foreach ($rows as $row) {
            if ($made >= self::MAX_IMPORT || $known->has($row['external_id'])) {
                continue;
            }
            $v = Validator::make($row, ['external_id' => ['required', 'string', 'max:64'], 'name' => ['required', 'string', 'min:3'], 'price' => ['required', 'numeric', 'min:0.5', 'max:100000'], 'qty' => ['integer', 'min:0']]);
            if ($v->fails() || ! $c->default_category_id) {
                continue;
            }
            $images = array_values(array_filter($row['images'] ?? []));
            $main = $images ? ProductImportController::fetchImage($images[0])[0] : null;

            DB::transaction(function () use ($c, $row, $main, $images, $products, &$made) {
                $name = mb_substr(trim($row['name']), 0, 150);
                // Only a complete listing goes on sale; anything missing waits as a draft for the seller.
                $ready = $main && ! \App\Support\ListingRequirements::missing(\App\Models\Category::with('parent')->find($c->default_category_id), [], (string) $row['description']);
                $product = Product::create([
                    'name' => $name, 'category_id' => $c->default_category_id, 'description' => mb_substr(trim((string) $row['description']), 0, 5000) ?: null,
                    'price' => round($row['price'], 2), 'stock' => (int) $row['qty'], 'sku' => mb_substr((string) $row['sku'], 0, 60) ?: null,
                    'condition' => ProductImportController::condition((string) $row['condition_id']) ?? 'new', 'seller_id' => $c->seller_id,
                    'slug' => $products->uniqueSlug($name), 'image' => $main,
                    // A photo and the category's details are required to go live. Everything still passes review.
                ] + ($ready ? ['is_active' => true] + $products->reviewState(['name' => $name, 'category_id' => $c->default_category_id]) : ['is_active' => false, 'moderation_status' => 'draft']));
                foreach (array_slice($images, 1, ProductController::MAX_GALLERY) as $i => $url) {
                    if ($path = ProductImportController::fetchImage($url)[0]) {
                        ProductImage::create(['product_id' => $product->id, 'image' => $path, 'type' => 'image', 'sort_order' => $i]);
                    }
                }
                ChannelListing::create(['channel_connection_id' => $c->id, 'product_id' => $product->id, 'external_id' => $row['external_id'], 'last_qty' => (int) $row['qty']]);
                $made++;
            });
        }
        $c->update(['imported_at' => now(), 'last_error' => null]);

        return $made;
    }

    /** One pass over the listings of one connection. @return int how many listings changed on either side */
    public function syncStock(ChannelConnection $c): int
    {
        $driver = $this->driver($c);
        $remote = $c->channel === 'ebay' ? $driver->quantities($c) : null; // eBay: one paged call; Amazon: per listing
        $changed = 0;
        foreach ($c->listings()->with('product.variants')->get() as $link) {
            $p = $link->product;
            if (! $p || $p->variants->isNotEmpty()) {
                continue; // stock per colour/size is not mirrored
            }
            $there = $remote !== null ? ($remote[$link->external_id] ?? null) : $driver->quantity($c, $link->external_id);
            if ($there === null) {
                continue; // ended or removed on the channel
            }
            $target = DB::transaction(function () use ($link, $there) {
                $p = Product::whereKey($link->product_id)->lockForUpdate()->first();
                if ($link->last_qty !== null && $there < $link->last_qty) {
                    $p->update(['stock' => max(0, (int) $p->stock - ($link->last_qty - $there))]); // sold on the channel
                }

                return (int) $p->stock;
            });
            if ($there !== $target) {
                $driver->setQuantity($c, $link->external_id, $target);
                $changed++;
            }
            $link->update(['last_qty' => $target]);
        }
        $c->update(['synced_at' => now(), 'last_error' => null]);

        return $changed;
    }

    /** Scheduled: finish Amazon imports and sync stock everywhere. One account's error never stops the others. */
    public function run(): void
    {
        ChannelConnection::with('seller')->each(function (ChannelConnection $c) {
            if ($c->channel === 'ebay' ? ! EbayChannel::enabled() : ! AmazonChannel::enabled()) {
                return;
            }
            try {
                if ($c->pending_report) {
                    $this->continueImport($c);
                }
                if ($c->sync_stock) {
                    $this->syncStock($c);
                }
            } catch (\Throwable $e) {
                $c->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);
                Log::warning("Channel {$c->id} sync failed: {$e->getMessage()}");
            }
        });
    }
}
