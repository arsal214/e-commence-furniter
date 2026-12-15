<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Services\ShippingService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/** Data for the listing, product, store and cart pages, in the shapes the design uses. */
class PageViews
{
    private const LEVEL = ['new' => 'New Seller', 'rising' => 'Rising Seller', 'top' => 'Top Seller', 'elite' => 'Elite Seller'];

    // ── listing (category, shop, search, deals, store) ─────────────────────────────

    public static function list(Request $request, LengthAwarePaginator $page, array $meta): array
    {
        $sort = $meta['sort'];
        $query = fn (array $over) => array_filter(array_merge($request->except('page'), $over), fn ($v) => $v !== null && $v !== '' && $v !== false);
        $base = url($request->path());
        $chk = fn (bool $on) => ['bg' => $on ? '#C2410C' : '#FFFFFF', 'bd' => $on ? '#C2410C' : '#9CA3AF', 'mark' => $on ? '✓' : ''];

        $filters = collect([['instock', 'In stock only'], ['sale', 'On sale'], ['top', 'Rated 4 stars & up']])->map(function ($f) use ($request, $query, $base, $chk) {
            $on = $request->boolean($f[0]);
            $qs = http_build_query($query([$f[0] => $on ? null : 1]));

            return ['label' => $f[1], 'href' => $base . ($qs ? "?{$qs}" : '')] + $chk($on);
        })->all();

        $sorts = collect(['newest' => 'Featured', 'price_asc' => 'Price: low to high', 'price_desc' => 'Price: high to low', 'rating' => 'Top rated'])->map(function ($label, $key) use ($sort, $query, $base) {
            $qs = http_build_query($query(['sort' => $key === 'newest' ? null : $key]));

            return ['label' => $label, 'url' => $base . ($qs ? "?{$qs}" : ''), 'selected' => $sort === $key];
        })->values()->all();

        $subs = collect($meta['subs'] ?? [])->map(fn ($s) => ['name' => $s['name'], 'href' => $s['href'], 'bg' => $s['on'] ? '#111827' : '#FFFFFF', 'fg' => $s['on'] ? '#FFFFFF' : '#111827',
            'bd' => $s['on'] ? '#111827' : '#E5E7EB'])->all();

        return ['list' => [
            'title' => $meta['title'], 'kicker' => $meta['kicker'], 'crumb' => $meta['crumb'] ?? $meta['title'], 'count' => number_format($page->total()) . ' ' . str('result')->plural($page->total()),
            'items' => collect($meta['promoted'] ?? [])->map(fn (Product $p) => MarketViews::card($p) + ['sponsored' => true, 'href' => route('ad.click', $p->slug)])
                ->concat($page->getCollection()->reject(fn ($p) => collect($meta['promoted'] ?? [])->contains('id', $p->id))->map(fn (Product $p) => MarketViews::card($p)))->all(), 'some' => $page->count() > 0, 'none' => $page->count() === 0,
            'hasSubs' => count($subs) > 0, 'subs' => $subs, 'filters' => $filters, 'sorts' => $sorts, 'sort' => $sort, 'clear' => $base,
            'suggestions' => $page->count() === 0 ? Product::visible()->with('category.parent')->withAvg('reviews', 'rating')->withCount('reviews')->latest('products.id')->limit(5)->get()->map(fn ($p) => MarketViews::card($p))->all() : [],
            'pager' => self::pager($page), 'baseUrl' => $base,
        ]];
    }

    /**
     * Infinite scroll: a link to the next page that market.js loads into the grid above it as it scrolls into view.
     * It stays a real link, so search engines and browsers without JavaScript still reach every page.
     */
    public static function pager(LengthAwarePaginator $p): string
    {
        return $p->hasMorePages()
            ? '<a href="' . e($p->nextPageUrl()) . '" rel="next" data-more style="display:flex;justify-content:center;margin-top:28px;font-size:14px;font-weight:700;color:#4B5563">Show more</a>'
            : '';
    }

    // ── product ────────────────────────────────────────────────────────────────────

