@extends('seller.onboarding.layout', ['step' => 4])
@section('title', 'Add your bank')

@section('content')
<h1>{{ empty($manage) ? 'Where should we send payouts?' : 'Your payout bank' }}</h1>
<p class="pg-muted">A US bank account in your business's name. We pay out for delivered orders daily, weekly or monthly. Bank and ID details are handled by our payments partner. Peyton Ghalib never sees or stores your full account number.</p>

@isset($clientSecret)
  <div id="onboarding" class="pg-embed"><p class="pg-muted" id="onboarding-msg">Loading secure bank setup…</p></div>
  <script>
    (function () {
      var msg = document.getElementById('onboarding-msg');
      function fail(text) { msg.textContent = text; msg.className = 'pg-alert err'; msg.style.display = ''; }
      var s = document.createElement('script');
      s.src = 'https://connect-js.stripe.com/v1.0/connect.js';
      s.onerror = function () { fail('Could not load the secure bank form. Check your connection or ad blocker and refresh.'); };
      s.onload = function () {
        try {
          var connect = StripeConnect.init({
            publishableKey: @json(config('services.stripe.key')),
            fetchClientSecret: function () { return Promise.resolve(@json($clientSecret)); },
            appearance: { variables: { colorPrimary: '#EA580C', borderRadius: '12px', fontFamily: 'Plus Jakarta Sans, system-ui, sans-serif' } },
          });
          var onboarding = connect.create(@json(empty($manage) ? 'account-onboarding' : 'account-management'));
          onboarding.setOnLoaderStart(function () { msg.style.display = 'none'; });
          onboarding.setOnLoadError(function (e) { fail('Bank setup could not load: ' + ((e && e.error && e.error.message) || 'unknown error')); });
          @if(empty($manage))
          onboarding.setOnExit(function () { window.location.href = @json(route('seller.bank.return')); });
          @endif
          document.getElementById('onboarding').appendChild(onboarding);
        } catch (e) { fail('Bank setup could not start: ' + e.message); }
      };
      document.head.appendChild(s);
    })();
  </script>
@else
  <div class="pg-alert err" id="bank-err" role="alert" hidden></div>
  <button class="pg-btn" type="button" id="pick-bank">Choose your bank</button>
  <p class="pg-muted" style="text-align:center">Search Chase, Bank of America, Wells Fargo and thousands more, then sign in securely to link your account.</p>

  <form method="POST" action="{{ route('seller.bank.start') }}" id="continue" data-once>
    @csrf
    <button class="pg-btn ghost" type="submit" id="manual">Enter bank details manually</button>
  </form>

  <script src="https://js.stripe.com/v3/"></script>
  <script>
    (function () {
      var btn = document.getElementById('pick-bank'), err = document.getElementById('bank-err'), csrf = @json(csrf_token());
      function fail(m) { err.textContent = m; err.hidden = false; btn.disabled = false; btn.textContent = 'Choose your bank'; }
      function post(url, body) {
        return fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify(body || {}) })
          .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw new Error(j.message || 'Something went wrong.'); return j; }); });
      }
      btn.addEventListener('click', function () {
        err.hidden = true; btn.disabled = true; btn.textContent = 'Opening…';
        post(@json(route('seller.bank.picker')))
          .then(function (s) { return Stripe(@json(config('services.stripe.key'))).collectBankAccountToken({ clientSecret: s.clientSecret }); })
          .then(function (r) {
            if (r.error) { throw new Error(r.error.message); }
            if (!r.token) { throw new Error('No bank was selected.'); }
            btn.textContent = 'Linking your bank…';
            return post(@json(route('seller.bank.attach')), { token: r.token.id });
          })
          .then(function () { document.getElementById('continue').submit(); }) // the rest (identity, review) runs in the embedded form
          .catch(function (e) { fail(e.message); });
      });
    })();
  </script>
@endisset
@endsection
