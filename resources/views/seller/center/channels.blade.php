@extends('seller.center.layout')
@section('title', 'eBay & Amazon')

@section('content')
@php $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px;flex:1 1 340px;min-width:0'; @endphp
<p style="margin:0 0 14px;font-size:14px;color:#4B5563;line-height:1.5;max-width:760px">Connect your other stores to bring your listings here and keep stock the same everywhere. A sale on eBay or Amazon lowers your stock here, and a sale here lowers it there (checked every 10 minutes). Prefer a file? Use <a href="{{ route('seller.products.import') }}" style="font-weight:700">Bulk upload</a> with your eBay or Amazon listings report.</p>
<div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
  @foreach(\App\Models\ChannelConnection::CHANNELS as $key => $label)
    @php $c = $connections[$key] ?? null; @endphp
    <div style="{{ $card }}">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px">
        <b style="font-size:18px">{{ $label }}</b>
        <span style="font-size:12px;font-weight:800;border-radius:999px;padding:4px 10px;background:{{ $c ? '#ECFDF3' : '#F3F4F6' }};color:{{ $c ? '#15803D' : '#4B5563' }}">{{ $c ? 'Connected' : 'Not connected' }}</span>
      </div>
      @if(! $enabled[$key])
        <span style="font-size:13px;color:#6B7280">Coming soon. Our team is finishing the {{ $label }} connection; until then use Bulk upload with your {{ $label }} report.</span>
      @elseif(! $c)
        <span style="font-size:13px;color:#4B5563">You sign in on {{ $label }} and approve access. We never see your {{ $label }} password.</span>
        <a href="{{ route('seller.channels.connect', $key) }}" class="pg-btn" style="align-self:flex-start">Connect {{ $label }}</a>
      @else
        <span style="font-size:13px;color:#4B5563">{{ $c->listings_count }} linked {{ Str::plural('listing', $c->listings_count) }}@if($c->synced_at) · stock checked {{ $c->synced_at->diffForHumans() }}@endif</span>
        @if($c->last_error)<span class="pg-err">Last problem: {{ $c->last_error }}</span>@endif
        @if($c->pending_report)<span style="font-size:13px;font-weight:700;color:#B45309">Import in progress: your listings arrive over the next few minutes.</span>@endif
        <form method="POST" action="{{ route('seller.channels.update', $c) }}" style="display:flex;flex-direction:column;gap:10px">@csrf @method('PATCH')
          <label class="pg-field">Category for imported listings
            <select name="default_category_id" required>
              <option value="">Choose…</option>
              @foreach($leaves as $leaf)<option value="{{ $leaf->id }}" @selected($c->default_category_id === $leaf->id)>{{ $leaf->parent ? $leaf->parent->name . ' › ' : '' }}{{ $leaf->name }}</option>@endforeach
            </select>
            <small class="pg-muted">You can move each product to a better category afterwards.</small>
          </label>
          <label style="display:flex;gap:8px;align-items:center;font-size:14px;font-weight:600"><input type="checkbox" name="sync_stock" value="1" @checked($c->sync_stock)> Keep stock in sync</label>
          <button class="pg-btn sm ghost" type="submit" style="align-self:flex-start">Save</button>
        </form>
        <div style="display:flex;gap:8px;flex-wrap:wrap">
          <form method="POST" action="{{ route('seller.channels.import', $c) }}" data-once>@csrf<button class="pg-btn sm" type="submit">{{ $c->imported_at ? 'Import new listings' : 'Import my listings' }}</button></form>
          <form method="POST" action="{{ route('seller.channels.destroy', $c) }}" onsubmit="return confirm('Disconnect {{ $label }}? Imported products stay in your store.')">@csrf @method('DELETE')<button class="pg-btn sm ghost" type="submit" style="color:#B91C1C">Disconnect</button></form>
        </div>
        <span style="font-size:12px;color:#6B7280">Amazon: up to {{ \App\Services\Channels\ChannelSync::MAX_IMPORT }} listings per import, run it again for more. eBay: everything, in batches. Already-imported listings are skipped. Products with colours/sizes, and Amazon FBA stock, are not synced.</span>
      @endif
    </div>
  @endforeach
</div>
@endsection
