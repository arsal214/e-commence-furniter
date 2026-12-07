{{-- Plain <style>: the live server has no npm, so new Tailwind classes would need a rebuild. --}}
<style>
  .sa{max-width:1180px;display:flex;flex-direction:column;gap:20px}
  .sa-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(160px,1fr));gap:12px}
  .sa-stat{position:relative;overflow:hidden;background:#fff;border:1px solid #E7E9EE;border-radius:16px;padding:16px 18px;color:#0F172A;box-shadow:0 1px 2px rgba(15,23,42,.04);transition:transform .15s,box-shadow .15s}
  .sa-stat:hover{transform:translateY(-2px);box-shadow:0 10px 24px rgba(15,23,42,.08)}
  .sa-stat span{display:flex;align-items:center;justify-content:space-between;font-size:12.5px;font-weight:600;color:#64748B}
  .sa-stat i{font-size:19px;color:#94A3B8}
  .sa-stat b{display:block;margin-top:6px;font-size:28px;line-height:1.1;font-weight:800;letter-spacing:-.02em}
  .sa-stat[aria-current]{background:linear-gradient(135deg,#0F172A,#1E293B);border-color:#0F172A;color:#fff;box-shadow:0 12px 28px rgba(15,23,42,.22)}
  .sa-stat[aria-current] span{color:#CBD5E1}
  .sa-stat[aria-current] i{color:#FB923C}
  .sa-stat[aria-current]::after{content:"";position:absolute;left:0;right:0;bottom:0;height:3px;background:linear-gradient(90deg,#F97316,#C2410C)}
  .sa-list{background:#fff;border:1px solid #E7E9EE;border-radius:20px;overflow:hidden;box-shadow:0 1px 2px rgba(15,23,42,.04),0 16px 40px rgba(15,23,42,.05)}
  .sa-row{display:flex;flex-wrap:wrap;align-items:center;gap:16px;padding:18px 22px;color:#0F172A;border-top:1px solid #F1F3F6;transition:background .15s}
  .sa-row:first-child{border-top:0}
  .sa-row:hover{background:#FFFAF5}
  .sa-avatar{flex:none;width:48px;height:48px;border-radius:14px;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:18px;text-transform:uppercase;color:#fff;background:linear-gradient(135deg,#334155,#0F172A);box-shadow:inset 0 1px 0 rgba(255,255,255,.18),0 4px 10px rgba(15,23,42,.18)}
  .sa-who{flex:1 1 240px;min-width:0}
  .sa-who b{display:block;font-size:15.5px;letter-spacing:-.01em;overflow-wrap:anywhere}
  .sa-who span{display:block;margin-top:2px;font-size:12.5px;color:#64748B;overflow-wrap:anywhere}
  .sa-note{flex:0 0 190px;font-size:12px;font-weight:600;color:#475569}
  .sa-bar{display:flex;gap:4px;margin-top:7px}
  .sa-bar i{flex:1;height:5px;border-radius:9px;background:#E7E9EE}
  .sa-bar i.on{background:linear-gradient(90deg,#F97316,#EA580C)}
  .sa-badge{flex:0 0 118px;text-align:center;font-size:12px;font-weight:700;border-radius:999px;padding:5px 0}
  .sa-go{flex:0 0 92px;height:36px;display:flex;align-items:center;justify-content:center;gap:4px;border-radius:999px;border:1px solid #E2E8F0;font-size:13px;font-weight:700;transition:all .15s}
  .sa-row:hover .sa-go{background:#EA580C;border-color:#EA580C;color:#fff}
  .sa-empty{padding:56px 20px;text-align:center;color:#64748B;font-size:14px}
  .sa-empty i{display:block;font-size:38px;color:#CBD5E1;margin-bottom:8px}
</style>

<div class="sa">
  <nav class="sa-stats" aria-label="Filter sellers">
    @foreach($appTabs as $t)
      <a class="sa-stat" href="{{ $t['href'] }}" @if($t['active']) aria-current="page" @endif>
        <span>{{ $t['label'] }} <i class="mdi mdi-{{ $t['icon'] }}"></i></span>
        <b>{{ $t['count'] }}</b>
      </a>
    @endforeach
  </nav>

  <div class="sa-list">
    @forelse($appRows as $a)
      <a class="sa-row" href="{{ $a['href'] }}">
        <span class="sa-avatar" aria-hidden="true">{{ $a['initial'] }}</span>
        <span class="sa-who"><b>{{ $a['name'] }}</b><span>{{ $a['meta'] }}</span></span>
        <span class="sa-note">
          {{ $a['note'] }}
          <span class="sa-bar" aria-hidden="true">@for($i = 0; $i < $a['of']; $i++)<i @class(['on' => $i < $a['done']])></i>@endfor</span>
        </span>
        <span class="sa-badge" style="background:{{ $a['bg'] }};color:{{ $a['fg'] }}">{{ $a['status'] }}</span>
        <span class="sa-go">{{ $a['action'] }} <i class="mdi mdi-arrow-right"></i></span>
      </a>
    @empty
      <div class="sa-empty"><i class="mdi mdi-store-search-outline"></i>No sellers in this list.</div>
    @endforelse
  </div>
</div>
