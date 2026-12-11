<?php

namespace App\Services;

use App\Models\Bundle;
use App\Models\Product;

class CartService
{
    protected string $sessionKey = 'cart';

    public function items(): array
    {
        $cart = session($this->sessionKey, []);
        if (! $cart) {
            return [];
        }

        // Bundle lines are priced and validated as a set (see Bundle); product lines below.
        $bundleLines  = array_filter($cart, fn ($line) => ! empty($line['bundle_id']));
        $productLines = array_diff_key($cart, $bundleLines);

        // Drop lines whose product was deactivated, or whose category was, since it
        // was added — a hidden product must not be purchasable from an old cart.
        // ponytail: one indexed query per call; memoise per request if it shows up in profiling.
        $ids  = array_values(array_unique(array_column($productLines, 'id')));
        $live = Product::visible()->with('variants')->whereIn('id', $ids)->get()->keyBy('id');
        $dirty = count($live) !== count($ids);

        if ($dirty) {
            $productLines = array_filter($productLines, fn ($line) => $live->has($line['id']));
        }

        // The session only remembers WHICH product/option was added. The price is
        // re-read from the database on every call, so an admin price change reaches
        // carts that were filled earlier and the amount charged is never a stale copy.
        // An offer line keeps the agreed price only while that offer is still the buyer's to buy; otherwise it leaves the cart.
        $offerIds = array_filter(array_column($productLines, 'offer_id'));
        $offers = $offerIds ? \App\Models\Offer::whereIn('id', $offerIds)->get()->keyBy('id') : collect();
        // Volume pricing counts every colour/size line of the same product together, as eBay does.
        $qtyByProduct = [];
        foreach ($productLines as $line) {
            if (empty($line['offer_id'])) {
                $qtyByProduct[$line['id']] = ($qtyByProduct[$line['id']] ?? 0) + (int) $line['qty'];
            }
        }
        foreach ($productLines as $key => $line) {
            if (! empty($line['offer_id'])) {
                $offer = $offers[$line['offer_id']] ?? null;
                if (! $offer?->canBuy(auth()->user()) || $offer->product_id !== $line['id']) {
                    unset($productLines[$key]);
                    $dirty = true;
                    continue;
                }
                $productLines[$key]['price'] = $offer->agreedPrice();
                $productLines[$key]['qty'] = $offer->qty;
                continue;
            }
            $fresh = $live[$line['id']]->effectivePriceFor($line['color'] ?? null, $line['size'] ?? null);
            if ($pct = $live[$line['id']]->volumePercent($qtyByProduct[$line['id']] ?? 0)) {
                $fresh = round($fresh * (1 - $pct / 100), 2);
            }
            if (round((float) $line['price'], 2) !== round($fresh, 2)) {
                $productLines[$key]['price'] = $fresh;
                $dirty = true;
            }
        }

        // A bundle stays in the cart only while every component is active and in stock,
        // and always at the price stored on the bundle, never a copy from the session.
        $bundles = $bundleLines
            ? Bundle::live()->with('items.product.category', 'items.product.variants', 'items.variant')
                ->whereIn('id', array_column($bundleLines, 'bundle_id'))->get()->keyBy('id')
            : collect();
        foreach ($bundleLines as $key => $line) {
            $bundle = $bundles->get($line['bundle_id']);
            if (! $bundle || $bundle->availableQty() < 1) {
                unset($bundleLines[$key]);
                $dirty = true;
                continue;
            }
            if (round((float) $line['price'], 2) !== round((float) $bundle->price, 2)) {
                $bundleLines[$key]['price'] = (float) $bundle->price;
                $dirty = true;
            }
        }

        $cart = $productLines + $bundleLines;

        if ($dirty) {
            session([$this->sessionKey => $cart]);
        }

        return $cart;
    }

    /** What a cart page prints for a line: it identifies the line without showing the product's row number. */
    public static function ref(string $key): string
    {
        return substr(hash_hmac('sha256', $key, (string) config('app.key')), 0, 24);
    }

    /** The real line key for what a form sent: a ref from the page, or (older callers) the key itself. */
    public function resolveKey(string $given): string
    {
        $cart = session('cart', []);
        if (isset($cart[$given])) {
            return $given;
        }

        return collect(array_keys($cart))->first(fn ($k) => hash_equals(self::ref((string) $k), $given)) ?? $given;
    }

    public function getQty(int $productId, ?string $color, ?string $size): int
    {
        $key  = $this->makeKey($productId, $color, $size);
        $cart = $this->items();
        return $cart[$key]['qty'] ?? 0;
    }

