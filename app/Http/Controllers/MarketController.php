<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Services\GeoIp;
use App\Services\MarketCatalog;
use App\Support\PageViews;
use App\Support\SiteCopy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The shopper-facing marketplace: home, category and store pages, search. */
class MarketController extends Controller
{
    protected const EFFECTIVE = 'COALESCE(NULLIF(products.sale_price, 0), products.price)';

    public function __construct(protected MarketCatalog $catalog) {}

    public function home()
    {
        return view('market.home', ['h1' => SiteCopy::get('home.h1')] + \App\Support\MarketViews::home());
    }

    /** Remembers the shopper's delivery ZIP in a cookie; shown in the header and used for delivery dates. */
    public function location(Request $request)
    {
        $zip = $request->validate(['zip' => ['required', 'regex:/^\d{5}$/']])['zip'];

        // A ZIP the shopper typed replaces any estimate.
        return response()->json(['zip' => $zip])->cookie('pg_zip', $zip, 60 * 24 * 365, null, null, null, false)->withoutCookie('pg_zip_src');
    }

    /**
     * First visit with no ZIP: estimate it from the IP address, once. pg_zip_try stops repeat lookups for
     * a day whether or not it worked, and a ZIP the shopper already set is never touched.
     */
    public function detectLocation(Request $request, GeoIp $geo)
    {
        if ($request->cookie('pg_zip') || $request->cookie('pg_zip_try')) {
            return response()->json(['zip' => null]);
        }

        $zip = $geo->zip($request->ip());
        $res = response()->json(['zip' => $zip])->cookie('pg_zip_try', '1', 60 * 24, null, null, null, false);

        return $zip
            ? $res->cookie('pg_zip', $zip, 60 * 24 * 365, null, null, null, false)->cookie('pg_zip_src', 'ip', 60 * 24 * 365, null, null, null, false)
            : $res;
    }

    public function shop(Request $request)
    {
        return $this->page($request, Product::visible(), [
            'title' => SiteCopy::title('shop'), 'description' => SiteCopy::description('shop'),
            'heading' => 'All products', 'kicker' => 'SHOP',
        ]);
    }

    public function deals(Request $request)
    {
        return $this->page($request, Product::visible()->whereRaw('products.sale_price > 0 AND products.sale_price < products.price'), [
            'title' => "Exclusive Offers | PeytonGhalib", 'description' => 'Select pieces at special prices from verified makers on PeytonGhalib. Buyer Protection on every order.',
            'heading' => "Today's deals", 'kicker' => 'DEALS',
        ]);
    }

    public function category(Request $request, string $slug)
    {
        $category = Category::where('slug', $slug)->where('is_active', true)->first();
        if (! $category) {
            abort_unless(isset(Category::MERGED[$slug]), 404);

            return redirect()->to(route('category.landing', Category::MERGED[$slug]) . ($request->getQueryString() ? '?' . $request->getQueryString() : ''), 301);
        }
        $parent = $category->parent_id ? $category->parent : $category;
        $ids = $this->catalog->idsFor($category);
        $subs = $this->catalog->tree()->firstWhere('id', $parent->id)?->children ?? collect();

        return $this->page($request, Product::visible()->whereIn('products.category_id', $ids), [
            'specFields' => $category->specificFields(),
            'title' => SiteCopy::categoryTitle($category), 'description' => SiteCopy::categoryDescription($category),
            'heading' => $category->name, 'kicker' => strtoupper($parent->name),
            'subs' => collect([['name' => 'All ' . $parent->name, 'href' => route('category.landing', $parent->slug), 'on' => $category->id === $parent->id]])
                ->merge($subs->map(fn ($c) => ['name' => $c->name, 'href' => route('category.landing', $c->slug), 'on' => $category->id === $c->id]))->all(),
            'crumb' => $category->name,
        ]);
    }

