{{-- Premium look for the sign-up pages, matching the Seller Center. --}}
<style>
  body{background:radial-gradient(1100px 420px at 80% -80px,#FFEDDF,transparent),#F4F5F7;min-height:100vh}
  .pg-top{background:linear-gradient(90deg,#0B1220,#0F172A);border:0}
  .pg-top .pg-brand{color:#fff}
  .pg-top .pg-brand small{color:#FB923C}
  .pg-logo{background:linear-gradient(135deg,#F97316,#C2410C);box-shadow:0 6px 14px rgba(234,88,12,.4)}
  .pg-top__in{max-width:1060px}

  .ob-main{min-width:0}
  .ob-side{display:none}
  @media(min-width:960px){
    .pg-wrap.ob{max-width:1060px;display:grid;grid-template-columns:320px minmax(0,1fr);gap:24px;align-items:start;padding-top:32px}
    .ob-side{display:block;position:sticky;top:24px}
    .ob .pg-steps{display:none}
  }
  .ob-side{padding:30px 26px;border-radius:22px;color:#CBD5E1;background:linear-gradient(165deg,#0F172A,#1E293B);box-shadow:0 20px 44px rgba(15,23,42,.25)}
  .ob-side h2{margin:0;color:#fff;font-size:21px;letter-spacing:-.02em}
  .ob-side p{margin:6px 0 22px;font-size:13.5px}
  .ob-side ol,.ob-side ul{list-style:none;margin:0;padding:0}
  .ob-side ol li{position:relative;display:flex;align-items:center;gap:12px;padding:9px 0;font-size:14px;font-weight:600;color:#94A3B8}
  .ob-side ol li:not(:last-child)::after{content:"";position:absolute;left:14px;top:40px;bottom:-9px;width:2px;background:rgba(255,255,255,.1)}
  .ob-side ol i{flex:none;width:30px;height:30px;border-radius:50%;display:flex;align-items:center;justify-content:center;font-style:normal;font-size:13px;font-weight:800;background:rgba(255,255,255,.07)}
  .ob-side li.now{color:#fff}
  .ob-side li.now i{background:#EA580C;color:#fff;box-shadow:0 0 0 5px rgba(234,88,12,.22)}
  .ob-side li.done{color:#E2E8F0}
  .ob-side li.done i{background:#15803D;color:#fff}
  .ob-side ul{margin-top:24px;padding-top:18px;border-top:1px solid rgba(255,255,255,.1);display:grid;gap:10px;font-size:13px}
  .ob-side ul li::before{content:"✓";margin-right:9px;color:#FB923C;font-weight:800}

  .pg-card{border-color:#E7E9EE;border-radius:22px;box-shadow:0 1px 2px rgba(15,23,42,.04),0 24px 56px rgba(15,23,42,.08)}
  .pg-steps i.on{background:linear-gradient(90deg,#F97316,#EA580C)}
  .pg-btn:not(.ghost){background:linear-gradient(135deg,#F97316,#C2410C);transition:filter .15s,transform .15s}
  .pg-btn:not(.ghost):hover{filter:brightness(1.06);transform:translateY(-1px)}
  .pg-btn.ghost{border:1px solid #E2E8F0;box-shadow:none}
  .pg-btn.ghost:hover{background:#FFFAF5;border-color:#EA580C;color:#C2410C}
  .ob-safe{text-align:center;font-size:12.5px;color:#64748B}

  /* Review page */
  .ob-hero{width:62px;height:62px;border-radius:18px;display:flex;align-items:center;justify-content:center;font-size:30px;background:#FFF1E8}
  .ob-checks{list-style:none;margin:0;padding:0;border:1px solid #E7E9EE;border-radius:16px;overflow:hidden;font-size:14px}
  .ob-checks li{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:13px 16px;border-top:1px solid #F1F3F6}
  .ob-checks li:first-child{border-top:0}
  .ob-checks b{flex:none;font-size:12px;border-radius:999px;padding:4px 12px;background:#FEF3C7;color:#92400E}
  .ob-checks b.ok{background:#ECFDF3;color:#15803D}
</style>
