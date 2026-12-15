{{-- Per-order buyer actions: buy again, cancel before shipping, rate the seller. --}}
@php $pill = 'height:40px;padding:0 16px;border-radius:999px;border:1.5px solid #D1D5DB;background:#FFFFFF;color:#111827;font-weight:700;font-size:13px;cursor:pointer'; @endphp
<div style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-start">
  <a href="{{ route('account.receipt', $o['no']) }}#print" target="_blank" rel="noopener" style="{{ $pill }};display:inline-flex;align-items:center">Receipt</a>
  @if(!empty($o['buyIds']))
    <form method="POST" action="{{ route('cart.add-many') }}">@csrf
      @foreach($o['buyIds'] as $id)<input type="hidden" name="product_ids[]" value="{{ $id }}">@endforeach
      <button type="submit" style="{{ $pill }}">Buy it again</button>
    </form>
  @endif
  @if(!empty($o['canCancel']))
    <details>
      <summary style="{{ $pill }};display:inline-flex;align-items:center;list-style:none;color:#B91C1C;border-color:#FCA5A5">Cancel order</summary>
      <form method="POST" action="{{ route('account.cancel') }}" style="margin-top:8px;display:flex;flex-direction:column;gap:8px;max-width:360px">@csrf
        <input type="hidden" name="order" value="{{ $o['no'] }}"><input type="hidden" name="seller" value="{{ $o['sellerRef'] }}">
        <input name="details" maxlength="500" placeholder="Reason (optional)" aria-label="Reason" style="height:42px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
        <button type="submit" style="{{ $pill }};align-self:flex-start;background:#B91C1C;color:#FFFFFF;border-color:#B91C1C">Ask the seller to cancel</button>
      </form>
    </details>
  @elseif(!empty($o['cancelAsked']))
    <span style="font-size:13px;color:#92400E;background:#FEF3C7;border-radius:999px;padding:8px 14px">Cancellation requested</span>
  @endif
  @if(!empty($o['return']))
    <div style="flex-basis:100%;background:#EFF6FF;color:#1E3A8A;border-radius:14px;padding:10px 14px;font-size:14px;display:flex;flex-direction:column;gap:8px">
      @if($o['return']['status'] === 'awaiting_return')
        <b>Return accepted. Send the item back to the seller.</b>
        @if($o['return']['label'])<a href="{{ $o['return']['label'] }}" target="_blank" rel="noopener" style="font-weight:800">Print your prepaid return label</a>@endif
        <form method="POST" action="{{ $o['return']['url'] }}" style="display:flex;gap:6px;flex-wrap:wrap">@csrf
          <input name="tracking" required maxlength="60" placeholder="Return tracking number" aria-label="Return tracking number" style="flex:1 1 200px;height:40px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
          <button type="submit" style="{{ $pill }}">I sent it back</button>
        </form>
      @else
        <b>Return on its way · tracking {{ $o['return']['tracking'] }}. You are refunded when the seller receives it.</b>
      @endif
    </div>
  @endif
  @if(!empty($o['confirm']))
    <div style="flex-basis:100%;background:#ECFDF5;color:#065F46;border-radius:14px;padding:10px 14px;font-size:14px;display:flex;flex-direction:column;gap:8px">
      <b>Delivered. Did it arrive OK? Report any problem by {{ $o['confirm']['by'] }}. After that it can no longer be refunded.</b>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        <form method="POST" action="{{ $o['confirm']['url'] }}">@csrf<button type="submit" style="{{ $pill }};background:#15803D;color:#FFFFFF;border-color:#15803D">Yes, I received it</button></form>
        <a href="{{ $o['confirm']['claimUrl'] }}" style="{{ $pill }};display:inline-flex;align-items:center;color:#B91C1C;border-color:#FCA5A5">Not received / problem</a>
      </div>
    </div>
  @endif
  @if(!empty($o['canRate']) && !empty($o['myRating']))
    <div style="display:flex;gap:6px;align-items:center" role="img" aria-label="Your seller rating: {{ $o['myRating'] }} out of 5">
      <span style="font-size:13px;font-weight:700">Your seller rating:</span>
      <span aria-hidden="true" style="font-size:18px;color:#F59E0B">{{ str_repeat('★', $o['myRating']) }}<span style="color:#D1D5DB">{{ str_repeat('★', 5 - $o['myRating']) }}</span></span>
    </div>
    @if(!empty($o['myRatingReply']))<div style="padding:10px 12px;border-radius:12px;background:#F9FAFB;font-size:14px;line-height:1.5;color:#374151"><b>Seller's reply:</b> {{ $o['myRatingReply'] }}</div>@endif
  @elseif(!empty($o['canRate']))
    <form method="POST" action="{{ route('feedback.store') }}" style="display:flex;gap:6px;align-items:center;flex-wrap:wrap">@csrf
      <input type="hidden" name="order" value="{{ $o['no'] }}"><input type="hidden" name="seller" value="{{ $o['sellerRef'] }}">
      <span style="font-size:13px;font-weight:700">Rate the seller (cannot be changed later):</span>
      @foreach(range(1, 5) as $n)
        <button type="submit" name="rating" value="{{ $n }}" aria-label="{{ $n }} {{ Str::plural('star', $n) }}" style="width:34px;height:34px;border-radius:50%;border:1px solid #E5E7EB;background:#FFFFFF;cursor:pointer;color:#D1D5DB;font-size:16px">★</button>
      @endforeach
    </form>
  @endif
</div>
