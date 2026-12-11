<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\ChannelConnection;
use App\Models\ChannelListing;
use App\Models\Product;
use App\Services\Channels\EbayChannel;
use Illuminate\Http\Request;

/** Lists one of the seller's live products on their eBay account; stock then stays in sync (ChannelSync). Owner only. */
class EbayExportController extends Controller
{
    public function form(Request $request, int $product, EbayChannel $ebay)
    {
        [$c, $p] = $this->load($request, $product);
        $categories = $policies = [];
        $error = null;
        try {
            $categories = $ebay->suggestedCategories($c, $p->name);
            $policies = $ebay->policies($c);
        } catch (\Throwable $e) {
            $error = $e->getMessage();
        }

        return view('seller.center.ebay-list', ['seller' => $c->seller, 'p' => $p, 'categories' => $categories, 'policies' => $policies, 'error' => $error,
            'missing' => $this->missing($p, $c)]);
    }

    public function store(Request $request, int $product, EbayChannel $ebay)
    {
        [$c, $p] = $this->load($request, $product);
        if ($missing = $this->missing($p, $c)) {
            return back()->with('error', $missing);
        }
        $data = $request->validate([
            'title' => ['required', 'string', 'min:3', 'max:80'],
            'category_id' => ['required', 'regex:/^\d{1,10}$/'],
            'price' => ['required', 'numeric', 'min:0.99', 'max:100000'],
            'payment_policy' => ['required', 'regex:/^\d{1,20}$/'], 'return_policy' => ['required', 'regex:/^\d{1,20}$/'], 'shipping_policy' => ['required', 'regex:/^\d{1,20}$/'],
        ], ['category_id.required' => 'Choose an eBay category.', '*.regex' => 'Choose from the list.', 'payment_policy.required' => 'Choose a payment policy.',
            'return_policy.required' => 'Choose a return policy.', 'shipping_policy.required' => 'Choose a shipping policy.']);

        $seller = $c->seller;
        $specifics = collect($p->specifications ?? [])->filter(fn ($s) => filled($s['label'] ?? null) && filled($s['value'] ?? null))
            ->mapWithKeys(fn ($s) => [$s['label'] => $s['value']])->except(['Condition', 'Return policy', 'Shipping'])->all();
        if ($p->brand) {
            $specifics = ['Brand' => $p->brand] + $specifics;
        }
        $images = collect([$p->image])->merge($p->productImages->where('type', 'image')->pluck('image'))->filter()
            ->map(fn ($path) => url(Product::imageUrl($path)))->values()->all();

        try {
            $itemId = $ebay->addListing($c, [
                'title' => $data['title'], 'category_id' => $data['category_id'], 'price' => (float) $data['price'], 'qty' => (int) $p->stock,
                'condition_id' => EbayChannel::CONDITION_IDS[$p->condition ?? 'new'] ?? 1000, 'sku' => $p->sku,
                'description_html' => nl2br(e($p->description ?: $p->name)), 'images' => $images, 'specifics' => $specifics,
                'location' => trim($seller->city . ', ' . $seller->state, ', '), 'zip' => $seller->zip, 'handling_days' => max(1, min(30, (int) ($seller->handling_days ?: 1))),
                'payment_policy' => $data['payment_policy'], 'return_policy' => $data['return_policy'], 'shipping_policy' => $data['shipping_policy'],
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        ChannelListing::create(['channel_connection_id' => $c->id, 'product_id' => $p->id, 'external_id' => $itemId, 'last_qty' => (int) $p->stock, 'exported' => true]);

        return redirect()->route('seller.products.index')->with('status', "\"{$p->name}\" is live on eBay (item {$itemId}). Stock stays in sync.");
    }

    public function end(Request $request, int $product, EbayChannel $ebay)
    {
        $c = $this->connection($request);
        $link = $c->listings()->where('product_id', $product)->firstOrFail();
        try {
            $ebay->endListing($c, $link->external_id);
        } catch (\Throwable $e) {
            // Already ended on eBay is fine: we just stop syncing it.
            if (! str_contains(strtolower($e->getMessage()), 'already')) {
                return back()->with('error', $e->getMessage());
            }
        }
        $link->delete();

        return back()->with('status', 'Ended on eBay. It stays for sale here.');
    }

    /** Why this product cannot be listed yet, or null. */
    protected function missing(Product $p, ChannelConnection $c): ?string
    {
        return match (true) {
            ! $p->is_active || $p->moderation_status !== 'approved' => 'Only live, approved listings can be put on eBay.',
            $p->isAuction() => 'Auctions cannot be copied to eBay.',
            $p->variants->isNotEmpty() => 'Listings with colours or sizes cannot be put on eBay yet.',
            (int) $p->stock < 1 => 'Add stock first.',
            ! $p->image => 'Add a photo first.',
            ! $c->seller->zip => 'Add your business address (ZIP) in Settings first: eBay shows it as the item location.',
            $c->listings()->where('product_id', $p->id)->exists() => 'This product is already on eBay.',
            default => null,
        };
    }

    protected function connection(Request $request): ChannelConnection
    {
        abort_unless(EbayChannel::enabled(), 404);

        return $request->user()->seller->channelConnections()->with('seller')->where('channel', 'ebay')->firstOrFail();
    }

    /** @return array{0: ChannelConnection, 1: Product} */
    protected function load(Request $request, int $product): array
    {
        $c = $this->connection($request);

        return [$c, $c->seller->products()->with('variants', 'productImages')->findOrFail($product)];
    }
}
