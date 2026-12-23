@extends('admin.layouts.app')

@section('title', 'Finance: ' . $seller->store_name)
@section('page-title', 'Finance: ' . $seller->store_name)

@section('content')
@php
    $m = fn ($v) => '$' . number_format((float) $v, 2);
    $card = 'bg-white rounded-xl shadow-sm border border-gray-100';
    $btn = 'bg-[#EA580C] text-white font-semibold rounded-lg px-4 py-2 text-sm disabled:opacity-40';
    $ghost = 'border border-gray-300 rounded-lg px-4 py-2 text-sm font-semibold text-gray-700';
@endphp
<div class="space-y-5">
    <div class="flex flex-wrap gap-2 items-center justify-between">
        <a href="{{ route('admin.finance.index') }}" class="text-sm font-semibold text-[#EA580C]">← All sellers</a>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.sellers.show', $seller) }}" class="{{ $ghost }}">Store details</a>
            <form method="POST" action="{{ route('admin.finance.sync-seller', $seller) }}">@csrf<button class="{{ $ghost }}">Sync with Stripe</button></form>
            <form method="POST" action="{{ route('admin.finance.pay', $seller) }}" onsubmit="return confirm('Pay this seller now?')">@csrf<button class="{{ $btn }}" @disabled($totals['ready'] <= 0 || ! $seller->stripe_account_id || $seller->status === 'suspended')>Pay {{ $m($totals['ready']) }} now</button></form>
        </div>
    </div>

    <div class="{{ $card }} p-5 text-sm text-gray-600">
        {{ $seller->owner_name }} · {{ $seller->user?->email }} · {{ ucfirst($seller->payout_schedule ?? 'daily') }} payouts ·
        {{ $seller->stripe_account_id ? 'Stripe ' . $seller->stripe_account_id . ($seller->stripe_payouts_enabled ? ' · payouts enabled' : ' · payouts not enabled yet') : 'No bank connected' }}
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach(['Sales' => 'sales', 'Commission' => 'commission', 'Paid out' => 'paid', 'Not delivered' => 'coming', 'On hold' => 'hold', 'Ready to pay' => 'ready'] as $h => $k)
            <div class="{{ $card }} p-5"><p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $h }}</p><p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $m($totals[$k]) }}</p></div>
        @endforeach
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <h3 class="font-semibold text-gray-900 px-5 py-3 border-b border-gray-100">Orders</h3>
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-gray-500"><tr>
                @foreach(['Order', 'Status', 'Sale', 'Commission', 'Seller gets', 'Money'] as $h)<th class="px-4 py-3">{{ $h }}</th>@endforeach
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($shipments as $s)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('admin.orders.show', $s->order) }}" class="font-semibold hover:text-[#EA580C]">{{ $s->order->tracking_number }}</a></td>
                        <td class="px-4 py-3">{{ ucfirst($s->status) }}{{ $s->delivered_at ? ' ' . $s->delivered_at->format('M j') : '' }}</td>
                        <td class="px-4 py-3">{{ $m($s->gross) }}</td>
                        <td class="px-4 py-3">{{ $m($s->fee) }}</td>
                        <td class="px-4 py-3 font-bold">{{ $m($s->net) }}</td>
                        <td class="px-4 py-3">{{ $s->status === 'refunded' ? 'Refunded' : ($s->payout_id ? 'On payout #' . $s->payout_id : ($s->status !== 'delivered' ? 'Waiting for delivery' : ($s->release_at?->isFuture() ? 'Held until ' . $s->release_at->format('M j') : ($s->openDispute() ? 'Held: open claim' : 'Ready')))) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-gray-400">No paid orders yet.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div class="px-5 py-3">{{ $shipments->links() }}</div>
    </div>

    <div class="{{ $card }} p-5">
        <h3 class="font-semibold text-gray-900 mb-2">Payouts</h3>
        @forelse($payouts as $p)
            <div class="flex flex-wrap justify-between gap-2 text-sm py-2 border-b border-gray-100">
                <span>#{{ $p->id }} · {{ $p->created_at->format('M j, Y') }}</span>
                <span class="text-gray-500">{{ ucfirst($p->status) }}{{ $p->failure_reason ? ': ' . $p->failure_reason : '' }}{{ $p->stripe_transfer_id ? ' · ' . $p->stripe_transfer_id : '' }}</span>
                <strong>{{ $m($p->amount) }}</strong>
            </div>
        @empty
            <p class="text-sm text-gray-400">No payouts yet.</p>
        @endforelse
    </div>
</div>
@endsection
