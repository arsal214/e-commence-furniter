<?php

namespace App\Support;

use App\Http\Controllers\Admin\SellerController;
use App\Models\Dispute;
use App\Models\Payout;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\Slider;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;

/** Data for the marketplace pages of the admin (resources/views/admin/dc), in the shapes the design uses. */
class AdminViews
{
    private const SELLER_STATUS = [
        'in_review' => ['In review', '#FEF3C7', '#92400E'], 'info_requested' => ['Info requested', '#DBEAFE', '#1E40AF'],
        'approved' => ['Approved', '#ECFDF3', '#15803D'], 'rejected' => ['Rejected', '#FEE2E2', '#B91C1C'], 'suspended' => ['Suspended', '#FEE2E2', '#991B1B'], 'draft' => ['Not submitted', '#F3F4F6', '#374151'],
    ];

    private static function tabs(array $defs, ?string $current, string $base, array $counts = []): array
    {
        return collect($defs)->map(fn ($label, $key) => [
            'label' => $label . (isset($counts[$key]) ? " ({$counts[$key]})" : ''), 'href' => $base . '?tab=' . $key,
            'bg' => $current === $key ? '#111827' : '#FFFFFF', 'fg' => $current === $key ? '#FFFFFF' : '#111827',
        ])->values()->all();
    }

    private static function pager(LengthAwarePaginator $p): string
    {
        if ($p->lastPage() <= 1) {
            return '';
        }
        $link = fn ($url, $text) => $url ? '<a href="' . e($url) . '" style="font-weight:700;font-size:13px">' . $text . '</a>' : '<span style="color:#9CA3AF;font-size:13px">' . $text . '</span>';

        return '<div style="display:flex;gap:16px;align-items:center;justify-content:center;padding:6px">' . $link($p->previousPageUrl(), '← Previous') . '<span style="font-size:13px;color:#4B5563">Page ' . $p->currentPage() . ' of ' . $p->lastPage() . '</span>' . $link($p->nextPageUrl(), 'Next →') . '</div>';
    }

    public static function overview(): array
    {
        $review = Seller::whereIn('status', ['in_review', 'info_requested'])->count();
        $mod = Product::whereNotNull('seller_id')->whereIn('moderation_status', ['pending', 'flagged'])->count();
        $flagged = Product::whereNotNull('seller_id')->where('moderation_status', 'flagged')->count();
        $disputes = Dispute::where('status', 'open')->count();
        $oldest = Dispute::where('status', 'open')->min('created_at');
        $active = Seller::where('status', 'approved')->count();
        $commission = Shipment::where('status', '!=', 'refunded')->where('created_at', '>=', now()->subDays(30))->sum('fee');
        $levels = Seller::where('status', 'approved')->selectRaw('level, count(*) c')->groupBy('level')->pluck('c', 'level');
        $top = max(1, (int) $levels->max());

        $attention = collect();
        foreach (Seller::whereIn('status', ['in_review', 'info_requested'])->orderBy('submitted_at')->limit(2)->get() as $s) {
            $attention->push(['t' => $s->store_name, 's' => 'Seller application · ' . ($s->status === 'info_requested' ? 'waiting for the seller' : 'documents uploaded'), 'tag' => 'Approval', 'bg' => '#FEF3C7', 'fg' => '#92400E', 'href' => route('admin.sellers.show', $s)]);
        }
        foreach (Product::whereNotNull('seller_id')->where('moderation_status', 'flagged')->limit(2)->get() as $p) {
            $attention->push(['t' => $p->name, 's' => $p->moderation_note ?: 'Flagged by the automatic check', 'tag' => 'Flagged', 'bg' => '#FEE2E2', 'fg' => '#B91C1C', 'href' => route('admin.moderation.show', $p)]);
        }
        foreach (Dispute::with('order', 'seller')->where('status', 'open')->oldest()->limit(2)->get() as $d) {
            $attention->push(['t' => $d->order->tracking_number . ' · ' . (DisputeLabels::reason($d->reason)), 's' => 'Opened ' . $d->created_at->diffForHumans() . ' · ' . $d->seller->store_name, 'tag' => 'Dispute', 'bg' => '#FEE2E2', 'fg' => '#B91C1C', 'href' => route('admin.disputes.index')]);
        }
        return [
            'kpis' => [
                ['h' => 'Seller applications waiting', 'v' => (string) $review, 's' => 'Target: review within 2 business days', 'c' => '#92400E', 'href' => route('admin.sellers.index', ['tab' => 'review'])],
                ['h' => 'Listings to moderate', 'v' => (string) $mod, 's' => "{$flagged} flagged by the automatic check", 'c' => '#B91C1C', 'href' => route('admin.moderation.index')],
                ['h' => 'Open disputes', 'v' => (string) $disputes, 's' => $oldest ? 'Oldest: ' . \Illuminate\Support\Carbon::parse($oldest)->diffForHumans(null, true) : 'None open', 'c' => '#B91C1C', 'href' => route('admin.disputes.index')],
                ['h' => 'Active sellers', 'v' => number_format($active), 's' => MarketViews::money($commission) . ' commission in 30 days', 'c' => '#15803D', 'href' => route('admin.sellers.index', ['tab' => 'Approved'])],
            ],
            'attention' => $attention->all(),
            'levelMix' => collect(['new' => ['New Seller', '#9CA3AF'], 'rising' => ['Rising Seller', '#2563EB'], 'top' => ['Top Seller', '#7C3AED'], 'elite' => ['Elite Seller', '#B45309']])
                ->map(fn ($v, $k) => ['n' => $v[0], 'c' => number_format((int) ($levels[$k] ?? 0)), 'w' => round(($levels[$k] ?? 0) / $top * 100) . '%', 'col' => $v[1]])->values()->all(),
        ];
    }

