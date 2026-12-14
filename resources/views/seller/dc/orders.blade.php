
          <div style="display:flex;gap:8px;overflow-x:auto;padding:4px 6px 16px;margin:-4px -6px -16px"><?php foreach($orderTabs ?? [] as $__k => $t): ?><a href="{{ $t['href'] ?? '#' }}" style="display:inline-flex;align-items:center;flex:none;height:42px;padding:0 16px;border-radius:999px;border:1.5px solid #111827;background:{{ $t['bg'] ?? '' }};color:{{ $t['fg'] ?? '' }};font-weight:700;font-size:13px;cursor:pointer">{{ $t['label'] ?? '' }}</a><?php endforeach; ?></div>
          <form method="GET" action="{{ $orderSearch['action'] }}" role="search" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
            <input type="hidden" name="tab" value="{{ $orderSearch['tab'] }}">
            <input type="search" name="q" value="{{ $orderSearch['q'] }}" placeholder="Search order number, buyer, item or SKU" aria-label="Search orders" style="flex:1 1 260px;min-width:0;height:44px;border-radius:999px;border:1px solid #E5E7EB;background:#fff;padding:0 18px;font-size:14px">
            <button type="submit" class="pg-btn sm" style="height:44px">Search</button>
            @if($orderSearch['q'] !== '')<a href="{{ $orderSearch['action'] }}?tab={{ $orderSearch['tab'] }}" style="font-size:14px;font-weight:700">Clear</a>@endif
            <a href="{{ $orderSearch['csv'] }}" style="margin-left:auto;height:44px;padding:0 16px;border-radius:999px;border:1px solid #E5E7EB;background:#fff;color:#111827;font-size:14px;font-weight:700;display:flex;align-items:center">⬇ Download CSV</a>
          </form>
          @if($orderSearch['found'] !== '')<span style="font-size:14px;color:#4B5563">{{ $orderSearch['found'] }}</span>@endif
          @if(empty($orderRows))
          <div style="background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px;padding:56px 24px;display:flex;flex-direction:column;align-items:center;gap:10px;text-align:center">
            <span aria-hidden="true" style="width:64px;height:64px;border-radius:20px;background:#FFF1E8;color:#C2410C;display:flex;align-items:center;justify-content:center;font-size:30px"><i class="mdi mdi-package-variant-closed"></i></span>
            <b style="font-size:18px;font-weight:800;color:#111827">{{ $orderEmpty['title'] }}</b>
            <span style="font-size:14px;color:#4B5563;max-width:420px;line-height:1.5">{{ $orderEmpty['text'] }}</span>
            @if(!empty($orderEmpty['cta']))<a href="{{ $orderEmpty['cta'][1] }}" class="pg-btn sm" style="margin-top:6px">{{ $orderEmpty['cta'][0] }}</a>@endif
          </div>
          @else
          <div style="background:#FFFFFF;border:1px solid #E5E7EB;border-radius:18px">
            <?php foreach($orderRows ?? [] as $__k => $x): ?>
              <div style="padding:16px 18px;border-bottom:1px solid #F3F4F6;display:flex;flex-direction:column;gap:10px">
                <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap"><span style="display:flex;flex-direction:column;gap:2px"><b style="font-size:15px">{{ $x['items'] ?? '' }}</b><span style="font-size:13px;color:#4B5563">{{ $x['no'] ?? '' }} · {{ $x['date'] ?? '' }}</span></span><span style="display:flex;flex-direction:column;align-items:flex-end;gap:2px"><b style="font-size:15px">{{ $x['total'] ?? '' }}</b><span style="font-size:12px;font-weight:700;color:#9A3412">{{ $x['due'] ?? '' }}</span></span></div>@include('seller.center.order-details', ['x' => $x])
                <?php if(!empty($x['canShip'])): ?><div style="display:flex;gap:8px;flex-wrap:wrap"><form method="POST" action="{{ $x['shipUrl'] ?? '' }}" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;width:100%">@csrf<select name="carrier" aria-label="Carrier" style="height:40px;border-radius:999px;border:1.5px solid #D1D5DB;padding:0 12px;background:#FFFFFF;font-size:14px"><option>USPS</option><option>UPS</option><option>FedEx</option><option>DHL</option><option>Other</option></select><input name="tracking" required maxlength="60" placeholder="Tracking number" aria-label="Tracking number" style="height:40px;border-radius:999px;border:1.5px solid #D1D5DB;padding:0 14px;font-size:14px;flex:1 1 180px;min-width:0"><button type="submit" style="height:40px;padding:0 14px;border-radius:999px;border:1.5px solid #D1D5DB;background:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">Mark as shipped</button></form><?php if(!empty($x['labelUrl'])): ?><a href="{{ $x['labelUrl'] }}" style="height:40px;padding:0 16px;border-radius:999px;background:#111827;color:#FFFFFF;font-weight:800;font-size:13px;display:inline-flex;align-items:center">Buy shipping label</a><?php endif; ?></div><?php endif; ?><?php if(!empty($x['printUrl'])): ?><a href="{{ $x['printUrl'] }}" target="_blank" rel="noopener" style="font-size:13px;font-weight:700">Print shipping label</a><?php endif; ?>
                <?php if(!empty($x['labeled'])): ?><span style="font-size:13px;font-weight:700;color:#15803D">✓ {{ $x['labelText'] ?? '' }}</span><?php endif; ?>@if(!empty($x['deliverUrl']))<form method="POST" action="{{ $x['deliverUrl'] }}">@csrf<button type="submit" style="height:40px;padding:0 14px;border-radius:999px;border:1.5px solid #15803D;background:#FFFFFF;color:#15803D;font-weight:700;font-size:13px;cursor:pointer">Mark as delivered</button></form>@endif @if(!empty($x['slipUrl']))<a href="{{ $x['slipUrl'] }}#print" target="_blank" rel="noopener" style="align-self:flex-start;font-size:13px;font-weight:700">🖨 Packing slip</a>@endif
                <details><summary style="cursor:pointer;font-size:13px;font-weight:700;color:#C2410C">Delivery proof &amp; photos ({{ count($x['proofs']) }})</summary>
                  <div style="display:flex;flex-direction:column;gap:8px;margin-top:8px">
                    @foreach($x['proofs'] as $pf)<a href="{{ $pf['url'] }}" target="_blank" rel="noopener" style="font-size:13px">{{ $pf['t'] }} · photo {{ $loop->iteration }}</a>@endforeach
                    <form method="POST" action="{{ $x['proofUrl'] }}" enctype="multipart/form-data" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">@csrf
                      <input type="file" name="photos[]" multiple required accept="image/jpeg,image/png,image/webp" aria-label="Delivery proof photos" style="font-size:13px">
                      <button type="submit" style="height:40px;padding:0 14px;border-radius:999px;border:1.5px solid #D1D5DB;background:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">Upload proof</button>
                    </form>
                  </div>
                </details>
                <?php if(!empty($x['isReturn'])): ?><div style="display:flex;gap:8px;flex-wrap:wrap"><button style="height:40px;padding:0 14px;border-radius:999px;border:0;background:#111827;color:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">Approve &amp; send label</button><button style="height:40px;padding:0 14px;border-radius:999px;border:1.5px solid #D1D5DB;background:#FFFFFF;font-weight:700;font-size:13px;cursor:pointer">Offer exchange</button></div><?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
          @if($orderPage['label'] !== '')
            <nav aria-label="Pages" style="display:flex;gap:12px;align-items:center;justify-content:center">
              @if($orderPage['prev'])<a href="{{ $orderPage['prev'] }}" style="height:42px;padding:0 18px;border-radius:999px;border:1px solid #E5E7EB;background:#fff;color:#111827;font-weight:700;font-size:14px;display:flex;align-items:center">← Previous</a>@endif
              <span style="font-size:14px;color:#4B5563">{{ $orderPage['label'] }}</span>
              @if($orderPage['next'])<a href="{{ $orderPage['next'] }}" style="height:42px;padding:0 18px;border-radius:999px;border:1px solid #E5E7EB;background:#fff;color:#111827;font-weight:700;font-size:14px;display:flex;align-items:center">Next →</a>@endif
            </nav>
          @endif
          @endif
        