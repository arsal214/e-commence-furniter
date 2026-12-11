
  <div style="max-width:1320px;margin:0 auto;padding:16px clamp(12px,4vw,40px) 0">
    <div style="position:relative;height:clamp(140px,20vw,240px);border-radius:22px;overflow:hidden;background:#F3F4F6"></div>
    <div style="display:flex;gap:18px;align-items:flex-end;flex-wrap:wrap;padding:0 clamp(8px,2vw,24px);margin-top:-44px;position:relative">
      <span style="width:96px;height:96px;border-radius:24px;background:#111827;color:#FFFFFF;border:4px solid #FFFFFF;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:36px;flex:none">{{ $store['initial'] ?? '' }}</span>
      <div style="flex:1 1 260px;display:flex;flex-direction:column;gap:6px;padding-bottom:4px;min-width:0">
        <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap"><h1 style="margin:0;font-size:clamp(24px,3vw,34px);font-weight:800;letter-spacing:-.03em">{{ $store['name'] ?? '' }}</h1><span style="height:26px;padding:0 10px;border-radius:999px;background:#ECFDF3;color:#15803D;font-size:12px;font-weight:800;display:flex;align-items:center">✓ Verified business</span><span style="height:26px;padding:0 10px;border-radius:999px;background:#FFF1E8;color:#9A3412;font-size:12px;font-weight:800;display:flex;align-items:center">{{ $store['level'] ?? '' }}</span></div>
        <span style="font-size:14px;color:#4B5563">{{ $store['city'] ?? '' }} · On Peyton Ghalib since {{ $store['since'] ?? '' }} · {{ $store['followers'] }}</span>
      </div>
      <div style="display:flex;gap:8px;padding-bottom:4px"><?php if(auth()->check()): ?><form method="POST" action="{{ route("store.follow", $store["slug"]) }}">@csrf<button type="submit" style="height:46px;padding:0 24px;border-radius:999px;border:1.5px solid #111827;background:{{ $store["fBg"] }};color:{{ $store["fFg"] }};font-weight:800;cursor:pointer">{{ $store["fLabel"] }}</button></form><?php else: ?><a href="{{ route("login") }}" style="height:46px;padding:0 24px;border-radius:999px;border:1.5px solid #111827;color:#111827;display:flex;align-items:center;font-weight:800">Follow</a><?php endif; ?><a href="{{ url("/my-account/messages?to=" . $store["slug"]) }}" style="height:46px;padding:0 20px;border-radius:999px;background:#F3F4F6;color:#111827;display:flex;align-items:center;font-weight:700">Message</a></div>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(min(160px,45%),1fr));gap:10px;margin-top:24px">
      <div style="border:1px solid #E5E7EB;border-radius:16px;padding:14px 16px;display:flex;flex-direction:column;gap:2px"><b style="font-size:20px;font-weight:800">★ {{ $store['rating'] ?? '' }}</b><span style="font-size:13px;color:#4B5563">Store rating</span></div>
      <div style="border:1px solid #E5E7EB;border-radius:16px;padding:14px 16px;display:flex;flex-direction:column;gap:2px"><b style="font-size:20px;font-weight:800">{{ $store['ships'] ?? '' }}</b><span style="font-size:13px;color:#4B5563">Ships within</span></div>
      <div style="border:1px solid #E5E7EB;border-radius:16px;padding:14px 16px;display:flex;flex-direction:column;gap:2px"><b style="font-size:20px;font-weight:800">{{ $store['returns'] ?? '' }}</b><span style="font-size:13px;color:#4B5563">Return window</span></div>
    </div>
    
    <h2 style="margin:36px 0 16px;font-size:22px;font-weight:800;letter-spacing:-.02em">{{ isset($section) && $section ? $section->name : 'All products' }}</h2>
    @if(!empty($sections) && $sections->isNotEmpty())
      <div style="display:flex;gap:8px;overflow-x:auto;margin:-4px 0 18px;padding-bottom:2px">
        @foreach(collect([null])->merge($sections) as $sec)
          @php $on = ($section?->id ?? null) === $sec?->id; @endphp
          <a href="{{ url()->current() . ($sec ? '?section=' . $sec->id : '') }}" style="flex:none;height:38px;padding:0 16px;border-radius:999px;border:1px solid {{ $on ? '#111827' : '#E5E7EB' }};background:{{ $on ? '#111827' : '#FFFFFF' }};color:{{ $on ? '#FFFFFF' : '#111827' }};font-size:14px;font-weight:600;display:flex;align-items:center;white-space:nowrap">{{ $sec?->name ?? 'All' }}</a>
        @endforeach
      </div>
    @endif
    <div data-grid style="display:grid;grid-template-columns:repeat(auto-fill,minmax(min(176px,44%),1fr));gap:28px 16px">
      <?php foreach($store['items'] ?? [] as $__k => $p): ?><a href="{{ $p['href'] ?? '' }}" style="display:flex;flex-direction:column;gap:8px;color:#111827;min-width:0"><div style="position:relative;aspect-ratio:1;border-radius:16px;background:{{ $p['tint'] ?? '' }};display:flex;align-items:center;justify-content:center">@if(!empty($p['img']))<img src="{{ $p['img'] }}" alt="" loading="lazy" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;border-radius:inherit">@else<span style="font-size:12px;font-weight:600;color:#6B7280">{{ $p['sub'] ?? '' }}</span>@endif<?php if(!empty($p['hasOff'])): ?><span style="position:absolute;top:10px;left:10px;height:24px;padding:0 8px;border-radius:6px;background:#DC2626;color:#FFFFFF;font-size:12px;font-weight:800;display:flex;align-items:center">{{ $p['off'] ?? '' }}</span><?php endif; ?><button data-act="wish" data-id="{{ $p['id'] ?? '' }}" aria-label="Save" style="position:absolute;top:8px;right:8px;width:38px;height:38px;border-radius:50%;border:0;background:#FFFFFF;box-shadow:0 1px 4px rgba(0,0,0,.12);font-size:18px;color:{{ $p['wishColor'] ?? '' }};cursor:pointer">{{ $p['wishIcon'] ?? '' }}</button></div><span style="font-size:14px;line-height:1.35">{{ $p['name'] ?? '' }}</span><b style="font-size:18px;font-weight:800">{{ $p['price'] ?? '' }}</b><span style="font-size:12px;color:#4B5563"><span style="color:#F59E0B">★</span> {{ $p['rating'] ?? '' }} ({{ $p['reviews'] ?? '' }})</span><?php if(!empty($p["sold"])): ?><span style="font-size:12px;color:#4B5563">{{ $p["sold"] }}</span><?php endif; ?></a><?php endforeach; ?>
    {!! $store['pager'] ?? '' !!}</div>
    <div style="display:flex;flex-wrap:wrap;gap:16px;margin-top:40px">
      <div style="flex:1 1 320px;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:8px"><b style="font-size:16px;font-weight:800">Store policies</b><span style="font-size:14px;color:#374151;line-height:1.6">{{ $store['policy'] ?? '' }}</span></div>
      <div style="flex:1 1 320px;border:1px solid #E5E7EB;border-radius:18px;padding:20px;display:flex;flex-direction:column;gap:8px"><b style="font-size:16px;font-weight:800">About this store</b><span style="font-size:14px;color:#374151;line-height:1.6">{{ $store['about'] ?? '' }}</span></div>
    </div>
  </div>