    public static function sellers(Request $request): array
    {
        $tab = $request->query('tab', 'all');
        $groups = ['review' => ['in_review', 'info_requested'], 'Approved' => ['approved'], 'Rejected' => ['rejected'], 'suspended' => ['suspended'], 'draft' => ['draft']];
        // The review queue is oldest first; the other tabs are newest first so a fresh sign-up is never cut off by the limit.
        $rows = Seller::with('user')->withCount('documents')->when(isset($groups[$tab]), fn ($q) => $q->whereIn('status', $groups[$tab]))
            ->when($tab === 'review', fn ($q) => $q->orderBy('submitted_at'), fn ($q) => $q->latest('id'))->limit(100)->get();
        $counts = Seller::selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        $tabs = ['all' => ['All sellers', 'store-outline'], 'review' => ['Needs review', 'clock-outline'], 'Approved' => ['Approved', 'check-decagram-outline'], 'Rejected' => ['Rejected', 'close-circle-outline'], 'suspended' => ['Suspended', 'cancel'], 'draft' => ['Not finished', 'progress-pencil']];
        $steps = ['verify' => 'Identity check', 'business' => 'Business details', 'owner' => 'Owner details', 'bank' => 'Bank account', 'done' => 'Submit'];

        return [
            'appTabs' => collect($tabs)->map(fn ($t, $key) => [
                'label' => $t[0], 'icon' => $t[1], 'href' => route('admin.sellers.index', ['tab' => $key]), 'active' => $tab === $key,
                'count' => (int) (isset($groups[$key]) ? $counts->only($groups[$key])->sum() : $counts->sum()),
            ])->values()->all(),
            'appRows' => $rows->map(function (Seller $s) use ($steps) {
                [$label, $bg, $fg] = self::SELLER_STATUS[$s->status] ?? self::SELLER_STATUS['draft'];
                $draft = $s->status === 'draft';
                $name = $s->store_name ?: $s->owner_name;
                $date = ($s->submitted_at ?? $s->created_at)?->format('M j');
                // Unfinished sign-ups have gaps, and some use their email as their name: show neither blanks nor repeats.
                $meta = array_filter([$draft ? $s->user?->email : $s->owner_name, trim("{$s->city}, {$s->state}", ', '), $s->business_type], fn ($v) => $v && $v !== $name);

                return ['name' => $name, 'meta' => implode(' · ', [...$meta, ($draft ? 'started ' : 'applied ') . $date]),
                    'note' => $draft ? 'Stopped at: ' . ($steps[$s->onboarding_step] ?? $s->onboarding_step) : "{$s->documents_count} of 5 documents",
                    'done' => $draft ? $s->stepIndex() : min($s->documents_count, 5), 'of' => $draft ? 4 : 5,
                    'initial' => mb_substr($name ?: '?', 0, 1), 'href' => route('admin.sellers.show', $s), 'action' => in_array($s->status, ['in_review', 'info_requested'], true) ? 'Review' : 'View',
                    'status' => $label, 'bg' => $bg, 'fg' => $fg];
            })->all(),
        ];
    }