    /** Review sort / filter from ?rsort= (helpful, newest, high, low, photos); ?rall=1 shows every review instead of 10. */
    protected static function sortedReviews($reviews)
    {
        $sorted = match (request('rsort')) {
            'newest' => $reviews->sortByDesc('created_at'),
            'high' => $reviews->sortByDesc(fn ($r) => [$r->rating, $r->created_at->timestamp]),
            'low' => $reviews->sortBy(fn ($r) => [$r->rating, -$r->created_at->timestamp]),
            'photos' => $reviews->filter(fn ($r) => ! empty($r->photos))->sortByDesc('helpful_count'),
            default => $reviews->sortByDesc('helpful_count'),
        };

        return request()->boolean('rall') ? $sorted->values() : $sorted->values()->take(10);
    }

    protected static function reviewControls($reviews): array
    {
        $now = request('rsort', 'helpful');
        $url = fn (array $q) => request()->fullUrlWithQuery($q) . '#reviews';
        $shown = request('rsort') === 'photos' ? $reviews->filter(fn ($r) => ! empty($r->photos))->count() : $reviews->count();

        return [
            'hasReviews' => $reviews->isNotEmpty(),
            'reviewSorts' => collect(['helpful' => 'Most helpful', 'newest' => 'Newest', 'high' => 'Highest rated', 'low' => 'Lowest rated', 'photos' => 'With photos'])
                ->map(fn ($l, $k) => ['label' => $l, 'href' => $url(['rsort' => $k, 'rall' => null]), 'on' => $now === $k])->values()->all(),
            'reviewsMore' => ! request()->boolean('rall') && $shown > 10 ? ['label' => "See all {$shown} reviews", 'href' => $url(['rall' => 1])] : null,
        ];
    }

