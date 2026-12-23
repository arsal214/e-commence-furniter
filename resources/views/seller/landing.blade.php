@extends('seller.layout')
@section('title', 'Sell on Peyton Ghalib | ' . config('marketplace.commission_percent') . '% Commission, No Monthly Fee')
@section('description', 'Open your US online store on Peyton Ghalib. No monthly fee, just ' . config('marketplace.commission_percent') . '% commission when you sell, and payouts to your US bank.')

@section('content')
<section class="pg-hero"><div class="pg-wide pg-hero__in">
  <div>
    <span class="pg-eyebrow">FOR US BUSINESSES</span>
    <h1>Sell to American shoppers. Pay only when you sell.</h1>
    <p>No monthly fee. Just {{ config('marketplace.commission_percent') }}% commission on each sale. Daily, weekly or monthly payouts to your US bank for delivered orders.</p>
    <div class="pg-actions">
      <a class="pg-btn" href="{{ route('seller.signup') }}">Open your store</a>
    </div>
    <small>Free to open · US-registered businesses only</small>
  </div>

  <div class="pg-calc" data-calc data-rate="{{ config('marketplace.commission_percent') / 100 }}">
    <b>See what you keep</b>
    <label>Your monthly sales: <b data-sales>$5,000</b>
      <input type="range" min="500" max="50000" step="500" value="5000" aria-label="Monthly sales">
    </label>
    <div class="pg-calc__rows">
      <div><span>Monthly fee</span><b>$0.00</b></div>
      <div><span>Commission ({{ config('marketplace.commission_percent') }}%)</span><b data-comm>$500.00</b></div>
      <div class="total"><b>You keep</b><b data-keep>$4,500.00</b></div>
    </div>
    <p>Card processing is included. Promoted listings add {{ config('marketplace.promoted_percent') }}% while switched on.</p>
  </div>
</div></section>

<section class="pg-sec"><div class="pg-wide">
  <h2>Open your store in 5 steps</h2>
  <div class="pg-cards">
    @foreach($steps as $i => [$h, $p])
      <div class="pg-tile"><span class="pg-num">{{ $i + 1 }}</span><b>{{ $h }}</b><span>{{ $p }}</span></div>
    @endforeach
  </div>
</div></section>

<section class="pg-sec alt"><div class="pg-wide">
  <h2>Everything included</h2>
  <div class="pg-cards">
    @foreach($features as [$h, $p])
      <div class="pg-tile"><b>{{ $h }}</b><span>{{ $p }}</span></div>
    @endforeach
  </div>
</div></section>

<section class="pg-sec"><div class="pg-wide">
  <h2>Grow your level, unlock more</h2>
  <p class="pg-muted">Levels are based on your total delivered sales.</p>
  <div class="pg-cards four">
    @foreach($levels as [$name, $min, $perks])
      <div class="pg-tile"><span class="pg-muted">{{ $name }}</span><b class="big">{{ $min }}</b><span class="pg-muted">total sales</span>
        @foreach($perks as $perk)<span class="pg-check">✓ {{ $perk }}</span>@endforeach
      </div>
    @endforeach
  </div>
</div></section>

<section class="pg-sec alt"><div class="pg-wide pg-two">
  <div>
    <h2>What you'll need</h2>
    @foreach($needs as [$h, $p])<p class="pg-check"><span>✓</span><span><b>{{ $h }}</b> · {{ $p }}</span></p>@endforeach
  </div>
  <div>
    <h2>Seller FAQ</h2>
    @foreach($faq as [$q, $a])
      <details class="pg-faq"><summary>{{ $q }}</summary><p>{{ $a }}</p></details>
    @endforeach
  </div>
</div></section>

<section class="pg-sec"><div class="pg-wide pg-cta">
  <div><b>Ready to open your store?</b><span>Most applications are reviewed within 1–2 business days.</span></div>
  <a class="pg-btn" href="{{ route('seller.signup') }}">Start selling</a>
</div></section>

<script>
  // Calculator is progressive enhancement: the static numbers above are already correct for $5,000.
  (function () {
    var box = document.querySelector('[data-calc]'); if (!box) return;
    var rate = parseFloat(box.dataset.rate), range = box.querySelector('input');
    var money = function (n) { return '$' + n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    range.addEventListener('input', function () {
      var s = +range.value;
      box.querySelector('[data-sales]').textContent = '$' + s.toLocaleString('en-US');
      box.querySelector('[data-comm]').textContent = money(s * rate);
      box.querySelector('[data-keep]').textContent = money(s - s * rate);
    });
  })();
</script>
@endsection