    /** Live from Stripe; a Stripe outage must not break the approval page. */
    protected static function bankLine(Seller $seller): string
    {
        if (! $seller->stripe_account_id) {
            return 'Not connected';
        }

        try {
            return app(\App\Services\SellerBilling::class)->bankSummary($seller);
        } catch (\Throwable $e) {
            return 'Connected through Stripe (details unavailable right now)';
        }
    }

    public static function seller(Seller $seller): array
    {
        $seller->load('user', 'documents');
        [$label, $bg, $fg] = self::SELLER_STATUS[$seller->status] ?? self::SELLER_STATUS['draft'];
        $checks = SellerController::checks($seller);
        $blockers = SellerController::blockers($seller);
        $mark = ['ok' => ['✓', '#15803D'], 'warn' => ['!', '#92400E'], 'fail' => ['✕', '#B91C1C']];
        $docLabels = ['registration' => 'Registration certificate', 'address_proof' => 'Proof of address (bank statement or utility bill)','id_front' => 'ID, front', 'id_back' => 'ID, back', 'ein_letter' => 'EIN certificate'];

        return ['app' => [
            'chat' => route('admin.messages', ['u' => $seller->user_id]),
            'name' => $seller->store_name ?: $seller->owner_name, 'status' => $label, 'bg' => $bg, 'fg' => $fg,
            'fields' => collect([
                'Store name' => $seller->store_name, 'Legal name' => $seller->business_name, 'Business type' => $seller->business_type, 'EIN' => $seller->ein, 'Registered in' => $seller->state,
                'Business address' => trim("{$seller->address}, {$seller->city} {$seller->zip}", ', '), 'Business phone' => $seller->business_phone,
                'Owner' => $seller->owner_name . ($seller->owner_title ? " ({$seller->owner_title})" : ''), 'Owner email' => $seller->owner_email, 'Owner phone' => $seller->owner_phone,
                'Date of birth' => $seller->owner_dob, 'SSN (last 4)' => $seller->owner_ssn_last4, 'Residential address' => $seller->owner_address, 'Account email' => $seller->user->email,
                'Bank' => self::bankLine($seller),
                'Applied' => $seller->submitted_at?->format('M j, Y'),
            ])->map(fn ($v, $k) => ['k' => $k, 'v' => $v ?: '—'])->values()->all(),
            'docs' => collect($docLabels)->map(function ($label, $type) use ($seller) {
                $doc = $seller->documents->firstWhere('type', $type);

                return ['t' => $label, 'href' => $doc ? route('admin.sellers.document', [$seller, $type]) : '#', 'open' => $doc ? 'Open document' : 'Missing', 's' => $doc ? 'Uploaded ' . $doc->created_at->format('M j') . ($doc->stripe_file_id ? " · Stripe copy {$doc->stripe_file_id}" : ' · not in Stripe yet') : 'Missing', 'c' => $doc ? '#15803D' : '#B91C1C'];
            })->values()->all(),
            'checks' => collect($checks)->map(fn ($c) => ['state' => $c[0], 'm' => $mark[$c[0]][0], 't' => $c[1], 'need' => $c[2] ?? []])->all(),
            'canDecide' => in_array($seller->status, ['in_review', 'info_requested'], true), 'decided' => in_array($seller->status, ['approved', 'rejected', 'suspended'], true),
            'canSuspend' => $seller->status === 'approved', 'canReinstate' => $seller->status === 'suspended',
            'blockers' => $blockers ? implode('; ', $blockers) : '', 'postUrl' => route('admin.sellers.decide', $seller), 'note' => $seller->admin_note,
        ]];
    }

