@extends('seller.center.layout')
@section('title', 'List on eBay')

@section('content')
@php $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px;max-width:760px'; @endphp
<div style="{{ $card }}">
  <div style="display:flex;gap:14px;align-items:center">
    @if($p->image)<img src="{{ \App\Models\Product::imageUrl($p->image) }}" alt="" style="width:72px;height:72px;border-radius:12px;object-fit:cover">@endif
    <span style="display:flex;flex-direction:column;gap:2px"><b>{{ $p->name }}</b><small style="color:#6B7280">{{ $p->stock }} in stock · {{ \App\Models\Product::CONDITIONS[$p->condition ?? 'new'] ?? 'New' }} · ${{ number_format((float) $p->price, 2) }} here</small></span>
  </div>
  @if($missing)
    <span class="pg-err">{{ $missing }}</span>
  @elseif($error)
    <span class="pg-err">eBay did not answer: {{ $error }}</span>
    <span style="font-size:13px;color:#4B5563">If this keeps happening, disconnect and connect eBay again on the <a href="{{ route('seller.channels') }}" style="font-weight:700">eBay &amp; Amazon</a> page.</span>
  @elseif(collect($policies)->contains(fn ($l) => empty($l)))
    <span class="pg-err">Your eBay account needs a payment, a return and a shipping policy first.</span>
    <a href="https://www.bizpolicy.ebay.com/businesspolicy/manage" target="_blank" rel="noopener" style="font-weight:700">Create them on eBay</a>, then reload this page.
  @else
    <form method="POST" action="{{ route('seller.ebay.list.store', $p) }}" data-once style="display:flex;flex-direction:column;gap:12px">@csrf
      <x-pg.field label="eBay title (max 80 characters)" name="title" :value="mb_substr($p->name, 0, 80)" maxlength="80" required />
      <label class="pg-field {{ $errors->has('category_id') ? 'has-err' : '' }}">eBay category
        <select name="category_id" required>
          @forelse($categories as $cat)<option value="{{ $cat['id'] }}" @selected(old('category_id') == $cat['id'])>{{ $cat['name'] }}</option>@empty<option value="">eBay had no suggestion: change the title and reload</option>@endforelse
        </select>
        <small class="pg-muted">Suggested by eBay from your title.</small>
        @error('category_id')<span class="err">{{ $message }}</span>@enderror
      </label>
      <x-pg.field label="Price on eBay (USD)" name="price" type="number" step="0.01" min="0.99" :value="old('price', number_format((float) $p->effective_price, 2, '.', ''))" hint="You can charge more on eBay to cover its fees." required />
      @foreach(['payment' => 'Payment policy', 'return' => 'Return policy', 'shipping' => 'Shipping policy'] as $type => $label)
        <label class="pg-field {{ $errors->has($type . '_policy') ? 'has-err' : '' }}">{{ $label }}
          <select name="{{ $type }}_policy" required>@foreach($policies[$type] as $id => $name)<option value="{{ $id }}" @selected(old($type . '_policy') == $id)>{{ $name }}</option>@endforeach</select>
          @error($type . '_policy')<span class="err">{{ $message }}</span>@enderror
        </label>
      @endforeach
      <span style="font-size:13px;color:#4B5563;line-height:1.5">We send your photos, description, condition, brand and item details, and list all {{ $p->stock }} in stock as Good 'Til Cancelled. A sale on either site lowers stock on both. eBay fees are charged by eBay.</span>
      <button class="pg-btn" type="submit" style="align-self:flex-start">List on eBay</button>
    </form>
  @endif
</div>
@endsection
