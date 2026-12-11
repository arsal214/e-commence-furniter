        @php $card = 'background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px'; @endphp
        <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
          @foreach($repRanges as $r)<a href="{{ $r['href'] }}" style="height:40px;padding:0 16px;border-radius:999px;border:1px solid {{ $r['on'] ? '#111827' : '#E5E7EB' }};background:{{ $r['on'] ? '#111827' : '#FFFFFF' }};color:{{ $r['on'] ? '#FFFFFF' : '#111827' }};font-size:13px;font-weight:700;display:flex;align-items:center">{{ $r['label'] }}</a>@endforeach
          <a href="{{ $repCsv }}" style="margin-left:auto;height:40px;padding:0 16px;border-radius:999px;border:1px solid #E5E7EB;background:#FFFFFF;color:#111827;font-size:13px;font-weight:700;display:flex;align-items:center">⬇ Download orders CSV</a>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(200px,100%),1fr));gap:12px">
          @foreach($repKpis as $k)<div style="{{ $card }};padding:18px;display:flex;flex-direction:column;gap:4px"><span style="font-size:13px;color:#4B5563;font-weight:600">{{ $k['h'] }}</span><b style="font-size:26px;font-weight:800">{{ $k['v'] }}</b><span style="font-size:12px;color:#4B5563">{{ $k['s'] }}</span></div>@endforeach
        </div>
        <div style="{{ $card }};padding:18px;display:flex;flex-direction:column;gap:12px">
          <b style="font-size:16px">Sales by day</b>
          <div role="img" aria-label="Sales by day" style="display:flex;align-items:flex-end;gap:{{ count($repDays) > 60 ? 1 : 3 }}px;height:160px;border-bottom:1px solid #E5E7EB">
            @foreach($repDays as $d)<span title="{{ $d['d'] }}: {{ $d['v'] }}" style="flex:1;min-width:1px;height:{{ $d['h'] }};background:#EA580C;border-radius:3px 3px 0 0;opacity:.85"></span>@endforeach
          </div>
          <div style="display:flex;justify-content:space-between;font-size:12px;color:#6B7280"><span>{{ $repDays[0]['d'] ?? '' }}</span><span>{{ end($repDays)['d'] ?? '' }}</span></div>
        </div>
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(340px,100%),1fr));gap:16px">
          @foreach(['Top sellers' => $repSellers, 'Top products' => $repProducts] as $title => $list)
            <div style="{{ $card }};overflow:hidden">
              <div style="padding:16px 18px;border-bottom:1px solid #F3F4F6"><b style="font-size:16px">{{ $title }}</b></div>
              @forelse($list as $i => $r)
                <div style="display:flex;gap:12px;align-items:center;padding:12px 18px;border-bottom:1px solid #F3F4F6;font-size:14px">
                  <span style="width:22px;color:#6B7280;font-weight:700">{{ $i + 1 }}</span>
                  <span style="flex:1;min-width:0;display:flex;flex-direction:column">@if(!empty($r['href']))<a href="{{ $r['href'] }}" style="font-weight:700;color:#111827">{{ $r['name'] }}</a>@else<b style="overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ $r['name'] }}</b>@endif<small style="color:#6B7280">{{ $r['s'] }}</small></span>
                  <b>{{ $r['v'] }}</b>
                </div>
              @empty
                <div style="padding:28px 18px;text-align:center;font-size:14px;color:#4B5563">No sales in this period.</div>
              @endforelse
            </div>
          @endforeach
        </div>
