@php
  $card = 'border:1px solid #E5E7EB;border-radius:20px;padding:18px;display:flex;flex-direction:column;gap:12px';
  $label = 'display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600';
  $input = 'height:50px;border-radius:12px;border:1px solid #D1D5DB;padding:0 14px;font-size:16px;outline:0';
  $button = 'align-self:flex-start;height:46px;padding:0 22px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;cursor:pointer';
@endphp
@if($errors->any())<span role="alert" style="font-size:13px;font-weight:600;color:#B91C1C;background:#FEE2E2;border-radius:12px;padding:10px 12px">{{ $errors->first() }}</span>@endif

<form method="POST" action="{{ url('/my-account/settings') }}" data-once style="{{ $card }}">
  @csrf
  <b style="font-size:16px">Your details</b>
  <label style="{{ $label }}">Name<input name="name" value="{{ old('name', $user->name) }}" required maxlength="255" autocomplete="name" style="{{ $input }}"></label>
  <label style="{{ $label }}">Email<input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="255" autocomplete="email" style="{{ $input }}"></label>
  <button type="submit" style="{{ $button }}">Save details</button>
</form>

@php $emailChange = session('email_change'); @endphp
@if($emailChange && $emailChange['until'] > time())
  <form id="email-change" method="POST" action="{{ url('/my-account/email/confirm') }}" data-once style="{{ $card }};border-color:#C2410C">
    @csrf
    <b style="font-size:16px">Confirm your new email</b>
    <span style="font-size:13px;color:#4B5563;line-height:1.5">To change your email to <b>{{ $emailChange['email'] }}</b>, enter the two 6-digit codes we sent: one to your current email and one to the new one. They expire in 10 minutes.</span>
    <label style="{{ $label }}">Code sent to {{ $user->email }}<input name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required style="{{ $input }};letter-spacing:6px"></label>
    <label style="{{ $label }}">Code sent to {{ $emailChange['email'] }}<input name="new_code" inputmode="numeric" autocomplete="off" maxlength="7" required style="{{ $input }};letter-spacing:6px"></label>
    <button type="submit" style="{{ $button }}">Confirm new email</button>
  </form>
@endif

<form method="POST" action="{{ url('/my-account/password') }}" data-once style="{{ $card }}">
  @csrf
  <b style="font-size:16px">Change password</b>
  <label style="{{ $label }}">Current password<input type="password" name="current_password" required autocomplete="current-password" style="{{ $input }}"></label>
  <label style="{{ $label }}">New password<input type="password" name="password" required minlength="8" autocomplete="new-password" style="{{ $input }}"></label>
  <label style="{{ $label }}">Confirm new password<input type="password" name="password_confirmation" required minlength="8" autocomplete="new-password" style="{{ $input }}"></label>
  <button type="submit" style="{{ $button }}">Change password</button>
</form>

<form method="POST" action="{{ url('/my-account/notifications') }}" data-once style="{{ $card }}">
  @csrf
  <b style="font-size:16px">Emails</b>
  <span style="font-size:13px;color:#4B5563">Order and shipping emails are always sent. This controls deals and offers only.</span>
  <label style="display:flex;gap:10px;align-items:center;font-size:14px;font-weight:600"><input type="checkbox" name="marketing" value="1" style="width:20px;height:20px" @checked($user->acceptsMarketing())> Send me deals and offers</label>
  <button type="submit" style="{{ $button }}">Save choice</button>
</form>

<div style="display:flex;gap:10px;flex-wrap:wrap"><a href="/privacy-policy" style="height:42px;padding:0 16px;border-radius:999px;border:1.5px solid #D1D5DB;color:#111827;font-weight:700;font-size:13px;display:flex;align-items:center">Privacy choices</a></div>

@php
  $pending = session('2fa_pending');
  $backup = session('2fa_backup');
  $here = \App\Models\LoginSession::hashOf(request());
  $logins = \App\Models\LoginSession::where('user_id', $user->id)->latest()->limit(30)->get();
  $active = $logins->filter->isActive();
  $geo = app(\App\Services\GeoIp::class);
  $where = fn ($s) => trim(($geo->place($s->ip_address) ?? 'Unknown location') . ' · ' . $s->ip_address, ' ·');
  $small = 'height:38px;padding:0 14px;border-radius:999px;border:1.5px solid #111827;background:#FFFFFF;color:#111827;font-weight:700;font-size:13px;cursor:pointer';
  $row = 'display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap;padding:12px 0;border-top:1px solid #F3F4F6;font-size:14px';
@endphp

