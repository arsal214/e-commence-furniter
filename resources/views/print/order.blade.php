{{-- Printable order: the buyer's receipt (all sellers, with prices) or a seller's packing slip (their items only;
     a gift order leaves prices off). Opens the print dialog by itself. --}}
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex">
  <title>{{ $slip ? 'Packing slip' : 'Receipt' }} · {{ $order->tracking_number }}</title>
  <style>
    *{box-sizing:border-box}body{margin:0;font-family:'Plus Jakarta Sans',system-ui,-apple-system,Segoe UI,sans-serif;color:#111827;background:#F3F4F6}
    .sheet{max-width:780px;margin:24px auto;background:#fff;border-radius:16px;padding:36px;box-shadow:0 10px 30px -18px rgba(0,0,0,.3)}
    header{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;border-bottom:2px solid #111827;padding-bottom:18px}
    h1{margin:0;font-size:26px;letter-spacing:-.02em}.brand{font-weight:800;font-size:18px;color:#C2410C}
    .muted{color:#6B7280;font-size:13px}.cols{display:flex;gap:28px;flex-wrap:wrap;margin:22px 0}.cols>div{flex:1 1 200px}
    h2{font-size:12px;letter-spacing:.12em;text-transform:uppercase;color:#6B7280;margin:0 0 6px}
    table{width:100%;border-collapse:collapse;font-size:14px}th{text-align:left;font-size:12px;color:#6B7280;text-transform:uppercase;letter-spacing:.06em;border-bottom:1px solid #E5E7EB;padding:8px 6px}
    td{border-bottom:1px solid #F3F4F6;padding:10px 6px;vertical-align:top}td.n,th.n{text-align:right;white-space:nowrap}
    .tot{margin-left:auto;margin-top:14px;width:min(320px,100%);font-size:14px}.tot div{display:flex;justify-content:space-between;padding:4px 0}.tot .g{border-top:2px solid #111827;margin-top:6px;padding-top:8px;font-weight:800;font-size:16px}
    .gift{margin-top:20px;padding:14px 16px;border-radius:12px;background:#FDF2F8;color:#9D174D;font-size:14px}
    .bar{max-width:780px;margin:16px auto 0;display:flex;gap:10px;justify-content:flex-end}
    .bar button,.bar a{height:42px;padding:0 18px;border-radius:999px;border:1.5px solid #111827;background:#111827;color:#fff;font:inherit;font-weight:700;font-size:14px;cursor:pointer;display:flex;align-items:center;text-decoration:none}
    .bar a{background:#fff;color:#111827}
    @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;border-radius:0;padding:0}.bar{display:none}}
  </style>
</head>
<body>
  <div class="bar"><a href="{{ $back }}">← Back</a><button type="button" onclick="window.print()">Print</button></div>
  <main class="sheet">
    <header>
      <div><div class="brand">Peyton Ghalib</div><h1>{{ $slip ? 'Packing slip' : 'Receipt' }}</h1>@if($seller)<div class="muted">Sold by {{ $seller->store_name }}</div>@endif</div>
      <div class="muted" style="text-align:right">Order <b style="color:#111827">{{ $order->tracking_number }}</b><br>{{ $order->created_at->format('M j, Y') }}@unless($slip)<br>Paid by {{ ucfirst((string) $order->payment_method) }}@endunless</div>
    </header>
    <div class="cols">
      <div><h2>Ship to</h2>@if($masked)<div>{{ $order->name }}</div><div class="muted">Registry address on file</div>@else<div>{{ $order->name }}</div><div>{{ $order->address }}@if($order->address2), {{ $order->address2 }}@endif</div><div>{{ $order->city }}, {{ $order->state }} {{ $order->zip }}</div><div>{{ $order->country }}</div>@endif</div>
      @unless($slip)<div><h2>Billed to</h2><div>{{ $order->name }}</div><div class="muted">{{ $order->email }}</div></div>@endunless
    </div>
    <table>
      <thead><tr><th>Item</th><th class="n">Qty</th>@if($prices)<th class="n">Price</th><th class="n">Total</th>@endif</tr></thead>
      <tbody>
        @foreach($items as $l)
          <tr><td><b>{{ $l->name }}</b>@php $v = collect([$l->color ? 'Color: ' . $l->color : null, $l->size ? 'Size: ' . $l->size : null, $l->sku ? 'SKU: ' . $l->sku : null, $l->personalization ? 'Personalization: ' . $l->personalization : null, $l->service ? 'Delivery: ' . $l->service : null])->filter()->implode(' · '); @endphp @if($v)<div class="muted">{{ $v }}</div>@endif @if(! $slip && $l->seller)<div class="muted">Sold by {{ $l->seller->store_name }}</div>@endif</td>
            <td class="n">{{ $l->qty }}</td>@if($prices)<td class="n">${{ number_format($l->price, 2) }}</td><td class="n">${{ number_format($l->total, 2) }}</td>@endif</tr>
        @endforeach
      </tbody>
    </table>
    @if($prices && ! $slip)
      <div class="tot">
        <div><span>Subtotal</span><span>${{ number_format($order->subtotal, 2) }}</span></div>
        <div><span>Shipping</span><span>{{ (float) $order->shipping_cost > 0 ? '$' . number_format($order->shipping_cost, 2) : 'Free' }}</span></div>
        @foreach(['Discount' => $order->discount, 'Coupon' => $order->coupon_discount, 'Points' => $order->points_discount, 'Gift card' => $order->gift_card_discount] as $k => $v)@if((float) $v > 0)<div><span>{{ $k }}</span><span>−${{ number_format($v, 2) }}</span></div>@endif @endforeach
        <div class="g"><span>Total paid</span><span>${{ number_format($order->total, 2) }}</span></div>
      </div>
    @endif
    @if($order->is_gift && $order->gift_message)<div class="gift"><b>Gift message:</b> {{ $order->gift_message }}</div>@endif
    <p class="muted" style="margin-top:28px">Questions about this order? Message the seller from your account or email info@peytonghalib.com.</p>
  </main>
  <script>if (location.hash === '#print') window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
