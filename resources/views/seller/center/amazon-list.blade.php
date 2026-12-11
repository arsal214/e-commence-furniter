@extends('seller.center.layout')
@section('title', 'List on Amazon')

@section('content')
@php $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px;max-width:820px'; @endphp
<div style="{{ $card }}">
  <span style="display:flex;flex-direction:column;gap:2px"><b>{{ $p->name }}</b><small style="color:#6B7280">{{ $p->stock }} in stock · {{ \App\Models\Product::CONDITIONS[$p->condition ?? 'new'] ?? 'New' }} · ${{ number_format((float) $p->price, 2) }} here</small></span>
  <span style="font-size:13px;color:#4B5563;line-height:1.5">On Amazon you sell on an existing product page. Find the page that is <b>exactly</b> your item (same brand, model and size); searching by the barcode (UPC/EAN) is the surest way.</span>
  @if($missing)
    <span class="pg-err">{{ $missing }}</span>
  @else
    <form method="GET" action="{{ route('seller.amazon.list', $p) }}" style="display:flex;gap:8px;flex-wrap:wrap">
      <input name="q" value="{{ $q }}" maxlength="200" aria-label="Search Amazon" placeholder="Search Amazon" style="flex:1 1 260px;height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
      <input name="upc" value="{{ $upc }}" inputmode="numeric" maxlength="13" aria-label="UPC or EAN" placeholder="UPC / EAN (optional)" style="flex:0 1 180px;height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
      <button class="pg-btn sm ghost" type="submit">Search</button>
    </form>
    @error('upc')<span class="pg-err">{{ $message }}</span>@enderror
    @if($error)<span class="pg-err">Amazon did not answer: {{ $error }}</span>@endif
    @if($results)
      <form method="POST" action="{{ route('seller.amazon.list.store', $p) }}" data-once style="display:flex;flex-direction:column;gap:10px">@csrf
        @foreach($results as $r)
          <label style="display:flex;gap:12px;align-items:center;border:1px solid #E5E7EB;border-radius:14px;padding:10px 12px;cursor:pointer">
            <input type="radio" name="asin" value="{{ $r['asin'] }}" required @checked(old('asin') === $r['asin'])>
            @if($r['image'])<img src="{{ $r['image'] }}" alt="" style="width:56px;height:56px;object-fit:contain;flex:none">@endif
            <span style="display:flex;flex-direction:column;gap:2px;min-width:0"><b style="font-size:14px">{{ $r['title'] }}</b><small style="color:#6B7280">{{ $r['brand'] }} · ASIN {{ $r['asin'] }}</small></span>
          </label>
        @endforeach
        <x-pg.field label="Price on Amazon (USD)" name="price" type="number" step="0.01" min="0.99" :value="old('price', number_format((float) $p->effective_price, 2, '.', ''))" hint="You can charge more on Amazon to cover its fees." required />
        <label style="display:flex;gap:8px;align-items:flex-start;font-size:14px"><input type="checkbox" name="confirm" value="1" required style="margin-top:3px"> My item is exactly the product I chose, in the condition shown above. Listing on the wrong product can get an Amazon account suspended.</label>
        <span style="font-size:13px;color:#4B5563">All {{ $p->stock }} in stock are offered, shipped by you. A sale on either site lowers stock on both. Amazon fees are charged by Amazon.</span>
        <button class="pg-btn" type="submit" style="align-self:flex-start">List on Amazon</button>
      </form>
    @elseif(! $error)
      <span style="font-size:14px;color:#6B7280">No matching Amazon product. Try other words or the barcode. Brand-new products that are not on Amazon yet must be created in Seller Central.</span>
    @endif
  @endif
</div>
@endsection
