@extends('seller.onboarding.layout', ['step' => 1])
@section('title', 'Verify your email')

@section('content')
<h1>Verify your email</h1>
<p class="pg-muted">We sent a 6-digit code to <b>{{ $email }}</b>. It expires in 10 minutes.</p>

<form method="POST" action="{{ route('seller.verify.check') }}" data-once style="display:flex;flex-direction:column;gap:14px">
  @csrf
  <div class="pg-field {{ $errors->has('code') ? 'has-err' : '' }}">
    <span id="code-label">Verification code</span>
    <div class="pg-otp" role="group" aria-labelledby="code-label">
      @foreach(range(0, 5) as $i)
        <input type="text" inputmode="numeric" maxlength="1" pattern="[0-9]" aria-label="Digit {{ $i + 1 }}" @if($i === 0) autocomplete="one-time-code" autofocus @endif>
      @endforeach
    </div>
    <input type="hidden" name="code" id="code">
    @error('code')<span class="err">{{ $message }}</span>@enderror
  </div>
  <button class="pg-btn" type="submit">Verify email</button>
</form>

<form method="POST" action="{{ route('seller.verify.resend') }}" data-once>
  @csrf
  <button class="pg-btn ghost" type="submit">Send a new code</button>
</form>

<details class="pg-change" @if($errors->has('email')) open @endif>
  <summary>Wrong email? Change it</summary>
  <form method="POST" action="{{ route('seller.verify.email') }}" data-once style="display:flex;flex-direction:column;gap:12px;margin-top:12px">
    @csrf
    <x-pg.field label="New email" name="email" type="email" autocomplete="email" required />
    <button class="pg-btn" type="submit">Update email and send code</button>
  </form>
</details>

<script>
  (function () {
    var boxes = Array.from(document.querySelectorAll('.pg-otp input')), hidden = document.getElementById('code');
    function sync() { hidden.value = boxes.map(function (b) { return b.value; }).join(''); }
    // Spread digits (typed, pasted or autofilled) across the boxes from index i.
    function fill(i, text) {
      text.replace(/\D/g, '').split('').slice(0, boxes.length - i).forEach(function (d, k) { boxes[i + k].value = d; });
      sync();
      var next = boxes.findIndex(function (b) { return !b.value; });
      (boxes[next === -1 ? boxes.length - 1 : next]).focus();
    }
    boxes.forEach(function (b, i) {
      b.addEventListener('input', function () { var v = b.value; b.value = ''; fill(i, v); });
      b.addEventListener('paste', function (e) { e.preventDefault(); fill(i, (e.clipboardData || window.clipboardData).getData('text')); });
      b.addEventListener('focus', function () { b.select(); });
      b.addEventListener('keydown', function (e) {
        if (e.key === 'Backspace' && !b.value && i) { boxes[i - 1].value = ''; boxes[i - 1].focus(); sync(); }
        if (e.key === 'ArrowLeft' && i) boxes[i - 1].focus();
        if (e.key === 'ArrowRight' && i < boxes.length - 1) boxes[i + 1].focus();
      });
    });
  })();
</script>
@endsection
