@extends('layouts.pg')
@section('title', $list->name)
@section('meta_description', ($list->type === 'registry' ? 'Gift registry' : 'List') . ' by ' . ($list->user?->name ?? 'a shopper'))

@section('content')
<div style="max-width:1100px;margin:0 auto;padding:32px 16px;display:flex;flex-direction:column;gap:18px">
  <div>
    <span style="font-size:13px;font-weight:800;color:#C2410C;text-transform:uppercase;letter-spacing:.06em">{{ $list->type === 'registry' ? 'Gift registry' : 'List' }}</span>
    <h1 style="margin:4px 0 0;font-size:30px;font-weight:800;letter-spacing:-.02em">{{ $list->name }}</h1>
    <span style="font-size:14px;color:#4B5563">By {{ Str::before($list->user?->name ?? 'A shopper', ' ') }}@if($list->event_date) · {{ $list->event_date->format('F j, Y') }}@endif</span>
  </div>
  @php $items = $list->items->filter(fn ($i) => $i->product); @endphp
  @forelse($items as $i)
    @php $p = $i->product; $got = (int) ($bought[$p->id] ?? 0); $left = max(0, $i->qty_wanted - $got); @endphp
    <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap;border:1px solid #E5E7EB;border-radius:18px;padding:14px">
      <a href="{{ route('product-details', $p->slug) }}" style="flex:none;width:84px;height:84px;border-radius:12px;overflow:hidden;background:#F3F4F6">@if($p->image)<img src="{{ \App\Models\Product::imageUrl($p->image) }}" alt="" style="width:100%;height:100%;object-fit:cover">@endif</a>
      <span style="flex:1 1 220px;display:flex;flex-direction:column;gap:4px">
        <a href="{{ route('product-details', $p->slug) }}" style="font-weight:700;color:#111827">{{ $p->name }}</a>
        <b>${{ number_format((float) $p->effective_price, 2) }}</b>
        @if($list->type === 'registry')<span style="font-size:13px;color:{{ $left ? '#4B5563' : '#15803D' }}">{{ $left ? "Wants {$i->qty_wanted} · {$got} bought" : 'All bought, thank you!' }}</span>@endif
        @if($i->note)<span style="font-size:13px;color:#6B7280">“{{ $i->note }}”</span>@endif
      </span>
      @if(! $p->isAuction() && (int) $p->stock > 0 && ($list->type !== 'registry' || $left))
        <form method="POST" action="{{ route('cart.add') }}">@csrf
          <input type="hidden" name="product_id" value="{{ $p->uuid ?? $p->id }}"><input type="hidden" name="qty" value="1">
          @if($list->type === 'registry')<input type="hidden" name="list" value="{{ $list->uuid }}">@endif
          <button type="submit" style="height:44px;padding:0 20px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;cursor:pointer">{{ $list->type === 'registry' ? 'Buy as a gift' : 'Add to cart' }}</button>
        </form>
      @endif
      @if($owner)
        <form method="POST" action="{{ route('lists.items.destroy', [$list, $i->id]) }}">@csrf @method('DELETE')<button type="submit" style="height:44px;padding:0 16px;border-radius:999px;border:1.5px solid #D1D5DB;background:#FFFFFF;font-weight:700;cursor:pointer">Remove</button></form>
      @endif
    </div>
  @empty
    <p style="color:#4B5563">Nothing here yet.@if($owner) Add items from any product page.@endif</p>
  @endforelse
</div>
@endsection
