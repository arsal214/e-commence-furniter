<?php

namespace App\Support;

use App\Models\Dispute;
use App\Support\DisputeLabels;
use App\Models\OrderItem;
use App\Models\Payout;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Data for the Seller Center pages (resources/views/seller/dc), in the shapes the design uses. */
class SellerViews
{
    private const TITLES = ['seller.dashboard' => 'Dashboard', 'seller.products.index' => 'Products', 'seller.products.create' => 'Add a product', 'seller.products.edit' => 'Edit product',
        'seller.orders' => 'Orders', 'seller.payouts' => 'Payouts', 'seller.levels' => 'Levels', 'seller.billing' => 'Fees & taxes',
        'seller.messages' => 'Messages', 'seller.help' => 'Help & guides', 'seller.marketing' => 'Marketing', 'seller.performance' => 'Performance', 'seller.storefront' => 'Storefront', 'seller.settings' => 'Settings',
        'seller.offers' => 'Offers', 'seller.questions' => 'Questions from buyers', 'seller.policies' => 'Shipping & return policies', 'seller.products.import' => 'Bulk upload', 'seller.orders.label' => 'Shipping label', 'seller.team' => 'Team', 'seller.channels' => 'eBay & Amazon'];

    private static function money(float|string|null $n): string
    {
        return '$' . number_format((float) $n, 2);
    }

    /** The frame: sidebar, top bar and banners. */
    public static function shell(Seller $seller, Request $request): array
    {
        $route = $request->route()?->getName() ?? 'seller.dashboard';
        $toShip = Shipment::where('seller_id', $seller->id)->where('status', 'pending')->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->count();
        $items = [['dashboard', 'Dashboard', '/seller', 'seller.dashboard'], ['products', 'Products', '/seller/products', 'seller.products.*'], ['orders', 'Orders', '/seller/orders', 'seller.orders*'], ['offers', 'Offers', '/seller/offers', 'seller.offers*'], ['questions', 'Questions', '/seller/questions', 'seller.questions*'],
            ['payouts', 'Payouts', '/seller/payouts', 'seller.payouts*'], ['levels', 'Levels', '/seller/levels', 'seller.levels'], ['billing', 'Fees & taxes', '/seller/billing', 'seller.billing*'],
            ['messages', 'Messages', '/seller/messages', 'seller.messages*'], ['marketing', 'Marketing', '/seller/marketing', 'seller.marketing*'], ['performance', 'Performance', '/seller/performance', 'seller.performance'],
            ['storefront', 'Storefront', '/seller/storefront', 'seller.storefront*'], ['policies', 'Policies', '/seller/policies', 'seller.policies*'], ['settings', 'Settings', '/seller/settings', 'seller.settings*'],
            ['channels', 'eBay & Amazon', '/seller/channels', 'seller.channels*'], ['team', 'Team', '/seller/team', 'seller.team*'], ['help', 'Help & guides', '/seller/help', 'seller.help']];
        // Staff only see what their role opens.
        if ($member = $request->attributes->get('sellerMember')) {
            $items = array_values(array_filter($items, fn ($i) => $member->allows(rtrim(str_replace('*', '', $i[3]), '.') ?: $i[3])));
        }
        $icons = ['dashboard' => 'view-dashboard-outline', 'products' => 'package-variant-closed', 'orders' => 'clipboard-list-outline', 'payouts' => 'bank-transfer', 'levels' => 'medal-outline', 'billing' => 'receipt-text-outline',
            'messages' => 'message-text-outline', 'marketing' => 'bullhorn-outline', 'performance' => 'chart-line', 'storefront' => 'storefront-outline', 'settings' => 'cog-outline', 'offers' => 'tag-multiple-outline', 'questions' => 'comment-question-outline', 'policies' => 'truck-check-outline', 'team' => 'account-group-outline', 'channels' => 'sync', 'help' => 'help-circle-outline'];
        $unread = app(\App\Services\MessageService::class)->unreadForSeller($seller);
        $openOffers = $seller->offers()->where('status', 'pending')->where('expires_at', '>', now())->count();
        $openQs = \App\Models\ProductQuestion::whereNull('answered_at')->where('is_hidden', false)->whereHas('product', fn ($p) => $p->where('seller_id', $seller->id))->count();
        $nav = collect($items)->map(function ($i) use ($request, $toShip, $unread, $icons, $openOffers, $openQs) {
            $on = $request->routeIs($i[3]);
            $badge = $i[0] === 'orders' && $toShip ? (string) $toShip : ($i[0] === 'messages' && $unread ? (string) $unread : ($i[0] === 'offers' && $openOffers ? (string) $openOffers : ($i[0] === 'questions' && $openQs ? (string) $openQs : '')));

            return ['label' => $i[1], 'icon' => $icons[$i[0]], 'on' => $on, 'href' => $i[2], 'bg' => $on ? '#1F2937' : 'transparent', 'fg' => $on ? '#FFFFFF' : '#D1D5DB', 'fw' => $on ? '700' : '500', 'badge' => $badge, 'hasBadge' => $badge !== ''];
        })->all();

        return [
            'nav' => $nav, 'pageTitle' => self::TITLES[$route] ?? 'Seller Center', 'storeName' => $seller->store_name, 'storeUrl' => $seller->isLive() ? $seller->url() : url('/'),
            'initials' => mb_strtoupper(collect(explode(' ', trim($seller->store_name ?: $seller->owner_name ?: 'S')))->take(2)->map(fn ($w) => mb_substr($w, 0, 1))->implode('')),
            'isDesk' => true, 'isMobile' => false, 'pending' => $seller->status === 'in_review',
            'vacation' => $seller->onVacation(), 'vacMsg' => $seller->vacation_message ?: 'This store is away right now.', 'menu' => false, 'hasToast' => false, 'toast' => '',
        ];
    }

