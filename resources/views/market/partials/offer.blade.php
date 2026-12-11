{{-- Best Offer box under the buy buttons. Shown only on listings that take offers. --}}
@php
  $me = auth()->user();
  $mine = $me && $product->seller?->user_id === $me->id;
  $last = $me ? \App\Models\Offer::where('product_id', $product->id)->where('buyer_id', $me->id)->latest('id')->first() : null;
  $state = $last?->state();
  $money = fn ($n) => '$' . number_format((float) $n, 2);
  $box = 'border:1.5px dashed #D1D5DB;border-radius:16px;padding:14px 16px;display:flex;flex-direction:column;gap:10px;font-size:14px';
  $btn = 'height:44px;padding:0 18px;border-radius:999px;border:1.5px solid #111827;background:#FFFFFF;font-weight:800;font-size:14px;cursor:pointer';
@endphp
@if(($product->accepts_offers || $state === 'accepted') && $product->seller_id && ! $mine && (int) $product->stock > 0)
<div style="{{ $box }}" id="offer">
  @if(session('success') && $last)<span style="color:#15803D;font-weight:700">{{ session('success') }}</span>@endif
  @error('amount')<span style="color:#B91C1C;font-weight:700">{{ $message }}</span>@enderror
  @error('offer')<span style="color:#B91C1C;font-weight:700">{{ $message }}</span>@enderror

  @if($state === 'accepted')
    <b>{{ $last->from_seller ? 'The seller sent you an offer' : 'Your offer was accepted' }}: {{ $last->qty }} × {{ $money($last->agreedPrice()) }}</b>
    <span style="color:#4B5563">Buy by {{ $last->expires_at->format('M j, g:i A') }} to keep this price.</span>
    <form method="POST" action="{{ route('offers.buy', $last) }}">@csrf<button type="submit" style="{{ $btn }};background:#111827;color:#FFFFFF">Buy at {{ $money($last->agreedPrice()) }}</button></form>
  @elseif($state === 'countered')
    <b>The seller countered at {{ $money($last->counter_amount) }} each</b>
    @if($last->seller_note)<span style="color:#4B5563">"{{ $last->seller_note }}"</span>@endif
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <form method="POST" action="{{ route('offers.respond', $last) }}">@csrf<input type="hidden" name="action" value="accept"><button type="submit" style="{{ $btn }};background:#111827;color:#FFFFFF">Accept {{ $money($last->counter_amount) }}</button></form>
      <form method="POST" action="{{ route('offers.respond', $last) }}">@csrf<input type="hidden" name="action" value="decline"><button type="submit" style="{{ $btn }}">Decline</button></form>
    </div>
  @elseif($state === 'pending')
    <b>Your offer of {{ $money($last->amount) }} is waiting for the seller</b>
    <span style="color:#4B5563">They have until {{ $last->expires_at->format('M j, g:i A') }} to reply.</span>
    <form method="POST" action="{{ route('offers.withdraw', $last) }}">@csrf<button type="submit" style="{{ $btn }}">Withdraw offer</button></form>
  @else
    @if(in_array($state, ['declined', 'expired'], true))<span style="color:#4B5563">Your last offer of {{ $money($last->amount) }} was {{ $state }}.@if($last->seller_note) "{{ $last->seller_note }}"@endif</span>@endif
    @guest
      <a href="{{ route('login') }}" style="{{ $btn }};display:inline-flex;align-items:center;align-self:flex-start">Sign in to make an offer</a>
    @else
      <details @if($errors->has('amount')) open @endif>
        <summary style="{{ $btn }};display:inline-flex;align-items:center;list-style:none">Make offer</summary>
        <form method="POST" action="{{ route('offers.store') }}" style="display:flex;flex-direction:column;gap:8px;margin-top:10px">@csrf
          <input type="hidden" name="product_id" value="{{ $product->uuid }}">
          <label style="display:flex;flex-direction:column;gap:4px;font-weight:600">Your price per item (USD)
            <input name="amount" type="number" step="0.01" min="0.5" max="{{ $product->effective_price }}" required value="{{ old('amount') }}" inputmode="decimal" style="height:46px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px;font-size:16px"></label>
          <label style="display:flex;flex-direction:column;gap:4px;font-weight:600">Quantity
            <input name="qty" type="number" min="1" max="{{ (int) $product->stock }}" value="{{ old('qty', 1) }}" style="height:46px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px;font-size:16px"></label>
          <label style="display:flex;flex-direction:column;gap:4px;font-weight:600">Message to seller (optional)
            <textarea name="message" rows="2" maxlength="500" style="border-radius:12px;border:1px solid #D1D5DB;padding:10px 12px;font-size:14px;font-family:inherit">{{ old('message') }}</textarea></label>
          <span style="font-size:12px;color:#6B7280">If the seller accepts, you have {{ \App\Models\Offer::BUY_HOURS }} hours to buy at your price.</span>
          <button type="submit" style="{{ $btn }};align-self:flex-start;background:#111827;color:#FFFFFF">Send offer</button>
        </form>
      </details>
    @endguest
  @endif
</div>
@endif
