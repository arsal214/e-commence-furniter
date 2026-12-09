@extends('seller.onboarding.layout', ['step' => 5])
@section('title', 'Application submitted')

@section('content')
<div class="ob-hero" aria-hidden="true">⏳</div>
<h1>Application submitted</h1>
<p class="pg-muted">Our team reviews every seller by hand, usually within 1–2 business days. We'll email you the moment you're approved.</p>

<ul class="ob-checks">
  @foreach([
    'Email verified' => true,
    'Business details, registration certificate and proof of address' => $seller->documents->contains('type', 'registration') && $seller->documents->contains('type', 'address_proof'),
    'Owner details and ID' => $seller->documents->contains('type', 'id_front'),
    'Bank account' => (bool) $seller->stripe_account_id,
    'Business and bank verified by Stripe' => $seller->stripe_payouts_enabled,
  ] as $label => $ok)
    <li><span>{{ $label }}</span><b class="{{ $ok ? 'ok' : '' }}">{{ $ok ? '✓ Done' : 'Missing' }}</b></li>
  @endforeach
</ul>
@if(! $seller->stripe_payouts_enabled && $seller->stripe_account_id)
  <p class="pg-muted">Stripe is still checking your business and bank details. <a href="{{ route('seller.bank') }}">Add any missing information</a>.</p>
@endif
<p class="pg-muted">Status: <b>{{ str_replace('_', ' ', $seller->status) }}</b></p>
@endsection