    public static function product(Product $p, array $delivery, $related, $bundle, $set): array
    {
        $p->loadMissing('category.parent', 'seller', 'variants', 'productImages', 'reviews.user', 'shippingPolicy', 'returnPolicy');
        $seller = $p->seller;
        $root = $p->category?->parent ?? $p->category;
        $active = $p->variants->where('is_active', true);
        $colors = $active->where('type', 'color')->values();
        $sizes = $active->where('type', 'size')->values();
        $url = fn ($path) => Product::imageUrl($path);
        $gallery = collect([$p->image])->merge($p->productImages->where('type', 'image')->pluck('image'))->filter()->unique()->values();
        $reviews = $p->reviews->sortByDesc('id')->values();
        $avg = $reviews->count() ? round((float) $reviews->avg('rating'), 1) : null;
        $wished = in_array($p->id, \App\Models\Wishlist::productIdsForCurrentUser(), true);

        $firstColor = $colors->first(fn ($v) => $v->stock > 0)?->value ?? $colors->first()?->value;
        $firstSize = $sizes->first(fn ($v) => $v->stock > 0)?->value ?? $sizes->first()?->value;
        $stock = ($colors->isNotEmpty() || $sizes->isNotEmpty()) ? $p->effectiveStockFor($firstColor, $firstSize) : (int) $p->stock;
        $price = (float) $p->from_price;
        $was = $p->has_strike ? (float) $p->price : 0.0;
        $sellerRating = $seller ? \App\Models\Review::whereIn('product_id', $seller->products()->pluck('id'))->avg('rating') : null;
        $feedback = $seller?->feedbackScore();
        $bdr = fn (bool $on) => $on ? '#111827' : '#D1D5DB';
        $opt = fn ($v) => ['price' => (float) $v->effective_price, 'list' => (float) $v->price, 'stock' => (int) $v->stock, 'image' => $v->image ? $url($v->image) : null];

        return ['pdp' => [
            'id' => $p->uuid, 'name' => $p->name, 'sub' => $p->category?->name ?? '', 'subHref' => $p->category ? route('category.landing', $p->category->slug) : url('/shop'),
            'catName' => $root?->name ?? 'Shop', 'catHref' => $root ? route('category.landing', $root->slug) : url('/shop'), 'tint' => MarketViews::tint($root?->slug, $root?->id),
            'img' => $gallery->isNotEmpty() ? $url($gallery[0]) : null,
            'thumbs' => $gallery->count() > 1 ? $gallery->map(fn ($g, $i) => ['label' => 'Photo ' . ($i + 1), 'img' => $url($g), 'bd' => $i === 0 ? '#111827' : '#E5E7EB'])->all() : [],
            'storeSlug' => $seller?->slug ?? '', 'store' => $seller?->store_name ?? 'Peyton Ghalib', 'storeHref' => $seller?->isLive() ? $seller->url() : url('/shop'),
            'level' => $seller ? self::LEVEL[$seller->level] : 'Peyton Ghalib', 'lvBg' => '#FFF1E8', 'lvFg' => '#9A3412',
            'storeInitial' => mb_strtoupper(mb_substr($seller?->store_name ?? 'P', 0, 1)), 'city' => $seller ? trim("{$seller->city}, {$seller->state}", ', ') : 'the US',
            'storeMeta' => ($feedback ? $feedback['positive'] . '% positive (' . $feedback['count'] . ') · ' : ($sellerRating ? '★ ' . number_format((float) $sellerRating, 1) . ' · ' : '')) . ($seller?->approved_at ? 'On Peyton Ghalib since ' . $seller->approved_at->format('Y') : 'Peyton Ghalib'),
            'rating' => $avg !== null ? number_format($avg, 1) : 'New', 'reviews' => number_format($reviews->count()),
            'stars' => str_repeat('★', (int) round($avg ?? 0)) . str_repeat('☆', 5 - (int) round($avg ?? 0)),
            'earn' => number_format((int) floor((float) $p->effective_price)), 'sold' => \App\Services\SoldCounts::label($p->id), 'priceNum' => number_format((float) $p->effective_price, 2, '.', ''),
            // Only when pay-later methods are switched on in Stripe (config marketplace.pay_later); 4 payments is how Klarna / Afterpay split.
            'payLater' => config('marketplace.pay_later') && $price >= 35 && $price <= 4000 ? 'Or 4 interest-free payments of ' . MarketViews::money(ceil($price / 4 * 100) / 100) . ' with Klarna or Afterpay at checkout' : '',
            'priceStr' => MarketViews::money($price), 'hasWas' => $was > $price, 'wasStr' => MarketViews::money($was), 'off' => $was > $price ? '−' . round((1 - $price / $was) * 100) . '%' : '',
            'hasColors' => $colors->isNotEmpty(), 'colorName' => $firstColor ?? '',
            // Swatch: the colour's own photo, else the colour its name maps to, else the name written on a chip
            // (names like "Michael Warner" have no colour, and a row of grey dots told shoppers nothing).
            'colors' => $colors->map(fn ($v) => ['name' => $v->value, 'hex' => Product::colorHex($v->value), 'img' => $v->image ? Product::imageUrl($v->image) : null,
                'known' => Product::colorHex($v->value) !== '#9AA0A6' || preg_match('/\bgr[ae]y\b/i', $v->value), 'ring' => $v->value === $firstColor ? '#C2410C' : '#E5E7EB', 'out' => $v->stock <= 0])->all(),
            'hasSizes' => $sizes->isNotEmpty(), 'sizeName' => $firstSize ?? '',
            'sizes' => $sizes->map(fn ($v) => ['label' => $v->value, 'hasNote' => false, 'note' => '', 'out' => $v->stock <= 0, 'bd' => $bdr($v->value === $firstSize),
                'bg' => $v->value === $firstSize ? '#111827' : '#FFFFFF', 'fg' => $v->value === $firstSize ? '#FFFFFF' : '#111827'])->all(),
            'stockText' => $stock <= 0 ? 'Out of stock' : ($stock <= 5 ? "Only {$stock} left" : 'In stock'), 'stockColor' => $stock <= 0 ? '#B91C1C' : ($stock <= 5 ? '#92400E' : '#15803D'),
            'soldOut' => $stock <= 0, 'qty' => 1, 'wishLabel' => $wished ? '♥ Saved to wishlist' : '♡ Save to wishlist', 'wishColor' => $wished ? '#DC2626' : '#111827',
            'arrive' => $delivery['earliest']->format('D, M j') . ' – ' . $delivery['latest']->format('D, M j'),
            'returns' => $p->returnPolicy ? ($p->returnPolicy->accepts_returns ? $p->returnPolicy->return_window_days . '-day returns' : 'No change-of-mind returns')
                : ($seller ? $seller->return_window_days . '-day returns' : '30-day returns'),
            'returnsNote' => $p->returnPolicy ? ($p->returnPolicy->accepts_returns ? ($p->returnPolicy->return_shipping_payer === 'seller' ? 'seller pays return shipping' : 'buyer pays return shipping') : 'damaged or wrong items are always covered')
                : ($seller ? ($seller->return_shipping_payer === 'seller' ? 'seller pays return shipping' : 'buyer pays return shipping') : 'See our return policy'),
            'desc' => self::plainText($p->description),
            'specs' => collect($p->condition && $p->condition !== 'new' || $p->seller_id ? [['label' => 'Condition', 'value' => Product::CONDITIONS[$p->condition] ?? 'New']] : [])
                ->merge($p->shippingPolicy ? [['label' => 'Shipping', 'value' => $p->shippingPolicy->summary()]] : [])
                ->merge(($opts = collect([$p->white_glove_fee !== null ? 'White-glove delivery +' . MarketViews::money($p->white_glove_fee) : null, $p->assembly_fee !== null ? 'Assembly +' . MarketViews::money($p->assembly_fee) : null,
                    $p->local_pickup ? 'Free local pickup' . ($seller?->pickup_city ? ' in ' . $seller->pickup_city : '') : null])->filter())->isNotEmpty() ? [['label' => 'Delivery options', 'value' => $opts->implode(' · ') . ' (choose in cart)']] : [])
                ->merge($p->warranty ? [['label' => 'Warranty', 'value' => $p->warranty]] : [])->merge($p->specifications ?? [])->map(fn ($s) => ['k' => $s['label'] ?? '', 'v' => $s['value'] ?? ''])->filter(fn ($s) => $s['k'] !== '')->values()->all(),
            'tags' => [],
            'bars' => collect([5, 4, 3, 2, 1])->map(function ($s) use ($reviews) {
                $pct = $reviews->count() ? round($reviews->where('rating', $s)->count() / $reviews->count() * 100) : 0;

                return ['s' => $s, 'pct' => $pct . '%', 'w' => $pct . '%'];
            })->all(),
            ...self::reviewControls($reviews),
            'reviewsList' => self::sortedReviews($reviews)->map(fn ($r) => ['rid' => $r->id, 'helpful' => (int) $r->helpful_count, 'mine' => auth()->id() === $r->user_id,'name' => $r->author_name, 'stars' => str_repeat('★', (int) $r->rating) . str_repeat('☆', 5 - (int) $r->rating), 'title' => '', 'loc' => (string) $r->country,
                'date' => $r->created_at->format('M j, Y'), 'badge' => $r->is_verified ? 'Verified purchase' : 'Review', 'text' => (string) $r->comment, 'hasPhotos' => ! empty($r->photos), 'photos' => collect($r->photos ?? [])->map(fn ($ph) => \Illuminate\Support\Facades\Storage::url($ph))->all(),
                'reply' => (string) $r->seller_reply, 'replyBy' => $seller?->store_name ?? 'the seller'])->all(),
            'related' => $related->map(fn ($x) => MarketViews::card($x))->all(),
            'fbt' => $bundle->map(fn ($b) => ['id' => $b->uuid, 'name' => $b->name, 'href' => route('product-details', $b->slug), 'price' => MarketViews::money($b->effective_price)])->all(),
            'set' => $set ? ['id' => $set->id, 'saves' => MarketViews::money($set->savings()), 'name' => $set->name,
                'parts' => $set->items->map(fn ($i) => $i->product->name . ' (' . MarketViews::money($i->unitPrice()) . ')')->implode(' + '),
                'regular' => MarketViews::money($set->regularTotal()), 'price' => MarketViews::money($set->price)] : null,
            'variants' => ['colors' => $colors->mapWithKeys(fn ($v) => [$v->value => $opt($v)])->all(), 'sizes' => $sizes->mapWithKeys(fn ($v) => [$v->value => $opt($v)])->all(),
                'base' => ['price' => (float) $p->effective_price, 'list' => (float) $p->price, 'stock' => (int) $p->stock]],
        ]];
    }

