@php $card = 'border:1px solid #E5E7EB;border-radius:20px;padding:16px 18px;display:flex;gap:12px;align-items:center;flex-wrap:wrap'; $btn = 'height:38px;padding:0 14px;border-radius:999px;border:1.5px solid #D1D5DB;background:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer'; @endphp
<b style="font-size:16px">Lists &amp; registries</b>
<span style="font-size:14px;color:#4B5563">Group items into lists ("Living room ideas"), or make a gift registry for a wedding, baby or housewarming and share the link. Add items from any product page.</span>
@foreach($shoppingLists as $l)
  <div style="{{ $card }}">
    <span style="flex:1 1 220px;display:flex;flex-direction:column;gap:2px">
      <a href="{{ $l->url() }}" style="font-weight:700;color:#111827">{{ $l->name }}</a>
      <span style="font-size:12px;color:#6B7280">{{ $l->type === 'registry' ? 'Gift registry' : 'List' }} · {{ $l->items_count }} {{ Str::plural('item', $l->items_count) }} · {{ $l->is_public ? 'Shared by link' : 'Private' }}@if($l->event_date) · {{ $l->event_date->format('M j, Y') }}@endif</span>
    </span>
    @if($l->is_public)<button type="button" style="{{ $btn }}" onclick="navigator.clipboard.writeText('{{ $l->url() }}');this.textContent='Link copied'">Copy link</button>@endif
    @if($l->type === 'list')
      <form method="POST" action="{{ route('lists.update', $l) }}">@csrf @method('PATCH')<input type="hidden" name="is_public" value="{{ $l->is_public ? 0 : 1 }}"><button type="submit" style="{{ $btn }}">{{ $l->is_public ? 'Make private' : 'Share' }}</button></form>
    @endif
    @if($l->type === 'registry')
      <form method="POST" action="{{ route('lists.update', $l) }}" style="flex-basis:100%;display:flex;gap:6px;align-items:center;flex-wrap:wrap">@csrf @method('PATCH')
        <span style="font-size:13px;font-weight:700">Ship gifts to</span>
        <select name="address_id" onchange="this.form.submit()" aria-label="Ship gifts to" style="height:38px;border-radius:10px;border:1px solid #D1D5DB;padding:0 10px">
          <option value="">Guests enter an address</option>
          @foreach($registryAddresses as $a)<option value="{{ $a->id }}" @selected($l->address_id === $a->id)>{{ $a->label ?: $a->address }}, {{ $a->city }}</option>@endforeach
        </select>
        @if($registryAddresses->isEmpty())<a href="/my-account/wallet" style="font-size:13px;font-weight:700">Add an address first</a>@endif
      </form>
    @endif
    <form method="POST" action="{{ route('lists.destroy', $l) }}" onsubmit="return confirm('Delete this list?')">@csrf @method('DELETE')<button type="submit" style="{{ $btn }};border-color:#FCA5A5;color:#B91C1C">Delete</button></form>
  </div>
@endforeach
<form method="POST" action="{{ route('lists.store') }}" style="{{ $card }}">@csrf
  <input name="name" required maxlength="80" placeholder="New list name" aria-label="List name" style="flex:1 1 200px;height:42px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px">
  <select name="type" aria-label="Kind" style="height:42px;border-radius:12px;border:1px solid #D1D5DB;padding:0 10px"><option value="list">List</option><option value="registry">Gift registry</option></select>
  <input type="date" name="event_date" aria-label="Event date (registries)" style="height:42px;border-radius:12px;border:1px solid #D1D5DB;padding:0 10px">
  <button type="submit" style="{{ $btn }};background:#111827;color:#FFFFFF;border-color:#111827">Create</button>
</form>