    public function search(Request $request)
    {
        $raw = $request->query('q', '');
        $q = is_string($raw) ? trim(mb_substr($raw, 0, 100)) : ''; // q[]=x is not a search
        if ($q === '') {
            return redirect()->route('shop');
        }

        $like = self::like($q);
        $base = self::baseFor('search', ['q' => $q]);
        $stores = Seller::live()->where('store_name', 'like', $like)->orderBy('store_name')->limit(6)->get();

        // Nothing found: try the spelling our listings use ("sofs" -> "sofa"), unless the shopper asked for their exact words.
        if (! $request->boolean('exact') && $stores->isEmpty() && (clone $base)->doesntExist() && ($fixed = \App\Support\SpellFix::correct($q))) {
            return redirect()->route('search', ['q' => $fixed, 'was' => $q]);
        }
        $was = is_string($request->query('was')) ? mb_substr(trim($request->query('was')), 0, 100) : '';

        return $this->page($request, $base, [
            'title' => "{$q} | Search | Peyton Ghalib", 'description' => "Search results for {$q} on Peyton Ghalib.", 'robots' => 'noindex, follow',
            'spellNote' => $was !== '' && $was !== $q ? ['was' => $was, 'href' => route('search', ['q' => $was, 'exact' => 1])] : null,
            'heading' => "Results for \"{$q}\"", 'kicker' => 'SEARCH RESULTS', 'crumb' => "Search: {$q}",
            'subs' => $stores->map(fn ($s) => ['name' => 'Store: ' . $s->store_name, 'href' => $s->url(), 'on' => false])->all(),
        ]);
    }

    public function store(Request $request, string $slug, string $uuid)
    {
        $store = Seller::live()->where('uuid', $uuid)->firstOrFail();

        // A renamed store keeps working under its old name: send it to the current address.
        if ($store->slug !== $slug) {
            return redirect($store->url(), 301);
        }

        $section = $store->sections()->find($request->integer('section'));
        $products = Product::visible()->where('products.seller_id', $store->id)->when($section, fn ($q) => $q->where('products.store_section_id', $section->id))
            ->with('seller:id,uuid,store_name,slug,level', 'variants')
            ->withAvg('reviews', 'rating')->withCount('reviews')->orderByDesc('products.id')->paginate(24)->withQueryString();

        return view('market.store', PageViews::store($store, $products) + [
            'sections' => $store->sections()->whereHas('products', fn ($p) => $p->visible())->get(), 'section' => $section,
            'title' => "{$store->store_name} | Peyton Ghalib",
            'description' => $store->about ? str($store->about)->limit(150)->toString() : "Shop {$store->store_name}, a verified seller on Peyton Ghalib.",
        ]);
    }

    /** Links made before stores had their own id: /store/{slug} goes to the new address. */
    public function storeLegacy(string $slug)
    {
        return redirect(Seller::live()->where('slug', $slug)->firstOrFail()->url(), 301);
    }

    /** A click on a promoted listing: counted once, then on to the product. */
    public function adClick(Request $request, string $slug, \App\Services\AdService $ads)
    {
        $product = Product::visible()->with('seller')->where('slug', $slug)->firstOrFail();
        $ads->click($product, $request);

        return redirect()->route('product-details', $product->slug);
    }

    protected function page(Request $request, Builder $base, array $meta)
    {
        // Promoted products lead the first page of a search or category, and are labelled as such.
        $promoted = $request->query('page', 1) == 1 && ! $request->boolean('instock') ? app(\App\Services\AdService::class)->pick($base) : collect();
        $facetBase = clone $base;
        $page = $this->listing($request, $base);
        $sort = in_array($request->query('sort'), ['newest', 'price_asc', 'price_desc', 'rating'], true) ? $request->query('sort') : 'newest';

        return view('market.list', PageViews::list($request, $page, ['title' => $meta['heading'], 'kicker' => $meta['kicker'], 'crumb' => $meta['crumb'] ?? $meta['heading'],
            'sort' => $sort, 'subs' => $meta['subs'] ?? [], 'promoted' => $promoted]) + [
            'facets' => self::facets($facetBase, $meta['specFields'] ?? []),
            'title' => $meta['title'], 'description' => $meta['description'], 'robots' => $meta['robots'] ?? null, 'spellNote' => $meta['spellNote'] ?? null,
        ]);
    }

    /** Values shoppers can filter by on this page: each item-specific field, with how many listings have each value. */
    protected static function facets(Builder $base, array $fields): array
    {
        if (! $fields) {
            return [];
        }
        // shortcut: counts come from the newest 1000 listings on the page; fine until a category holds far more.
        $rows = $base->latest('products.id')->limit(1000)->pluck('products.specifications');

        return collect($fields)->mapWithKeys(fn ($label) => [$label => $rows->flatMap(fn ($specs) => collect(is_array($specs) ? $specs : (json_decode((string) $specs, true) ?: []))
            ->where('label', $label)->pluck('value'))->filter()->countBy()->sortDesc()->take(12)->all()])->filter()->all();
    }