    public static function dashboard(Seller $seller): array
    {
        $paidItems = fn () => OrderItem::where('order_items.seller_id', $seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'));
        $since = fn (int $days, int $to = 0) => fn ($o) => $o->where('created_at', '>=', now()->subDays($days))->where('created_at', $to === 0 ? '<=' : '<', now()->subDays($to));
        $sales30 = (float) $paidItems()->whereHas('order', $since(30))->sum('total');
        $salesPrev = (float) $paidItems()->whereHas('order', $since(60, 30))->sum('total');
        $change = $salesPrev > 0 ? round(($sales30 - $salesPrev) / $salesPrev * 100) : null;
        $orders30 = Shipment::where('seller_id', $seller->id)->where('created_at', '>=', now()->subDays(30))->count();
        $waiting = Shipment::where('seller_id', $seller->id)->where('status', 'pending')->count();
        $next = self::nextPayout($seller);
        $live = $seller->products()->where('is_active', true)->where('moderation_status', 'approved')->count();
        $review = $seller->products()->whereIn('moderation_status', ['pending', 'flagged'])->count();

        // One bar per day for 30 days, tallest = best day.
        $perDay = $paidItems()->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.created_at', '>=', now()->subDays(29)->startOfDay())
            ->get(['order_items.total', 'orders.created_at'])->groupBy(fn ($r) => Carbon::parse($r->created_at)->toDateString())->map(fn ($g) => (float) $g->sum('total'));
        $days = collect(range(29, 0))->map(fn ($d) => $perDay[now()->subDays($d)->toDateString()] ?? 0.0);
        $max = max(1.0, (float) $days->max());
        $bars = $days->map(fn ($v, $i) => ['h' => max(3, round($v / $max * 100)) . '%', 'bg' => $i === 29 ? '#C2410C' : '#FDBA74'])->values()->all();

        $lv = self::levelBlock($seller);
        $hasProducts = $seller->products()->exists();
        $list = [['Verify your email', true, '/seller'], ['Submit business & owner documents', $seller->onboarding_step === 'done', '/seller'],
            ['Add your US bank account', (bool) $seller->stripe_account_id, '/seller/payouts'], ['Add your first product', $hasProducts, '/seller/products/create'], ['Get approved by our team', $seller->status === 'approved', '/seller']];
        $done = collect($list)->where(1, true)->count();

        return [
            'kpis' => [
                ['h' => 'Sales · last 30 days', 'v' => self::money($sales30), 's' => $change === null ? 'First sales will show here' : ($change >= 0 ? '+' : '') . $change . '% vs previous 30 days', 'c' => ($change ?? 0) >= 0 ? '#15803D' : '#B91C1C'],
                ['h' => 'Orders · last 30 days', 'v' => (string) $orders30, 's' => "{$waiting} waiting to ship", 'c' => '#9A3412'],
                ['h' => 'Next payout', 'v' => self::money($next['amount']), 's' => $next['when'], 'c' => '#4B5563'],
                ['h' => 'Live products', 'v' => (string) $live, 's' => "{$review} in review", 'c' => '#4B5563'],
            ],
            'bars' => $bars, 'barLabels' => [now()->subDays(29)->format('M j'), now()->subDays(15)->format('M j')], 'lv' => $lv,
            'checklist' => collect($list)->map(fn ($c) => ['t' => $c[0], 'href' => $c[2], 'done' => $c[1], 'todo' => ! $c[1], 'mark' => $c[1] ? '✓' : '', 'bg' => $c[1] ? '#15803D' : '#FFFFFF',
                'bd' => $c[1] ? '#15803D' : '#D1D5DB', 'fg' => $c[1] ? '#6B7280' : '#111827', 'deco' => $c[1] ? 'line-through' : 'none'])->all(),
            'checkDone' => "{$done} of " . count($list), 'checkPct' => round($done / count($list) * 100) . '%',
            'lowStock' => $seller->products()->where('is_active', true)->where('stock', '<=', 5)->orderBy('stock')->limit(5)->get()->map(fn (Product $p) => ['name' => $p->name, 'left' => $p->stock == 0 ? 'Out of stock' : $p->stock . ' left'])->all(),
            'toShip' => Shipment::with('order')->where('seller_id', $seller->id)->where('status', 'pending')->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->oldest()->limit(3)->get()->map(fn (Shipment $s) => self::orderLine($s) + ['no' => $s->order->tracking_number])->all(),
        ];
    }

    /** Unpaid delivered parcels split into money still held and money ready for the next payout. */
    public static function unpaid(Seller $seller): array
    {
        $claimed = Dispute::where('seller_id', $seller->id)->where('status', 'open')->pluck('order_id')->merge(\App\Models\RiskCase::heldOrderIds())->all();

        return Shipment::with('order')->where('seller_id', $seller->id)->where('status', 'delivered')->whereNull('payout_id')->orderBy('release_at')->get()
            ->partition(fn ($s) => in_array($s->order_id, $claimed) || $s->release_at?->isFuture())->all();
    }

    /** @return array{amount: float, when: string} */
    private static function nextPayout(Seller $seller): array
    {
        [, $ready] = self::unpaid($seller);
        $amount = (float) $ready->sum('net');
        $last4 = app(\App\Services\SellerBilling::class)->bankLast4($seller);
        $to = $last4 === '' ? 'add your bank to get paid' : rtrim('to your bank ' . ($last4 ? "••{$last4}" : ''));

        return ['amount' => $amount, 'when' => $amount > 0 ? $seller->payoutDate(now())->format('D, M j') . ' ' . $to : 'Nothing ready yet' . ($last4 === '' ? ' · ' : ' ') . $to];
    }

    private static function levelBlock(Seller $seller): array
    {
        $sales = (float) $seller->delivered_sales;
        $levels = collect(Seller::LEVELS)->sortBy('min');
        $current = Seller::LEVELS[$seller->level];
        $nextKey = $levels->search(fn ($l) => $l['min'] > $sales);
        $next = $nextKey ? $levels[$nextKey] : null;
        $hold = Seller::HOLD_DAYS . ' days after delivery';

        return [
            'name' => ucfirst($seller->level) . ' Seller', 'next' => $next ? ucfirst($nextKey) . ' Seller' : '', 'have' => self::money($sales), 'hold' => $hold,
            'goal' => $next ? '$' . number_format($next['min']) : '$' . number_format($current['min']),
            'need' => $next ? '$' . number_format($next['min'] - $sales, 0) : '$0',
            'pct' => $next ? min(100, round(($sales - $current['min']) / max(1, $next['min'] - $current['min']) * 100)) . '%' : '100%',
            'line' => $next ? '$' . number_format($next['min'] - $sales, 0) . ' more in sales to reach ' . ucfirst($nextKey) . ' Seller' : 'You are at the top level',
        ];
    }

    private static function orderLine(Shipment $s, $claims = null): array
    {
        $lines = $s->lines()->with('product')->get();
        $first = $lines->first();
        $more = $lines->count() - 1;
        $o = $s->order;
        $claim = $claims ? $claims->get($o->id) : Dispute::where('order_id', $o->id)->where('seller_id', $s->seller_id)->where('status', 'open')->latest('id')->first();

        // What a seller needs to pack and ship: who, where, what. The buyer's email is deliberately not here.
        return ['items' => ($first ? $first->name . ' × ' . $first->qty : 'Order') . ($more > 0 ? " +{$more} more" : ''), 'buyer' => $o->name, 'city' => trim("{$o->address}, {$o->city}, {$o->state} {$o->zip}", ', '),
            'phone' => (string) $o->phone, 'addrLines' => array_values(array_filter([$o->address, $o->address2, trim("{$o->city}, {$o->state} {$o->zip}", ', ')])),
            'note' => trim((string) $o->notes), 'gift' => $o->is_gift ? ['message' => (string) $o->gift_message] : null, 'paid' => $o->payment_status === 'paid',
            'refund' => ['can' => $o->payment_status === 'paid' && $s->status !== 'refunded', 'amount' => self::money((float) $s->gross - (float) $s->refunded_amount), 'url' => route('seller.orders.refund', $s), 'declineUrl' => route('seller.orders.refund.decline', $s),
                'partialUrl' => route('seller.orders.refund.partial', $s), 'left' => round((float) $s->gross - (float) $s->refunded_amount, 2), 'refunded' => (float) $s->refunded_amount > 0 ? self::money($s->refunded_amount) : '',
                'claim' => $claim ? ['reason' => DisputeLabels::reason($claim->reason), 'details' => (string) $claim->details, 'when' => $claim->created_at->format('M j'),
                    'declined' => (bool) $claim->seller_declined_at, 'note' => (string) $claim->seller_note,
                    'canReturn' => $claim->reason !== \App\Services\DisputeService::CANCEL && ! $claim->return_status && in_array($s->status, ['shipped', 'delivered'], true),
                    'returnStatus' => ['awaiting_return' => 'Return accepted · waiting for the buyer to send it', 'shipped_back' => 'The buyer sent it back · tracking ' . $claim->return_tracking . '. Refund when it arrives (we refund automatically on '
                        . $claim->returned_at?->copy()->addDays(\App\Services\DisputeService::RETURN_AUTO_REFUND_DAYS)->format('M j') . ' if you have not).'][$claim->return_status] ?? '',
                    'acceptUrl' => route('seller.orders.return.accept', $s), 'labelUrl' => \App\Services\ShippoService::enabled() ? route('seller.orders.return-label', $s) : null] : null],
            'lines' => $lines->map(fn ($l) => ['name' => $l->name, 'variant' => collect([$l->color ? "Color: {$l->color}" : null, $l->size ? "Size: {$l->size}" : null, $l->personalization ? "Personalization: {$l->personalization}" : null, $l->service ? "Delivery: {$l->service}" : null])->filter()->implode(' · '),
                'sku' => (string) $l->sku, 'qty' => (int) $l->qty, 'unit' => self::money($l->price), 'total' => self::money($l->total),
                'img' => $l->product?->image ? Product::imageUrl($l->product->image) : null])->all(),
            'due' => $s->status === 'pending' ? 'Ship by ' . ($o->created_at->copy()->addDays(max(1, (int) $s->seller->handling_days))->format('M j')) : ''];
    }

    /** A seller's paid shipments in one tab, optionally matching an order number, buyer name/email, item name or SKU. */
    public static function orderQuery(Seller $seller, string $tab, string $q = '')
    {
        $like = '%' . addcslashes($q, '%_\\') . '%';

        return Shipment::with('order', 'seller')->where('seller_id', $seller->id)->where('status', $tab)
            ->whereHas('order', fn ($o) => $o->where('payment_status', 'paid')->when($q !== '', fn ($o) => $o->where(fn ($w) => $w
                ->where('tracking_number', 'like', $like)->orWhere('name', 'like', $like)->orWhere('email', 'like', $like)
                ->orWhereHas('items', fn ($i) => $i->where('seller_id', $seller->id)->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('sku', 'like', $like))))))
            ->latest('id');
    }

