<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use App\Models\User;
use App\Models\Wishlist;
use App\Rules\ImageSpec;
use App\Services\CouponService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** JSON API for the React Native app (mobile/): browse, sign in, cart checkout, orders, wishlist, reviews. */
class MobileController extends Controller
{
    private const TOKEN_DAYS = 30;

    /** Switches the admin controls from Store Settings (the API does not run the web middleware that applies them). */
    public function appConfig()
    {
        \App\Support\StoreSettings::apply();

        return ['seller_signup' => (bool) config('marketplace.mobile_seller_signup')];
    }

    public function banners()
    {
        return \App\Models\MobileBanner::active()->get()->map(fn ($b) => [
            'id' => $b->id, 'title' => $b->title, 'subtitle' => $b->subtitle, 'button_text' => $b->button_text,
            'target_type' => $b->target_type, 'target' => $b->target, 'image' => \Illuminate\Support\Facades\Storage::url($b->image),
        ]);
    }

    public function categories()
    {
        // A category's own photo (Admin > Categories) wins; otherwise the newest product photo from it or its sub-categories.
        $fallback = Cache::remember('mobile.category-photos', 600, function () {
            $parent = Category::pluck('parent_id', 'id');
            $newest = Product::visible()->where('products.image', '!=', '')->selectRaw('products.category_id, MAX(products.id) as pid')->groupBy('products.category_id')->pluck('pid', 'category_id');
            $paths = Product::whereIn('id', $newest->values())->pluck('image', 'id');
            $best = []; // top-level category id => [product id, photo]
            foreach ($newest as $cat => $pid) {
                $top = $cat;
                while ($parent[$top] ?? null) {
                    $top = $parent[$top];
                }
                if (isset($paths[$pid]) && $pid > ($best[$top][0] ?? 0)) {
                    $best[$top] = [$pid, Product::imageUrl($paths[$pid])];
                }
            }

            return array_map(fn ($b) => $b[1], $best);
        });

        return Category::where('is_active', true)->whereNull('parent_id')->orderBy('name')->get(['id', 'name', 'slug', 'image'])
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug,
                // 'assets/...' images live in public/, the rest in storage.
                'image' => $c->image ? (str_starts_with($c->image, 'assets/') ? '/'.$c->image : Storage::url($c->image)) : ($fallback[$c->id] ?? null)])
            ->sortBy(fn ($c) => $c['image'] ? 0 : 1)->values(); // tiles with a photo first
    }

    /** One category with its sub-categories (each with a photo: its own, else its newest product's). */
    public function category(string $slug)
    {
        $cat = Category::where('is_active', true)->where('slug', $slug)->firstOrFail();

        return Cache::remember("mobile.category.{$slug}", 600, function () use ($cat) {
            $all = Category::where('is_active', true)->get(['id', 'parent_id', 'name', 'slug', 'image']);
            $kids = $all->groupBy('parent_id');
            $family = function (int $id) use (&$family, $kids) { // a category and everything below it
                return $kids->get($id, collect())->flatMap(fn ($k) => $family($k->id))->prepend($id)->all();
            };
            $photo = fn (Category $c) => $c->image
                ? (str_starts_with($c->image, 'assets/') ? '/' . $c->image : Storage::url($c->image))
                : (($img = Product::visible()->whereIn('products.category_id', $family($c->id))->where('products.image', '!=', '')->latest('products.id')->value('products.image')) ? Product::imageUrl($img) : null);

            return ['name' => $cat->name, 'slug' => $cat->slug, 'parent' => $cat->parent_id ? $all->firstWhere('id', $cat->parent_id)?->only(['name', 'slug']) : null,
                'children' => $kids->get($cat->id, collect())->sortBy('name')->map(fn ($k) => ['id' => $k->id, 'name' => $k->name, 'slug' => $k->slug, 'image' => $photo($k)])
                    ->sortBy(fn ($k) => $k['image'] ? 0 : 1)->values()];
        });
    }

    public function products(Request $request)
    {
        $q = Product::visible()->with(['category:id,name', 'variants']);
        if ($me = auth('sanctum')->user()) { // a store the shopper blocked disappears from their feed
            $blocked = DB::table('buyer_blocks')->where('user_id', $me->id)->pluck('seller_id')->all();
            $blocked && $q->where(fn ($x) => $x->whereNull('products.seller_id')->orWhereNotIn('products.seller_id', $blocked));
        }
        if ($c = $request->query('category')) {
            $q->whereHas('category', fn ($x) => $x->where('slug', $c)->orWhereHas('parent', fn ($p) => $p->where('slug', $c)));
        }
        if ($s = $request->query('q')) {
            $q->where('name', 'like', '%' . addcslashes($s, '%_') . '%');
            $this->rotateSellers($q, $request, $s);
        } else {
            $this->personalise($q, $request); // the browse feed: shuffled, with what this shopper likes pushed up
        }

        return $q->paginate(20)->through(fn ($p) => $this->card($p));
    }

    /**
     * Search order. When many sellers list the same item, each shopper (and each search) sees a different seller on top, so
     * every seller gets a fair turn. Sellers running promoted listings come first, then the rest in that rotating order.
     * The order is stable for one shopper + search (pages don't reshuffle), because it hashes product id with a per-shopper seed.
     */
    private function rotateSellers($q, Request $request, string $term): void
    {
        $user = auth('sanctum')->user();
        $seed = ((int) $request->query('seed', 0) + crc32(mb_strtolower($term)) + ($user?->id ?? 0) * 7919) % 1000003;
        $ads = app(\App\Services\AdService::class)->activeSellerIds();
        $rotate = "((products.id * 2654435761 + {$seed} * 40503) % 1000) DESC";
        // No constant ORDER BY term when nobody promotes: MySQL would read "0 DESC" as a column position.
        $q->orderByRaw($ads ? 'CASE WHEN products.seller_id IN (' . implode(',', array_map('intval', $ads)) . ") AND products.stock > 0 THEN 1 ELSE 0 END DESC, {$rotate}" : $rotate)->orderByDesc('products.id');
    }

    /**
     * Orders the browse feed. Each product scores points for matching the shopper's interest, plus a random 0-4
     * that depends on `seed` (so pages of one feed stay consistent, and a new seed reshuffles it).
     * Interest: categories of past orders (3), wishlist (2) and recently viewed products (2) for a signed-in user, and what the app sends from
     * the phone: `viewed` product slugs (2), tapped `cats` slugs (2), recent search `terms` (3 on a name match).
     * shortcut: matches the exact category only (not its siblings), widen to the parent if feeds look too narrow.
     */
    private function personalise($q, Request $request): void
    {
        $list = fn (string $k, int $max) => collect(explode(',', (string) $request->query($k)))->map('trim')->filter()->take($max)->values();
        $weights = []; // category id => points
        $add = function ($ids, int $w) use (&$weights) {
            foreach ($ids as $id) {
                $weights[$id] = min(6, ($weights[$id] ?? 0) + $w);
            }
        };

        $add(Category::whereIn('slug', $list('cats', 8))->pluck('id'), 2);
        $add(Product::whereIn('slug', $list('viewed', 20))->pluck('category_id'), 2);
        if ($user = auth('sanctum')->user()) {
            $bought = \App\Models\OrderItem::whereHas('order', fn ($o) => $o->where('user_id', $user->id))->latest('id')->limit(30)->pluck('product_id');
            $add(Product::whereIn('id', $bought)->pluck('category_id'), 3);
            $add(Product::whereIn('id', Wishlist::where('user_id', $user->id)->pluck('product_id'))->pluck('category_id'), 2);
            $seen = DB::table('product_views')->where('user_id', $user->id)->orderByDesc('viewed_at')->limit(30)->pluck('product_id');
            $add(Product::whereIn('id', $seen)->pluck('category_id'), 2);
        }
        arsort($weights);

        $score = '0'; $bind = [];
        if ($weights) {
            $when = '';
            foreach (array_slice($weights, 0, 12, true) as $id => $w) {
                $when .= ' WHEN ' . (int) $id . ' THEN ' . (int) $w;
            }
            $score .= " + CASE products.category_id{$when} ELSE 0 END";
        }
        foreach ($list('terms', 4)->filter(fn ($t) => mb_strlen($t) >= 3) as $t) {
            $score .= ' + CASE WHEN products.name LIKE ? THEN 3 ELSE 0 END';
            $bind[] = '%' . addcslashes($t, '%_') . '%';
        }
        $seed = (int) $request->query('seed', 0);
        $noise = '((products.id * 2654435761 + ' . $seed . ' * 40503) % 1000) / 250.0';
        $q->orderByRaw("({$score}) + ({$noise}) DESC", $bind)->orderByDesc('products.id');
    }

    /** "Report" on a review (App Store / Google Play want a way to flag user content). */
    public function reportReview(Request $request, int $id)
    {
        $r = \App\Models\Review::findOrFail($id);
        $why = (string) $request->input('reason', 'Reported from the app');
        try {
            \Illuminate\Support\Facades\Mail::raw("Review #{$r->id} on product #{$r->product_id} reported by user #{$request->user()->id}.\nReason: " . \Illuminate\Support\Str::limit($why, 300) . "\n\n" . \Illuminate\Support\Str::limit((string) $r->comment, 500), fn ($m) => $m->to(config('mail.contact_to') ?: config('mail.from.address'))->subject("Reported review #{$r->id}"));
        } catch (\Throwable $e) {
            \Log::warning('Review report email failed: ' . $e->getMessage());
        }

        return ['ok' => true];
    }

    public function product(string $slug)
    {
        $p = Product::visible()->with(['category:id,name', 'productImages', 'variants', 'seller:id,slug,store_name'])->where('slug', $slug)->firstOrFail();
        $me = auth('sanctum')->user(); // the product page is public; a signed-in token adds the personal bits
        if ($me) {
            DB::table('product_views')->upsert([['user_id' => $me->id, 'product_id' => $p->id, 'viewed_at' => now()]], ['user_id', 'product_id'], ['viewed_at']);
        }

        return $this->card($p) + [
            'images' => $p->productImages->where('type', '!=', 'variant')->map(fn ($i) => Product::imageUrl($i->image))->values(),
            'description' => strip_tags((string) $p->description),
            'colors' => array_values(array_filter($p->colors ?? [])), 'sizes' => array_values(array_filter($p->sizes ?? [])),
            'stock' => (int) $p->stock,
            'seller' => $p->seller ? ['slug' => $p->seller->slug, 'name' => $p->seller->store_name,
                'joined' => $p->seller->approved_at?->format('M Y'), 'handling_days' => $p->seller->handling_days, 'return_days' => $p->seller->return_window_days,
                'items' => Product::visible()->where('products.seller_id', $p->seller_id)->count()] : null,
            'url' => url('/product-details/' . $p->slug),
            'condition' => Product::CONDITIONS[$p->condition] ?? null, 'brand' => $p->brand, 'sku' => $p->sku,
            'specs' => collect($p->specifications ?? [])->filter(fn ($r) => ! empty($r['label']) && ! empty($r['value']))->map(fn ($r) => ['label' => $r['label'], 'value' => $r['value']])->values(),
            'shipping_cost' => $p->shipping_cost === null ? null : (float) $p->shipping_cost, 'warranty' => $p->warranty,
            'auction' => $p->isAuction(), 'auction_ends_at' => $p->isAuction() ? $p->auction_ends_at?->toIso8601String() : null,
            'bid' => $p->isAuction() ? $this->auctionState($p, $me) : null,
            'accepts_offers' => (bool) $p->accepts_offers && $p->seller_id && ! $p->isAuction() && $p->stock > 0,
            'my_offer' => $me ? $this->myOffer($p, $me) : null,
            'watching' => Wishlist::where('product_id', $p->id)->count(),
            'related' => Product::visible()->with(['category:id,name', 'variants'])->where('products.category_id', $p->category_id)->where('products.id', '!=', $p->id)
                ->inRandomOrder()->limit(8)->get()->map(fn ($r) => $this->card($r)),
            'rating' => $p->avgRating(), 'review_count' => $p->reviewCount(),
            'reviews' => $p->reviews()->with('user:id,name')->limit(20)->get()->map(fn ($r) => ['id' => $r->id, 'name' => $r->author_name, 'rating' => (int) $r->rating,
                'comment' => $r->comment, 'verified' => (bool) $r->is_verified, 'date' => $r->created_at->toDateString(), 'reply' => $r->seller_reply,
                'photos' => collect($r->photos)->map(fn ($f) => Storage::url($f))->all()]),
            'wishlisted' => $me ? Wishlist::where('user_id', $me->id)->where('product_id', $p->id)->exists() : false,
            'my_review' => $me ? $p->reviews()->where('user_id', $me->id)->first(['rating', 'comment']) : null,
        ];
    }

    /** Price and stock for a colour/size choice, from the same code the website and checkout use. */
    public function quote(Request $request, string $slug)
    {
        $p = Product::visible()->with('variants')->where('slug', $slug)->firstOrFail();
        [$c, $s] = [$request->query('color'), $request->query('size')];

        return ['price' => (float) $p->effectivePriceFor($c, $s), 'stock' => $p->effectiveStockFor($c, $s)];
    }

    public function register(Request $request)
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'terms' => ['accepted'],
            'sell' => ['sometimes', 'boolean'],
        ]);
        // Always a buyer account: a store (ID, business and bank checks) is opened through the website's seller sign-up.
        // `sell` only records that they want one, so the app can send them there next.
        $user = User::forceCreate(['name' => $d['name'], 'email' => $d['email'], 'password' => Hash::make($d['password']), 'role' => 'customer',
            'terms_accepted_at' => now(), 'signup_intent' => ($d['sell'] ?? false) ? 'seller' : 'buyer']);

        return $this->session($user, 'buyer');
    }

    public function login(Request $request)
    {
        $d = $request->validate(['email' => ['required', 'email'], 'password' => ['required']]);
        $user = User::where('email', $d['email'])->first();
        if (! $user || $user->isAdmin() || $user->banned_at || ! Hash::check($d['password'], $user->password)) {
            return response()->json(['message' => 'The provided credentials do not match our records.'], 422);
        }

        return $this->enter($user);
    }

    /** Same second step as the website: a store with 2FA on needs its code before a token is issued. */
    private function enter(User $user)
    {
        if ($user->two_factor_secret) {
            $challenge = Str::random(40);
            Cache::put("m2fa:{$challenge}", ['id' => $user->id, 'tries' => 0], now()->addMinutes(5));

            return ['two_factor' => true, 'challenge' => $challenge];
        }

        return $this->session($user, $user->isSeller() ? 'seller' : 'buyer');
    }

    /** Google sign-in: the phone sends Google's ID token, which Google itself confirms for us. */
    public function google(Request $request)
    {
        $d = $request->validate(['id_token' => ['required', 'string', 'max:4096']]);
        $ids = array_filter([config('services.google.client_id'), ...explode(',', (string) config('services.google.mobile_client_ids'))]);
        abort_if(! $ids, 404);
        try {
            $g = Http::timeout(15)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $d['id_token']])->throw()->json();
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Google sign-in could not be confirmed. Please try again.'], 422);
        }
        if (! in_array($g['aud'] ?? '', array_map('trim', $ids), true) || empty($g['sub']) || empty($g['email']) || ($g['email_verified'] ?? '') !== 'true') {
            return response()->json(['message' => 'Your Google account has no verified email address.'], 422);
        }

        return $this->social('google_id', $g['sub'], $g['email'], $g['name'] ?? null);
    }

    /** Apple sign-in: checks the signed identity token against Apple's public keys. */
    public function apple(Request $request)
    {
        $d = $request->validate(['identity_token' => ['required', 'string', 'max:4096'], 'name' => ['nullable', 'string', 'max:255']]);
        try {
            $keys = Cache::remember('apple-jwks', 3600, fn () => Http::timeout(15)->get('https://appleid.apple.com/auth/keys')->throw()->json());
            $c = \Firebase\JWT\JWT::decode($d['identity_token'], \Firebase\JWT\JWK::parseKeySet($keys, 'RS256'));
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Apple sign-in could not be confirmed. Please try again.'], 422);
        }
        $verified = in_array($c->email_verified ?? false, [true, 'true'], true);
        if (($c->iss ?? '') !== 'https://appleid.apple.com' || ($c->aud ?? '') !== config('services.apple.client_id') || empty($c->sub) || empty($c->email) || ! $verified) {
            return response()->json(['message' => 'Your Apple account has no verified email address.'], 422);
        }

        return $this->social('apple_id', $c->sub, $c->email, $d['name'] ?? null);
    }

    /** Known provider id signs in; a verified email matching an account links to it; otherwise a buyer account is made. */
    private function social(string $column, string $sub, string $email, ?string $name)
    {
        $user = User::where($column, $sub)->first() ?? User::where('email', $email)->first();
        if ($user && ($user->isAdmin() || $user->banned_at)) {
            return response()->json(['message' => 'This account cannot sign in here.'], 422);
        }
        if ($user) {
            $user->forceFill([$column => $user->{$column} ?: $sub, 'email_verified_at' => $user->email_verified_at ?? now()])->save();
        } else {
            $user = User::forceCreate(['name' => mb_substr($name ?: strtok($email, '@'), 0, 255), 'email' => $email, 'role' => 'customer',
                'password' => Hash::make(Str::random(40)), $column => $sub, 'email_verified_at' => now()]);
        }

        return $this->enter($user);
    }

    public function twoFactor(Request $request)
    {
        $d = $request->validate(['challenge' => ['required', 'string'], 'code' => ['required', 'string', 'max:40']]);
        $key = "m2fa:{$d['challenge']}";
        $pending = Cache::get($key);
        $user = $pending ? User::find($pending['id']) : null;
        if (! $user || ! $user->two_factor_secret || $user->banned_at) {
            Cache::forget($key);

            return response()->json(['message' => 'That took too long. Please sign in again.'], 422);
        }
        if (! $user->passesTwoFactor($d['code'])) {
            if (++$pending['tries'] >= 5) {
                Cache::forget($key);

                return response()->json(['message' => 'Too many wrong codes. Please sign in again.'], 422);
            }
            Cache::put($key, $pending, now()->addMinutes(5));

            return response()->json(['message' => 'That code is not right. Use the newest code from your app, or a backup code.'], 422);
        }
        Cache::forget($key);

        return $this->session($user, $user->isSeller() ? 'seller' : 'buyer');
    }

    /**
     * Builds a pending order from the app's cart and returns the web pay link (Stripe), so card handling stays in one place.
     * shortcut: no tax, welcome offer, points or gift cards; the website checkout has them.
     */
    public function order(Request $request)
    {
        $d = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.slug' => ['required', 'string'],
            'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.color' => ['nullable', 'string', 'max:60'], 'items.*.size' => ['nullable', 'string', 'max:60'],
            'items.*.offer_id' => ['nullable', 'integer'],
            'coupon' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:255'], 'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:255'], 'city' => ['required', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:64'], 'zip' => ['required', 'string', 'max:20'],
            'country' => ['required', 'string', 'size:2'],
        ]);
        // Ship only where the website does, with that country's state and postal-code rules.
        $country = config('checkout.countries.' . strtoupper($d['country']));
        if ($country && $country['subdivisions']) {
            $d['state'] = \App\Support\UsState::code($d['state'] ?? '', $country['subdivisions']); // "Texas" and "tx" both mean TX
        }
        if (! $country) {
            return response()->json(['message' => 'We do not ship to that country.'], 422);
        }
        if ($country['subdivisions'] && ! array_key_exists($d['state'] ?? '', $country['subdivisions'])) {
            return response()->json(['message' => 'Choose a valid ' . strtolower($country['subdivision_label'] ?? 'state') . '.'], 422);
        }
        if (($country['postal_required'] ?? true) && ! preg_match($country['postal_regex'], $d['zip'])) {
            return response()->json(['message' => 'Enter a valid postal code, e.g. ' . ($country['postal_example'] ?? '') . '.'], 422);
        }
        $d['country'] = strtoupper($d['country']);
        $user = $request->user();
        $products = Product::visible()->with('variants')->whereIn('slug', collect($d['items'])->pluck('slug'))->get()->keyBy('slug');
        $lines = [];
        foreach ($d['items'] as $i) {
            $p = $products[$i['slug']] ?? null;
            // A line bought through an accepted offer (or a won auction) keeps the agreed price and quantity.
            $offer = null;
            if (! empty($i['offer_id'])) {
                $offer = \App\Models\Offer::find($i['offer_id']);
                if (! $p || ! $offer || ! $offer->canBuy($user) || $offer->product_id !== $p->id || in_array($offer->id, array_column($lines, 'offer'), true)) {
                    return response()->json(['message' => 'That offer is no longer available to buy.'], 422);
                }
                $i['qty'] = (int) $offer->qty;
            }
            if (! $p || ($p->isAuction() && ! $offer)) {
                return response()->json(['message' => 'An item in your cart is no longer available.'], 422);
            }
            [$color, $size] = [$i['color'] ?? null, $i['size'] ?? null];
            foreach ([['colors', $color, 'colour'], ['sizes', $size, 'size']] as [$field, $chosen, $label]) {
                $options = array_values(array_filter($p->{$field} ?? []));
                if ($options && ! in_array($chosen, $options, true)) {
                    return response()->json(['message' => "Choose a {$label} for {$p->name}."], 422);
                }
                if (! $options && $chosen) {
                    return response()->json(['message' => "{$p->name} has no {$label} options."], 422);
                }
            }
            $left = $p->effectiveStockFor($color, $size);
            if ($left < $i['qty']) {
                return response()->json(['message' => $left > 0 ? "Only {$left} left of {$p->name}." : "{$p->name} is out of stock."], 422);
            }
            $variant = $p->variantFor('size', $size) ?? $p->variantFor('color', $color);
            $lines[] = ['p' => $p, 'qty' => (int) $i['qty'], 'price' => $offer ? $offer->agreedPrice() : (float) $p->effectivePriceFor($color, $size), 'color' => $color, 'size' => $size, 'sku' => $variant?->sku ?? $p->sku, 'offer' => $offer?->id];
        }
        $subtotal = round(array_sum(array_map(fn ($l) => $l['qty'] * $l['price'], $lines)), 2);
        $shipping = round(array_sum(array_map(fn ($l) => $l['p']->shippingFor($l['qty']), $lines)), 2);

        // Coupon: same rules as the website; a code that does not apply stops the order instead of silently charging full price.
        $coupon = ['code' => null, 'discount' => 0.0, 'bySeller' => []];
        if (filled($d['coupon'] ?? null)) {
            $coupon = app(CouponService::class)->quote($this->couponLines($lines), $d['coupon']);
            if ($coupon['discount'] <= 0) {
                return response()->json(['message' => $coupon['reason'] ?: 'That code does not apply to the items in your cart.'], 422);
            }
        }
        $perLine = [];
        foreach (collect($lines)->keys()->groupBy(fn ($k) => $lines[$k]['p']->seller_id ?? 0) as $sid => $keys) {
            if ($off = $coupon['bySeller'][$sid] ?? 0) {
                $perLine += CouponService::allocate($off, $keys->mapWithKeys(fn ($k) => [$k => $lines[$k]['price'] * $lines[$k]['qty']])->all());
            }
        }

        $order = DB::transaction(function () use ($d, $user, $lines, $subtotal, $shipping, $coupon, $perLine) {
            $o = Order::create(collect($d)->except(['items', 'coupon'])->all() + [
                'user_id' => $user->id, 'email' => $user->email, 'payment_method' => 'stripe', 'payment_status' => 'pending',
                'shipping' => 'free', 'subtotal' => $subtotal, 'shipping_cost' => $shipping, 'discount' => 0,
                'coupon_code' => $coupon['discount'] > 0 ? $coupon['code'] : null, 'coupon_discount' => $coupon['discount'],
                'total' => max(0, round($subtotal - $coupon['discount'] + $shipping, 2)), 'status' => 'pending',
                'tracking_number' => 'FRN-' . date('Y') . '-' . strtoupper(Str::random(8)),
            ]);
            foreach ($lines as $k => $l) {
                OrderItem::create(['order_id' => $o->id, 'product_id' => $l['p']->id, 'seller_id' => $l['p']->seller_id, 'name' => $l['p']->name, 'sku' => $l['sku'],
                    'color' => $l['color'], 'size' => $l['size'], 'price' => $l['price'], 'qty' => $l['qty'], 'total' => $l['price'] * $l['qty'],
                    'coupon_discount' => $perLine[$k] ?? 0, 'shipping' => $l['p']->shippingFor($l['qty']), 'offer_id' => $l['offer']]);
                // An offer is bought once: the order now holds the agreed price.
                if ($l['offer']) {
                    \App\Models\Offer::whereKey($l['offer'])->update(['status' => 'purchased', 'order_id' => $o->id]);
                }
            }

            return $o;
        });

        return ['order' => $order->tracking_number, 'total' => (float) $order->total, 'pay_url' => url('/pay/' . $order->ensurePaymentToken())];
    }

    /** Cart preview: what a coupon takes off right now. */
    public function couponQuote(Request $request)
    {
        $d = $request->validate(['code' => ['required', 'string', 'max:40'], 'items' => ['required', 'array', 'max:50'],
            'items.*.slug' => ['required', 'string'], 'items.*.qty' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.color' => ['nullable', 'string'], 'items.*.size' => ['nullable', 'string']]);
        $products = Product::visible()->with('variants')->whereIn('slug', collect($d['items'])->pluck('slug'))->get()->keyBy('slug');
        $lines = collect($d['items'])->filter(fn ($i) => $products->has($i['slug']))->map(fn ($i) => ['p' => $products[$i['slug']], 'qty' => (int) $i['qty'],
            'price' => (float) $products[$i['slug']]->effectivePriceFor($i['color'] ?? null, $i['size'] ?? null)])->values()->all();
        $q = app(CouponService::class)->quote($this->couponLines($lines), $d['code']);

        return $q['discount'] > 0 ? ['discount' => $q['discount']] : response()->json(['message' => $q['reason'] ?: 'That code does not apply to the items in your cart.'], 422);
    }

    public function orders(Request $request)
    {
        return $request->user()->orders()->latest('id')->paginate(20)
            ->through(fn ($o) => ['order' => $o->tracking_number, 'status' => $o->status, 'paid' => $o->payment_status === 'paid',
                'total' => (float) $o->total, 'date' => $o->created_at->toDateString()]);
    }

    /** Starts (or resumes) the card/Apple Pay/Google Pay payment for the app's native payment sheet. */
    public function pay(Request $request, string $tracking)
    {
        $o = Order::where('user_id', $request->user()->id)->where('tracking_number', $tracking)->firstOrFail();
        abort_unless($o->awaitingPayment(), 422, 'This order does not need payment.');

        \Stripe\Stripe::setApiKey(config('services.stripe.secret'));
        $checkout = app(\App\Http\Controllers\CheckoutController::class);
        try {
            $intent = $checkout->paymentIntentFor($o);
        } catch (\Throwable $e) {
            \Log::error('App payment could not start for order #' . $o->id . ': ' . $e->getMessage());
            abort(502, 'Payment could not be started. Please try again.');
        }
        abort_if($intent->status === 'succeeded', 422, 'This order is already paid.');
        $o->update(['stripe_payment_intent' => $intent->id, 'stripe_livemode' => $checkout->stripeLivemode()]);

        return ['client_secret' => $intent->client_secret, 'publishable_key' => config('services.stripe.key'),
            'test' => str_contains((string) config('services.stripe.key'), '_test_'), 'name' => $o->name, 'email' => $o->email];
    }

    public function orderShow(Request $request, string $tracking)
    {
        $o = Order::with('items')->where('user_id', $request->user()->id)->where('tracking_number', $tracking)->firstOrFail();

        return [
            'order' => $o->tracking_number, 'status' => $o->status, 'paid' => $o->payment_status === 'paid',
            'date' => $o->created_at->toDateString(), 'subtotal' => (float) $o->subtotal, 'shipping' => (float) $o->shipping_cost,
            'coupon' => (float) $o->coupon_discount, 'total' => (float) $o->total,
            'ship_to' => collect([$o->name, $o->address, $o->city, $o->state, $o->zip, $o->country])->filter()->implode(', '),
            'parcels' => \App\Models\Shipment::where('order_id', $o->id)->get()->map(fn ($s) => ['status' => $s->status, 'carrier' => $s->carrier,
                'tracking' => $s->tracking_number, 'url' => $s->trackingUrl(), 'shipped_at' => $s->shipped_at?->toDateString()]),
            'pay_url' => $o->awaitingPayment() ? url('/pay/' . $o->ensurePaymentToken()) : null,
            'items' => $o->items->map(fn ($i) => ['name' => $i->name . ($i->color || $i->size ? ' (' . collect([$i->color, $i->size])->filter()->implode(', ') . ')' : ''),
                'qty' => (int) $i->qty, 'price' => (float) $i->price]),
        ];
    }

    private function auctionState(Product $p, ?User $me): array
    {
        [$price, $leader, $count] = \App\Services\AuctionService::state($p);
        $mine = $me ? \App\Models\Bid::where('product_id', $p->id)->where('user_id', $me->id)->max('max_amount') : null;

        return ['price' => $price, 'bids' => $count, 'min' => \App\Services\AuctionService::minimumBid($p), 'live' => \App\Services\AuctionService::live($p),
            'leading' => $me && $leader === $me->id, 'my_max' => $mine === null ? null : (float) $mine];
    }

    /** The shopper's latest offer on this item, while it still matters (open, answered, or won at auction). */
    private function myOffer(Product $p, User $me): ?array
    {
        $o = \App\Models\Offer::where('product_id', $p->id)->where('buyer_id', $me->id)->latest('id')->first();
        if (! $o || ! in_array($o->state(), ['pending', 'countered', 'accepted', 'declined'], true)) {
            return null;
        }

        return ['id' => $o->id, 'status' => $o->state(), 'amount' => (float) $o->amount, 'counter' => $o->counter_amount === null ? null : (float) $o->counter_amount,
            'price' => $o->agreedPrice(), 'qty' => (int) $o->qty, 'note' => $o->seller_note, 'from_seller' => (bool) $o->from_seller, 'expires_at' => $o->expires_at?->toIso8601String()];
    }

    public function bid(Request $request, string $slug, \App\Services\AuctionService $auctions)
    {
        $p = Product::visible()->where('slug', $slug)->firstOrFail();
        $d = $request->validate(['max_amount' => ['required', 'numeric', 'min:0.5']]);
        $r = $auctions->bid($p, $request->user(), (float) $d['max_amount']);

        return response()->json(['message' => $r === true ? 'You are the highest bidder.' : $r], $r === true ? 200 : 422);
    }

    public function makeOffer(Request $request, string $slug, \App\Services\OfferService $offers)
    {
        $p = Product::visible()->where('slug', $slug)->firstOrFail();
        $d = $request->validate(['amount' => ['required', 'numeric', 'min:0.5', 'max:100000'], 'qty' => ['nullable', 'integer', 'min:1', 'max:1000'], 'message' => ['nullable', 'string', 'max:500']]);
        $o = $offers->make($request->user(), $p, (float) $d['amount'], (int) ($d['qty'] ?? 1), $d['message'] ?? null);
        if ($o->status === 'declined') {
            return response()->json(['message' => 'Sorry, that offer is below what this seller accepts. Try a higher amount.'], 422);
        }

        return response()->json(['message' => 'Offer sent. The seller has ' . \App\Models\Offer::REPLY_HOURS . ' hours to reply.']);
    }

    /** Buyer's answer to a counteroffer ('accept' | 'decline') or 'withdraw' of a pending offer. */
    public function answerOffer(Request $request, \App\Models\Offer $offer, \App\Services\OfferService $offers)
    {
        abort_unless($offer->buyer_id === $request->user()->id, 404);
        $action = $request->validate(['action' => ['required', 'in:accept,decline,withdraw']])['action'];
        if ($action === 'withdraw') {
            abort_unless($offer->state() === 'pending', 404);
            $offer->update(['status' => 'withdrawn']);

            return response()->json(['message' => 'Offer withdrawn.']);
        }
        $offers->answerCounter($offer, $action === 'accept');

        return response()->json(['message' => $action === 'accept' ? 'Counteroffer accepted. Buy it now to lock in the price.' : 'Counteroffer declined.']);
    }

    public function wishlist(Request $request)
    {
        return Product::visible()->with(['category:id,name', 'variants'])
            ->whereIn('products.id', Wishlist::where('user_id', $request->user()->id)->pluck('product_id'))->latest('id')->get()
            ->map(fn ($p) => $this->card($p));
    }

    public function toggleWishlist(Request $request, string $slug)
    {
        $p = Product::visible()->where('slug', $slug)->firstOrFail();
        $w = Wishlist::where('user_id', $request->user()->id)->where('product_id', $p->id);
        $added = ! $w->exists();
        $added ? Wishlist::create(['user_id' => $request->user()->id, 'product_id' => $p->id]) : $w->delete();

        return ['wishlisted' => $added];
    }

    /** One review per buyer per product; posting again edits it. New photos replace the old set, like the website. */
    public function review(Request $request, string $slug)
    {
        $d = $request->validate([
            'rating' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:1000',
            'photos' => ['nullable', 'array', 'max:' . Review::MAX_PHOTOS], 'photos.*' => [new ImageSpec('review')],
        ]);
        $p = Product::visible()->where('slug', $slug)->firstOrFail();
        $uid = $request->user()->id;
        abort_if($p->seller?->user_id === $uid, 403, "You can't review your own listing.");

        $photos = Review::where('product_id', $p->id)->where('user_id', $uid)->value('photos');
        if ($request->hasFile('photos')) {
            collect($photos)->each(fn ($f) => Storage::disk('public')->delete($f));
            $photos = collect($request->file('photos'))->map(fn ($f) => $f->store('reviews', 'public'))->all();
        }
        Review::updateOrCreate(['product_id' => $p->id, 'user_id' => $uid],
            ['rating' => $d['rating'], 'comment' => $d['comment'] ?? null, 'photos' => $photos ?: null, 'is_verified' => Review::hasPurchased($uid, $p->id)]);

        return ['rating' => $p->avgRating(), 'review_count' => $p->reviewCount()];
    }

    public function pushToken(Request $request)
    {
        $d = $request->validate(['token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[.+\]$/']]);
        // A phone token belongs to whoever signed in last on that phone.
        DB::table('push_tokens')->updateOrInsert(['token' => $d['token']], ['user_id' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]);

        return response()->noContent();
    }

    public function logout(Request $request)
    {
        if ($t = $request->input('push_token')) {
            DB::table('push_tokens')->where('token', $t)->where('user_id', $request->user()->id)->delete();
        }
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    public static function userPayload(User $u): array
    {
        return ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'is_seller' => $u->isSeller(), 'must_reset_password' => (bool) $u->must_reset_password];
    }

    private function session(User $user, string $type)
    {
        // Tokens expire, so a lost phone does not stay signed in forever.
        return ['token' => $user->createToken('mobile', ['*'], now()->addDays(self::TOKEN_DAYS))->plainTextToken, 'user' => self::userPayload($user), 'account_type' => $type];
    }

    /** Lines in the shape CouponService expects. */
    private function couponLines(array $lines): array
    {
        return array_map(fn ($l) => ['id' => $l['p']->id, 'price' => $l['price'], 'qty' => $l['qty']], $lines);
    }

    private function card(Product $p): array
    {
        $range = $p->has_price_range;

        return [
            'id' => $p->id, 'slug' => $p->slug, 'name' => $p->name, 'price' => (float) ($range ? $p->from_price : $p->effective_price), 'from' => $range,
            'was_price' => $p->was_price, 'category' => $p->category?->name,
            'image' => $p->image ? Product::imageUrl($p->image) : null,
        ];
    }
}
