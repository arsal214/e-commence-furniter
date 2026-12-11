{{-- Recently viewed: kept in the session by ProductController::show, newest first. --}}
@php
  $ids = array_values(array_diff(session('recently_viewed', []), [$current->id]));
  $recent = $ids ? \App\Models\Product::visible()->with('category.parent', 'seller')->whereIn('products.id', $ids)->get()->sortBy(fn ($p) => array_search($p->id, $ids))->take(8) : collect();
@endphp
@if($recent->isNotEmpty())
<section style="margin-top:48px">
  <h2 style="margin:0 0 16px;font-size:22px;font-weight:800;letter-spacing:-.02em">Recently viewed</h2>
  <div style="display:grid;grid-auto-flow:column;grid-auto-columns:minmax(150px,190px);gap:14px;overflow-x:auto;padding:2px 2px 6px">
    @foreach($recent as $p)
      <a href="{{ route('product-details', $p->slug) }}" style="display:flex;flex-direction:column;gap:6px;color:#111827">
        <span style="aspect-ratio:1;border-radius:14px;background:#F3F4F6;overflow:hidden;display:block">@if($p->image)<img src="{{ \App\Models\Product::imageUrl($p->image) }}" alt="" loading="lazy" style="width:100%;height:100%;object-fit:cover">@endif</span>
        <span style="font-size:13px;font-weight:600;line-height:1.3">{{ $p->name }}</span>
        <b style="font-size:14px">${{ number_format((float) $p->from_price, 2) }}</b>
      </a>
    @endforeach
  </div>
</section>
@endif
