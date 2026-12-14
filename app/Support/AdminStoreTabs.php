<?php

namespace App\Support;

use App\Models\Dispute;
use App\Models\OrderItem;
use App\Models\Payout;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shipment;

/** The read-only tabs of one store in the admin. Each cell is text, or [text, link]. */
class AdminStoreTabs
{
    public static function stats(Seller $seller): array
    {
        $paid = fn () => Shipment::where('seller_id', $seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'));
        $kept = fn () => $paid()->where('status', '!=', 'refunded');
        $money = fn ($v) => MarketViews::money($v);
        $tab = fn (string $t) => route('admin.sellers.show', [$seller, 'tab' => $t]);

        return ['stats' => [
            ['Sales', $money($kept()->sum('gross')), $tab('orders')],
            ['Commission earned', $money($kept()->sum('fee')), $tab('orders')],
            ['Paid out', $money(Payout::where('seller_id', $seller->id)->where('status', 'paid')->sum('amount')), $tab('payouts')],
            ['Orders', $paid()->count(), $tab('orders')],
            ['To ship', $paid()->where('status', 'pending')->count(), $tab('orders')],
            ['Products', Product::where('seller_id', $seller->id)->count(), $tab('products')],
            ['Waiting for approval', Product::where('seller_id', $seller->id)->whereIn('moderation_status', ['pending', 'flagged'])->count(), $tab('products')],
            ['Open disputes', Dispute::where('seller_id', $seller->id)->where('status', 'open')->count(), $tab('disputes')],
        ]];
    }

    public static function products(Seller $seller): array
    {
        $rows = Product::where('seller_id', $seller->id)->with('category')->latest('id')->paginate(25)->withQueryString();

        return ['cols' => ['Product', 'Category', 'Price', 'Stock', 'Review', 'Listed'], 'pager' => $rows,
            'rows' => $rows->map(fn ($p) => [[$p->name, route('admin.moderation.show', $p)], $p->category?->name ?? '—', MarketViews::money($p->from_price), $p->stock, ucfirst((string) $p->moderation_status), $p->is_active ? 'Yes' : 'No'])->all()];
    }

    public static function orders(Seller $seller): array
    {
        $rows = Shipment::where('seller_id', $seller->id)->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'))->with('order')->latest('id')->paginate(25)->withQueryString();
        $items = OrderItem::where('seller_id', $seller->id)->whereIn('order_id', $rows->pluck('order_id'))->get()->groupBy('order_id');

        return ['cols' => ['Order', 'Items', 'Buyer and address', 'Total', 'Commission', 'Seller gets', 'Status', 'Tracking'], 'pager' => $rows,
            'rows' => $rows->map(fn ($s) => [
                [$s->order->tracking_number, route('admin.orders.show', $s->order_id)],
                $items->get($s->order_id, collect())->map(fn ($i) => $i->name . ' × ' . $i->qty)->implode(', '),
                $s->order->name . "\n" . $s->order->formatted_address . "\n" . $s->order->phone,
                MarketViews::money($s->gross), MarketViews::money($s->fee), MarketViews::money($s->net), ucfirst($s->status),
                $s->tracking_number ? [$s->carrier . ' ' . $s->tracking_number, $s->trackingUrl()] : '—',
            ])->all()];
    }

    public static function payouts(Seller $seller): array
    {
        $rows = Payout::where('seller_id', $seller->id)->latest('id')->paginate(25)->withQueryString();

        return ['cols' => ['Date', 'Amount', 'Status', 'Problem'], 'pager' => $rows,
            'rows' => $rows->map(fn ($p) => [$p->created_at->format('M j, Y'), MarketViews::money($p->amount), ucfirst($p->status), $p->failure_reason ?: '—'])->all()];
    }
}