    public static function orders(Seller $seller, ?string $tab): array
    {
        $tab = in_array($tab, ['pending', 'shipped', 'delivered', 'refunded'], true) ? $tab : 'pending';
        $q = trim((string) request('q'));
        $counts = Shipment::where('seller_id', $seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $label = ['pending' => 'To ship', 'shipped' => 'Shipped', 'delivered' => 'Delivered', 'refunded' => 'Refunded'];
        $rows = self::orderQuery($seller, $tab, $q)->paginate(25)->withQueryString();
        $claims = Dispute::where('seller_id', $seller->id)->where('status', 'open')->latest('id')->get()->unique('order_id')->keyBy('order_id');
        $proofs = \App\Models\DeliveryProof::where('seller_id', $seller->id)->whereIn('order_id', $rows->pluck('order_id'))->get()->groupBy('order_id');

        return [
            'orderEmpty' => $q !== '' ? ['title' => 'No orders match', 'text' => 'Try an order number, the buyer\'s name or email, an item name or a SKU.'] : [
                'pending' => ['title' => 'No orders to ship', 'text' => 'New paid orders show up here, with the date you need to ship them by. We also email you the moment one comes in.', 'cta' => ['+ Add a product', route('seller.products.create')]],
                'shipped' => ['title' => 'Nothing on the way', 'text' => 'Orders you have shipped stay here until the carrier marks them delivered.'],
                'delivered' => ['title' => 'No delivered orders yet', 'text' => 'Delivered orders move here. Your earnings are paid out on your next payout date.'],
                'refunded' => ['title' => 'No refunds', 'text' => 'Orders you or we refunded are listed here.'],
            ][$tab],
            'orderSearch' => ['q' => $q, 'tab' => $tab, 'action' => route('seller.orders'), 'csv' => route('seller.orders.export', array_filter(['tab' => $tab, 'q' => $q])),
                'found' => $q !== '' ? $rows->total() . ' ' . \Illuminate\Support\Str::plural('order', $rows->total()) . ' match "' . $q . '"' : ''],
            'orderPage' => ['prev' => $rows->previousPageUrl(), 'next' => $rows->nextPageUrl(), 'label' => $rows->lastPage() > 1 ? 'Page ' . $rows->currentPage() . ' of ' . $rows->lastPage() : ''],
            'orderTabs' => collect($label)->map(fn ($l, $k) => ['label' => $l . ' (' . ($counts[$k] ?? 0) . ')', 'href' => route('seller.orders', ['tab' => $k]),
                'bg' => $tab === $k ? '#111827' : '#FFFFFF', 'fg' => $tab === $k ? '#FFFFFF' : '#111827'])->values()->all(),
            'orderRows' => $rows->map(function (Shipment $s) use ($claims, $proofs) {
                $base = self::orderLine($s, $claims);

                return array_merge($base, ['no' => $s->order->tracking_number, 'date' => $s->order->created_at->format('M j'), 'total' => self::money($s->gross), 'canShip' => $s->status === 'pending', 'deliverUrl' => $s->status === 'shipped' ? route('seller.orders.delivered', $s) : '',
                    'shipUrl' => route('seller.orders.ship', $s), 'slipUrl' => route('seller.orders.packing-slip', $s), 'proofUrl' => route('seller.orders.proof', $s), 'proofs' => $proofs->get($s->order_id, collect())->map(fn ($p) => ['t' => $p->note, 'url' => route('seller.orders.proof.show', [$s, $p->id])])->all(), 'labelUrl' => \App\Services\ShippoService::enabled() ? route('seller.orders.label', $s) : '', 'printUrl' => (string) $s->label_url, 'labeled' => in_array($s->status, ['shipped', 'delivered'], true), 'isReturn' => false,
                    'labelText' => $s->status === 'delivered' ? 'Delivered ' . $s->delivered_at?->format('M j') . ($s->received_at ? ' · buyer confirmed' : ($s->confirmBy()?->isFuture() ? ' · buyer can report a problem until ' . $s->confirmBy()->format('M j, g:i A') : '')) : "Shipped with {$s->carrier} · tracking {$s->tracking_number}",
                    'due' => $s->status === 'pending' ? $base['due'] : ($s->status === 'refunded' ? 'Buyer refunded' : 'You earn ' . self::money($s->net) . ' after commission')]);
            })->all(),
        ];
    }

    public static function payouts(Seller $seller): array
    {
        $next = self::nextPayout($seller);
        [$holding, $ready] = self::unpaid($seller);
        $upcoming = $ready->isEmpty() ? [] : [['d' => $seller->payoutDate(now())->format('D, M j'), 't' => $ready->count() . ' ' . str('parcel')->plural($ready->count()) . ' ready to be paid', 'v' => self::money($ready->sum('net'))]];

        $held = $holding->map(fn (Shipment $s) => ['d' => 'Order ' . $s->order->tracking_number, 'v' => self::money($s->net),
            't' => $s->release_at?->isFuture() ? 'Delivered ' . $s->delivered_at?->format('M j') . ' · upcoming from ' . $s->release_at->format('M j') . ', paid ' . $seller->payoutDate($s->release_at)->format('M j') : 'On hold: open claim or payment check'])->values();
        $coming = Shipment::with('order')->where('seller_id', $seller->id)->whereIn('status', ['pending', 'shipped'])->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->oldest('id')->get();
        foreach ($coming as $s) {
            $held->push(['d' => 'Order ' . $s->order->tracking_number, 't' => ($s->status === 'shipped' ? 'Shipped' : 'To ship') . ' · ' . Seller::HOLD_DAYS . '-day hold starts at delivery', 'v' => self::money($s->net)]);
        }
        $heldTotal = self::money($holding->sum('net') + $coming->sum('net'));
        $schedule = $seller->payout_schedule ?? 'daily';

        return [
            'nextLabel' => $next['amount'] > 0 ? 'NEXT PAYOUT' : 'NO PAYOUT WAITING', 'nextAmount' => self::money($next['amount']), 'nextTo' => $next['when'],
            'holdLine' => Seller::PAYOUT_SCHEDULES[$schedule] . ' payouts · On hold: ' . $heldTotal . ' · released ' . Seller::HOLD_DAYS . ' days after delivery',
            'heldTotal' => $heldTotal, 'payoutsHeld' => $held->all(), 'schedule' => $schedule,
            'bankLine' => ($seller->business_name ?: $seller->store_name) . match ($last4 = app(\App\Services\SellerBilling::class)->bankLast4($seller)) { '' => ' · no bank connected', null => ' · bank on file', default => " · Account ••{$last4}" }, 'bankReady' => (bool) $seller->stripe_account_id,
            'payoutsUpcoming' => $upcoming,
            'payoutsHist' => Payout::where('seller_id', $seller->id)->latest('id')->limit(30)->get()->map(fn (Payout $p) => ['d' => $p->created_at->format('M j'), 'v' => self::money($p->amount),
                's' => $p->status === 'paid' ? 'Paid' : ($p->status === 'failed' ? 'Failed: ' . $p->failure_reason : ucfirst($p->status)), 'c' => $p->status === 'paid' ? '#15803D' : '#92400E'])->all(),
        ];
    }

    public static function levels(Seller $seller): array
    {
        $lv = self::levelBlock($seller);
        $cards = collect([['new', 'New Seller', 'Standard', 'Standard', '#F3F4F6', '#374151'], ['rising', 'Rising Seller', 'Higher', 'Standard', '#DBEAFE', '#1E40AF'],
            ['top', 'Top Seller', 'Even higher', 'Priority', '#EDE9FE', '#5B21B6'], ['elite', 'Elite Seller', 'Top', 'Priority, fastest', '#FEF3C7', '#92400E']])
            ->map(fn ($l) => ['name' => $l[1], 'min' => '$' . number_format(Seller::LEVELS[$l[0]]['min']), 'search' => $l[2], 'support' => $l[3], 'bg' => $l[4], 'fg' => $l[5],
                'current' => $seller->level === $l[0], 'bd' => $seller->level === $l[0] ? '#111827' : '#E5E7EB'])->all();

        return [
            'levelLine' => $lv['name'] . ' · ' . $lv['have'] . ' lifetime sales', 'levelPct' => $lv['pct'], 'nextLine' => $lv['next'] ? $lv['need'] . ' more to ' . $lv['next'] . '.' : 'You have reached the top level.',
            'levelCards' => $cards,
        ];
    }
}