    public function add(Product $product, int $qty = 1, ?string $color = null, ?string $size = null, ?string $personalization = null, ?int $listId = null): void
    {
        $cart = $this->items();
        // Each different personalization is its own line (two mugs, two names).
        $key  = $this->makeKey($product->id, $color, $size) . ($personalization !== null ? '|p' . substr(sha1($personalization), 0, 10) : '');

        if (isset($cart[$key])) {
            $cart[$key]['qty'] += $qty;
        } else {
            // Price the exact colour/size chosen — variant price when one exists,
            // else the product's base price (Product::effectivePriceFor). The SKU
            // of the resolved variant is snapshotted for the order later.
            $variant = $product->variantFor('size', $size) ?? $product->variantFor('color', $color);

            $cart[$key] = [
                'key'   => $key,
                'id'    => $product->id,
                'name'  => $product->name,
                'slug'  => $product->slug,
                'price' => $product->effectivePriceFor($color, $size),
                'sku'   => $variant?->sku ?? $product->sku,
                'image' => $product->image,
                'qty'   => $qty,
                'color' => $color,
                'size'  => $size,
            ] + ($personalization !== null ? ['personalization' => $personalization] : []);
        }
        if ($listId) {
            $cart[$key]['list_id'] = $listId;
        }

        session([$this->sessionKey => $cart]);
    }

    /** One line at the price and quantity agreed in an accepted Best Offer. */
    public function addOffer(\App\Models\Offer $offer): void
    {
        $cart = $this->items();
        $product = $offer->product;
        $key = $this->makeKey($product->id, null, null) . '|offer' . $offer->id;
        $cart[$key] = [
            'key' => $key, 'id' => $product->id, 'name' => $product->name, 'slug' => $product->slug,
            'price' => $offer->agreedPrice(), 'sku' => $product->sku, 'image' => $product->image,
            'qty' => $offer->qty, 'color' => null, 'size' => null, 'offer_id' => $offer->id,
        ];
        session([$this->sessionKey => $cart]);
    }

    /**
     * Add a whole set as one cart line, priced from the bundle row.
     *
     * With $swap (the default) the set REPLACES the loose items it contains: if the shopper
     * already holds the throw and then takes "Cozy Night In", the throw moves into the set
     * instead of being bought twice. Only the quantity the set covers is taken out.
     *
     * @return string[] names of the products that were swapped into the set
     */
    public function addBundle(Bundle $bundle, int $qty = 1, bool $swap = true): array
    {
        $cart    = $this->items();
        $key     = 'bundle|' . $bundle->id;
        $swapped = [];

        if ($swap) {
            $bundle->loadMissing('items.product', 'items.variant');
            foreach ($bundle->items as $item) {
                $need = $item->qty * $qty;
                foreach ($cart as $lineKey => $line) {
                    if ($need <= 0) {
                        break;
                    }
                    if (! empty($line['bundle_id']) || (int) ($line['id'] ?? 0) !== (int) $item->product_id) {
                        continue;
                    }

                    $match = $item->variant
                        ? strtolower(trim((string) ($item->variant->type === 'color' ? ($line['color'] ?? '') : ($line['size'] ?? '')))) === strtolower(trim($item->variant->value))
                        : (empty($line['color']) && empty($line['size']));
                    if (! $match) {
                        continue;
                    }

                    $take = min($need, (int) $line['qty']);
                    $need -= $take;
                    $cart[$lineKey]['qty'] -= $take;
                    if ($cart[$lineKey]['qty'] <= 0) {
                        unset($cart[$lineKey]);
                    }
                    $swapped[] = $item->product->name;
                }
            }
        }

        if (isset($cart[$key])) {
            $cart[$key]['qty'] += $qty;
        } else {
            $cart[$key] = [
                'key' => $key, 'id' => null, 'bundle_id' => $bundle->id, 'name' => $bundle->name, 'slug' => null,
                'price' => (float) $bundle->price, 'sku' => null, 'image' => $bundle->image(),
                'qty' => $qty, 'color' => null, 'size' => null,
            ];
        }

        session([$this->sessionKey => $cart]);

        return array_values(array_unique($swapped));
    }

    public function update(string $cartKey, int $qty): void
    {
        $cart = $this->items();

        if (isset($cart[$cartKey])) {
            if ($qty > 0 && ! empty($cart[$cartKey]['offer_id'])) {
                return; // the quantity was agreed in the offer
            }
            if ($qty <= 0) {
                unset($cart[$cartKey]);
            } else {
                $cart[$cartKey]['qty'] = $qty;
            }
            session([$this->sessionKey => $cart]);
        }
    }

