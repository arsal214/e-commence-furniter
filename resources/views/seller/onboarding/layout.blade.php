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

  <script>
    // Styled dropdown over each <select>: the native select stays in the form, so submit and validation are unchanged.
    // Long lists (> 8 options, e.g. states) get a search box.
    document.querySelectorAll('.pg-field select').forEach(function (sel) {
      var wrap = document.createElement('div'), btn = document.createElement('button'), panel = document.createElement('div'),
          list = document.createElement('ul'), search = null, act = -1;
      wrap.className = 'pg-dd'; btn.type = 'button'; btn.className = 'pg-dd__btn'; panel.className = 'pg-dd__panel'; list.setAttribute('role', 'listbox');
      btn.setAttribute('aria-haspopup', 'listbox'); btn.setAttribute('aria-expanded', 'false');
      if (sel.options.length > 8) {
        search = document.createElement('input'); search.type = 'search'; search.className = 'pg-dd__search'; search.placeholder = 'Search…'; search.autocomplete = 'off';
        panel.appendChild(search);
      }
      panel.appendChild(list);
      var empty = document.createElement('li'); empty.className = 'none'; empty.textContent = 'No match'; empty.hidden = true; list.appendChild(empty);
      var items = Array.from(sel.options).map(function (o, i) {
        var li = document.createElement('li'); li.textContent = o.text; li.setAttribute('role', 'option');
        li.addEventListener('mousedown', function (e) { e.preventDefault(); pick(i); });
        list.appendChild(li); return li;
      });
      function visible() { return items.map(function (li, i) { return i; }).filter(function (i) { return !items[i].hidden; }); }
      function paint() {
        btn.textContent = sel.options[sel.selectedIndex] ? sel.options[sel.selectedIndex].text : '';
        items.forEach(function (li, i) { li.classList.toggle('sel', i === sel.selectedIndex); li.classList.toggle('act', i === act); });
      }
      function show() { if (items[act]) items[act].scrollIntoView({ block: 'nearest' }); }
      function filter() {
        var q = search ? search.value.trim().toLowerCase() : '';
        items.forEach(function (li, i) { li.hidden = q !== '' && sel.options[i].text.toLowerCase().indexOf(q) === -1; });
        var v = visible(); act = v.length ? v[0] : -1; empty.hidden = v.length > 0; paint(); show();
      }
      function open(v) {
        wrap.classList.toggle('open', v); btn.setAttribute('aria-expanded', v);
        if (v) { if (search) { search.value = ''; } items.forEach(function (li) { li.hidden = false; }); empty.hidden = true; act = sel.selectedIndex; paint(); show(); if (search) { search.focus(); } }
        else { act = -1; paint(); }
      }
      function pick(i) { sel.selectedIndex = i; sel.dispatchEvent(new Event('change', { bubbles: true })); open(false); btn.focus(); }
      function move(d) { var v = visible(), k = v.indexOf(act); if (!v.length) return; act = v[Math.max(0, Math.min(v.length - 1, k + d))]; paint(); show(); }
      function keys(e) {
        var isOpen = wrap.classList.contains('open');
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); if (!isOpen) { open(true); } else { move(e.key === 'ArrowDown' ? 1 : -1); } }
        else if ((e.key === 'Enter' || (e.key === ' ' && e.target === btn)) && isOpen) { e.preventDefault(); if (act > -1) pick(act); }
        else if (e.key === 'Escape' && isOpen) { e.preventDefault(); open(false); btn.focus(); }
      }
      btn.addEventListener('click', function () { open(!wrap.classList.contains('open')); });
      btn.addEventListener('keydown', function (e) {
        keys(e);
        if (!search && e.key.length === 1 && e.key !== ' ') { // short lists: type-ahead on the first letter
          var n = sel.options.length, from = sel.selectedIndex + 1;
          for (var k = 0; k < n; k++) { var j = (from + k) % n; if (sel.options[j].text.toLowerCase().indexOf(e.key.toLowerCase()) === 0) { sel.selectedIndex = j; act = j; paint(); show(); break; } }
        }
      });
      if (search) { search.addEventListener('input', filter); search.addEventListener('keydown', keys); }
      wrap.addEventListener('focusout', function (e) { if (!wrap.contains(e.relatedTarget)) open(false); });
      sel.addEventListener('change', paint);
      sel.classList.add('pg-dd__native'); sel.tabIndex = -1; sel.setAttribute('aria-hidden', 'true');
      sel.parentNode.insertBefore(wrap, sel.nextSibling); wrap.appendChild(btn); wrap.appendChild(panel); paint();
    });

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
