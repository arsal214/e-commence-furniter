@extends('seller.center.layout')
@section('title', 'Products')

@section('content')
<div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
  <span style="font-size:14px;color:#4B5563">{{ $liveCount }} live · {{ $reviewCount }} in review · new listings are reviewed before going live</span>
  <div style="margin-left:auto;display:flex;gap:8px">
    <a href="{{ route('seller.products.import') }}" style="height:42px;padding:0 18px;border-radius:999px;border:1.5px solid #111827;color:#111827;font-weight:800;font-size:13px;display:flex;align-items:center">Bulk upload (CSV)</a>
    <a href="{{ route('seller.products.create') }}" style="height:42px;padding:0 18px;border-radius:999px;background:#C2410C;color:#FFFFFF;font-weight:800;font-size:13px;display:flex;align-items:center">+ Add product</a>
  </div>
</div>

<div class="sc-tabs">
  @foreach([null => 'All', 'live' => 'Live', 'review' => 'In review', 'draft' => 'Drafts', 'unsold' => 'Unsold / ended', 'scheduled' => 'Scheduled', 'low' => 'Low stock (' . $lowCount . ')', 'rejected' => 'Rejected'] as $key => $label)
    <a href="{{ route('seller.products.index', $key ? ['status' => $key] : []) }}" class="{{ $status == $key ? 'on' : '' }}">{{ $label }}</a>
  @endforeach
</div>

<form method="POST" action="{{ route('seller.products.bulk') }}" id="bulk" data-once class="sc-bulk">@csrf
  <label class="sc-bulk__all"><input type="checkbox" id="bulk-all" aria-label="Select all"> Select all</label>
  <span class="sc-bulk__sep" aria-hidden="true"></span>
  <select name="action" aria-label="Bulk change">
    <option value="price_pct">Change price by %</option>
    <option value="price_set">Set price to $</option>
    <option value="stock_set">Set quantity to</option>
    <option value="end">End listings</option>
    <option value="relist">Relist</option>
  </select>
  <input name="value" type="number" step="0.01" placeholder="Value, e.g. -10" aria-label="Value">
  <button type="submit" class="pg-btn sm">Apply to selected</button>
  @error('ids')<span class="pg-err">{{ $message }}</span>@enderror @error('value')<span class="pg-err">{{ $message }}</span>@enderror
</form>

