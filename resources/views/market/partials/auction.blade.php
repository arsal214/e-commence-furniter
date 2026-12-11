@php
  [$cur, $leader, $count] = \App\Services\AuctionService::state($product);
  $live = \App\Services\AuctionService::live($product);
  $min = \App\Services\AuctionService::minimumBid($product);
  $me = auth()->id();
  $mine = $me && $product->seller?->user_id === $me;
@endphp
<div id="bid" style="border:1.5px solid #111827;border-radius:18px;padding:18px;display:flex;flex-direction:column;gap:10px">
  <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:baseline">
    <span style="font-size:14px;color:#4B5563">{{ $count ? 'Current bid' : 'Starting bid' }} · {{ $count }} {{ Str::plural('bid', $count) }}</span>
    <b style="font-size:26px">${{ number_format($cur, 2) }}</b>
  </div>
  @if($product->reserve_price !== null && $count)
    <span style="font-size:13px;font-weight:700;color:{{ $cur >= (float) $product->reserve_price ? '#15803D' : '#B45309' }}">{{ $cur >= (float) $product->reserve_price ? 'Reserve met' : 'Reserve not met yet' }}</span>
  @endif
  @if($live)
    <span style="font-size:14px">Ends <b>{{ $product->auction_ends_at->format('M j, g:i A') }}</b> ({{ $product->auction_ends_at->diffForHumans(['parts' => 2]) }})</span>
    @if($me && $leader === $me)<span style="font-size:14px;font-weight:800;color:#15803D">You are the highest bidder.</span>@endif
    @if($mine)
      <span style="font-size:13px;color:#6B7280">This is your auction.</span>
    @elseif($me)
      <form method="POST" action="{{ route('bids.store', $product) }}" data-once style="display:flex;gap:8px;flex-wrap:wrap">@csrf
        <input name="max_amount" type="number" step="0.01" min="{{ $min }}" required placeholder="${{ number_format($min, 2) }} or more" aria-label="Your maximum bid" style="flex:1 1 160px;height:50px;border-radius:999px;border:1.5px solid #D1D5DB;padding:0 18px;font-size:16px">
        <button type="submit" style="height:50px;padding:0 24px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;font-size:16px;cursor:pointer">Place bid</button>
      </form>
      <span style="font-size:12px;color:#6B7280">Enter the most you will pay. We bid for you, only as much as needed to keep you ahead. A bid in the last {{ \App\Services\AuctionService::EXTEND_MINUTES }} minutes extends the auction (up to one hour in total), so nobody wins by bidding at the last second.</span>
    @else
      <a href="{{ route('login') }}" style="font-weight:800">Sign in to bid</a>
    @endif
  @else
    <span style="font-size:14px;font-weight:700">This auction has ended.</span>
  @endif
</div>
