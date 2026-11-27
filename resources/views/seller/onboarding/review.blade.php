@extends('seller.onboarding.layout', ['step' => 6])
@section('title', 'Application submitted')

@section('content')
<div style="font-size:34px">⏳</div>
<h1>Application submitted</h1>
<p class="pg-muted">Our team reviews every seller by hand, usually within 1–2 business days. We'll email you the moment you're approved.</p>

<ul style="list-style:none;margin:0;padding:0;display:flex;flex-direction:column;gap:8px;font-size:14px">
  @foreach([
    'Email verified' => true,
    'Seller plan, $19.99/month' => $seller->subscription_status === 'active',
    'Business details, registration certificate and proof of address' => $seller->documents->contains('type', 'registration') && $seller->documents->contains('type', 'address_proof'),
    'Owner details and ID' => $seller->documents->contains('type', 'id_front'),
    'Bank account' => (bool) $seller->stripe_account_id,
    'Business and bank verified by Stripe' => $seller->stripe_payouts_enabled,
    'Owner ID and selfie check' => $seller->identity_status === 'verified',
  ] as $label => $ok)
    <li style="display:flex;justify-content:space-between;gap:12px"><span>{{ $label }}</span><b style="color:{{ $ok ? 'var(--pg-ok)' : 'var(--pg-warn)' }}">{{ $ok ? '✓ Done' : 'Missing' }}</b></li>
  @endforeach
</ul>
@if($seller->identity_status === 'processing')
  <p class="pg-muted" role="status">Your ID check is being reviewed. Refresh this page in a few minutes.</p>
@elseif($seller->identity_status !== 'verified')
  @if($seller->identity_error)<div class="pg-alert err" role="alert">{{ $seller->identity_error }}</div>@endif
  <p class="pg-muted">We can't approve your store until the owner verifies their identity. You'll need the photo ID and a phone or webcam for a selfie. Stripe runs this check securely.</p>
  <form method="POST" action="{{ route('seller.identity.start') }}" data-once>@csrf<button class="pg-btn" type="submit">Verify my identity</button></form>
@endif
@if(! $seller->stripe_payouts_enabled && $seller->stripe_account_id)
  <p class="pg-muted">Stripe is still checking your business and bank details. <a href="{{ route('seller.bank') }}">Add any missing information</a>.</p>
@endif
<p class="pg-muted">Status: <b>{{ str_replace('_', ' ', $seller->status) }}</b></p>
@endsection