    // ── store ──────────────────────────────────────────────────────────────────────

    public static function store(Seller $s, LengthAwarePaginator $page): array
    {
        // Seller feedback is the store's own rating; product reviews stand in until there is some.
        $rating = $s->feedbackScore()['avg'] ?? \App\Models\Review::whereIn('product_id', $s->products()->pluck('id'))->avg('rating');

        return ['store' => [
            'name' => $s->store_name, 'initial' => mb_substr($s->store_name, 0, 1),
            'slug' => $s->slug, 'followers' => ($n = \App\Models\StoreFollow::where('seller_id', $s->id)->count()) . ' ' . str('follower')->plural($n),
            'fLabel' => auth()->check() && \App\Models\StoreFollow::where('seller_id', $s->id)->where('user_id', auth()->id())->exists() ? 'Following ✓' : 'Follow',
            'fBg' => auth()->check() && \App\Models\StoreFollow::where('seller_id', $s->id)->where('user_id', auth()->id())->exists() ? '#111827' : '#FFFFFF', 'fFg' => auth()->check() && \App\Models\StoreFollow::where('seller_id', $s->id)->where('user_id', auth()->id())->exists() ? '#FFFFFF' : '#111827', 'level' => self::LEVEL[$s->level], 'city' => trim("{$s->city}, {$s->state}", ', '), 'since' => $s->approved_at?->format('Y') ?? now()->format('Y'),
            'rating' => $rating ? number_format((float) $rating, 1) : 'New', 'products' => number_format($page->total()), 'ships' => $s->handling_days . ' ' . str('day')->plural($s->handling_days),
            'returns' => $s->return_window_days . ' days', 'hasSale' => false, 'sale' => '',
            'policy' => "Returns accepted within {$s->return_window_days} days. " . ($s->return_shipping_payer === 'seller' ? 'The seller pays return shipping.' : 'The buyer pays return shipping for change-of-mind returns; damaged or wrong items are always free to return.') . " Orders ship within {$s->handling_days} business days with tracking.",
            'about' => ($s->onVacation() ? 'This store is away' . ($s->vacation_until ? ' until ' . $s->vacation_until->format('M j') : '') . '. ' . ($s->vacation_message ? $s->vacation_message . ' ' : '') : '') . ($s->about ?: 'An independent American business verified by Peyton Ghalib. Business registration, EIN and bank account were reviewed before the store opened.'),
            'items' => $page->getCollection()->map(fn (Product $p) => MarketViews::card($p))->all(), 'pager' => self::pager($page),
        ]];
    }

