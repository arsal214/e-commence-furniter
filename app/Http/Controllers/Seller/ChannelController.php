<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\ChannelConnection;
use App\Services\Channels\AmazonChannel;
use App\Services\Channels\ChannelSync;
use App\Services\Channels\EbayChannel;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Seller Center › Channels: link eBay / Amazon, import listings, keep stock in sync. Owner only (not in SellerMember::ACCESS). */
class ChannelController extends Controller
{
    public function index(Request $request)
    {
        $seller = $request->user()->seller;

        return view('seller.center.channels', ['seller' => $seller, 'connections' => $seller->channelConnections()->withCount('listings')->get()->keyBy('channel'),
            'enabled' => ['ebay' => EbayChannel::enabled(), 'amazon' => AmazonChannel::enabled()], 'leaves' => app(ProductImportController::class)->leaves()]);
    }

    public function connect(Request $request, string $channel)
    {
        $driver = $this->driver($channel);
        $state = Str::random(40);
        session(['channel_oauth' => ['channel' => $channel, 'state' => $state]]);

        return redirect()->away($driver->authorizeUrl($state));
    }

    public function callback(Request $request, string $channel)
    {
        $driver = $this->driver($channel);
        $expected = session()->pull('channel_oauth');
        if (! $expected || $expected['channel'] !== $channel || ! hash_equals($expected['state'], (string) $request->query('state'))) {
            return redirect()->route('seller.channels')->with('error', 'That sign-in link expired. Click Connect again.');
        }
        if ($request->filled('error')) {
            return redirect()->route('seller.channels')->with('error', 'The connection was cancelled.');
        }
        try {
            $driver->connect($request->user()->seller, $request->query());
        } catch (\Throwable $e) {
            return redirect()->route('seller.channels')->with('error', $e->getMessage());
        }

        return redirect()->route('seller.channels')->with('status', ucfirst($channel === 'ebay' ? 'eBay' : 'Amazon') . ' is connected. Pick a category for imported listings, then import.');
    }

    public function update(Request $request, ChannelConnection $connection)
    {
        $this->own($request, $connection);
        $leafIds = app(ProductImportController::class)->leaves()->pluck('id')->all();
        $data = $request->validate(['default_category_id' => ['nullable', Rule::in($leafIds)], 'sync_stock' => ['nullable', 'boolean']]);
        $connection->update(['default_category_id' => $data['default_category_id'] ?? null, 'sync_stock' => $request->boolean('sync_stock')]);

        return back()->with('status', 'Saved.');
    }

    public function import(Request $request, ChannelConnection $connection, ChannelSync $sync)
    {
        $this->own($request, $connection);
        if (! $connection->default_category_id) {
            return back()->with('error', 'Choose the category for imported listings first.');
        }
        if ($connection->pending_report) {
            return back()->with('status', 'The import is already being prepared.');
        }
        try {
            $sync->startImport($connection);
        } catch (\Throwable $e) {
            $connection->update(['last_error' => mb_substr($e->getMessage(), 0, 500)]);

            return back()->with('error', $e->getMessage());
        }

        return back()->with('status', 'Import started. Your listings appear in Products over the next 10-20 minutes: ones with photos go to review, the rest are drafts for you to finish.');
    }

    public function destroy(Request $request, ChannelConnection $connection)
    {
        $this->own($request, $connection);
        $connection->delete(); // imported products stay in the store; only the link and sync stop

        return back()->with('status', 'Disconnected. Your imported products stay in your store; stock no longer syncs.');
    }

    protected function driver(string $channel): EbayChannel|AmazonChannel
    {
        $driver = match ($channel) { 'ebay' => app(EbayChannel::class), 'amazon' => app(AmazonChannel::class), default => abort(404) };
        abort_unless($driver::enabled(), 404);

        return $driver;
    }

    protected function own(Request $request, ChannelConnection $c): void
    {
        abort_unless($c->seller_id === $request->user()->seller->id, 404);
    }
}