    public static function products(Request $request): array
    {
        $tab = in_array($request->query('tab'), ['pending', 'flagged', 'approved', 'removed'], true) ? $request->query('tab') : 'pending';
        $base = Product::whereNotNull('seller_id');
        $counts = (clone $base)->selectRaw('moderation_status, count(*) c')->groupBy('moderation_status')->pluck('c', 'moderation_status')->all();
        $page = (clone $base)->with('seller', 'category.parent')->where('moderation_status', $tab)->orderBy('created_at')->paginate(20)->withQueryString();
        $colors = ['pending' => ['Pending', '#FEF3C7', '#92400E'], 'flagged' => ['Flagged', '#FEE2E2', '#B91C1C'], 'approved' => ['Approved', '#ECFDF3', '#15803D'], 'removed' => ['Removed', '#F3F4F6', '#374151']];

        return [
            'modTabs' => self::tabs(['pending' => 'Pending', 'flagged' => 'Flagged', 'approved' => 'Approved', 'removed' => 'Removed'], $tab, route('admin.moderation.index'), $counts),
            'modRows' => $page->getCollection()->map(function (Product $p) use ($colors) {
                [$label, $bg, $fg] = $colors[$p->moderation_status] ?? $colors['pending'];

                return ['id' => $p->id, 'name' => $p->name, 'seller' => $p->seller->store_name, 'cat' => trim(($p->category?->parent?->name ? $p->category->parent->name . ' › ' : '') . $p->category?->name, ' ›'),
                    'price' => MarketViews::money($p->from_price), 'tint' => MarketViews::tint(($p->category?->parent ?? $p->category)?->slug), 'img' => $p->image ? Product::imageUrl($p->image) : null,
                    'status' => $label, 'bg' => $bg, 'fg' => $fg, 'fc' => $p->moderation_status === 'flagged' ? '#B91C1C' : '#4B5563',
                    'flag' => $p->moderation_note ?: ($p->moderation_status === 'pending' ? 'New or edited listing · ' . $p->variants()->count() . ' options' : ''),
                    'open' => in_array($p->moderation_status, ['pending', 'flagged', 'approved'], true), 'postUrl' => route('admin.moderation.decide', $p)];
            })->all(),
            'modPager' => self::pager($page),
        ];
    }

    public static function disputes(Request $request, ?int $sellerId = null): array
    {
        $tab = $sellerId ? 'all' : $request->query('tab', 'open');
        $rows = Dispute::with('order', 'seller')->when($sellerId, fn ($q) => $q->where('seller_id', $sellerId))->when($tab === 'open', fn ($q) => $q->where('status', 'open'))->when($tab === 'resolved', fn ($q) => $q->where('status', '!=', 'open'))
            ->orderByRaw("status = 'open' desc")->oldest()->limit(100)->get();
        $colors = ['open' => ['Open', '#FEE2E2', '#B91C1C'], 'refunded' => ['Refunded', '#ECFDF3', '#15803D'], 'closed_seller' => ['Closed · seller', '#F3F4F6', '#374151']];

        $proofs = \App\Models\DeliveryProof::whereIn('order_id', $rows->pluck('order_id'))->get()->groupBy('order_id');

        $chats = \App\Models\Conversation::whereHas('messages')->whereIn('seller_id', $rows->pluck('seller_id'))->whereIn('buyer_id', $rows->pluck('order.user_id')->filter())
            ->get()->keyBy(fn ($c) => $c->buyer_id . '-' . $c->seller_id);

        return [
            'riskCases' => \App\Models\RiskCase::with('order')->orderByRaw("status = 'open' desc")->latest('id')->limit(100)->get(),
            'dispTabs' => self::tabs(['open' => 'Open', 'resolved' => 'Resolved', 'all' => 'All'], $tab, route('admin.disputes.index')),
            'disputes' => $rows->map(function (Dispute $d) use ($colors, $proofs, $chats) {
                $chat = $chats->get($d->order->user_id . '-' . $d->seller_id);
                [$label, $bg, $fg] = $colors[$d->status];

                return ['reason' => DisputeLabels::reason($d->reason), 'amount' => MarketViews::money($d->amount), 'no' => $d->order->tracking_number, 'buyer' => $d->order->name, 'seller' => $d->seller->store_name, 'sellerUrl' => route('admin.sellers.show', $d->seller_id),
                    'chatUrl' => $chat ? route('admin.messages', ['u' => $chat->buyer_id, 'c' => $chat->id]) : '',
                    'date' => $d->created_at->format('M j'), 'status' => $label, 'bg' => $bg, 'fg' => $fg, 'summary' => $d->details . ($d->seller_declined_at ? ' · Seller declined: ' . $d->seller_note : '') . ($d->resolution_note ? ' · ' . $d->resolution_note : ''),
                    'open' => $d->status === 'open', 'canManual' => $d->order->payment_method !== 'stripe', 'postUrl' => route('admin.disputes.decide', $d),
                    'contact' => implode(' · ', array_filter([$d->order->email, $d->order->phone])), 'address' => str_replace("\n", ', ', $d->order->formatted_address),
                    'proofs' => $proofs->get($d->order_id, collect())->filter(fn ($p) => ! $p->seller_id || $p->seller_id === $d->seller_id)
                        ->map(fn ($p) => ['t' => $p->note ?: 'Staff proof', 'url' => route('admin.orders.delivery-proofs.show', [$d->order_id, $p->id])])->values()->all(),
                    'buyerChat' => $d->order->user_id ? route('admin.messages', ['u' => $d->order->user_id]) : '', 'sellerChat' => route('admin.messages', ['u' => $d->seller->user_id])];
            })->all(),
        ];
    }

