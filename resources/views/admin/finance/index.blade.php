@extends('admin.layouts.app')

@section('title', 'Finance')
@section('page-title', 'Finance')

@section('content')
@php
    $m = fn ($v) => '$' . number_format((float) $v, 2);
    $card = 'bg-white rounded-xl shadow-sm border border-gray-100';
    $btn = 'bg-[#EA580C] text-white font-semibold rounded-lg px-4 py-2 text-sm disabled:opacity-40';
    $ghost = 'border border-gray-300 rounded-lg px-4 py-2 text-sm font-semibold text-gray-700';
    $kpis = [
        ['Stripe balance (available)', $balance ? $m($balance['available']) : 'Not reachable', $balance ? $m($balance['pending']) . ' still clearing' : 'Check the Stripe keys'],
        ['Owed to sellers', $m($rows->sum(fn ($r) => $r['coming'] + $r['hold'] + $r['ready'])), 'All unpaid seller money'],
        ['Ready to pay now', $m($rows->sum('ready')), 'Past the 3-day hold'],
        ['Paid to sellers', $m($rows->sum('paid')), 'All time'],
        ['Commission earned', $m($rows->sum('commission')), 'From sales of ' . $m($rows->sum('sales'))],
        ['Free to withdraw', $safe === null ? '—' : $m($safe), $m($reserve) . ' kept back for sellers, refunds and gift cards'],
    ];
@endphp
<div class="space-y-5">
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @foreach($kpis as [$h, $v, $s])
            <div class="{{ $card }} p-5"><p class="text-xs font-semibold text-gray-500 uppercase tracking-wider">{{ $h }}</p><p class="text-2xl font-extrabold text-gray-900 mt-1">{{ $v }}</p><p class="text-xs text-gray-400 mt-1">{{ $s }}</p></div>
        @endforeach
    </div>

    @if($balance && $balance['available'] + $balance['pending'] < $reserve)
        <div class="p-3 bg-red-50 border border-red-200 rounded-lg text-sm text-red-700">The Stripe balance is lower than what we owe. Seller transfers will fail. Add funds in the Stripe dashboard.</div>
    @endif

    <div class="{{ $card }} p-5 flex flex-wrap gap-4 items-center justify-between">
        <form method="POST" action="{{ route('admin.finance.settings') }}" class="flex flex-wrap gap-4 items-center text-sm">
            @csrf
            <label class="flex items-center gap-2"><input type="checkbox" name="payouts_auto" value="1" @checked(config('marketplace.payouts_auto'))> Pay sellers automatically</label>
            <label class="flex items-center gap-2"><input type="checkbox" name="commission_auto_withdraw" value="1" @checked(config('marketplace.commission_auto_withdraw'))> Send our commission to our bank automatically</label>
            <button class="{{ $ghost }}">Save</button>
        </form>
        <div class="flex flex-wrap gap-2">
            <form method="POST" action="{{ route('admin.finance.sync') }}">@csrf<button class="{{ $ghost }}">Sync with Stripe{{ $unconfirmed ? " ({$unconfirmed})" : '' }}</button></form>
            <form method="POST" action="{{ route('admin.finance.pay-all') }}" onsubmit="return confirm('Pay every seller who has money ready?')">@csrf<button class="{{ $btn }}" @disabled($rows->sum('ready') <= 0)>Pay all ready</button></form>
            <form method="POST" action="{{ route('admin.finance.withdraw') }}" onsubmit="return confirm('Send the free amount to our bank?')">@csrf<button class="{{ $btn }}" @disabled(! $safe || $safe < 1)>Withdraw commission</button></form>
        </div>
        <p class="w-full text-xs text-gray-400">In the Stripe dashboard the payout schedule must be <strong>Manual</strong>, or Stripe sends sellers' money to our bank before they are paid.</p>
    </div>

    <div class="{{ $card }} overflow-x-auto">
        <div class="flex justify-between items-center px-5 py-3 border-b border-gray-100"><h3 class="font-semibold text-gray-900">Sellers</h3><a href="{{ route('admin.payouts.index') }}" class="text-sm font-semibold text-[#EA580C]">Payout history</a></div>
        <table class="w-full text-sm">
            <thead class="text-left text-xs uppercase text-gray-500"><tr>
                @foreach(['Store', 'Bank', 'Not delivered', 'On hold', 'Ready', 'Paid', 'Commission', ''] as $h)<th class="px-4 py-3">{{ $h }}</th>@endforeach
            </tr></thead>
            <tbody class="divide-y divide-gray-100">
                @forelse($rows as $r)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('admin.finance.seller', $r['seller']) }}" class="font-semibold text-gray-900 hover:text-[#EA580C]">{{ $r['seller']->store_name }}</a><span class="block text-xs text-gray-400">{{ ucfirst($r['seller']->payout_schedule ?? 'daily') }}{{ $r['seller']->status === 'suspended' ? ' · suspended' : '' }}</span></td>
                        <td class="px-4 py-3">{{ $r['seller']->stripe_account_id ? 'Connected' : 'Not connected' }}</td>
                        <td class="px-4 py-3">{{ $m($r['coming']) }}</td>
                        <td class="px-4 py-3">{{ $m($r['hold']) }}</td>
                        <td class="px-4 py-3 font-bold">{{ $m($r['ready']) }}</td>
                        <td class="px-4 py-3">{{ $m($r['paid']) }}</td>
                        <td class="px-4 py-3">{{ $m($r['commission']) }}</td>
                        <td class="px-4 py-3 text-right">
                            @if($r['ready'] > 0 && $r['seller']->stripe_account_id && $r['seller']->status !== 'suspended')
                                <form method="POST" action="{{ route('admin.finance.pay', $r['seller']) }}" onsubmit="return confirm('Pay this seller now?')">@csrf<button class="{{ $btn }}">Pay now</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="px-4 py-6 text-center text-gray-400">No seller sales yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($withdrawals)
        <div class="{{ $card }} p-5">
            <h3 class="font-semibold text-gray-900 mb-2">Sent to our bank</h3>
            @foreach($withdrawals as $w)
                <div class="flex justify-between text-sm py-2 border-b border-gray-100"><span>{{ $w['date'] }}</span><span class="text-gray-500">{{ ucfirst($w['status']) }}</span><strong>{{ $m($w['amount']) }}</strong></div>
            @endforeach
        </div>
    @endif
</div>
@endsection
