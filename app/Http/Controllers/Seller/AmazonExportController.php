<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\ChannelConnection;
use App\Models\ChannelListing;
use App\Models\Product;
use App\Services\Channels\AmazonChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Puts one of the seller's live products on Amazon as their offer on a matching Amazon product (ASIN).
 * Creating a brand-new Amazon catalog product is not supported here. Owner only.
 */
class AmazonExportController extends Controller
{
    public function form(Request $request, int $product, AmazonChannel $amazon)
    {
        [$c, $p] = $this->load($request, $product);
        $data = $request->validate(['q' => ['nullable', 'string', 'max:200'], 'upc' => ['nullable', 'regex:/^\d{12,13}$/']], ['upc.regex' => 'A UPC has 12 digits, an EAN 13.']);
        $q = trim((string) ($data['q'] ?? $p->name));
        $results = [];
        $error = null;
        if (! $this->missing($p, $c)) {
            try {
                $results = $amazon->searchCatalog($c, $q, (string) ($data['upc'] ?? ''));
            } catch (\Throwable $e) {
                $error = $e->getMessage();
            }
        }

        return view('seller.center.amazon-list', ['seller' => $c->seller, 'p' => $p, 'q' => $q, 'upc' => $data['upc'] ?? '', 'results' => $results, 'error' => $error, 'missing' => $this->missing($p, $c)]);
    }

    public function store(Request $request, int $product, AmazonChannel $amazon)
    {
        [$c, $p] = $this->load($request, $product);
        if ($missing = $this->missing($p, $c)) {
            return back()->with('error', $missing);
        }
        $data = $request->validate(['asin' => ['required', 'regex:/^[A-Z0-9]{10}$/'], 'price' => ['required', 'numeric', 'min:0.99', 'max:100000'], 'confirm' => ['accepted']],
            ['asin.required' => 'Choose the matching Amazon product.', 'confirm.accepted' => 'Confirm that your item is exactly this Amazon product.']);
        $condition = AmazonChannel::CONDITIONS[$p->condition ?? 'new'];

        try {
            $item = $amazon->catalogItem($c, $data['asin']); // read again on the server: never trust the product type from the page
            if (! $item) {
                return back()->with('error', 'That Amazon product was not found.');
            }
            if ($why = $amazon->restrictions($c, $item['asin'], $condition)) {
                return back()->with('error', 'Amazon needs approval before you can sell this: ' . $why[0]);
            }
            // Our own SKU, so it can never replace one of the seller's existing Amazon listings.
            $sku = 'PG-' . Str::upper(Str::substr(str_replace('-', '', (string) ($p->uuid ?: Str::uuid())), 0, 12));
            $amazon->addOffer($c, $sku, $item, $condition, (float) $data['price'], (int) $p->stock);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
        ChannelListing::create(['channel_connection_id' => $c->id, 'product_id' => $p->id, 'external_id' => $sku, 'last_qty' => (int) $p->stock, 'exported' => true]);

        return redirect()->route('seller.products.index')->with('status', "\"{$p->name}\" was sent to Amazon (SKU {$sku}). Amazon usually shows it within 15 minutes; stock stays in sync.");
    }

    public function end(Request $request, int $product, AmazonChannel $amazon)
    {
        $c = $this->connection($request);
        $link = $c->listings()->where('product_id', $product)->where('exported', true)->firstOrFail();
        try {
            $amazon->endListing($c, $link->external_id);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $link->delete();

        return back()->with('status', 'Removed from Amazon. It stays for sale here.');
    }

    protected function missing(Product $p, ChannelConnection $c): ?string
    {
        return match (true) {
            ! $p->is_active || $p->moderation_status !== 'approved' => 'Only live, approved listings can be put on Amazon.',
            $p->isAuction() => 'Auctions cannot be put on Amazon.',
            $p->variants->isNotEmpty() => 'Listings with colours or sizes cannot be put on Amazon yet.',
            ! isset(AmazonChannel::CONDITIONS[$p->condition ?? 'new']) => 'Amazon does not allow "for parts" items.',
            (int) $p->stock < 1 => 'Add stock first.',
            $c->listings()->where('product_id', $p->id)->exists() => 'This product is already linked to Amazon.',
            default => null,
        };
    }

    protected function connection(Request $request): ChannelConnection
    {
        abort_unless(AmazonChannel::enabled(), 404);

        return $request->user()->seller->channelConnections()->with('seller')->where('channel', 'amazon')->firstOrFail();
    }

    /** @return array{0: ChannelConnection, 1: Product} */
    protected function load(Request $request, int $product): array
    {
        $c = $this->connection($request);

        return [$c, $c->seller->products()->with('variants')->findOrFail($product)];
    }
}