    public const REPORT_DAYS = [7 => 'Last 7 days', 30 => 'Last 30 days', 90 => 'Last 90 days', 365 => 'Last 12 months'];

    /** Paid orders in the window: the one source for the reports page and its CSV. */
    public static function reportOrders(int $days)
    {
        return \App\Models\Order::where('payment_status', 'paid')->where('created_at', '>=', now()->subDays($days)->startOfDay());
    }

    public static function reports(int $days): array
    {
        $days = array_key_exists($days, self::REPORT_DAYS) ? $days : 30;
        $from = now()->subDays($days)->startOfDay();
        $orders = self::reportOrders($days);
        $gmv = (float) (clone $orders)->sum('total');
        $count = (clone $orders)->count();
        $ships = Shipment::where('created_at', '>=', $from)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'));
        $fees = (float) (clone $ships)->where('status', '!=', 'refunded')->sum('fee');
        $refunds = (float) (clone $ships)->where('status', 'refunded')->sum('gross') + (float) (clone $ships)->where('status', '!=', 'refunded')->sum('refunded_amount');
        $daily = (clone $orders)->selectRaw('DATE(created_at) d, SUM(total) t, COUNT(*) c')->groupBy('d')->pluck('t', 'd');
        $max = max(1, (float) $daily->max());
        $money = fn ($v) => MarketViews::money($v);

        return [
            'repRanges' => collect(self::REPORT_DAYS)->map(fn ($l, $d) => ['label' => $l, 'href' => route('admin.reports.index', ['days' => $d]), 'on' => $d === $days])->values()->all(),
            'repCsv' => route('admin.reports.export', ['days' => $days]),
            'repKpis' => [
                ['h' => 'Sales', 'v' => $money($gmv), 's' => number_format($count) . ' paid ' . \Illuminate\Support\Str::plural('order', $count)],
                ['h' => 'Average order', 'v' => $money($count ? $gmv / $count : 0), 's' => 'Per paid order'],
                ['h' => 'Commission earned', 'v' => $money($fees), 's' => 'From seller sales, refunds excluded'],
                ['h' => 'Refunded', 'v' => $money($refunds), 's' => $gmv > 0 ? round($refunds / $gmv * 100, 1) . '% of sales' : '—'],
                ['h' => 'New customers', 'v' => number_format(\App\Models\User::where('created_at', '>=', $from)->where('role', '!=', 'admin')->count()), 's' => 'Accounts created'],
                ['h' => 'New sellers', 'v' => number_format(Seller::where('approved_at', '>=', $from)->count()), 's' => 'Approved in this period'],
            ],
            // One bar per day, oldest first; days with no sales show as an empty bar.
            'repDays' => collect(range($days - 1, 0))->map(function ($ago) use ($daily, $max, $money) {
                $d = now()->subDays($ago)->toDateString();
                $t = (float) ($daily[$d] ?? 0);

                return ['d' => \Carbon\Carbon::parse($d)->format('M j'), 'h' => max(2, round($t / $max * 100)) . '%', 'v' => $money($t)];
            })->all(),
            'repSellers' => (clone $ships)->where('status', '!=', 'refunded')->selectRaw('seller_id, SUM(gross) g, COUNT(*) c')->groupBy('seller_id')->orderByDesc('g')->limit(10)->get()
                ->map(fn ($r) => ['name' => Seller::find($r->seller_id)?->store_name ?? 'Removed seller', 'v' => $money($r->g), 's' => $r->c . ' ' . \Illuminate\Support\Str::plural('order', $r->c),
                    'href' => route('admin.sellers.show', $r->seller_id)])->all(),
            'repProducts' => \App\Models\OrderItem::whereIn('order_id', (clone $orders)->select('id'))->selectRaw('product_id, MAX(name) n, SUM(qty) q, SUM(total) t')
                ->groupBy('product_id')->orderByDesc('t')->limit(10)->get()->map(fn ($r) => ['name' => $r->n, 'v' => $money($r->t), 's' => $r->q . ' sold'])->all(),
        ];
    }

