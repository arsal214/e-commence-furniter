@extends('seller.center.layout')
@section('title', 'Bulk upload')

@section('content')
@php
  $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:12px';
  $sel = 'height:44px;border-radius:12px;border:1px solid #D1D5DB;padding:0 10px;font-size:14px;background:#F9FAFB;width:100%';
  $Import = \App\Http\Controllers\Seller\ProductImportController::class;
@endphp

@if($step === 'upload')
  <div style="display:flex;flex-wrap:wrap;gap:16px;align-items:flex-start">
    <form method="POST" action="{{ route('seller.products.import.upload') }}" enctype="multipart/form-data" data-once style="flex:1 1 380px;min-width:0;{{ $card }}">
      @csrf
      <b style="font-size:16px">1. Upload your file</b>
      <span style="font-size:13px;color:#4B5563;line-height:1.5">Any column names work: on the next step you match your columns to ours. Up to {{ $Import::MAX_ROWS }} listings per file.</span>
      <x-pg.field label="CSV file, or eBay / Amazon report" name="file" type="file" accept=".csv,.txt,.tsv,text/csv,text/plain" required />
      <button class="pg-btn" type="submit" style="align-self:flex-start">Upload and match columns</button>
    </form>
    <div style="flex:1 1 320px;min-width:0;{{ $card }}">
      <b style="font-size:16px">How to make the file</b>
      <ol style="margin:0;padding-left:18px;font-size:14px;line-height:1.7;color:#374151">
        <li><a href="{{ route('seller.products.import.sample') }}" style="font-weight:700">Download our template</a>, or use your own sheet.</li>
        <li>One product per row. <b>Title, Price and Quantity</b> are required.</li>
        <li>Category: the name of a subcategory, or <i>Parent &gt; Sub</i> (e.g. Furniture &gt; Tables). You can also pick one default category for all rows.</li>
        <li>Photos: public image links (JPG, PNG or WebP). Separate extra photos with <b>|</b>.</li>
        <li>Excel: <i>File › Save As › CSV UTF-8</i>. Google Sheets: <i>File › Download › CSV</i>.</li>
        <li>Rows without a photo are saved as <b>drafts</b> for you to finish.</li>
        <li><b>Moving from eBay?</b> Seller Hub › Reports › Downloads › <i>All active listings</i>, then upload the CSV here. Its columns are matched for you.</li>
        <li><b>Moving from Amazon?</b> Seller Central › Reports › Inventory Reports › <i>All Listings Report</i>, then upload the .txt file as it is.</li>
        <li>Or connect your account on the <a href="{{ route('seller.channels') }}" style="font-weight:700">Channels</a> page to import automatically and keep stock in sync.</li>
      </ol>
    </div>
  </div>

@elseif($step === 'map')
  <form method="POST" action="{{ route('seller.products.import.run') }}" data-once style="display:flex;flex-direction:column;gap:16px">
    @csrf
    <div style="{{ $card }}">
      <b style="font-size:16px">2. Match your columns · {{ $count }} {{ Str::plural('row', $count) }} found</b>
      <span style="font-size:13px;color:#4B5563">We guessed what we could. Change any match, or choose "Don't import".</span>
      @error('map')<span class="pg-err">{{ $message }}</span>@enderror
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
        @foreach($Import::FIELDS as $key => [$label])
          <label class="pg-field">{{ $label }}
            <select name="map[{{ $key }}]" style="{{ $sel }}">
              <option value="">Don't import</option>
              @foreach($headers as $i => $h)<option value="{{ $i }}" @selected(old("map.$key", $guess[$key]) === $i || (string) old("map.$key", $guess[$key]) === (string) $i)>{{ $h }}</option>@endforeach
            </select>
          </label>
        @endforeach
      </div>
    </div>

    <div style="{{ $card }}">
      <b style="font-size:16px">Item specifics</b>
      <span style="font-size:13px;color:#4B5563">Tick any other columns to show them as product details (e.g. Color, Material, Size).</span>
      <div style="display:flex;flex-wrap:wrap;gap:8px">
        @foreach($headers as $i => $h)
          @continue(in_array($i, array_filter($guess, fn ($g) => $g !== null), true))
          <label style="display:flex;gap:6px;align-items:center;border:1px solid #E5E7EB;border-radius:999px;padding:6px 12px;font-size:13px;font-weight:600"><input type="checkbox" name="specific_cols[]" value="{{ $i }}"> {{ $h }}</label>
        @endforeach
      </div>
    </div>

    <div style="{{ $card }}">
      <b style="font-size:16px">Defaults</b>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:12px">
        <label class="pg-field">Category for rows without one
          <select name="default_category" style="{{ $sel }}">
            <option value="">None: such rows are skipped</option>
            @foreach($leaves as $c)<option value="{{ $c->id }}">{{ $c->parent ? $c->parent->name . ' › ' : '' }}{{ $c->name }}</option>@endforeach
          </select>
        </label>
        <label class="pg-field">Condition when the row has none
          <select name="default_condition" style="{{ $sel }}">@foreach(\App\Models\Product::CONDITIONS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select>
        </label>
        <label class="pg-field">After import
          <select name="mode" style="{{ $sel }}">
            <option value="review">Submit for review (go live once approved)</option>
            <option value="draft">Save all as drafts</option>
          </select>
        </label>
      </div>
    </div>

    <div style="{{ $card }};overflow-x:auto">
      <b style="font-size:16px">Preview (first {{ count($preview) }} rows)</b>
      <table style="border-collapse:collapse;font-size:13px;min-width:600px">
        <tr>@foreach($headers as $h)<th style="text-align:left;padding:6px 10px;border-bottom:1px solid #E5E7EB;white-space:nowrap">{{ $h }}</th>@endforeach</tr>
        @foreach($preview as $r)<tr>@foreach($headers as $i => $h)<td style="padding:6px 10px;border-bottom:1px solid #F3F4F6;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $r[$i] ?? '' }}</td>@endforeach</tr>@endforeach
      </table>
    </div>

    <div style="display:flex;gap:10px">
      <button class="pg-btn" type="submit">Import {{ $count }} {{ Str::plural('listing', $count) }}</button>
      <a href="{{ route('seller.products.import') }}" class="pg-btn ghost">Start over</a>
    </div>
  </form>

@else
  <div style="{{ $card }}">
    <b style="font-size:16px">3. Done</b>
    <span style="font-size:14px">{{ $made['review'] }} sent for review · {{ $made['draft'] }} saved as drafts · {{ count($rowErrors) }} {{ Str::plural('note', count($rowErrors)) }}</span>
    @if($rowErrors)
      <ul style="margin:0;padding-left:18px;font-size:13px;color:#92400E;line-height:1.7">@foreach($rowErrors as $e)<li>{{ $e }}</li>@endforeach</ul>
    @endif
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <a href="{{ route('seller.products.index', ['status' => 'draft']) }}" class="pg-btn ghost">See drafts</a>
      <a href="{{ route('seller.products.index') }}" class="pg-btn">All products</a>
      <a href="{{ route('seller.products.import') }}" class="pg-btn ghost">Upload another file</a>
    </div>
  </div>
@endif
@endsection
