@php $card = 'border:1px solid #E5E7EB;border-radius:20px;padding:16px 18px;display:flex;gap:12px;align-items:center;flex-wrap:wrap'; @endphp
<b style="font-size:16px">Saved searches</b>
<span style="font-size:14px;color:#4B5563">Use "Save this search" on any shop, search or category page. We email you once a day when new listings match.</span>
@forelse($savedSearches as $s)
  <div style="{{ $card }}">
    <span style="flex:1 1 220px;display:flex;flex-direction:column;gap:2px">
      <a href="{{ $s->url() }}" style="font-weight:700;color:#111827">{{ $s->name }}</a>
      <span style="font-size:12px;color:#6B7280">{{ collect($s->params ?? [])->except('q', 'sort')->map(fn ($v, $k) => is_array($v) ? $k . ': ' . collect($v)->map(fn ($x, $y) => is_string($y) ? "$y $x" : $x)->implode(', ') : $k)->implode(' · ') ?: 'No filters' }}</span>
    </span>
    <form method="POST" action="{{ route('saved-searches.update', $s) }}">@csrf @method('PATCH')
      <input type="hidden" name="email_alerts" value="{{ $s->email_alerts ? 0 : 1 }}">
      <button type="submit" style="height:38px;padding:0 14px;border-radius:999px;border:1.5px solid #D1D5DB;background:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">{{ $s->email_alerts ? 'Emails on' : 'Emails off' }}</button>
    </form>
    <form method="POST" action="{{ route('saved-searches.destroy', $s) }}">@csrf @method('DELETE')
      <button type="submit" style="height:38px;padding:0 14px;border-radius:999px;border:1.5px solid #FCA5A5;background:#FFFFFF;color:#B91C1C;font-weight:700;font-size:13px;cursor:pointer">Delete</button>
    </form>
  </div>
@empty
  <span style="font-size:14px;color:#6B7280">No saved searches yet.</span>
@endforelse