<div id="security" style="{{ $card }}">
  <b style="font-size:16px">Two-step verification</b>
  @if($backup)
    <div style="background:#FEF3C7;border-radius:12px;padding:14px;display:flex;flex-direction:column;gap:8px">
      <b style="font-size:14px">Save your backup codes now</b>
      <span style="font-size:13px;line-height:1.5">If you lose your phone, each code signs you in once. They are shown only this one time.</span>
      <code style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:6px;font-size:15px">@foreach($backup as $c)<span>{{ $c }}</span>@endforeach</code>
    </div>
  @endif
  @if($user->two_factor_secret)
    <span style="font-size:14px;color:#15803D;font-weight:700">✓ On. Signing in, and opening a payout bank, need a code from your authenticator app.</span>
    <span style="font-size:13px;color:#4B5563">{{ count($user->two_factor_recovery_codes ?? []) }} backup codes left.</span>
    <form method="POST" action="{{ route('2fa.disable') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      @csrf
      <input name="app_code" autocomplete="one-time-code" maxlength="11" required placeholder="Code from app" aria-label="Authenticator or backup code" style="{{ $input }};height:42px;width:180px">
      <button type="submit" style="{{ $small }}">Turn off</button>
    </form>
  @elseif($pending)
    <span style="font-size:14px;line-height:1.6">1. Open Google Authenticator, Microsoft Authenticator or Authy and scan this QR code:</span>
    <div role="img" aria-label="QR code for your authenticator app" style="width:200px;height:200px;background:#FFFFFF">{!! \App\Support\Totp::qrSvg($pending, $user->email) !!}</div>
    <span style="font-size:13px;color:#4B5563">Can't scan? Enter this setup key instead, or tap the link on your phone:</span>
    <code style="font-size:16px;letter-spacing:2px;background:#F3F4F6;padding:10px 12px;border-radius:10px;word-break:break-all">{{ trim(chunk_split($pending, 4, ' ')) }}</code>
    <a href="{{ \App\Support\Totp::uri($pending, $user->email) }}" style="font-size:13px;font-weight:700">Open in authenticator app</a>
    <span style="font-size:14px">2. Type the 6-digit code the app shows:</span>
    <form method="POST" action="{{ route('2fa.confirm') }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      @csrf
      <input name="app_code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" required aria-label="Authenticator code" style="{{ $input }};height:42px;width:160px">
      <button type="submit" style="{{ $button }};height:42px">Turn on</button>
    </form>
  @else
    <span style="font-size:13px;color:#4B5563;line-height:1.5">Off. Turn it on and signing in needs your password plus a code from an authenticator app on your phone, so a stolen password is not enough.</span>
    <form method="POST" action="{{ route('2fa.start') }}">@csrf<button type="submit" style="{{ $small }}">Set up authenticator app</button></form>
  @endif
</div>

<div style="{{ $card }}">
  <div style="display:flex;justify-content:space-between;gap:12px;align-items:center;flex-wrap:wrap">
    <b style="font-size:16px">Where you're signed in</b>
    @if($active->count() > 1)
      <form method="POST" action="{{ route('sessions.others') }}">@csrf<button type="submit" style="{{ $small }}">Sign out all other devices</button></form>
    @endif
  </div>
  @foreach($active as $s)
    <div style="{{ $row }}">
      <span style="display:flex;flex-direction:column;gap:2px">
        <b>{{ $s->device() }} @if($s->session_hash === $here)<span style="color:#15803D;font-size:12px">· This device</span>@endif</b>
        <span style="font-size:13px;color:#4B5563">{{ $where($s) }} · active {{ $s->last_seen_at->diffForHumans() }}</span>
      </span>
      @if($s->session_hash !== $here)
        <form method="POST" action="{{ route('sessions.end', $s) }}">@csrf<button type="submit" style="{{ $small }}">Sign out</button></form>
      @endif
    </div>
  @endforeach
  <span style="font-size:12px;color:#6B7280">Don't recognize a device? Sign it out, then change your password above.</span>
</div>

<div style="{{ $card }}">
  <b style="font-size:16px">Sign-in history</b>
  @forelse($logins as $s)
    <div style="{{ $row }}">
      <span style="display:flex;flex-direction:column;gap:2px">
        <b>{{ $s->device() }}</b>
        <span style="font-size:13px;color:#4B5563">{{ $where($s) }}</span>
      </span>
      <span style="display:flex;flex-direction:column;gap:2px;text-align:right;font-size:13px">
        <span>Signed in {{ $s->created_at->format('M j, Y g:i A') }}</span>
        <span style="color:{{ $s->isActive() ? '#15803D' : '#6B7280' }}">
          @if($s->isActive()) Still signed in
          @elseif($s->end_reason === 'remote') Signed out from another device {{ $s->ended_at->format('M j, g:i A') }}
          @elseif($s->end_reason === 'signed_out') Signed out {{ $s->ended_at->format('M j, g:i A') }}
          @else Timed out after {{ $s->last_seen_at->format('M j, g:i A') }}
          @endif
        </span>
      </span>
    </div>
  @empty
    <span style="font-size:13px;color:#4B5563">No sign-ins recorded yet.</span>
  @endforelse
  <span style="font-size:12px;color:#6B7280">Times are in {{ config('app.timezone') }}. Locations are estimated from the internet address.</span>
</div>

<div style="{{ $card }}">
  <b style="font-size:16px">Your data</b>
  <span style="font-size:13px;color:#4B5563">Download a copy of your profile, addresses, orders, reviews, saved items and messages.</span>
  <a href="{{ route('account.export') }}" style="align-self:flex-start;height:42px;padding:0 18px;border-radius:999px;border:1.5px solid #111827;color:#111827;font-weight:700;font-size:14px;display:flex;align-items:center">⬇ Download my data</a>
</div>

<details style="{{ $card }};border-color:#FCA5A5">
  <summary style="cursor:pointer;font-size:16px;font-weight:700;color:#B91C1C">Delete my account</summary>
  <form method="POST" action="{{ route('account.delete') }}" data-once style="display:flex;flex-direction:column;gap:10px;margin-top:10px">@csrf
    <span style="font-size:13px;color:#4B5563;line-height:1.5">This erases your name, email, addresses, saved items and lists, and signs you out everywhere. It cannot be undone. Past orders are kept for tax records but no longer linked to you.</span>
    @unless(auth()->user()->google_id)<x-pg.field label="Your password" name="current_password" type="password" autocomplete="current-password" />@endunless
    <x-pg.field label="Type DELETE to confirm" name="confirm" autocomplete="off" />
    <button type="submit" style="align-self:flex-start;height:44px;padding:0 20px;border-radius:999px;border:0;background:#B91C1C;color:#fff;font-weight:800;cursor:pointer">Delete my account</button>
  </form>
</details>
