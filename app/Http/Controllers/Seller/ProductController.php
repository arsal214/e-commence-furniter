<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Rules\ImageSpec;
use App\Services\ListingScreen;
use App\Services\StoreSale;
use App\Support\ListingRequirements;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductController extends Controller
{
    public const MAX_GALLERY = 8;
    public const MAX_OPTIONS = 30;

    public function index(Request $request)
    {
        $seller = $request->user()->seller;
        $status = $request->query('status');

        $live = fn () => $seller->products()->where('is_active', true)->where('moderation_status', 'approved')->count();

        $products = $seller->products()->withCount('variants', 'wishlists')
            ->withSum(['variants as color_stock' => fn ($q) => $q->where('type', 'color')], 'stock')->withSum(['variants as size_stock' => fn ($q) => $q->where('type', 'size')], 'stock')
            ->withSum(['orderItems as sold_qty' => fn ($q) => $q->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))], 'qty')
            ->when($status === 'live', fn ($q) => $q->where('is_active', true)->where('moderation_status', 'approved'))
            ->when($status === 'review', fn ($q) => $q->whereIn('moderation_status', ['pending', 'flagged']))
            ->when($status === 'rejected', fn ($q) => $q->where('moderation_status', 'removed'))
            ->when($status === 'draft', fn ($q) => $q->where('moderation_status', 'draft'))
            // Unsold / ended: switched off after going through review, or sold out everywhere.
            ->when($status === 'unsold', fn ($q) => $q->where('moderation_status', '!=', 'draft')->where(fn ($w) => $w->where('is_active', false)
                ->orWhere(fn ($o) => $o->where('stock', '<=', 0)->whereDoesntHave('variants', fn ($v) => $v->where('stock', '>', 0)))))
            ->when($status === 'scheduled', fn ($q) => $q->where('starts_at', '>', now()))
            ->when($status === 'low', fn ($q) => $q->whereIn('products.id', self::lowStock($seller)->select('products.id')))
            ->latest('id')->paginate(20)->withQueryString();

        return view('seller.center.products.index', ['seller' => $seller, 'products' => $products, 'status' => $status, 'liveCount' => $live(), 'lowCount' => self::lowStock($seller)->count(),
            'reviewCount' => $seller->products()->whereIn('moderation_status', ['pending', 'flagged'])->count(),
            // eBay: which of these are already listed there (product id => eBay item id); null when eBay is not connected.
            'ebayLinks' => \App\Services\Channels\EbayChannel::enabled() && ($ebay = $seller->channelConnections()->where('channel', 'ebay')->first())
                ? $ebay->listings()->whereIn('product_id', $products->pluck('id'))->pluck('external_id', 'product_id') : null,
            // Amazon: product id => [sku, exported]; null when Amazon is not connected.
            'amazonLinks' => \App\Services\Channels\AmazonChannel::enabled() && ($amz = $seller->channelConnections()->where('channel', 'amazon')->first())
                ? $amz->listings()->whereIn('product_id', $products->pluck('id'))->get()->keyBy('product_id') : null]);
    }

    /** Live listings at or under the seller's low-stock level (any colour/size counts). */
    public static function lowStock(\App\Models\Seller $seller)
    {
        $at = (int) $seller->low_stock_at;

        return $seller->products()->where('is_active', true)->where('moderation_status', 'approved')
            ->where(fn ($q) => $q->where(fn ($n) => $n->whereDoesntHave('variants')->where('stock', '<=', $at))
                ->orWhereHas('variants', fn ($v) => $v->where('stock', '<=', $at)));
    }

    public function create(Request $request)
    {
        $seller = $request->user()->seller;
        $default = fn (string $type) => $seller->policies()->where('type', $type)->where('is_default', true)->value('id');
        $product = new Product(['is_active' => true, 'condition' => 'new', 'shipping_policy_id' => $default('shipping'), 'return_policy_id' => $default('return')]);

        // "Sell similar": start from one of the seller's listings, minus its photos, SKU and stock.
        if ($from = $seller->products()->with('variants')->find($request->integer('from'))) {
            $product = $from->replicate(['uuid', 'slug', 'image', 'sku', 'stock', 'moderation_status', 'moderation_note', 'storewide_sale', 'sale_backup', 'starts_at']);
            $product->name = $from->name . ' (copy)';
            $product->setRelation('variants', $from->variants->map(fn ($v) => $v->replicate(['product_id', 'image', 'sku'])->forceFill(['stock' => 0])));
        }

        return view('seller.center.products.form', ['seller' => $seller, 'categories' => $this->categories(), 'policies' => $seller->policies()->orderBy('name')->get(), 'product' => $product]);
    }

    public function store(Request $request)
    {
        $seller = $request->user()->seller;
        $data = $this->validated($request, null);

        // Double-tap guard: the same title from the same seller within a minute is the same product.
        // The lock is held across the check AND the create, so two taps cannot both pass the check.
        $lock = \Illuminate\Support\Facades\Cache::lock("seller-product:{$seller->id}", 30);
        $lock->block(15);

        try {
            $dupe = $seller->products()->where('name', trim($data['name']))->where('created_at', '>=', now()->subMinute())->first();
            if ($dupe) {
                return redirect()->route('seller.products.edit', $dupe)->with('status', self::savedMessage($dupe));
            }

            $product = DB::transaction(function () use ($request, $seller, $data) {
                $product = Product::create($this->attributes($data, $request) + [
                    'seller_id' => $seller->id,
                    'slug' => $this->uniqueSlug($data['name']),
                    'image' => $request->file('image')?->store('products', 'public'),
                ] + ($request->boolean('draft') ? ['is_active' => false, 'moderation_status' => 'draft'] : $this->reviewState($data)));
                $this->syncGallery($product, $request);
                $this->syncVariants($product, $data);
                app(StoreSale::class)->refresh($product->fresh('variants'), $seller);

                return $product;
            });
        } finally {
            $lock->release();
        }

        return redirect()->route('seller.products.edit', $product)->with('status', self::savedMessage($product));
    }

    /** What the seller is told after saving, from where the listing actually stands. */
    public static function savedMessage(Product $p): string
    {
        return match ($p->moderation_status) {
            'draft' => 'Draft saved. Finish it any time and publish it.',
            'flagged' => str_starts_with((string) $p->moderation_note, 'Category check:')
                ? $p->moderation_note . ' Change the category to publish now, or leave it and our team will check it first.'
                : 'Saved. Our team checks this listing before it goes live (usually within 1 business day), because its wording matched our prohibited-items list.',
            'pending' => 'Saved. Our team checks it again before it goes live, because we had removed it.',
            default => ! $p->is_active ? 'Saved. It is not on sale right now.'
                : ($p->starts_at?->isFuture() ? 'Published. It goes on sale ' . $p->starts_at->format('M j, g:i A') . '.'
                    : (($p->seller && ! $p->seller->isLive()) ? 'Published. It appears in the shop once your store is approved.' : 'Published. It is live in the shop now.')),
        };
    }

    /** Puts an ended or sold-out listing back on sale, with fresh stock when it ran out. */
    public function relist(Request $request, int $product)
    {
        $product = $request->user()->seller->products()->with('variants')->findOrFail($product);
        abort_if(in_array($product->moderation_status, ['removed', 'draft'], true), 404);
        // Stock of a product with colours/sizes lives on each option, so it is restocked in the editor.
        if ($product->variants->isNotEmpty() && $product->variants->where('stock', '>', 0)->isEmpty()) {
            return redirect()->route('seller.products.edit', $product)->with('error', 'Add stock to at least one colour or size, then save to relist.');
        }
        if ($product->isAuction()) {
            if (! $product->auction_closed_at) {
                return back()->with('error', 'This auction is still running.');
            }
            // A fresh 7-day auction with the same terms; old bids are cleared.
            DB::transaction(function () use ($product) {
                $product->bids()->delete();
                \App\Models\Offer::where('product_id', $product->id)->where('status', 'accepted')->where('expires_at', '>', now())->update(['expires_at' => now()]); // pending second chance ends
                $product->update(['is_active' => true, 'stock' => 1, 'price' => $product->start_price, 'auction_closed_at' => null, 'auction_ends_at' => now()->addDays(7), 'auction_extensions' => 0]);
            });

            return back()->with('status', "\"{$product->name}\" is up for auction again for 7 days.");
        }
        if ($missing = ListingRequirements::missingFor($product)) {
            return redirect()->route('seller.products.edit', $product)->with('error', 'Complete this listing before relisting it: ' . implode(' ', $missing));
        }
        $soldOut = $product->variants->isEmpty() && (int) $product->stock <= 0;
        $data = $request->validate(['stock' => [$soldOut ? 'required' : 'nullable', 'integer', 'min:1', 'max:1000000']], ['stock.required' => 'Enter how many you have to relist.']);

        $product->update(['is_active' => true] + (isset($data['stock']) ? ['stock' => $data['stock']] : []));

        return back()->with('status', "\"{$product->name}\" is listed again.");
    }

    public function secondChance(Request $request, int $product, \App\Services\AuctionService $auctions)
    {
        $product = $request->user()->seller->products()->findOrFail($product);
        $result = $auctions->sendSecondChance($product);

        return back()->with($result === true ? 'status' : 'error', $result === true ? 'Second chance offer sent. The bidder has ' . \App\Models\Offer::BUY_HOURS . ' hours to buy.' : $result);
    }

    /** Bulk edit: one change applied to many listings at once. */
    public function bulk(Request $request)
    {
        $seller = $request->user()->seller;
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['price_pct', 'price_set', 'stock_set', 'end', 'relist'])],
            'value' => ['nullable', 'numeric', 'required_if:action,price_pct,price_set,stock_set'],
        ], ['ids.required' => 'Tick at least one listing.', 'value.required_if' => 'Enter a value for this change.']);
        $v = (float) ($data['value'] ?? 0);
        $fail = fn (string $m) => throw \Illuminate\Validation\ValidationException::withMessages(['value' => $m]);
        match ($data['action']) {
            'price_pct' => $v < -90 || $v > 300 ? $fail('Change prices by -90% to +300%.') : null,
            'price_set' => $v < 0.5 || $v > 100000 ? $fail('Prices are $0.50 to $100,000.') : null,
            'stock_set' => $v < 0 || $v > 1000000 || floor($v) != $v ? $fail('Stock is a whole number from 0.') : null,
            default => null,
        };

        $done = 0;
        $skipped = 0;
        DB::transaction(function () use ($seller, $data, $v, &$done, &$skipped) {
            foreach ($seller->products()->with('variants')->whereIn('id', $data['ids'])->get() as $p) {
                if ($p->isAuction() && $data['action'] !== 'end') {
                    $skipped++; // auction prices come from bids

                    continue;
                }
                $price = fn (float $old) => max(0.5, round($data['action'] === 'price_set' ? $v : $old * (1 + $v / 100), 2));
                $ok = match ($data['action']) {
                    'price_pct', 'price_set' => (function () use ($p, $price) {
                        $old = (float) $p->price;
                        $new = $price($old);
                        // A sale price at or above the new price would no longer be a sale.
                        $p->update(['price' => $new] + ($p->sale_price !== null && (float) $p->sale_price >= $new ? ['sale_price' => null] : []));
                        // Options move by the same ratio, so "Large costs $20 more" stays roughly true after a set price.
                        $ratio = $old > 0 ? $new / $old : 1;
                        $p->variants->filter(fn ($var) => $var->price !== null)->each(fn ($var) => $var->update(['price' => max(0.5, round((float) $var->price * $ratio, 2))]));

                        return true;
                    })(),
                    // Stock of a product with colours/sizes lives on each option.
                    'stock_set' => $p->variants->isEmpty() ? $p->update(['stock' => (int) $v]) : false,
                    'end' => $p->update(['is_active' => false]),
                    'relist' => ! in_array($p->moderation_status, ['draft', 'removed'], true) && ! ListingRequirements::missingFor($p) ? $p->update(['is_active' => true]) : false,
                };
                $ok ? $done++ : $skipped++;
                if ($ok && str_starts_with($data['action'], 'price')) {
                    app(StoreSale::class)->refresh($p->fresh('variants'), $seller);
                }
            }
        });

        return back()->with('status', "Updated {$done} " . Str::plural('listing', $done) . '.' . ($skipped ? " Skipped {$skipped} (options have their own stock, drafts, rejected or incomplete listings)." : ''));
    }

    /** Sends a time-limited discount to every shopper who saved this listing. */
    public function offerWatchers(Request $request, int $product, \App\Services\OfferService $offers)
    {
        $product = $request->user()->seller->products()->with('seller')->findOrFail($product);
        $data = $request->validate(['percent' => ['required', 'numeric', 'min:5', 'max:70']]);
        abort_unless($product->is_active && $product->moderation_status === 'approved', 422, 'Only live listings can send offers.');
        $result = $offers->toWatchers($product, (float) $data['percent']);

        return back()->with(is_string($result) ? 'error' : 'status', is_string($result) ? $result : "Offer sent to {$result} " . Str::plural('shopper', $result) . '. They have ' . \App\Models\Offer::BUY_HOURS . ' hours to buy.');
    }

    public function edit(Request $request, int $product)
    {
        $seller = $request->user()->seller;
        $product = $seller->products()->with('variants', 'productImages')->findOrFail($product);

        return view('seller.center.products.form', ['seller' => $seller, 'product' => $product, 'categories' => $this->categories(), 'policies' => $seller->policies()->orderBy('name')->get()]);
    }

    public function update(Request $request, int $product)
    {
        $seller = $request->user()->seller;
        $product = $seller->products()->with('variants')->findOrFail($product);
        $data = $this->validated($request, $product);

        DB::transaction(function () use ($request, $product, $data, $seller) {
            $attrs = $this->attributes($data, $request);
            if ($product->isAuction() && $product->bids()->exists()) {
                // Bidders agreed to these terms; they cannot change mid-auction.
                $attrs = \Illuminate\Support\Arr::except($attrs, ['price', 'sale_price', 'stock', 'listing_type', 'start_price', 'reserve_price', 'auction_ends_at', 'accepts_offers', 'starts_at']);
            }
            $wasStorewide = $product->storewide_sale;
            $oldSale = (float) $product->sale_price;

            // A listing our team already approved is not questioned again unless its title or category changes.
            $moved = (int) $product->category_id !== (int) $data['category_id'];
            $checkCategory = $moved || $product->name !== $data['name'] || $product->moderation_status !== 'approved';

            // Words, photos and category are what the team reviews; price and stock changes go live at once.
            $changedContent = $moved || $product->name !== $data['name'] || $product->description !== ($data['description'] ?? null)
                || $request->hasFile('image') || $request->hasFile('gallery');
            // New wording or photos go back to a reviewer, including a removed listing the seller fixed.
            // A draft goes to review the first time it is submitted; saving it as a draft again keeps it private.
            if ($request->boolean('draft')) {
                $attrs['is_active'] = false;
            } elseif ($changedContent || $product->moderation_status === 'draft') {
                $attrs += $this->reviewState($data, $product->moderation_status, $checkCategory);
            }
            if ($request->hasFile('image')) {
                $old = $product->image;
                $attrs['image'] = $request->file('image')->store('products', 'public');
                $old && Storage::disk('public')->delete($old);
            }

            $product->update($attrs);
            $this->syncGallery($product, $request);
            $this->syncVariants($product, $data);

            // Changing the sale price by hand while a store sale runs makes it the seller's own; otherwise the sale follows the new price.
            if ($wasStorewide && abs((float) ($attrs['sale_price'] ?? 0) - $oldSale) > 0.001) {
                $product->forceFill(['storewide_sale' => false, 'sale_backup' => null])->save();
            }
            app(StoreSale::class)->refresh($product->fresh('variants'), $seller);
        });

        return redirect()->route('seller.products.edit', $product)->with('status', $request->boolean('draft') ? 'Draft saved.' : self::savedMessage($product->fresh('seller')));
    }

    public function destroy(Request $request, int $product)
    {
        $product = $request->user()->seller->products()->findOrFail($product);

        // Listings we put on eBay/Amazon for this product stop there too, so they cannot sell with no stock link left.
        // Imported ones were the seller's own before; they stay. Best effort: it may already be ended.
        foreach (\App\Models\ChannelListing::with('connection')->where('product_id', $product->id)->where('exported', true)->get() as $link) {
            try {
                app(\App\Services\Channels\ChannelSync::class)->driver($link->connection)->endListing($link->connection, $link->external_id);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::info("Ending channel listing {$link->external_id} failed: {$e->getMessage()}");
            }
            $link->delete();
        }

        // A product with sales stays in the database for order history; it just stops being sold.
        if ($product->orderItems()->exists()) {
            $product->update(['is_active' => false]);

            return redirect()->route('seller.products.index')->with('status', 'This product has orders, so it was hidden instead of deleted.');
        }

        $product->delete();

        return redirect()->route('seller.products.index')->with('status', 'Product deleted.');
    }

    // ── validation + saving ───────────────────────────────────────────────────────

    protected function validated(Request $request, ?Product $product): array
    {
        // A listing goes in a leaf: a subcategory, or a top category that has no active subcategories.
        $leaf = Rule::exists('categories', 'id')->where(fn ($q) => $q->where('is_active', true)
            ->whereNotExists(fn ($s) => $s->from('categories as c2')->whereColumn('c2.parent_id', 'categories.id')->where('c2.is_active', true)));
        $option = fn (string $type) => [
            "{$type}" => ['nullable', 'array', 'max:' . self::MAX_OPTIONS],
            "{$type}.*.value" => ['nullable', 'string', 'max:60'],
            "{$type}.*.price" => ['nullable', 'numeric', 'min:0.5', 'max:100000'],
            // A named colour/size needs its own stock: a blank one saved as 0 and the option could never be bought.
            "{$type}.*.stock" => ["required_with:{$type}.*.value", 'nullable', 'integer', 'min:0', 'max:1000000'],
            "{$type}.*.sku" => ['nullable', 'string', 'max:60'],
            "{$type}.*.image" => ['nullable', new ImageSpec('product')],
        ];

        $validator = \Illuminate\Support\Facades\Validator::make($request->all(), [
            'name' => ['required', 'string', 'min:3', 'max:150'],
            'category_id' => ['required', $leaf],
            'description' => ['nullable', 'string', 'max:5000'],
            'brand' => ['nullable', 'string', 'max:100'],
            'price' => [$request->input('listing_type') === 'auction' ? 'nullable' : 'required', 'numeric', 'min:0.5', 'max:100000'],
            'shipping_cost' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'shipping_cost_each' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'white_glove_fee' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'assembly_fee' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'local_pickup' => ['nullable', 'boolean'],
            'warranty' => ['nullable', 'string', 'max:160'],
            'personalization_prompt' => ['nullable', 'string', 'max:120'],
            'personalization_required' => ['nullable', 'boolean'],
            'listing_type' => ['nullable', Rule::in(['fixed', 'auction'])],
            'start_price' => ['required_if:listing_type,auction', 'nullable', 'numeric', 'min:0.5', 'max:100000'],
            'reserve_price' => ['nullable', 'numeric', 'gte:start_price', 'max:100000'],
            'auction_days' => ['required_if:listing_type,auction', 'nullable', Rule::in(\App\Services\AuctionService::DURATIONS)],
            'sale_price' => ['nullable', 'numeric', 'min:0.5', 'lt:price'],
            // With colours or sizes, stock is worked out from them.
            'stock' => [$request->input('listing_type') === 'auction' || collect([...(array) $request->input('colors'), ...(array) $request->input('sizes')])->pluck('value')->filter()->isNotEmpty() ? 'nullable' : 'required', 'integer', 'min:0', 'max:1000000'],
            'sku' => ['nullable', 'string', 'max:60'],
            'is_active' => ['nullable', 'boolean'],
            // A draft may be saved without a photo; anything submitted for review needs one.
            'image' => [$request->boolean('draft') || $product?->image ? 'nullable' : 'required', new ImageSpec('product')],
            'condition' => ['required', Rule::in(array_keys(Product::CONDITIONS))],
            'specifics' => ['nullable', 'array', 'max:30'],
            'specifics.*' => ['nullable', 'string', 'max:120'],
            'custom_specs' => ['nullable', 'array', 'max:10'],
            'custom_specs.*.label' => ['nullable', 'string', 'max:40'],
            'custom_specs.*.value' => ['nullable', 'string', 'max:120'],
            'accepts_offers' => ['nullable', 'boolean'],
            'store_section_id' => ['nullable', Rule::exists('store_sections', 'id')->where('seller_id', $request->user()->seller->id)],
            'starts_at' => ['nullable', 'date'],
            'tiers' => ['nullable', 'array', 'max:3'],
            'tiers.*.qty' => ['nullable', 'integer', 'min:2', 'max:1000'],
            'tiers.*.percent' => ['nullable', 'numeric', 'min:1', 'max:80'],
            'auto_decline_below' => ['nullable', 'numeric', 'min:0.5', 'lt:price'],
            'shipping_policy_id' => ['nullable', Rule::exists('seller_policies', 'id')->where('seller_id', $request->user()->seller->id)->where('type', 'shipping')],
            'return_policy_id' => ['nullable', Rule::exists('seller_policies', 'id')->where('seller_id', $request->user()->seller->id)->where('type', 'return')],
            'gallery' => ['nullable', 'array', 'max:' . self::MAX_GALLERY],
            'gallery.*' => [new ImageSpec('product')],
        ] + $option('colors') + $option('sizes'), [
            'category_id.exists' => 'Choose a category.',
            'sale_price.lt' => 'The sale price must be lower than the regular price.',
            'image.required' => 'Add a main product photo (or save as a draft).',
            'auto_decline_below.lt' => 'The auto-decline amount must be below your price.',
            'colors.*.stock.required_with' => 'Enter the stock for every colour you added.',
            'sizes.*.stock.required_with' => 'Enter the stock for every size you added.',
        ]);

        // Checked together with the rules above, so the seller sees everything that is missing at once.
        if (! $request->boolean('draft')) {
            $validator->after(function ($v) use ($request) {
                $rows = fn (string $key) => collect((array) $request->input($key))->filter(fn ($r) => is_array($r) && filled($r['value'] ?? null));
                $specs = self::specifications(['specifics' => array_filter((array) $request->input('specifics'), 'is_string'),
                    'custom_specs' => array_filter((array) $request->input('custom_specs'), 'is_array')]);
                $text = fn (string $key) => is_string($request->input($key)) ? $request->input($key) : null;

                foreach (ListingRequirements::missing(Category::with('parent')->find((int) $request->input('category_id')), $specs, $text('description'),
                    $text('brand'), $rows('colors')->isNotEmpty(), $rows('sizes')->isNotEmpty(), $request->input('listing_type') === 'auction') as $field => $message) {
                    $v->errors()->add($field, $message);
                }
            });
        }
        $data = $validator->validate();

        foreach (['colors', 'sizes'] as $type) {
            $values = collect($data[$type] ?? [])->pluck('value')->filter()->map(fn ($v) => Str::lower(trim($v)));
            if ($values->count() !== $values->unique()->count()) {
                throw \Illuminate\Validation\ValidationException::withMessages([$type => 'Each ' . rtrim($type, 's') . ' can be listed only once.']);
            }
        }

        return $data;
    }

    /**
     * Listings publish at once. Two exceptions wait for our team: wording that matches the prohibited-items screen,
     * and a listing we removed (editing it must not undo our decision).
     */
    public function reviewState(array $data, ?string $current = null, bool $checkCategory = true): array
    {
        $screen = app(ListingScreen::class);
        $hit = $screen->match($data['name'], $data['description'] ?? '', $data['brand'] ?? '');
        $better = $checkCategory && ! empty($data['category_id']) ? $screen->betterCategory($data['name'], Category::with('parent')->find($data['category_id'])) : null;

        return match (true) {
            (bool) $hit => ['moderation_status' => 'flagged', 'moderation_note' => "Auto-check: possible prohibited item (\"{$hit}\")"],
            (bool) $better => ['moderation_status' => 'flagged', 'moderation_note' => "Category check: this looks like it belongs in {$better}."],
            // Still waiting for our team after a removal: another edit must not put it live.
            in_array($current, ['removed', 'pending'], true) => ['moderation_status' => 'pending'],
            default => ['moderation_status' => 'approved', 'moderation_note' => null],
        };
    }

    protected function attributes(array $data, Request $request): array
    {
        $auction = ($data['listing_type'] ?? 'fixed') === 'auction';

        return [
            'name' => trim($data['name']),
            'category_id' => $data['category_id'],
            'description' => $data['description'] ?? null,
            'brand' => $data['brand'] ?? null,
            'price' => $auction ? $data['start_price'] : $data['price'],
            'sale_price' => $auction ? null : ($data['sale_price'] ?? null),
            'stock' => $auction ? 1 : (int) ($data['stock'] ?? 0), // one lot per auction
            'shipping_cost' => $data['shipping_cost'] ?? null,
            'shipping_cost_each' => $data['shipping_cost_each'] ?? null,
            'white_glove_fee' => $data['white_glove_fee'] ?? null,
            'assembly_fee' => $data['assembly_fee'] ?? null,
            'local_pickup' => $request->boolean('local_pickup'),
            'warranty' => $data['warranty'] ?? null,
            'personalization_prompt' => filled($data['personalization_prompt'] ?? null) ? trim($data['personalization_prompt']) : null,
            'personalization_required' => filled($data['personalization_prompt'] ?? null) && $request->boolean('personalization_required'),
            'sku' => $data['sku'] ?? null,
            'is_active' => $request->boolean('is_active'),
            'colors' => collect($data['colors'] ?? [])->pluck('value')->filter()->map('trim')->values()->all() ?: null,
            'sizes' => collect($data['sizes'] ?? [])->pluck('value')->filter()->map('trim')->values()->all() ?: null,
            'condition' => $data['condition'],
            'specifications' => self::specifications($data) ?: null,
            'accepts_offers' => ! $auction && $request->boolean('accepts_offers'),
            'listing_type' => $auction ? 'auction' : 'fixed',
            'start_price' => $auction ? $data['start_price'] : null,
            'reserve_price' => $auction ? ($data['reserve_price'] ?? null) : null,
            // The clock starts when the listing would first be visible.
            'auction_ends_at' => $auction ? \Illuminate\Support\Carbon::parse(max(now(), \Illuminate\Support\Carbon::parse($data['starts_at'] ?? now())))->addDays((int) $data['auction_days']) : null,
            'auto_decline_below' => $request->boolean('accepts_offers') ? ($data['auto_decline_below'] ?? null) : null,
            'shipping_policy_id' => $data['shipping_policy_id'] ?? null,
            'return_policy_id' => $data['return_policy_id'] ?? null,
            'store_section_id' => $data['store_section_id'] ?? null,
            'starts_at' => $data['starts_at'] ?? null,
            // Volume pricing: complete rows only, one per quantity, smallest first.
            'volume_tiers' => collect($data['tiers'] ?? [])->filter(fn ($t) => filled($t['qty'] ?? null) && filled($t['percent'] ?? null))
                ->map(fn ($t) => ['qty' => (int) $t['qty'], 'percent' => round((float) $t['percent'], 1)])->unique('qty')->sortBy('qty')->values()->all() ?: null,
        ];
    }

    /** Category item specifics plus the seller's own rows, as the [{label, value}] list product pages show. */
    public static function specifications(array $data): array
    {
        return collect($data['specifics'] ?? [])->map(fn ($v, $k) => ['label' => trim((string) $k), 'value' => trim((string) $v)])
            ->merge(collect($data['custom_specs'] ?? [])->map(fn ($r) => ['label' => trim((string) ($r['label'] ?? '')), 'value' => trim((string) ($r['value'] ?? ''))]))
            ->filter(fn ($r) => $r['label'] !== '' && $r['value'] !== '')->unique('label')->values()->all();
    }

    protected function syncGallery(Product $product, Request $request): void
    {
        foreach ($request->file('gallery', []) as $i => $file) {
            if ($product->productImages()->count() >= self::MAX_GALLERY) {
                break;
            }
            ProductImage::create(['product_id' => $product->id, 'image' => $file->store('products', 'public'), 'type' => 'image', 'sort_order' => $i]);
        }

        // Removing a photo: only ids that belong to this product are honoured.
        foreach ($product->productImages()->whereIn('id', (array) $request->input('remove_images', []))->get() as $img) {
            Storage::disk('public')->delete($img->image);
            $img->delete();
        }
    }

    /** Replaces the colour and size rows. Order lines keep colour/size as text, so ids may change. */
    protected function syncVariants(Product $product, array $data): void
    {
        $kept = $product->variants->mapWithKeys(fn ($v) => [$v->type . '|' . Str::lower($v->value) => $v->image]);
        $product->variants()->delete();

        foreach (['color' => 'colors', 'size' => 'sizes'] as $type => $field) {
            foreach (array_values(array_filter($data[$field] ?? [], fn ($r) => filled($r['value'] ?? null))) as $i => $row) {
                $value = trim($row['value']);
                $image = isset($row['image']) ? $row['image']->store('products', 'public') : ($kept[$type . '|' . Str::lower($value)] ?? null);

                $product->variants()->create([
                    'type' => $type, 'value' => $value, 'price' => $row['price'] ?? $product->price, 'stock' => $row['stock'] ?? 0,
                    'sku' => $row['sku'] ?? null, 'image' => $image, 'sort_order' => $i, 'is_active' => true,
                ]);
            }
        }
        $product->syncStockFromVariants();
    }

    protected function categories()
    {
        return Category::where('is_active', true)->whereNull('parent_id')->with(['children' => fn ($q) => $q->where('is_active', true)->orderBy('name')->with('parent')])->orderBy('name')->get();
    }

    public function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'product';
        $slug = $base;
        for ($i = 2; Product::where('slug', $slug)->exists(); $i++) {
            $slug = $base . '-' . $i;
        }

        return $slug;
    }
}
