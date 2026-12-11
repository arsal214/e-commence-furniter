@extends('seller.center.layout')
@section('title', 'Shipping label')

@section('content')
@php $ret = !empty($return); $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px'; $p = $parcel ?? []; @endphp
<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
  <form method="POST" action="{{ route($ret ? 'seller.orders.return-label.rates' : 'seller.orders.label.rates', $s) }}" data-once style="flex:1 1 360px;min-width:0;{{ $card }}">
    @csrf
    <b style="font-size:16px">Order {{ $s->order->tracking_number }} · {{ $ret ? 'prepaid return label' : 'package size' }}</b>
    @if($ret)<span style="font-size:13px;color:#4B5563">The buyer prints this label to send the item back to you. The addresses below are swapped on the label.</span>@endif
    <span style="font-size:13px;color:#4B5563">Ship from: {{ $s->seller->address }}, {{ $s->seller->city }} {{ $s->seller->state }} {{ $s->seller->zip }}<br>Ship to: {{ $s->order->name }}, {{ $s->order->city }} {{ $s->order->state }} {{ $s->order->zip }}</span>
    <div style="display:grid;grid-template-columns:repeat(2,1fr);gap:10px">
      <x-pg.field label="Weight (lb)" name="weight" type="number" step="0.1" min="0.1" :value="$p['weight'] ?? ''" required />
      <x-pg.field label="Length (in)" name="length" type="number" step="0.1" min="1" :value="$p['length'] ?? ''" required />
      <x-pg.field label="Width (in)" name="width" type="number" step="0.1" min="1" :value="$p['width'] ?? ''" required />
      <x-pg.field label="Height (in)" name="height" type="number" step="0.1" min="1" :value="$p['height'] ?? ''" required />
    </div>
    <button class="pg-btn" type="submit" style="align-self:flex-start">Get rates</button>
  </form>

  @if($rates !== null)
    <div style="flex:1 1 360px;min-width:0;{{ $card }}">
      <b style="font-size:16px">Choose a service</b>
      <span style="font-size:13px;color:#4B5563">The label price is taken from what you earn on this order ({{ '$' . number_format($s->net, 2) }}).</span>
      @if(!empty($why))<span class="pg-err">{{ $why }}</span>@endif
      @foreach($rates as $r)
        <form method="POST" action="{{ route($ret ? 'seller.orders.return-label.buy' : 'seller.orders.label.buy', $s) }}" data-once style="display:flex;gap:10px;align-items:center;justify-content:space-between;border:1px solid #E5E7EB;border-radius:12px;padding:10px 14px">@csrf
          <input type="hidden" name="rate" value="{{ $r['id'] }}">
          <span style="display:flex;flex-direction:column"><b>{{ $r['carrier'] }} · {{ $r['service'] }}</b><small style="color:#6B7280">{{ $r['days'] ? $r['days'] . ' ' . Str::plural('day', $r['days']) : 'Delivery time varies' }}</small></span>
          <button class="pg-btn sm" type="submit">Buy ${{ number_format($r['amount'], 2) }}</button>
        </form>
      @endforeach
    </div>
  @endif
</div>
@endsection
