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
    *{box-sizing:border-box;-webkit-print-color-adjust:exact;print-color-adjust:exact}
    body{margin:0;font-family:'Plus Jakarta Sans',system-ui,-apple-system,Segoe UI,sans-serif;color:#111827;background:#EEF0F4}
    .sheet{max-width:800px;margin:20px auto 40px;background:#fff;border-radius:20px;overflow:hidden;box-shadow:0 24px 60px -28px rgba(15,23,42,.35)}
    header{display:flex;justify-content:space-between;gap:24px;flex-wrap:wrap;align-items:center;padding:32px 40px;background:linear-gradient(135deg,#0B1220,#1E293B);color:#fff;border-bottom:4px solid #EA580C}
    .brand{display:flex;gap:12px;align-items:center;font-weight:800;font-size:18px}
    .mark{width:44px;height:44px;border-radius:12px;background:linear-gradient(135deg,#F97316,#C2410C);display:flex;align-items:center;justify-content:center;font-size:15px}
    .brand small{display:block;font-size:11px;font-weight:500;color:#94A3B8}
    h1{margin:0;text-align:right;font-size:30px;font-weight:300;letter-spacing:.18em;text-transform:uppercase}
    .content{padding:30px 40px 34px}
    .meta{display:flex;flex-wrap:wrap;gap:16px 36px;align-items:center;padding-bottom:22px;border-bottom:1px solid #E5E7EB}
    .meta b{display:block;font-size:14px}
    .paid{margin-left:auto;border-radius:999px;background:#ECFDF3;color:#15803D;font-size:12px;font-weight:800;letter-spacing:.1em;padding:8px 16px}
    h2{font-size:11px;letter-spacing:.14em;text-transform:uppercase;color:#9CA3AF;margin:0 0 6px}
    .muted{color:#6B7280;font-size:12.5px;line-height:1.6}
    .cols{display:flex;gap:16px;flex-wrap:wrap;margin:22px 0 26px}
    .cols>div{flex:1 1 220px;background:#F8FAFC;border:1px solid #EEF0F4;border-radius:14px;padding:16px 18px;font-size:14px;line-height:1.6;overflow-wrap:anywhere}
    table{width:100%;border-collapse:collapse;font-size:13.5px}
    th{text-align:left;font-size:11px;color:#9CA3AF;text-transform:uppercase;letter-spacing:.1em;border-bottom:2px solid #111827;padding:0 6px 10px}
    td{border-bottom:1px solid #EEF0F4;padding:16px 6px;vertical-align:top}
    tr{break-inside:avoid}
    td.n,th.n{text-align:right;white-space:nowrap}
    .item{display:flex;gap:14px}
    .item img{width:58px;height:58px;flex:none;object-fit:cover;border-radius:10px;border:1px solid #EEF0F4}
    .tot{margin:18px 0 0 auto;width:min(320px,100%);font-size:14px;break-inside:avoid}
    .tot div{display:flex;justify-content:space-between;padding:5px 10px;color:#4B5563}
    .tot .g{margin-top:10px;padding:16px 18px;border-radius:14px;background:#111827;color:#fff;font-weight:800;font-size:18px}
    .gift{margin-top:22px;padding:14px 16px;border-radius:12px;background:#FDF2F8;color:#9D174D;font-size:14px}
    footer{margin-top:34px;padding-top:22px;border-top:1px solid #E5E7EB;text-align:center}
    footer b{display:block;font-size:15px;margin-bottom:4px}
    .bar{max-width:800px;margin:16px auto 0;padding:0 8px;display:flex;gap:10px;justify-content:flex-end}
    .bar button,.bar a{height:42px;padding:0 20px;border-radius:999px;border:1.5px solid #111827;background:#111827;color:#fff;font:inherit;font-weight:700;font-size:14px;cursor:pointer;display:flex;align-items:center;text-decoration:none}
    .bar a{background:#fff;color:#111827}
    @media(max-width:560px){header,.content{padding-left:20px;padding-right:20px}h1{text-align:left}.item img{display:none}}
    /* No page margin, so the browser cannot print its own title and address on the sheet. */
    @page{margin:0}
    @media print{body{background:#fff}.sheet{box-shadow:none;margin:0;max-width:none;border-radius:0}.bar{display:none}header{flex-wrap:nowrap}h1{text-align:right}.item img{display:block}}
  </style>
</head>
<body>
  <div class="bar"><a href="{{ $back }}">← Back</a><button type="button" onclick="window.print()">Print</button></div>
  <main class="sheet">
    <header>
      <div class="brand"><span class="mark">PG</span><span>Peyton Ghalib<small>peytonghalib.com</small></span></div>
      <h1>{{ $slip ? 'Packing slip' : 'Receipt' }}</h1>
    </header>
    <div class="content">
    <div class="meta">
      <div><h2>Order</h2><b>{{ $order->tracking_number }}</b></div>
      <div><h2>Date</h2><b>{{ $order->created_at->format('M j, Y') }}</b></div>
      @unless($slip)<div><h2>Payment</h2><b>{{ $order->paymentLabel() }}</b></div>@endunless
      @if($seller)<div><h2>Sold by</h2><b>{{ $seller->store_name }}</b></div>@endif
      @if(! $slip && $order->payment_status === 'paid')<span class="paid">✓ PAID</span>@endif
    </div>
    <div class="cols">
      <div><h2>Ship to</h2>@if($masked)<b>{{ $order->name }}</b><div class="muted">Registry address on file</div>@else<b>{{ $order->name }}</b><div>{{ $order->address }}@if($order->address2), {{ $order->address2 }}@endif</div><div>{{ $order->city }}, {{ $order->state }} {{ $order->zip }}</div><div>{{ $order->country }}</div>@endif</div>
      @unless($slip)<div><h2>Billed to</h2><b>{{ $order->name }}</b><div class="muted">{{ $order->email }}</div></div>@endunless
    </div>
    <table>
      <thead><tr><th>Item</th><th class="n">Qty</th>@if($prices)<th class="n">Price</th><th class="n">Total</th>@endif</tr></thead>
      <tbody>
        @foreach($items as $l)
          <tr><td><div class="item">@if($l->product?->image)<img src="{{ \App\Models\Product::imageUrl($l->product->image) }}" alt="">@endif<div><b>{{ $l->name }}</b>@php $v = collect([$l->color ? 'Color: ' . $l->color : null, $l->size ? 'Size: ' . $l->size : null, $l->sku ? 'SKU: ' . $l->sku : null, $l->personalization ? 'Personalization: ' . $l->personalization : null, $l->service ? 'Delivery: ' . $l->service : null])->filter()->implode(' · '); @endphp @if($v)<div class="muted">{{ $v }}</div>@endif @if(! $slip && $l->seller)<div class="muted">Sold by {{ $l->seller->store_name }}</div>@endif</div></div></td>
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
    <footer><b>Thank you for your order.</b><span class="muted">Questions about this order? Message the seller from your account or email info@peytonghalib.com.</span></footer>
    </div>
  </main>
  <script>if (location.hash === '#print') window.addEventListener('load', function () { window.print(); });</script>
</body>
</html>
