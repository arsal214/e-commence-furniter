@extends('seller.center.layout')
@section('title', 'Confirm it is you')

@section('content')
<div style="max-width:440px;background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:24px;display:flex;flex-direction:column;gap:14px">
  <b style="font-size:18px">Confirm it's you</b>
  <span style="font-size:14px;color:#4B5563;line-height:1.5">Your payout bank decides where your money goes, so we check it's really you first. We sent a 6-digit code to <b>{{ auth()->user()->email }}</b>. It expires in 10 minutes.</span>

  <form method="POST" action="{{ route('seller.payouts.bank.verify.check') }}" data-once style="display:flex;flex-direction:column;gap:12px">
    @csrf
    <label for="code" style="font-size:13px;font-weight:700">Email code</label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required autofocus
           style="height:48px;padding:0 14px;border:1.5px solid #D1D5DB;border-radius:12px;font-size:20px;letter-spacing:6px">
    @error('code')<span class="pg-err">{{ $message }}</span>@enderror

    @if($needsApp)
      <label for="app_code" style="font-size:13px;font-weight:700">Authenticator app code</label>
      <input id="app_code" name="app_code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required
             style="height:48px;padding:0 14px;border:1.5px solid #D1D5DB;border-radius:12px;font-size:20px;letter-spacing:6px">
      @error('app_code')<span class="pg-err">{{ $message }}</span>@enderror
    @endif

    <button type="submit" style="height:46px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;cursor:pointer">Continue to my payout bank</button>
  </form>

  <form method="POST" action="{{ route('seller.payouts.bank') }}">
    @csrf
    <button type="submit" style="background:none;border:0;padding:0;color:#C2410C;font-weight:700;cursor:pointer">Send a new code</button>
  </form>
  @unless($needsApp)
    <span style="font-size:12px;color:#6B7280">Want more protection? Turn on two-step verification in <a href="{{ url('/my-account/settings#security') }}">Login & security</a>.</span>
  @endunless
</div>
@endsection
