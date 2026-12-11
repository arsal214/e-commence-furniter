<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title', 'Sell on Peyton Ghalib') | Peyton Ghalib</title>
  <meta name="robots" content="noindex">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/pg.css') }}">
  @include('seller.onboarding.theme')
</head>
<body>
  <header class="pg-top"><div class="pg-top__in">
    <a href="{{ url('/') }}" class="pg-logo" aria-label="Peyton Ghalib">PG</a>
    <span class="pg-brand"><b>Peyton Ghalib</b><small>SELLER CENTER</small></span>
  </div></header>

  {{-- Changing the bank from Seller Center reuses this page, so the sign-up steps are left out there. --}}
  @php $steps = isset($step) && empty($manage) ? ['Your account', 'Business details', 'Owner details', 'Bank account', 'Review'] : []; @endphp
  <main class="pg-wrap {{ $steps ? 'ob' : '' }}">
    @if($steps)
      <aside class="ob-side">
        <h2>Sell on Peyton Ghalib</h2>
        <p>Open your store in a few minutes.</p>
        <ol>
          @foreach($steps as $i => $name)
            <li class="{{ $i + 1 < $step ? 'done' : ($i + 1 === $step ? 'now' : '') }}" @if($i + 1 === $step) aria-current="step" @endif><i aria-hidden="true">{{ $i + 1 < $step ? '✓' : $i + 1 }}</i>{{ $name }}</li>
          @endforeach
        </ol>
        <ul>
          <li>No monthly fee</li>
          <li>{{ config('marketplace.commission_percent') }}% commission, only when you sell</li>
          <li>Daily payouts for delivered orders</li>
        </ul>
      </aside>
    @endif
    <div class="ob-main">
      @if($steps)
        <div class="pg-steps" aria-label="Step {{ $step }} of 5">
          @foreach(range(1, 5) as $i)<i class="{{ $i <= $step ? 'on' : '' }}"></i>@endforeach
        </div>
      @endif
      <div class="pg-card">
        @if(session('error'))<div class="pg-alert err" role="alert">{{ session('error') }}</div>@endif
        @if(session('status'))<div class="pg-alert ok" role="status">{{ session('status') }}</div>@endif
        @yield('content')
      </div>
      <p class="ob-safe">🔒 Your details are sent over a secure connection.</p>
    </div>
  </main>

  <script src="{{ asset('js/pg-dd.js') }}?v={{ filemtime(public_path('js/pg-dd.js')) }}"></script>
  <script>
    document.querySelectorAll('.pg-field select').forEach(function (sel) { pgDropdown(sel); });

    // Upload zones: show the chosen file's name and size, and a tick once one is picked.
    document.querySelectorAll('.pg-upload input[type=file]').forEach(function (inp) {
      var zone = inp.closest('.pg-upload__zone'), name = zone.querySelector('[data-file]'), note = zone.querySelector('[data-hint]');
      inp.addEventListener('change', function () {
        var f = inp.files[0]; zone.classList.toggle('has', !!f);
        name.textContent = f ? f.name : 'Choose a file';
        note.textContent = f ? (f.size > 1048576 ? (f.size / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(f.size / 1024)) + ' KB') + ' · click to replace' : 'or drag it here';
      });
    });

    // Sensitive numbers (EIN, SSN) show as dots. They render as text so the saved value survives a reload.
    document.querySelectorAll('input[data-reveal]').forEach(function (inp) { inp.type = 'password'; });

    // One tap, one request: a second tap on a slow connection must not resubmit.
    document.querySelectorAll('form[data-once]').forEach(function (f) {
      f.addEventListener('submit', function () {
        var b = f.querySelector('button[type=submit]');
        if (b) { b.disabled = true; }
      });
    });
  </script>
</body>
</html>