    /** Escapes LIKE wildcards so "100%" searches for the text, not for everything. */
    public static function like(string $q): string
    {
        return '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    }

    /** The product set behind a listing page, so a saved search can be re-run without a request. */
    public static function baseFor(string $path, array $params = []): ?Builder
    {
        $path = trim($path, '/');
        if ($path === 'search') {
            $q = trim(mb_substr((string) ($params['q'] ?? ''), 0, 100));
            $like = self::like($q);

            return $q === '' ? null : Product::visible()->where(fn ($w) => $w->where('products.name', 'like', $like)->orWhere('products.brand', 'like', $like)->orWhere('products.description', 'like', $like));
        }
        if ($path === 'category/deals') {
            return Product::visible()->whereRaw('products.sale_price > 0 AND products.sale_price < products.price');
        }
        if (str_starts_with($path, 'category/')) {
            $category = Category::where('slug', substr($path, 9))->where('is_active', true)->first();

            return $category ? Product::visible()->whereIn('products.category_id', app(MarketCatalog::class)->idsFor($category)) : null;
        }

        return $path === 'shop' ? Product::visible() : null;
    }

    /**
     * Price, stock, sale, rating, condition, Best Offer and item-specific filters. Shared by every listing page and by saved-search alerts.
     * spec[Material]=Oak matches the {label, value} pairs listings store in `specifications`.
     */
    public static function filter(Builder $base, array $f): Builder
    {
        $min = isset($f['min']) && is_numeric($f['min']) ? max(0, (float) $f['min']) : null;
        $max = isset($f['max']) && is_numeric($f['max']) ? max(0, (float) $f['max']) : null;
        $on = fn (string $k) => filter_var($f[$k] ?? false, FILTER_VALIDATE_BOOLEAN);
        $conditions = array_values(array_intersect((array) ($f['condition'] ?? []), array_keys(Product::CONDITIONS)));
        $specs = collect(is_array($f['spec'] ?? null) ? $f['spec'] : [])->filter(fn ($v, $k) => is_string($k) && is_string($v) && $v !== '')->take(10);

        return $base
            ->when($min !== null, fn ($q) => $q->whereRaw(self::EFFECTIVE . ' >= CAST(? AS DECIMAL(10,2))', [$min]))
            ->when($max !== null, fn ($q) => $q->whereRaw(self::EFFECTIVE . ' <= CAST(? AS DECIMAL(10,2))', [$max]))
            ->when($on('instock'), fn ($q) => $q->where('products.stock', '>', 0))
            ->when($on('sale'), fn ($q) => $q->whereRaw('products.sale_price > 0 AND products.sale_price < products.price'))
            ->when($on('top'), fn ($q) => $q->whereIn('products.id', \App\Models\Review::query()->select('product_id')->groupBy('product_id')->havingRaw('AVG(rating) >= 4')))
            ->when($on('offers'), fn ($q) => $q->where('products.accepts_offers', true))
            ->when($conditions, fn ($q) => $q->whereIn('products.condition', $conditions))
            ->when($specs->isNotEmpty(), function ($q) use ($specs) {
                foreach ($specs as $label => $value) {
                    $pair = ['label' => $label, 'value' => $value];
                    // MySQL compares JSON properly; SQLite (tests) matches the stored text.
                    $q->getConnection()->getDriverName() === 'mysql'
                        ? $q->whereJsonContains('products.specifications', [$pair])
                        : $q->where('products.specifications', 'like', self::like(substr(json_encode($pair), 1, -1)));
                }
            });
    }

    /** Sort and pagination on top of the filters. */
    protected function listing(Request $request, Builder $base)
    {
        $sort = in_array($request->query('sort'), ['newest', 'price_asc', 'price_desc', 'rating'], true) ? $request->query('sort') : 'newest';

        return self::filter($base, $request->query())->with('seller:id,uuid,store_name,slug,level', 'variants', 'category.parent')->withAvg('reviews', 'rating')->withCount('reviews')
            ->when($sort === 'price_asc', fn ($q) => $q->orderByRaw(self::EFFECTIVE . ' asc'))
            ->when($sort === 'price_desc', fn ($q) => $q->orderByRaw(self::EFFECTIVE . ' desc'))
            ->when($sort === 'rating', fn ($q) => $q->orderByDesc('reviews_avg_rating'))
            ->orderByDesc('products.id')
            ->paginate(24)->withQueryString();
    }
}