    public function remove(string $cartKey): void
    {
        $cart = $this->items();
        unset($cart[$cartKey]);
        session([$this->sessionKey => $cart]);
    }

    public function clear(): void
    {
        session()->forget([$this->sessionKey, CouponService::SESSION]);
    }

    /**
     * Seller shipping per cart line. A seller's free-shipping threshold (on their own items) makes all their lines free.
     * @return array<string, float> cart key => shipping
     */
    public function lineShipping(?array $items = null): array
    {
        $items ??= $this->items();
        $lines = array_filter($items, fn ($l) => empty($l['bundle_id']) && ! empty($l['id']));
        if (! $lines) {
            return [];
        }
        $products = Product::with('seller:id,free_shipping_over,pickup_city')->whereIn('id', array_column($lines, 'id'))->get()->keyBy('id');
        $sellerSubtotal = [];
        foreach ($lines as $l) {
            $sid = $products[$l['id']]?->seller_id ?? 0;
            $sellerSubtotal[$sid] = ($sellerSubtotal[$sid] ?? 0) + $l['price'] * $l['qty'];
        }

        $out = [];
        foreach ($lines as $key => $l) {
            $p = $products[$l['id']] ?? null;
            $over = $p?->seller?->free_shipping_over;
            [$service, $assembly] = $p ? self::delivery($p, $l) : ['standard', false];
            $base = ! $p || $service === 'pickup' || ($over !== null && (float) $over > 0 && $sellerSubtotal[$p->seller_id] + 0.00001 >= (float) $over) ? 0.0 : $p->shippingFor((int) $l['qty']);
            // Delivery services are never covered by free shipping: they are work the seller pays someone to do.
            $out[$key] = round($base + ($service === 'white_glove' ? (float) $p->white_glove_fee * $l['qty'] : 0) + ($assembly ? (float) $p->assembly_fee * $l['qty'] : 0), 2);
        }

        return $out;
    }

    /**
     * The delivery a line actually gets: what the buyer chose, if the listing still offers it.
     * Returns [standard|white_glove|pickup, assembly?].
     */
    public static function delivery(Product $p, array $line): array
    {
        $service = $line['service'] ?? 'standard';
        $service = match ($service) {
            'white_glove' => $p->white_glove_fee !== null ? 'white_glove' : 'standard',
            'pickup' => $p->local_pickup ? 'pickup' : 'standard',
            default => 'standard',
        };

        return [$service, ! empty($line['assembly']) && $p->assembly_fee !== null && $service !== 'pickup'];
    }

    /** Words for the order: "White-glove delivery + assembly", "Local pickup in Austin", or null for plain shipping. */
    public static function deliveryLabel(Product $p, array $line): ?string
    {
        [$service, $assembly] = self::delivery($p, $line);
        $label = ['white_glove' => 'White-glove delivery', 'pickup' => 'Local pickup' . ($p->seller?->pickup_city ? ' in ' . $p->seller->pickup_city : ''), 'standard' => null][$service];

        return $assembly ? ($label ? $label . ' + assembly' : 'Assembly') : $label;
    }

    public function setDelivery(string $key, string $service, bool $assembly): void
    {
        $cart = $this->items();
        if (! isset($cart[$key])) {
            return;
        }
        $cart[$key]['service'] = in_array($service, ['standard', 'white_glove', 'pickup'], true) ? $service : 'standard';
        $cart[$key]['assembly'] = $assembly;
        session([$this->sessionKey => $cart]);
    }

    public function sellerShipping(): float
    {
        return round(array_sum($this->lineShipping()), 2);
    }

    public function total(): float
    {
        return array_reduce($this->items(), fn($carry, $item) => $carry + ($item['price'] * $item['qty']), 0.0);
    }

    public function count(): int
    {
        return array_reduce($this->items(), fn($carry, $item) => $carry + $item['qty'], 0);
    }

    private function makeKey(int $productId, ?string $color, ?string $size): string
    {
        return $productId . '|' . ($color ?? '') . '|' . ($size ?? '');
    }

    /** Product id => the store that sells it, for grouping cart lines. House products show as "Peyton Ghalib". */
    public function sellerNames(array $items): array
    {
        $ids = collect($items)->pluck('id')->filter()->unique();

        return Product::with('seller:id,store_name')->whereIn('id', $ids)->get()
            ->mapWithKeys(fn ($p) => [$p->id => $p->seller?->store_name ?? 'Peyton Ghalib'])->all();
    }
}
