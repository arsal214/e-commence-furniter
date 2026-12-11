@extends('seller.layout')
@section('title', 'Seller Pricing | ' . config('marketplace.commission_percent') . '% Commission, No Monthly Fee | Peyton Ghalib')
@section('description', 'Selling on Peyton Ghalib costs ' . config('marketplace.commission_percent') . '% commission per sale. No monthly, setup or listing fees.')

@section('content')
<section class="pg-sec"><div class="pg-wide" style="max-width:560px">
  <span class="pg-eyebrow">NO MONTHLY FEE.</span>
  <h1 style="margin:8px 0 20px">Simple pricing for every seller</h1>

  <div class="pg-plan">
    <b>Commission</b>
    <div><b class="price">{{ config('marketplace.commission_percent') }}%</b> <span class="pg-muted">per sale</span></div>
    <span class="pg-muted">Charged only when you sell. No monthly, setup or listing fees.</span>
    @foreach($includes as $item)<span class="pg-check">✓ {{ $item }}</span>@endforeach
    <a class="pg-btn" href="{{ route('seller.signup') }}" style="margin-top:8px">Start selling</a>
    <span class="pg-muted">Promoted listings are optional: while they are on, commission is {{ config('marketplace.commission_percent') + config('marketplace.promoted_percent') }}%.</span>
  </div>
</div></section>
@endsection
