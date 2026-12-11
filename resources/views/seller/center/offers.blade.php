@extends('seller.center.layout')
@section('title', 'Offers')

@section('content')
@php $money = fn ($n) => '$' . number_format((float) $n, 2); @endphp
<p style="font-size:14px;color:#4B5563;margin:0 0 12px">Buyers can send offers on listings where you turned on <b>Accept offers</b>. Reply within {{ \App\Models\Offer::REPLY_HOURS }} hours or the offer expires.</p>
<div class="sc-tabs">
  <a href="{{ route('seller.offers') }}" class="{{ $tab === 'open' ? 'on' : '' }}">Needs reply</a>
  <a href="{{ route('seller.offers', ['tab' => 'all']) }}" class="{{ $tab === 'all' ? 'on' : '' }}">All offers</a>
</div>
<div style="background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;overflow:hidden">
  @forelse($offers as $o)
    @php $state = $o->state(); $list = (float) $o->product?->effective_price; @endphp
    <div style="display:flex;gap:14px;padding:14px 18px;border-bottom:1px solid #F3F4F6;flex-wrap:wrap;align-items:flex-start">
      <span style="flex:1 1 260px;display:flex;flex-direction:column;gap:3px;min-width:0">
        <b style="font-size:14px">{{ $o->product?->name ?? 'Deleted listing' }}</b>
        <span style="font-size:13px;color:#374151">{{ $o->buyer?->name ?? 'Buyer' }} offered <b>{{ $money($o->amount) }}</b> × {{ $o->qty }} · your price {{ $money($list) }} ({{ $list > 0 ? round((1 - $o->amount / $list) * 100) : 0 }}% off)</span>
        @if($o->message)<span style="font-size:13px;color:#4B5563">"{{ $o->message }}"</span>@endif
        @if($o->counter_amount)<span style="font-size:13px;color:#4B5563">You countered at {{ $money($o->counter_amount) }}</span>@endif
        <span style="font-size:12px;color:#6B7280">{{ $o->created_at->diffForHumans() }} · <b>{{ ucfirst($state) }}</b>@if(in_array($state, ['pending', 'countered', 'accepted'])) · until {{ $o->expires_at->format('M j, g:i A') }}@endif</span>
      </span>
      @if($state === 'pending')
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start">
          <form method="POST" action="{{ route('seller.offers.answer', $o) }}" data-once>@csrf<input type="hidden" name="action" value="accept"><button class="pg-btn sm" type="submit">Accept</button></form>
          <form method="POST" action="{{ route('seller.offers.answer', $o) }}" data-once>@csrf<input type="hidden" name="action" value="decline"><button class="pg-btn ghost sm" type="submit">Decline</button></form>
          <details>
            <summary class="pg-btn ghost sm" style="list-style:none;cursor:pointer">Counter</summary>
            <form method="POST" action="{{ route('seller.offers.answer', $o) }}" style="display:flex;flex-direction:column;gap:6px;margin-top:8px;min-width:220px">@csrf
              <input type="hidden" name="action" value="counter">
              <input name="counter_amount" type="number" step="0.01" min="{{ $o->amount + 0.01 }}" max="{{ $list - 0.01 }}" required placeholder="Your price each" aria-label="Counter price" style="height:42px;border-radius:10px;border:1px solid #D1D5DB;padding:0 10px">
              <input name="note" maxlength="500" placeholder="Note to buyer (optional)" aria-label="Note" style="height:42px;border-radius:10px;border:1px solid #D1D5DB;padding:0 10px">
              <button class="pg-btn sm" type="submit">Send counter</button>
            </form>
          </details>
        </div>
      @endif
    </div>
  @empty
    <p style="padding:20px;margin:0;color:#4B5563">No offers here. Turn on <b>Accept offers</b> on a listing to start receiving them.</p>
  @endforelse
</div>
{{ $offers->links() }}
@endsection