    // ── cart ───────────────────────────────────────────────────────────────────────

    public static function cart(array $items, float $subtotal, ShippingService $shipping, float $welcomeDiscount, array $coupon = ['code' => null, 'discount' => 0.0], array $points = ['points' => 0, 'discount' => 0.0, 'available' => 0, 'on' => false], float $gift = 0.0): array
    {
        $products = Product::with('seller:id,uuid,store_name,slug,level,city,state,pickup_city', 'category.parent')->whereIn('id', collect($items)->pluck('id')->filter())->get()->keyBy('id');
        $groups = [];
        $lineShip = app(\App\Services\CartService::class)->lineShipping($items);

        foreach ($items as $key => $line) {
            $p = $products->get($line['id'] ?? 0);
            $seller = $p?->seller;
            $gk = $seller?->id ?? 'house';
            $groups[$gk] ??= ['store' => $seller?->store_name ?? 'Peyton Ghalib', 'href' => $seller?->isLive() ? $seller->url() : url('/shop'),
                'level' => $seller ? self::LEVEL[$seller->level] : '', 'lvBg' => '#FFF1E8', 'lvFg' => '#9A3412', 'city' => $seller ? trim("{$seller->city}, {$seller->state}", ', ') : 'the US', 'items' => [], 'sum' => 0.0, 'ship' => 0.0];
            $lineTotal = (float) $line['price'] * (int) $line['qty'];
            $groups[$gk]['sum'] += $lineTotal;
            $groups[$gk]['ship'] += $lineShip[$key] ?? 0;
            $groups[$gk]['items'][] = [
                'key' => \App\Services\CartService::ref((string) ($line['key'] ?? $key)), 'qty' => (int) $line['qty'], 'name' => $line['name'], 'href' => $p ? route('product-details', $p->slug) : url('/shop'),
                'sub' => $p?->category?->name ?? (! empty($line['bundle_id']) ? 'Set' : ''), 'tint' => MarketViews::tint(($p?->category?->parent ?? $p?->category)?->slug), 'img' => $p?->image ? Product::imageUrl($p->image) : null,
                'variant' => collect([$line['color'] ?? null, $line['size'] ?? null])->filter()->implode(' · ') ?: 'Standard', 'unitStr' => MarketViews::money($line['price']), 'line' => MarketViews::money($lineTotal),
                'less' => max(0, (int) $line['qty'] - 1), 'more' => (int) $line['qty'] + 1,
                'delivery' => $p && empty($line['bundle_id']) && ($p->white_glove_fee !== null || $p->assembly_fee !== null || $p->local_pickup) ? (function () use ($p, $line) {
                    [$service, $assembly] = \App\Services\CartService::delivery($p, $line);
                    $opts = ['standard' => 'Standard shipping'];
                    if ($p->white_glove_fee !== null) {
                        $opts['white_glove'] = 'White-glove: room of choice, unpacked (+' . MarketViews::money($p->white_glove_fee) . ' each)';
                    }
                    if ($p->local_pickup) {
                        $opts['pickup'] = 'Free local pickup' . ($p->seller?->pickup_city ? ' in ' . $p->seller->pickup_city : '');
                    }

                    return ['service' => $service, 'assembly' => $assembly, 'opts' => $opts,
                        'assemblyFee' => $p->assembly_fee !== null ? MarketViews::money($p->assembly_fee) : null];
                })() : null,
                'canSave' => $p && empty($line['bundle_id']) && empty($line['offer_id']),
            ];
        }
        $delivery = \App\Support\DeliveryEstimate::window();
        $count = collect($items)->sum('qty');
        $shipCost = $shipping->forCart($subtotal);
        $total = max(0, $subtotal - $welcomeDiscount - $coupon['discount'] - $points['discount'] + $shipCost - $gift);

        return ['cv' => [
            'count' => $count, 'sellers' => count($groups), 'hasItems' => $count > 0, 'empty' => $count === 0, 'subtotal' => MarketViews::money($subtotal),
            'hasCoupon' => $welcomeDiscount > 0, 'coupon' => '−' . MarketViews::money($welcomeDiscount), 'giftOn' => $gift > 0, 'giftOff' => '−' . MarketViews::money($gift), 'ptsAvail' => $points['available'] > 0, 'ptsOn' => $points['discount'] > 0, 'ptsUse' => number_format($points['available'] ?: 0), 'ptsOff' => '−' . MarketViews::money($points['discount']), 'ptsWorth' => MarketViews::money($points['available'] / 100),
            'couponOn' => $coupon['discount'] > 0, 'couponCode' => $coupon['code'], 'couponOff' => '−' . MarketViews::money($coupon['discount']), 'couponMsg' => $coupon['reason'] ?? null, 'hasBundle' => false, 'hasPts' => false,
            'shipping' => $shipCost > 0 ? MarketViews::money($shipCost) : 'Free', 'total' => MarketViews::money($total), 'earn' => 0,
            'list' => collect($groups)->map(fn ($g, $gk) => $g + ['notFree' => false, 'free' => false, 'hasBundle' => false, 'arrive' => $delivery['earliest']->format('D, M j') . ' – ' . $delivery['latest']->format('D, M j'),
                'shipStr' => $gk === 'house' && $shipping->enabled() ? 'see order summary' : ($g['ship'] > 0 ? MarketViews::money($g['ship']) : 'Free')])->sortBy('store')->values()->all(),
        ]];
    }

    /** Descriptions can arrive as HTML (admin editor, imports). Shown as plain text with the line breaks kept, so no tag or script reaches the page. */
    public static function plainText(?string $html): string
    {
        $html = preg_replace('~<(script|style)\b.*?</\1>~is', '', (string) $html);
        $text = preg_replace(['~<\s*li[^>]*>~i', '~<\s*br\s*/?>|</\s*(p|div|li|ul|ol|h[1-6]|tr)\s*>~i'], ['• ', "\n"], $html);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5);

        return trim(preg_replace(["~[ \t]+\n~", "~\n{3,}~"], ["\n", "\n\n"], $text));
    }
}