    public static function payouts(): array
    {
        $now = now();
        $paidToday = Payout::where('status', 'paid')->whereDate('paid_at', $now->toDateString());
        $held = Shipment::where('status', 'delivered')->whereNull('payout_id')->whereIn('order_id', Dispute::where('status', 'open')->pluck('order_id')->merge(\App\Models\RiskCase::heldOrderIds()));
        $due = Shipment::where('status', 'delivered')->whereNull('payout_id')->where('release_at', '<=', $now->copy()->addDay());
        $colors = ['paid' => ['Paid', '#ECFDF3', '#15803D'], 'scheduled' => ['Scheduled', '#DBEAFE', '#1E40AF'], 'held' => ['Held', '#FEF3C7', '#92400E'], 'failed' => ['Failed', '#FEE2E2', '#B91C1C']];

        return [
            'payKpis' => [
                ['h' => 'Paid out today', 'v' => MarketViews::money((clone $paidToday)->sum('amount')), 's' => (clone $paidToday)->distinct('seller_id')->count('seller_id') . ' sellers'],
                ['h' => 'Due within a day', 'v' => MarketViews::money((clone $due)->sum('net')), 's' => 'Delivered parcels past their hold'],
                ['h' => 'On hold', 'v' => MarketViews::money($held->sum('net')), 's' => Dispute::where('status', 'open')->count() . ' open claims'],
                ['h' => 'Failed payouts', 'v' => (string) Payout::where('status', 'failed')->where('created_at', '>=', $now->copy()->subDays(30))->count(), 's' => 'Bank details need an update'],
            ],
            'payRows' => Payout::with('seller')->latest('id')->limit(50)->get()->map(function (Payout $p) use ($colors) {
                [$label, $bg, $fg] = $colors[$p->status] ?? $colors['scheduled'];
                $hold = Seller::LEVELS[$p->seller->level]['hold'] ?? 3;

                return ['seller' => $p->seller->store_name, 'level' => ucfirst($p->seller->level) . ' Seller', 'hold' => $hold === 0 ? 'same day' : "{$hold} " . str('day')->plural($hold),
                    'bank' => $p->failure_reason ?: match ($last4 = app(\App\Services\SellerBilling::class)->bankLast4($p->seller)) { '' => 'No bank', null => 'Bank on file', default => "Bank ••{$last4}" }, 'amt' => MarketViews::money($p->amount), 'status' => $label, 'bg' => $bg, 'fg' => $fg];
            })->all(),
        ];
    }

    public static function marketing(): array
    {
        return ['banners' => Slider::orderBy('sort_order')->orderBy('id')->get()->map(fn (Slider $s) => [
            't' => $s->title, 'link' => $s->button_text ?: 'No button', 'sched' => 'Always on', 'bg' => '#FFF1E8', 'img' => $s->image ? Product::imageUrl($s->image) : null,
            'label' => $s->is_active ? 'Live · turn off' : 'Hidden · go live', 'btnBg' => $s->is_active ? '#111827' : '#FFFFFF', 'btnFg' => $s->is_active ? '#FFFFFF' : '#111827',
            'postUrl' => route('admin.marketing.banner', $s),
        ])->all()];
    }
}
