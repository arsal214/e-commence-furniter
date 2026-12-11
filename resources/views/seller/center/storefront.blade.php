@extends('seller.center.layout')
@section('title', 'Storefront')

@section('content')
@php $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px'; @endphp

<form method="POST" action="{{ route('seller.storefront.save') }}" enctype="multipart/form-data" data-once style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
  @csrf
  <div style="flex:1 1 420px;min-width:0;{{ $card }}">
    <b style="font-size:16px">Branding</b>
    <div style="display:flex;gap:14px;align-items:center;flex-wrap:wrap">
      <span style="width:88px;height:88px;border-radius:22px;background:#111827;color:#FFFFFF;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:32px;overflow:hidden;flex:none">
        @if($seller->logo)<img src="{{ \App\Models\Product::imageUrl($seller->logo) }}" alt="Your logo" style="width:100%;height:100%;object-fit:cover">@else{{ mb_strtoupper(mb_substr($seller->store_name, 0, 1)) }}@endif
      </span>
      <span style="flex:1 1 220px;font-size:13px;color:#4B5563;line-height:1.5">{{ \App\Rules\ImageSpec::hint('logo') }}. Shown on your store, products and messages.</span>
    </div>
    <x-pg.field label="Logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp" />
    @if($seller->logo)<label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="checkbox" name="remove_logo" value="1" style="width:18px;height:18px"> Remove my logo</label>@endif
    <label class="pg-field">Store name
      <input value="{{ $seller->store_name }}" disabled>
      <span class="pg-muted" style="font-size:12px">To change your store name, contact info@peytonghalib.com. It is tied to your verified business.</span>
    </label>
    <label class="pg-field {{ $errors->has('about') ? 'has-err' : '' }}">About your store
      <textarea name="about" rows="5" maxlength="1000" style="border-radius:12px;border:1px solid #D1D5DB;padding:12px 14px;font-size:16px;font-family:inherit;resize:vertical">{{ old('about', $seller->about) }}</textarea>
      @error('about')<span class="err">{{ $message }}</span>@enderror
    </label>
    <div style="display:flex;gap:10px;flex-wrap:wrap;align-items:center">
      <button type="submit" style="height:46px;padding:0 24px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;cursor:pointer">Save storefront</button>
      @if($seller->isLive())<a href="{{ $seller->url() }}" style="font-weight:700;font-size:14px">Preview store</a>@endif
    </div>
  </div>
</form>

<div style="margin-top:16px;background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px;max-width:720px">
  <b style="font-size:16px">Store sections</b>
  <span style="font-size:13px;color:#4B5563;line-height:1.5">Group your listings, e.g. "Dining chairs" or "Gift ideas". Shoppers can browse your store by section; pick a section on each listing.</span>
  @foreach($seller->sections as $sec)
    <div style="display:flex;gap:10px;align-items:center;justify-content:space-between;border-top:1px solid #F3F4F6;padding-top:10px">
      <span><b>{{ $sec->name }}</b> <small style="color:#6B7280">· {{ $sec->products()->count() }} {{ Str::plural('listing', $sec->products()->count()) }}</small></span>
      <form method="POST" action="{{ route('seller.sections.destroy', $sec) }}" onsubmit="return confirm('Delete this section? Its listings stay on sale.')">@csrf @method('DELETE')<button class="pg-btn ghost sm" type="submit" style="color:#B91C1C">Delete</button></form>
    </div>
  @endforeach
  <form method="POST" action="{{ route('seller.sections.store') }}" data-once style="display:flex;gap:8px;flex-wrap:wrap">@csrf
    <input name="name" required maxlength="60" placeholder="New section name" aria-label="Section name" style="flex:1 1 220px;height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
    <button class="pg-btn sm" type="submit">Add section</button>
  </form>
  @error('name')<span class="pg-err">{{ $message }}</span>@enderror
</div>
@endsection
