@extends('seller.center.layout')
@section('title', 'Shipping & return policies')

@section('content')
@php $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px'; @endphp
<p style="font-size:14px;color:#4B5563;margin:0 0 12px">Build a policy once and attach it to any listing. Listings without one use your <a href="{{ route('seller.settings') }}" style="font-weight:700">store settings</a>.</p>

<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
  <div style="flex:1 1 420px;min-width:0;{{ $card }}">
    <b style="font-size:16px">Your policies</b>
    @forelse($policies as $p)
      <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap;padding:12px 0;border-top:1px solid #F3F4F6">
        <span style="flex:1 1 220px;display:flex;flex-direction:column;gap:2px">
          <b>{{ $p->name }} <small style="font-weight:600;color:#6B7280">· {{ ucfirst($p->type) }}</small>@if($p->is_default) <small style="background:#ECFDF3;color:#15803D;border-radius:999px;padding:2px 8px">Default</small>@endif</b>
          <span style="font-size:13px;color:#4B5563">{{ $p->summary() }}</span>
        </span>
        @unless($p->is_default)
          <form method="POST" action="{{ route('seller.policies.default', $p) }}">@csrf<button class="pg-btn ghost sm" type="submit">Make default</button></form>
        @endunless
        <form method="POST" action="{{ route('seller.policies.destroy', $p) }}" onsubmit="return confirm('Delete this policy?')">@csrf @method('DELETE')<button class="pg-btn ghost sm" type="submit" style="color:#B91C1C">Delete</button></form>
      </div>
    @empty
      <span style="color:#6B7280;font-size:14px">No policies yet. Create one on the right.</span>
    @endforelse
  </div>

  <form method="POST" action="{{ route('seller.policies.store') }}" data-once style="flex:1 1 340px;min-width:0;{{ $card }}">
    @csrf
    <b style="font-size:16px">New policy</b>
    <label class="pg-field">Type
      <select name="type" id="pol-type">
        <option value="shipping" @selected(old('type') !== 'return')>Shipping</option>
        <option value="return" @selected(old('type') === 'return')>Returns</option>
      </select>
    </label>
    <x-pg.field label="Policy name" name="name" placeholder="e.g. Free 2-day handling, Large furniture" required />
    <div data-pol="shipping" style="display:flex;flex-direction:column;gap:12px">
      <label class="pg-field">Handling time
        <select name="handling_days">@foreach($handling as $d => $l)<option value="{{ $d }}" @selected(old('handling_days') == $d)>{{ $l }}</option>@endforeach</select>
      </label>
      <x-pg.field label="Carriers / services (optional)" name="services" placeholder="USPS Priority, UPS Ground" />
      <x-pg.field label="Shipping cost (USD, empty = free)" name="shipping_cost" type="number" step="0.01" min="0" inputmode="decimal" />
      <x-pg.field label="Each additional item (empty = same)" name="shipping_cost_each" type="number" step="0.01" min="0" inputmode="decimal" />
      <span style="font-size:12px;color:#6B7280">Used by listings that have no shipping cost of their own.</span>
    </div>
    <div data-pol="return" style="display:flex;flex-direction:column;gap:12px">
      <label style="display:flex;gap:10px;align-items:center;font-weight:600;font-size:14px"><input type="checkbox" name="accepts_returns" value="1" @checked(old('accepts_returns', true)) style="width:18px;height:18px"> Accept change-of-mind returns</label>
      <label class="pg-field">Return window
        <select name="return_window_days">@foreach($windows as $w)<option value="{{ $w }}" @selected(old('return_window_days') == $w)>{{ $w }} days</option>@endforeach</select>
      </label>
      <label class="pg-field">Return shipping paid by
        <select name="return_shipping_payer"><option value="buyer">Buyer</option><option value="seller" @selected(old('return_shipping_payer') === 'seller')>Me (seller)</option></select>
      </label>
      <span style="font-size:12px;color:#6B7280">Damaged, defective or wrong items must always be accepted.</span>
    </div>
    <button class="pg-btn" type="submit" style="align-self:flex-start">Save policy</button>
  </form>
</div>
<script>
  (function () {
    var t = document.getElementById('pol-type');
    function show() { document.querySelectorAll('[data-pol]').forEach(function (b) { b.style.display = b.dataset.pol === t.value ? 'flex' : 'none'; }); }
    t.addEventListener('change', show); show();
  })();
</script>
@endsection
