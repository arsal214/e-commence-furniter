{{-- Plain <style>: the live server has no npm, so new Tailwind classes would need a rebuild. --}}
<style>
  .sd-back{font-size:13px;font-weight:700}
  .sd{display:flex;flex-wrap:wrap;gap:18px;align-items:flex-start;max-width:1180px}
  .sd-main{flex:2 1 460px;min-width:0;display:flex;flex-direction:column;gap:18px}
  .sd-side{flex:1 1 320px;min-width:0;display:flex;flex-direction:column;gap:18px}
  .sd-card{background:#fff;border:1px solid #E7E9EE;border-radius:20px;padding:22px;display:flex;flex-direction:column;gap:14px;box-shadow:0 1px 2px rgba(15,23,42,.04),0 16px 40px rgba(15,23,42,.05);overflow-wrap:anywhere}
  .sd-card h2{margin:0;font-size:15.5px;font-weight:800;letter-spacing:-.01em}
  .sd-head{display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between}
  .sd-head h2{font-size:21px}
  .sd-badge{font-size:12px;font-weight:800;border-radius:999px;padding:6px 14px}
  .sd-fields{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(220px,100%),1fr));gap:0 24px}
  .sd-fields div{padding:11px 0;border-bottom:1px solid #F1F3F6;min-width:0}
  .sd-fields span{display:block;font-size:12px;color:#64748B}
  .sd-fields b{display:block;margin-top:2px;font-size:14px;font-weight:600}
  .sd-docs{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(180px,100%),1fr));gap:14px}
  .sd-doc{display:flex;flex-direction:column;gap:6px;min-width:0}
  .sd-doc a{aspect-ratio:4/3;border-radius:14px;border:1px solid #E7E9EE;background:#F8FAFC;display:flex;flex-direction:column;gap:6px;align-items:center;justify-content:center;color:#334155;font-size:13px;font-weight:700;transition:border-color .15s,background .15s}
  .sd-doc a:hover{border-color:#EA580C;background:#FFFAF5}
  .sd-doc a i{font-size:30px;color:#94A3B8}
  .sd-doc b{font-size:13px}
  .sd-doc small{font-size:12px;font-weight:600}
  .sd-check{display:flex;gap:12px;font-size:13.5px;line-height:1.45;padding-top:12px;border-top:1px solid #F1F3F6}
  .sd-mark{flex:none;width:22px;height:22px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800;background:#ECFDF3;color:#15803D}
  .sd-mark.warn{background:#FEF3C7;color:#92400E}
  .sd-mark.fail{background:#FEE2E2;color:#B91C1C}
  .sd-check>div{min-width:0}
  .sd-need{margin:8px 0 0;padding:10px 12px;list-style:none;border-radius:12px;background:#FEF2F2;color:#7F1D1D;font-size:12.5px}
  .sd-need li{padding:2px 0 2px 14px;position:relative}
  .sd-need li::before{content:"•";position:absolute;left:2px}
  .sd-warnbox{font-size:12.5px;color:#92400E;background:#FEF3C7;border-radius:12px;padding:10px 12px}
  .sd-card label{display:flex;flex-direction:column;gap:6px;font-size:13px;font-weight:600}
  .sd-card textarea{border-radius:12px;border:1px solid #D1D5DB;padding:10px 12px;font-size:14px;resize:vertical}
  .sd-btn{height:46px;border-radius:999px;border:1.5px solid #0F172A;background:#fff;font-weight:700;cursor:pointer}
  .sd-btn.ok{border:0;background:linear-gradient(135deg,#16A34A,#15803D);color:#fff;font-weight:800;box-shadow:0 8px 18px rgba(21,128,61,.25)}
  .sd-btn.no{border-color:#B91C1C;color:#B91C1C}
  .st{display:flex;flex-wrap:wrap;gap:18px;align-items:flex-start}
  .st-menu{flex:0 0 200px;max-width:100%;background:#fff;border:1px solid #E7E9EE;border-radius:16px;overflow:hidden;text-align:center}
  .st-who{padding:22px 14px;overflow-wrap:anywhere}
  .st-who i{display:block;font-size:80px;line-height:1;color:#0F172A}
  .st-menu a{display:flex;gap:10px;align-items:center;padding:13px 18px;font-size:14px;font-weight:600;color:#1F2937;text-align:left;border-top:1px solid #F1F3F6}
  .st-menu a.on{background:#FFF1E8;color:#C2410C}
  .st-body{flex:1 1 460px;min-width:0;display:flex;flex-direction:column;gap:18px}
  .st-table{width:100%;border-collapse:collapse;font-size:13px}
  .st-table th,.st-table td,table.st-table.dataTable th,table.st-table.dataTable td{padding:10px 8px;border-bottom:1px solid #F1F3F6;text-align:left;vertical-align:top}
  .st-table th{font-size:12px;color:#64748B;white-space:nowrap}
  .st-table td{white-space:nowrap;line-height:1.5}
  .st-table td.wrap{white-space:pre-line;min-width:150px;max-width:260px}
  .st-table td.lines{white-space:pre-line}
  .st-table td.code{white-space:pre-line;word-break:break-all;min-width:120px;max-width:170px}
  .st-table td a{color:#C2410C;font-weight:700}
  .st-pill{display:inline-block;font-size:12px;font-weight:700;border-radius:999px;padding:3px 11px;background:#F1F5F9;color:#334155}
  .st-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(170px,100%),1fr));gap:14px}
  .sd-card input:not([type=checkbox]),.sd-card select{height:42px;border-radius:12px;border:1px solid #D1D5DB;padding:0 12px;font-size:14px;background:#fff}
</style>

<a class="sd-back" href="{{ route('admin.sellers.index') }}">← All sellers</a>

<div class="st">
  <nav class="st-menu" aria-label="Store sections">
    <div class="st-who"><i class="mdi mdi-account-circle"></i><b>{{ $seller->store_name ?: $seller->owner_name }}</b><br><span style="font-size:13px;color:#64748B">{{ $seller->user?->email }}</span></div>
    @foreach(\App\Http\Controllers\Admin\SellerController::TABS as $key => $label)
      <a href="{{ route('admin.sellers.show', [$seller, 'tab' => $key]) }}" @class(['on' => $tab === $key]) @if($tab === $key) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
    <a href="{{ route('admin.messages', ['u' => $seller->user_id]) }}">Chat with seller</a>
    @if($seller->isLive())<a href="{{ $seller->url() }}" target="_blank" rel="noopener">View public store ↗</a>@endif
  </nav>

  <div class="st-body">
  @if($tab === 'info')
<div class="sd">
  <div class="sd-main">
    <section class="sd-card">
      <div class="sd-head"><h2>{{ $app['name'] }}</h2><span class="sd-badge" style="background:{{ $app['bg'] }};color:{{ $app['fg'] }}">{{ $app['status'] }}</span></div>
      <div class="sd-fields">
        @foreach($app['fields'] as $f)<div><span>{{ $f['k'] }}</span><b>{{ $f['v'] }}</b></div>@endforeach
      </div>
    </section>

    <section class="sd-card">
      <h2>Documents</h2>
      <div class="sd-docs">
        @foreach($app['docs'] as $d)
          <div class="sd-doc">
            <a href="{{ $d['href'] }}" target="_blank" rel="noopener"><i class="mdi mdi-{{ $d['href'] === '#' ? 'file-alert-outline' : 'file-check-outline' }}"></i>{{ $d['open'] }}</a>
            <b>{{ $d['t'] }}</b>
            <small style="color:{{ $d['c'] }}">{{ $d['s'] }}</small>
          </div>
        @endforeach
      </div>
    </section>
  </div>

  <div class="sd-side">
    <section class="sd-card">
      <h2>Automated checks</h2>
      @foreach($app['checks'] as $c)
        <div class="sd-check">
          <span class="sd-mark {{ $c['state'] }}">{{ $c['m'] }}</span>
          <div>
            {{ $c['t'] }}
            @if($c['need'])<ul class="sd-need">@foreach($c['need'] as $n)<li>{{ $n }}</li>@endforeach</ul>@endif
          </div>
        </div>
      @endforeach
    </section>

    @if($app['canDecide'])
      <section class="sd-card">
        <h2>Decision</h2>
        @if($app['blockers'])<div class="sd-warnbox">Cannot approve yet: {{ $app['blockers'] }}.</div>@endif
        <label>Note to seller (sent by email)<textarea name="note" rows="3" placeholder="Required when rejecting or requesting info"></textarea></label>
        <button class="sd-btn ok" data-post="{{ $app['postUrl'] }}" data-field-action="approve">Approve seller</button>
        <button class="sd-btn" data-post="{{ $app['postUrl'] }}" data-field-action="request_info">Request more info</button>
        <button class="sd-btn no" data-post="{{ $app['postUrl'] }}" data-field-action="reject">Reject</button>
      </section>
    @endif

    @if($app['decided'])
      <section class="sd-card"><h2>Decided: {{ $app['status'] }}</h2><span style="color:#4B5563;font-size:14px">{{ $app['note'] }}</span></section>
    @endif

  </div>
</div>
  @elseif($tab === 'stats')
    <div class="st-stats">
      @foreach($stats as [$label, $value, $href])<a class="sd-card" href="{{ $href }}"><span style="font-size:12px;color:#64748B">{{ $label }}</span><b style="font-size:24px">{{ $value }}</b></a>@endforeach
    </div>
  @elseif($tab === 'disputes')
    @if(empty($disputes))<section class="sd-card">No disputes for this store.</section>@else @include('admin.dc.disputes') @endif
  @elseif($tab === 'manage')
    <form class="sd-card" method="POST" action="{{ route('admin.sellers.update', $seller) }}">
      @csrf @method('PUT')
      <h2>Store settings</h2>
      @if($errors->any())<div class="sd-warnbox" role="alert">{{ $errors->first() }}</div>@endif
      <label>Store name<input name="store_name" required maxlength="80" value="{{ old('store_name', $seller->store_name) }}"></label>
      <label>About<textarea name="about" rows="3" maxlength="1000">{{ old('about', $seller->about) }}</textarea></label>
      <label>Business phone<input name="business_phone" maxlength="30" value="{{ old('business_phone', $seller->business_phone) }}"></label>
      <label>Handling time<select name="handling_days">@foreach(\App\Http\Controllers\Seller\SettingsController::HANDLING as $days => $text)<option value="{{ $days }}" @selected(old('handling_days', $seller->handling_days) == $days)>{{ $text }}</option>@endforeach</select></label>
      <label>Return window<select name="return_window_days">@foreach(\App\Http\Controllers\Seller\SettingsController::RETURN_WINDOWS as $days)<option value="{{ $days }}" @selected(old('return_window_days', $seller->return_window_days) == $days)>{{ $days ? $days . ' days' : 'No returns' }}</option>@endforeach</select></label>
      <label style="flex-direction:row"><input type="checkbox" name="vacation_mode" value="1" @checked(old('vacation_mode', $seller->vacation_mode))> Vacation mode (store paused)</label>
      <label>Vacation message<input name="vacation_message" maxlength="300" value="{{ old('vacation_message', $seller->vacation_message) }}"></label>
      <button class="sd-btn ok" type="submit">Save store</button>
    </form>
    @php $app = ['canSuspend' => $seller->status === 'approved', 'canReinstate' => $seller->status === 'suspended', 'postUrl' => route('admin.sellers.decide', $seller)]; @endphp
    @if($app['canSuspend'] || $app['canReinstate'])
      <section class="sd-card">
        <h2>{{ $app['canSuspend'] ? 'Suspend this store' : 'Reinstate this store' }}</h2>
        <span style="color:#4B5563;font-size:14px">{{ $app['canSuspend'] ? 'Hides the store and all its listings, and holds its payouts. Orders already placed still have to be shipped. The seller is emailed your note.' : 'Puts the store and its listings back on sale and releases held payouts on the next payout run.' }}</span>
        <label>Note to seller (sent by email)<textarea name="note" rows="3" placeholder="{{ $app['canSuspend'] ? 'Required: tell the seller why' : 'Optional' }}"></textarea></label>
        @if($app['canSuspend'])<button class="sd-btn no" data-post="{{ $app['postUrl'] }}" data-field-action="suspend">Suspend store</button>
        @else<button class="sd-btn ok" data-post="{{ $app['postUrl'] }}" data-field-action="reinstate">Reinstate store</button>@endif
      </section>
    @endif
  @else
    <section class="sd-card" style="overflow-wrap:normal">
      <h2>{{ \App\Http\Controllers\Admin\SellerController::TABS[$tab] }} ({{ count($rows) }})</h2>
      <table class="st-table" data-datatable>
        <thead><tr>@foreach($cols as $c)<th>{{ $c }}</th>@endforeach</tr></thead>
        <tbody>
          @forelse($rows as $row)
            <tr>
              @foreach($row as $i => $cell)
                @php [$text, $href, $sort] = (is_array($cell) ? $cell : [$cell]) + [1 => null, 2 => null]; $col = $cols[$i]; @endphp
                <td @class(['wrap' => in_array($col, ['Product', 'Items', 'Buyer and address', 'Problem']), 'lines' => $col === 'Amount', 'code' => $col === 'Tracking']) @if($sort !== null) data-order="{{ $sort }}" @endif>@if($href)<a href="{{ $href }}">{{ $text }}</a>@elseif(in_array($col, ['Status', 'Review', 'Listed']))<span class="st-pill">{{ $text }}</span>@else{{ $text }}@endif</td>
              @endforeach
            </tr>
          @empty
            <tr><td colspan="{{ count($cols) }}">Nothing here yet.</td></tr>
          @endforelse
        </tbody>
      </table>
    </section>
  @endif
  </div>
</div>
