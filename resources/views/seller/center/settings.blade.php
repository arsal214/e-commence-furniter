@extends('seller.center.layout')
@section('title', 'Settings')

@section('content')
@php
  $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px';
  $choice = fn (bool $on) => 'display:flex;gap:12px;align-items:center;padding:14px;border-radius:14px;border:1.5px solid ' . ($on ? '#111827' : '#E5E7EB') . ';background:#FFFFFF;font-size:14px;font-weight:600;cursor:pointer';
  $handlingNow = old('handling_days', $seller->handling_days);
  $windowNow = (int) old('return_window_days', $seller->return_window_days);
  $payerNow = old('return_shipping_payer', $seller->return_shipping_payer);
@endphp

<form method="POST" action="{{ route('seller.settings.save') }}" data-once style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
  @csrf
  <div style="flex:1 1 400px;min-width:0;display:flex;flex-direction:column;gap:16px">
    <div style="{{ $card }}">
      <b style="font-size:16px">Processing time</b>
      <span style="font-size:13px;color:#4B5563;line-height:1.5">How long you need to pack and hand an order to the carrier. Shoppers see it on your store page.</span>
      @foreach($handling as $days => $label)
        <label style="{{ $choice((int) $handlingNow === $days) }}">
          <input type="radio" name="handling_days" value="{{ $days }}" @checked((int) $handlingNow === $days) style="width:18px;height:18px;accent-color:#C2410C">{{ $label }}
        </label>
      @endforeach
      @error('handling_days')<span class="pg-err">{{ $message }}</span>@enderror
    </div>
  </div>

  <div style="flex:1 1 340px;min-width:0;{{ $card }}">
    <b style="font-size:16px">Return policy</b>
    <span style="font-size:13px;font-weight:600">Return window</span>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      @foreach($windows as $w)
        <label style="height:42px;padding:0 18px;border-radius:999px;border:1.5px solid #111827;display:flex;align-items:center;gap:8px;font-weight:700;cursor:pointer;background:{{ $windowNow === $w ? '#111827' : '#FFFFFF' }};color:{{ $windowNow === $w ? '#FFFFFF' : '#111827' }}">
          <input type="radio" name="return_window_days" value="{{ $w }}" @checked($windowNow === $w) style="position:absolute;opacity:0;width:1px;height:1px">{{ $w }} days
        </label>
      @endforeach
    </div>
    @error('return_window_days')<span class="pg-err">{{ $message }}</span>@enderror
    <span style="font-size:13px;font-weight:600">Change-of-mind returns</span>
    @foreach(['buyer' => 'Buyer pays return shipping', 'seller' => 'I pay return shipping'] as $val => $label)
      <label style="{{ $choice($payerNow === $val) }}">
        <input type="radio" name="return_shipping_payer" value="{{ $val }}" @checked($payerNow === $val) style="width:18px;height:18px;accent-color:#C2410C">{{ $label }}
      </label>
    @endforeach
    @error('return_shipping_payer')<span class="pg-err">{{ $message }}</span>@enderror
    <span style="font-size:12px;color:#6B7280;line-height:1.5">Damaged, defective or wrong items must always be accepted, with return shipping paid by you. Your policy is shown on every product page.</span>
    <button type="submit" style="align-self:flex-start;height:46px;padding:0 24px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;cursor:pointer">Save settings</button>
  </div>
</form>

@php $pending = session('2fa_pending'); @endphp
<div id="security" style="margin-top:16px;max-width:560px;{{ $card }}">
  <b style="font-size:16px">Two-factor authentication</b>
  @if(auth()->user()->two_factor_secret)
    <span style="font-size:14px;color:#15803D;font-weight:700">✓ On: your authenticator app is needed to view or change your payout bank.</span>
    <form method="POST" action="{{ route('seller.2fa.disable') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      @csrf
      <input name="app_code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required placeholder="Code from app" aria-label="Authenticator code"
             style="height:42px;padding:0 12px;border:1.5px solid #D1D5DB;border-radius:12px">
      <button type="submit" style="height:42px;padding:0 16px;border-radius:999px;border:1.5px solid #111827;background:#FFFFFF;font-weight:700;cursor:pointer">Turn off</button>
    </form>
  @elseif($pending)
    <span style="font-size:14px;line-height:1.6">1. Open Google Authenticator, Microsoft Authenticator or Authy and add an account with this setup key, or tap the link on your phone:</span>
    <code style="font-size:16px;letter-spacing:2px;background:#F3F4F6;padding:10px 12px;border-radius:10px;word-break:break-all">{{ trim(chunk_split($pending, 4, ' ')) }}</code>
    <a href="{{ \App\Support\Totp::uri($pending, auth()->user()->email) }}" style="font-size:13px;font-weight:700">Open in authenticator app</a>
    <span style="font-size:14px">2. Type the 6-digit code the app shows:</span>
    <form method="POST" action="{{ route('seller.2fa.confirm') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      @csrf
      <input name="app_code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required aria-label="Authenticator code"
             style="height:42px;padding:0 12px;border:1.5px solid #D1D5DB;border-radius:12px">
      <button type="submit" style="height:42px;padding:0 16px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;cursor:pointer">Turn on</button>
    </form>
  @else
    <span style="font-size:13px;color:#4B5563;line-height:1.5">Add an authenticator app. Then viewing or changing your payout bank needs a code from your phone as well as the email code.</span>
    <form method="POST" action="{{ route('seller.2fa.start') }}">
      @csrf
      <button type="submit" style="height:42px;padding:0 16px;border-radius:999px;border:1.5px solid #111827;background:#FFFFFF;font-weight:700;cursor:pointer">Set up authenticator app</button>
    </form>
  @endif
  @error('app_code')<span class="pg-err">{{ $message }}</span>@enderror
</div>
@endsection