<div style="background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;overflow:hidden">
  @forelse($products as $p)
    @php
      [$tag, $bg, $fg] = match (true) {
        $p->moderation_status === 'draft' => ['Draft', '#E0E7FF', '#3730A3'],
        $p->starts_at?->isFuture() && $p->is_active => ['Starts ' . $p->starts_at->format('M j'), '#E0F2FE', '#075985'],
        in_array($p->moderation_status, ['pending', 'flagged']) => ['In review', '#FEF3C7', '#92400E'],
        $p->moderation_status === 'removed' => ['Rejected', '#FEE2E2', '#B91C1C'],
        ! $p->is_active => ['Ended', '#F3F4F6', '#374151'],
        default => ['Live', '#ECFDF3', '#15803D'],
      };
      $stock = (int) ($p->variants_count ? ($p->color_stock ?: $p->size_stock) : $p->stock);
    @endphp
    <div style="display:flex;gap:14px;padding:14px 18px;border-bottom:1px solid #F3F4F6;align-items:center;flex-wrap:wrap">
      <input type="checkbox" name="ids[]" value="{{ $p->id }}" form="bulk" data-bulk aria-label="Select {{ $p->name }}" style="width:18px;height:18px">
      <a href="{{ route('seller.products.edit', $p) }}" class="sc-thumb" style="width:56px;height:56px;border-radius:12px;background:#F6EBDD;flex:none;overflow:hidden">@if($p->image)<img src="{{ \App\Models\Product::imageUrl($p->image) }}" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover">@endif</a>
      <span style="flex:1 1 220px;display:flex;flex-direction:column;gap:2px;min-width:0">
        <b style="font-size:14px">{{ $p->name }}</b>
        <span style="font-size:12px;color:#6B7280">{{ $p->sku ?: 'No SKU' }} · {{ $p->variants_count ? $p->variants_count . ' ' . \Illuminate\Support\Str::plural('option', $p->variants_count) : 'No options' }}</span>
        @if($p->moderation_status === 'removed' && $p->moderation_note)<span style="font-size:12px;color:#B91C1C;font-weight:600">{{ $p->moderation_note }}</span>@endif
      </span>
      <span style="flex:0 0 100px;font-size:14px;font-weight:700">${{ number_format($p->effective_price, 2) }}</span>
      <span style="flex:0 0 110px;font-size:13px;font-weight:600;color:{{ $stock <= 0 ? '#B91C1C' : ($stock <= 5 ? '#92400E' : '#374151') }}">{{ $stock <= 0 ? 'Out of stock' : $stock . ' in stock' }}</span>
      <span style="flex:0 0 90px;font-size:13px;color:#4B5563">{{ (int) $p->sold_qty }} sold</span>
      <span style="flex:0 0 130px;font-size:13px;color:#4B5563" title="Product page views (one per visitor visit) and the share of views that became a sale">👁 {{ number_format($p->views_count) }} views @if($p->views_count >= 20)<small>· {{ round(min(100, (int) $p->sold_qty / $p->views_count * 100), 1) }}% buy</small>@endif</span>
      <span style="flex:0 0 auto;height:26px;padding:0 10px;border-radius:999px;background:{{ $bg }};color:{{ $fg }};font-size:12px;font-weight:800;display:flex;align-items:center">{{ $tag }}</span>
      <a href="{{ route('seller.products.edit', $p) }}" style="font-size:13px;font-weight:700">{{ $p->moderation_status === 'draft' ? 'Finish draft' : 'Edit' }}</a>
      <a href="{{ route('seller.products.create', ['from' => $p->id]) }}" style="font-size:13px;font-weight:700;color:#4B5563">Sell similar</a>
      @if($ebayLinks !== null && isset($ebayLinks[$p->id]))
        <a href="https://www.ebay.com/itm/{{ $ebayLinks[$p->id] }}" target="_blank" rel="noopener" style="font-size:13px;font-weight:700;color:#15803D">On eBay ↗</a>
        <form method="POST" action="{{ route('seller.ebay.end', $p) }}" onsubmit="return confirm('End this listing on eBay? It stays for sale here.')">@csrf<button type="submit" style="border:0;background:none;padding:0;font-size:13px;font-weight:700;color:#B91C1C;cursor:pointer">End on eBay</button></form>
      @elseif($ebayLinks !== null && $tag === 'Live' && ! $p->variants_count && ! $p->isAuction())
        <a href="{{ route('seller.ebay.list', $p) }}" style="font-size:13px;font-weight:700;color:#1D4ED8">List on eBay</a>
      @endif
      @if($amazonLinks !== null && isset($amazonLinks[$p->id]))
        <span style="font-size:13px;font-weight:700;color:#15803D">On Amazon · {{ $amazonLinks[$p->id]->external_id }}</span>
        @if($amazonLinks[$p->id]->exported)
          <form method="POST" action="{{ route('seller.amazon.end', $p) }}" onsubmit="return confirm('Remove this listing from Amazon? It stays for sale here.')">@csrf<button type="submit" style="border:0;background:none;padding:0;font-size:13px;font-weight:700;color:#B91C1C;cursor:pointer">Remove from Amazon</button></form>
        @endif
      @elseif($amazonLinks !== null && $tag === 'Live' && ! $p->variants_count && ! $p->isAuction() && $p->condition !== 'for_parts')
        <a href="{{ route('seller.amazon.list', $p) }}" style="font-size:13px;font-weight:700;color:#C2410C">List on Amazon</a>
      @endif
      @if($p->wishlists_count && $tag === 'Live')
        <details>
          <summary style="cursor:pointer;font-size:13px;font-weight:700;color:#C2410C;list-style:none">Offer to {{ $p->wishlists_count }} {{ Str::plural('watcher', $p->wishlists_count) }}</summary>
          <form method="POST" action="{{ route('seller.products.watcher-offer', $p) }}" data-once style="display:flex;gap:6px;align-items:center;margin-top:6px">@csrf
            <input name="percent" type="number" min="5" max="70" required placeholder="% off" aria-label="Percent off" style="width:80px;height:34px;border-radius:10px;border:1px solid #D1D5DB;padding:0 8px">
            <button type="submit" class="pg-btn sm">Send</button>
          </form>
        </details>
      @endif
      @if($p->isAuction() && $p->auction_closed_at && ($sc = \App\Services\AuctionService::secondChance($p)) instanceof \App\Models\Bid)
        <form method="POST" action="{{ route('seller.products.second-chance', $p) }}" data-once>@csrf
          <button type="submit" class="pg-btn sm ghost" title="Offer it to the next bidder at their highest bid">Second chance offer · ${{ number_format((float) $sc->max_amount, 2) }}</button>
        </form>
      @endif
      @if(! in_array($p->moderation_status, ['draft', 'removed'], true) && (! $p->is_active || $stock <= 0))
        <form method="POST" action="{{ route('seller.products.relist', $p) }}" data-once style="display:flex;gap:6px;align-items:center">@csrf
          @if($stock <= 0 && ! $p->variants_count)<input name="stock" type="number" min="1" required placeholder="Qty" aria-label="Quantity to relist" style="width:72px;height:34px;border-radius:10px;border:1px solid #D1D5DB;padding:0 8px">@endif
          <button type="submit" class="pg-btn sm">Relist</button>
        </form>
      @endif
    </div>
  @empty
    <p style="padding:20px;margin:0;color:#4B5563">No products here yet. <a href="{{ route('seller.products.create') }}" style="font-weight:700">Add your first product</a>.</p>
  @endforelse
</div>
{{ $products->links() }}
<script>
  document.getElementById('bulk-all').addEventListener('change', function (e) {
    document.querySelectorAll('[data-bulk]').forEach(function (c) { c.checked = e.target.checked; });
  });
</script>
@endsection
