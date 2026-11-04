@extends('seller.onboarding.layout', ['step' => 2])
@section('title', 'Your seller plan')

@section('content')
<span class="pg-ok">✓ Email verified</span>
<h1>Start selling on Peyton Ghalib LLC</h1>
<p class="pg-muted">One simple plan. No setup fee and no commission, so you keep what you earn.</p>

<div class="pg-plan pg-plan--hero">
  <span class="pg-plan__badge">Seller plan</span>
  <span class="pg-plan__price"><b class="price">$19.99</b><span>/ month</span></span>
  <b class="pg-plan__sub">0% commission on everything you sell</b>
  <ul class="pg-plan__list">
    <li>Unlimited listings and variants</li>
    <li>Daily payouts to your bank</li>
    <li>Coupons, flash deals and analytics</li>
    <li>Seller support</li>
  </ul>
</div>

<ol class="pg-next">
  <li class="now"><i>1</i><span><b>Subscribe</b><small>Secure online payment</small></span></li>
  <li><i>2</i><span><b>Business and bank details</b><small>Where we send your payouts</small></span></li>
  <li><i>3</i><span><b>Document review</b><small>Our team approves your documents</small></span></li>
  <li><i>4</i><span><b>Your store goes live</b><small>Start taking orders</small></span></li>
</ol>

@if($seller->subscription_status === 'active')
  <div class="pg-alert ok">Your plan is already active.</div>
@endif

@isset($clientSecret)
  <div id="checkout" class="pg-embed"></div>
@else
<form method="POST" action="{{ route('seller.plan.subscribe') }}" data-once>
  @csrf
  <button class="pg-btn" type="submit">{{ $seller->subscription_status === 'active' ? 'Continue' : 'Subscribe · $19.99/month' }}</button>
</form>
@endisset
<p class="pg-muted pg-secure">🔒 Secure payment · If a payment fails, your store is hidden until it's paid.</p>

@isset($clientSecret)
<script src="https://js.stripe.com/v3/"></script>
<script>
  Stripe(@json(config('services.stripe.key'))).initEmbeddedCheckout({ clientSecret: @json($clientSecret) })
    .then(function (c) { c.mount('#checkout'); document.getElementById('checkout').scrollIntoView({ behavior: 'smooth' }); });
</script>
@endisset
@endsection
