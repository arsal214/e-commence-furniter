<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Admin sign in | Peyton Ghalib</title>
  <meta name="robots" content="noindex, nofollow">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="{{ asset('css/pg.css') }}">
</head>
<body>
  <header class="pg-top"><div class="pg-top__in">
    <span class="pg-logo">PG</span>
    <span class="pg-brand"><b>Peyton Ghalib</b><small>ADMIN</small></span>
  </div></header>

  <main class="pg-wrap" style="max-width:440px">
    <div class="pg-card">
      <h1>Admin sign in</h1>
      <form method="POST" action="{{ route('admin.login') }}" data-once style="display:flex;flex-direction:column;gap:14px">
        @csrf
        <x-pg.field label="Email" name="email" type="email" autocomplete="username" required autofocus />
        <x-pg.field label="Password" name="password" type="password" autocomplete="current-password" required />
        <button class="pg-btn" type="submit">Sign in</button>
      </form>
    </div>
  </main>
  <script src="{{ asset('js/pw-toggle.js') }}?v={{ filemtime(public_path('js/pw-toggle.js')) }}" defer></script>
</body>
</html>
