{{-- Price, condition, Best Offer and item-specific filters for listing pages. GET form: the URL is the search, so it can be saved and shared. --}}
@php
  $r = request();
  $conds = (array) $r->query('condition', []);
  $specNow = (array) $r->query('spec', []);
  $box = 'height:40px;border-radius:10px;border:1px solid #D1D5DB;padding:0 10px;font-size:14px;width:100%;background:#FFFFFF';
@endphp
<form method="GET" action="{{ url($r->path()) }}" style="border-top:1px solid #E5E7EB;padding-top:16px;display:flex;flex-direction:column;gap:12px">
  @foreach(['q', 'sort', 'instock', 'sale', 'top'] as $keep)@if($r->filled($keep))<input type="hidden" name="{{ $keep }}" value="{{ $r->query($keep) }}">@endif @endforeach
  <b style="font-size:14px">Price</b>
  <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px">
    <input name="min" type="number" min="0" step="1" value="{{ $r->query('min') }}" placeholder="Min $" aria-label="Minimum price" style="{{ $box }}">
    <input name="max" type="number" min="0" step="1" value="{{ $r->query('max') }}" placeholder="Max $" aria-label="Maximum price" style="{{ $box }}">
  </div>
  <b style="font-size:14px">Condition</b>
  @foreach(\App\Models\Product::CONDITIONS as $k => $label)
    <label style="display:flex;gap:8px;align-items:center;font-size:14px"><input type="checkbox" name="condition[]" value="{{ $k }}" @checked(in_array($k, $conds, true))> {{ $label }}</label>
  @endforeach
  <label style="display:flex;gap:8px;align-items:center;font-size:14px;font-weight:600"><input type="checkbox" name="offers" value="1" @checked($r->boolean('offers'))> Accepts offers</label>
  @foreach($facets ?? [] as $label => $values)
    <label style="display:flex;flex-direction:column;gap:6px;font-size:14px;font-weight:700">{{ $label }}
      <select name="spec[{{ $label }}]" style="{{ $box }}">
        <option value="">Any</option>
        @foreach($values as $v => $n)<option value="{{ $v }}" @selected(($specNow[$label] ?? null) === (string) $v)>{{ $v }} ({{ $n }})</option>@endforeach
      </select>
    </label>
  @endforeach
  <button type="submit" style="height:42px;border-radius:999px;border:0;background:#111827;color:#FFFFFF;font-weight:800;cursor:pointer">Apply filters</button>
</form>
@auth
  <form method="POST" action="{{ route('saved-searches.store') }}" style="display:flex">@csrf
    <input type="hidden" name="url" value="{{ $r->fullUrl() }}">
    <button type="submit" style="flex:1;height:42px;border-radius:999px;border:1.5px solid #111827;background:#FFFFFF;font-weight:800;cursor:pointer">♡ Save this search</button>
  </form>
@endauth
