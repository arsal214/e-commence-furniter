@extends('layouts.pg')
@section('title', 'Two-step verification | PeytonGhalib')
@section('robots', 'noindex, follow')

@section('content')
<div style="max-width:420px;margin:48px auto;padding:0 16px">
  <form method="POST" action="{{ url('/login/2fa') }}" data-once style="background:#FFFFFF;border:1px solid #E5E7EB;border-radius:20px;padding:24px;display:flex;flex-direction:column;gap:14px">
    @csrf
    <b style="font-size:20px">Two-step verification</b>
    <span style="font-size:14px;color:#4B5563;line-height:1.5">Open your authenticator app and type the 6-digit code for Peyton Ghalib. Lost your phone? Type one of your backup codes.</span>
    <label for="code" style="font-size:13px;font-weight:700">Code</label>
    <input id="code" name="code" autocomplete="one-time-code" maxlength="11" required autofocus
           style="height:50px;border-radius:12px;border:1px solid #D1D5DB;padding:0 14px;font-size:20px;letter-spacing:4px">
    @error('code')<span role="alert" style="font-size:13px;font-weight:600;color:#B91C1C">{{ $message }}</span>@enderror
    <button type="submit" style="height:48px;border-radius:999px;border:0;background:#C2410C;color:#FFFFFF;font-weight:800;cursor:pointer">Sign in</button>
    <a href="{{ route('login') }}" style="font-size:13px;font-weight:700;text-align:center">Back to sign in</a>
  </form>
</div>
@endsection
