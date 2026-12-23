<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>@yield('title') | Seller Center</title>
  <meta name="robots" content="noindex">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/pg.css') }}?v={{ filemtime(public_path('css/pg.css')) }}">
  <link rel="stylesheet" href="{{ asset('css/dc.css') }}?v={{ filemtime(public_path('css/dc.css')) }}">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.4.47/css/materialdesignicons.min.css">
  @include('seller.center.theme')
<script src="{{ asset('js/pg-forms.js') }}?v={{ filemtime(public_path('js/pg-forms.js')) }}"></script>
</head>
<body data-dd-all>
  @include('seller.dc.top')

  @if($seller->status === 'info_requested')
    <div class="pg-alert" style="background:#FEF3C7;color:#78350F"><b>We need more information.</b> {{ $seller->admin_note }}
      <span style="display:flex;flex-wrap:wrap;gap:10px;margin-top:8px">
        <a href="{{ route('seller.business') }}"><b>Update business details</b></a>
        <a href="{{ route('seller.owner') }}"><b>Update owner details</b></a>
        <a href="{{ route('seller.review') }}">Check my verification</a>
        <form method="POST" action="{{ route('seller.resubmit') }}" data-once>@csrf<button class="pg-btn sm" type="submit">Resubmit for review</button></form>
      </span></div>
  @elseif($seller->status === 'suspended')
    <div class="pg-alert err"><b>Your store is suspended.</b> Shoppers cannot see it and payouts are on hold. Please still ship open orders. {{ $seller->admin_note }} Contact info@peytonghalib.com for help.</div>
  @elseif($seller->status === 'rejected')
    <div class="pg-alert err"><b>Your application was not approved.</b> {{ $seller->admin_note }} Contact info@peytonghalib.com if you think this is a mistake.</div>
  @endif
  {{-- Save results show as a toast in the corner; it closes by itself, or with ✕. --}}
  <div class="pg-toasts" aria-live="polite">
    {{-- Every problem is named, so the seller can fix them all in one go. --}}
    @foreach(array_filter(['ok' => session('status'), 'err' => session('error') ?: ($errors->any() ? implode("\n", array_slice($errors->all(), 0, 8)) . ($errors->count() > 8 ? "\n…and " . ($errors->count() - 8) . ' more' : '') : null)]) as $kind => $msg)
      <div class="pg-toast {{ $kind }}" role="{{ $kind === 'err' ? 'alert' : 'status' }}">
        <span class="pg-toast__icon" aria-hidden="true">{{ $kind === 'err' ? '!' : '✓' }}</span>
        <span class="pg-toast__msg" style="white-space:pre-line">{{ $msg }}</span>
        <button type="button" class="pg-toast__x" aria-label="Close">✕</button>
      </div>
    @endforeach
  </div>

  @yield('content')

  @include('seller.dc.bottom')

  <script>
    // Toasts: success goes after 5s, an error after 9s; hovering keeps it open.
    document.querySelectorAll('.pg-toast').forEach(function (t) {
      var timer, close = function () { t.classList.add('out'); setTimeout(function () { t.remove(); }, 250); };
      var start = function () { timer = setTimeout(close, t.classList.contains('err') ? Math.max(9000, t.textContent.length * 80) : 5000); };
      t.querySelector('.pg-toast__x').addEventListener('click', close);
      t.addEventListener('mouseenter', function () { clearTimeout(timer); });
      t.addEventListener('mouseleave', start);
      start();
    });
    // A list card with no rows (only whitespace inside, which CSS :empty misses) says so instead of showing a bare line.
    document.querySelectorAll('main [style*="background:#FFFFFF;border:1px solid #E5E7EB"]').forEach(function (c) {
      if (!c.children.length && !c.textContent.trim()) c.classList.add('sc-empty');
    });
    document.querySelectorAll('form[data-once]').forEach(function (f) {
      f.addEventListener('submit', function () { var b = f.querySelector('button[type=submit]'); if (b) b.disabled = true; });
    });
  </script>
  <script src="{{ asset('js/market.js') }}?v={{ filemtime(public_path('js/market.js')) }}" defer></script>
  <script src="{{ asset('js/pw-toggle.js') }}?v={{ filemtime(public_path('js/pw-toggle.js')) }}" defer></script>
</body>
</html>
