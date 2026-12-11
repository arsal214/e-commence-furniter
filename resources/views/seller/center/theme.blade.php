{{-- Premium look for every Seller Center page, matching the admin panel. The pages style inline, hence !important. --}}
<style>
  body{background:#F4F5F7}
  .dc-desk>aside{background:linear-gradient(180deg,#0B1220,#0F172A 55%,#0B1220)!important}
  .sc-nav{position:relative;border-radius:12px!important;transition:background .15s,color .15s;flex:none}
  .sc-nav i{flex:none;width:30px;height:30px;margin-right:10px;border-radius:9px;display:flex;align-items:center;justify-content:center;font-size:17px;background:rgba(255,255,255,.05);color:#94A3B8}
  .sc-nav span.t{margin-right:auto}
  .sc-nav:hover{background:rgba(255,255,255,.06)!important;color:#fff!important}
  .sc-nav[aria-current]{background:rgba(255,255,255,.09)!important}
  .sc-nav[aria-current] i{background:#EA580C;color:#fff;box-shadow:0 6px 14px rgba(234,88,12,.4)}

  /* Cards */
  main [style*="background:#FFFFFF;border:1px solid #E5E7EB"],main .sc-box,main .sc-kpi{
    border-color:#E7E9EE!important;border-radius:20px!important;box-shadow:0 1px 2px rgba(15,23,42,.04),0 16px 40px rgba(15,23,42,.05);overflow-wrap:anywhere}
  main [style*="background:#FFFFFF;border:1px solid #E5E7EB"]:empty::after,main .sc-empty::after{content:"Nothing here yet.";display:block;padding:44px 20px;text-align:center;font-size:14px;color:#64748B}
  main a.sc-kpi{transition:transform .15s,box-shadow .15s}
  main a.sc-kpi:hover{transform:translateY(-2px);box-shadow:0 14px 30px rgba(15,23,42,.09)}
  main [style*="background:#111827;color:#FFFFFF;border-radius:18px"]{background:linear-gradient(135deg,#0F172A,#1E293B)!important;border-radius:20px!important;box-shadow:0 14px 30px rgba(15,23,42,.22)}

  /* Rows inside list cards */
  main [style*="border-bottom:1px solid #F3F4F6;align-items:center"]{transition:background .15s}
  main [style*="border-bottom:1px solid #F3F4F6;align-items:center"]:hover{background:#FFFAF5}

  /* Buttons, tabs and fields */
  [style*="border-radius:999px;background:#C2410C"],main .pg-btn:not(.ghost),main button[style*="background:#C2410C"]{background:linear-gradient(135deg,#F97316,#C2410C)!important;box-shadow:0 8px 18px rgba(234,88,12,.24)}
  main .sc-tabs a,main a[style*="border:1.5px solid #111827"]{border:1px solid #E2E8F0!important}
  main .sc-tabs a.on,main a[style*="border:1.5px solid #111827;background:#111827"]{background:linear-gradient(135deg,#0F172A,#1E293B)!important;color:#fff!important;border-color:#0F172A!important;box-shadow:0 8px 18px rgba(15,23,42,.22)}
  main :is(input:not([type=checkbox],[type=radio],[type=color],[type=file],[type=range]),select,textarea){border-radius:12px!important}
  main :is(input,select,textarea):focus{border-color:#EA580C!important;box-shadow:0 0 0 3px rgba(234,88,12,.14)}
  main :is(input[type=checkbox],input[type=radio]){accent-color:#EA580C}
</style>
