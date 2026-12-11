{{--
    Checkout shell — frame shared by the details step (checkout) and the
    payment step (checkout-stripe). Holds the breadcrumb, title, progress
    steps, and all checkout CSS (pushed @once).

    Props: step   details | payment
           title  page heading
--}}
@props([
    'step'  => 'details',
    'title' => 'Checkout',
])

@once
@push('styles')
<style>
/* ── Checkout (co-) ────────────────────────────────────────────
   Orange #EA580C is an accent tone only — it fails 4.5:1 on white,
   so link/label text uses the darker --co-gold-ink. */
.co {
    --co-gold:      #EA580C;
    --co-gold-ink:  #C2410C;
    --co-surface:   #ffffff;
    --co-bg:        #F9FAFB;
    --co-border:    rgba(234,88,12, .24);
    --co-text:      #111827;
    --co-muted:     #4B5563;
    --co-danger:    #b42318;
    --co-success:   #15803d;
    --co-field:     #ffffff;

    background:
        radial-gradient(900px 400px at 85% -5%, rgba(234,88,12, .13), transparent 60%),
        var(--co-bg);
    padding: 36px 0 80px;
    font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
    color: var(--co-text);
}
.dark .co {
    --co-surface: rgba(17, 24, 39, .5);
    --co-bg:      #0F172A;
    --co-border:  rgba(251, 146, 60, .2);
    --co-text:    #F3F4F6;
    --co-muted:   #9CA3AF;
    --co-danger:  #ff9c94;
    --co-success: #6ee7a8;
    --co-gold-ink:#FB923C;
    --co-field:   rgba(15, 23, 42, .4);
}

.co__wrap { max-width: 1180px; margin: 0 auto; padding: 0 20px; }
.co__wrap--narrow { max-width: 900px; }

/* ── Header + steps ────────────────────────────────────────── */
.co__crumbs { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--co-muted); margin-bottom: 14px; }
.co__crumbs a { color: var(--co-muted); text-decoration: none; }
.co__crumbs a:hover { color: var(--co-gold-ink); }
.co__crumbs [aria-current] { color: var(--co-gold-ink); font-weight: 600; }

.co__title { font-size: clamp(24px, 3.4vw, 30px); font-weight: 700; letter-spacing: -.3px; margin: 0 0 20px; }

.co-steps { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; margin-bottom: 26px; list-style: none; padding: 0; }
.co-step { display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: var(--co-muted); }
.co-step__dot {
    display: grid; place-items: center;
    width: 24px; height: 24px; border-radius: 50%;
    font-size: 11.5px; font-weight: 700;
    border: 1.5px solid var(--co-border);
    background: var(--co-surface);
    color: var(--co-muted);
}
.co-step--done .co-step__dot    { background: var(--co-gold); border-color: var(--co-gold); color: #0F172A; }
.co-step--done                  { color: var(--co-gold-ink); }
.co-step--current .co-step__dot { border-color: var(--co-gold); color: var(--co-gold-ink); box-shadow: 0 0 0 4px rgba(234,88,12, .16); }
.co-step--current               { color: var(--co-text); }
.co-steps__sep { width: 22px; height: 1px; background: var(--co-border); }

/* ── Layout ────────────────────────────────────────────────── */
.co__grid { display: grid; grid-template-columns: 1fr; gap: 22px; align-items: start; }
@media (min-width: 1025px) { .co__grid { grid-template-columns: 1fr 400px; gap: 28px; } }

.co-panel {
    background: var(--co-surface);
    border: 1px solid var(--co-border);
    border-radius: 18px;
    padding: 22px;
}
@media (min-width: 640px) { .co-panel { padding: 26px 28px; } }
.co-panel + .co-panel { margin-top: 18px; }

.co-panel__title { font-size: 16px; font-weight: 700; margin: 0 0 4px; color: var(--co-text); }
.co-panel__hint  { font-size: 13px; color: var(--co-muted); margin: 0 0 18px; }

/* ── Fields ────────────────────────────────────────────────── */
.co-grid { display: grid; grid-template-columns: 1fr; gap: 0 18px; }
@media (min-width: 640px) { .co-grid { grid-template-columns: 1fr 1fr; } }

.co-field { margin-bottom: 15px; }
.co-field--full { grid-column: 1 / -1; }
.co-field__label { display: block; font-size: 13.5px; font-weight: 600; color: var(--co-text); margin-bottom: 7px; transition: color .2s ease; }
.co-field:focus-within .co-field__label { color: var(--co-gold-ink); }
.co-field__req { color: var(--co-danger); margin-left: 2px; }

.co-field__input, .co-field__area {
    width: 100%;
    font-size: 16px;                /* prevents iOS zoom-on-focus */
    color: var(--co-text);
    background: var(--co-field);
    border: 1px solid var(--co-border);
    border-radius: 12px;
    padding: 0 14px;
    outline: none;
    transition: border-color .2s ease, box-shadow .2s ease;
}
.co-field__input { height: 50px; }                       /* >= 44px touch target */
.co-field__area  { height: 104px; padding: 13px 14px; resize: vertical; line-height: 1.5; }
.co-field__input::placeholder, .co-field__area::placeholder { color: var(--co-muted); opacity: .75; }
.co-field__input:hover, .co-field__area:hover { border-color: rgba(234,88,12, .5); }
.co-field__input:focus-visible, .co-field__area:focus-visible { border-color: var(--co-gold); box-shadow: 0 0 0 4px rgba(234,88,12, .18); }
.co-field__input[aria-invalid="true"], .co-field__area[aria-invalid="true"] { border-color: var(--co-danger); background: rgba(180, 35, 24, .04); }

/* Selects reuse .co-field__input wholesale so they cannot drift from the text
   inputs; this only strips the native control and draws the chevron. The arrow
   is an inline data-URI — the checkout CSP blocks external image hosts. */
.co-field__select {
    -webkit-appearance: none; -moz-appearance: none; appearance: none;
    padding-right: 38px;
    cursor: pointer;
    background-image: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8' fill='none'%3E%3Cpath d='M1 1.5 6 6.5l5-5' stroke='%236b7280' stroke-width='1.7' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 14px center;
}
.co-field__select::-ms-expand { display: none; }
/* A select renders its options in the OS palette, so the dark-mode fix has to
   land on the option elements too or the list is white-on-white. */
.dark .co-field__select option { background: var(--co-field); color: var(--co-text); }

/* ── Searchable select (combobox) ──────────────────────────────
   The US state list is 50+ entries and a few countries are worse, so the
   native dropdown opens a wall the buyer has to scroll or hunt through. This
   layers a type-to-filter combobox over the real <select>, which stays in the
   DOM as the submitted control — the server validation, the country → state
   rebuild and the no-JS fallback all keep working against it untouched.

   Built by JS, never by Blade: with scripting off the native select is simply
   left visible and the buyer gets the ordinary dropdown. */
.co-combo { position: relative; }

/* Reuses .co-field__input wholesale, same as .co-field__select, so the two
   can never drift apart visually. Only the caret is drawn here. */
.co-combo__input {
    padding-right: 38px;
    cursor: pointer;
    text-overflow: ellipsis;
}
.co-combo__input:not(:placeholder-shown) { cursor: text; }
.co-combo.is-open .co-combo__input { padding-left: 40px; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%239CA3AF' stroke-width='2.2' stroke-linecap='round'%3E%3Ccircle cx='11' cy='11' r='7'/%3E%3Cpath d='m20 20-3.5-3.5'/%3E%3C/svg%3E") no-repeat 14px center; }
.co-combo.is-open .co-combo__input::placeholder { color: #6B7280; }
.co-combo__caret {
    position: absolute; top: 0; right: 14px; height: 50px;
    display: grid; place-items: center;
    color: var(--co-muted); pointer-events: none;
    transition: transform .2s ease;
}
/* An author `display` beats the UA stylesheet's [hidden] rule, so the short-list
   fallback (which hands the field back to the native select) has to say so. */
.co-combo__caret[hidden] { display: none; }
.co-combo.is-open .co-combo__caret { transform: rotate(180deg); }

/* The real control: kept focusable so the form's own
   `firstInvalid.focus()` still lands on this field, and positioned over the
   combo so `scrollIntoView` brings the right row into view. */
.co-combo__native {
    position: absolute; inset: 0 0 auto 0; height: 50px;
    opacity: 0; pointer-events: none;
    /* Never the paint target — the combo input mirrors the invalid state. */
    border: 0; background: none;
}

.co-combo__panel {
    position: absolute; z-index: 60;
    top: calc(100% + 6px); left: 0; right: 0;
    background: var(--co-surface);
    border: 1px solid var(--co-border);
    border-radius: 12px;
    box-shadow: 0 12px 32px -8px rgba(31, 26, 21, .22);
    overflow: hidden;
}
.dark .co-combo__panel { background: #14100c; border-color: rgba(251, 146, 60, .28); }
.co-combo__panel[hidden] { display: none; }

.co-combo__list {
    list-style: none; margin: 0; padding: 5px;
    max-height: 264px;                       /* ~7 rows, then it scrolls */
    overflow-y: auto; overscroll-behavior: contain;
}
.co-combo__opt {
    display: flex; align-items: center; justify-content: space-between; gap: 10px;
    min-height: 42px; padding: 9px 11px;
    font-size: 15px; color: var(--co-text);
    border-radius: 8px; cursor: pointer;
}
.co-combo__opt mark {
    background: rgba(234,88,12, .28); color: inherit;
    border-radius: 3px; padding: 0 1px; font-weight: 700;
}
/* .is-active is the keyboard cursor; aria-selected is the committed value.
   They are different things and a buyer arrowing through the list needs to
   see both at once. */
.co-combo__opt.is-active { background: rgba(234,88,12, .16); }
.co-combo__opt[aria-selected="true"] { color: var(--co-gold-ink); font-weight: 600; }
.co-combo__opt[aria-selected="true"]::after {
    content: ''; flex: none; width: 15px; height: 15px;
    background: currentColor;
    -webkit-mask: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6 9 17l-5-5'/%3E%3C/svg%3E") center/contain no-repeat;
    mask: url("data:image/svg+xml;charset=UTF-8,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='3' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M20 6 9 17l-5-5'/%3E%3C/svg%3E") center/contain no-repeat;
}
.co-combo__empty { padding: 14px 12px; font-size: 14px; color: var(--co-muted); text-align: center; }

@media (prefers-reduced-motion: reduce) { .co-combo__caret { transition: none; } }

.co-field__error {
    display: none; align-items: center; gap: 5px;
    font-size: 12.5px; font-weight: 500; color: var(--co-danger); margin-top: 6px;
}
.co-field__error.is-visible { display: flex; }
.co-field__error svg { flex: none; }

/* ── Summary (sticky) ──────────────────────────────────────── */
@media (min-width: 1025px) { .co-summary { position: sticky; top: 24px; } }

.co-group { list-style: none; font-size: 12.5px; font-weight: 700; letter-spacing: .02em; color: var(--co-gold-ink); padding: 10px 0 4px; border-bottom: 1px solid var(--co-border); margin-top: 6px; }
.co-sum__items { list-style: none; margin: 0 0 4px; padding: 0; display: grid; gap: 12px; }
.co-sum__item  { display: flex; align-items: center; gap: 12px; }

.co-sum__figure { position: relative; flex: none; }
.co-sum__thumb {
    width: 54px; height: 54px;
    border-radius: 11px; object-fit: cover;
    border: 1px solid var(--co-border);
    background: rgba(234,88,12, .12);
}
.co-sum__qty {
    position: absolute; top: -7px; right: -7px;
    min-width: 21px; height: 21px; padding: 0 5px;
    display: grid; place-items: center;
    border-radius: 100px;
    background: var(--co-gold); color: #0F172A;
    font-size: 11px; font-weight: 700;
    font-variant-numeric: tabular-nums;
    border: 2px solid var(--co-surface);
}
.co-sum__name { display: block; font-size: 14px; font-weight: 600; color: var(--co-text); margin: 0 0 3px; }
.co-sum__variant { display: block; font-size: 12px; color: var(--co-muted); margin: 0; }
.co-sum__line { margin-left: auto; font-size: 14.5px; font-weight: 700; white-space: nowrap; font-variant-numeric: tabular-nums; }

.co-sum__rule { height: 1px; background: var(--co-border); margin: 18px 0; }

.co-sum__row {
    display: flex; align-items: center; justify-content: space-between;
    font-size: 14px; color: var(--co-muted); margin-bottom: 9px;
}
.co-sum__row span:last-child { color: var(--co-text); font-weight: 600; font-variant-numeric: tabular-nums; }

.co-sum__total {
    display: flex; align-items: baseline; justify-content: space-between;
    font-size: 15px; font-weight: 700; color: var(--co-text);
}
.co-sum__total b { font-size: 24px; font-variant-numeric: tabular-nums; }

/* ── Radio / choice cards ──────────────────────────────────── */
.co-choice {
    display: flex; align-items: center; gap: 11px;
    padding: 13px 14px;
    border: 1px solid var(--co-border);
    border-radius: 12px;
    background: var(--co-field);
    cursor: pointer;
    transition: border-color .2s ease, background .2s ease;
}
.co-choice + .co-choice { margin-top: 9px; }
.co-choice:hover { border-color: rgba(234,88,12, .55); }
.co-choice__input { position: absolute; opacity: 0; width: 0; height: 0; }
.co-choice__mark {
    display: grid; place-items: center;
    width: 19px; height: 19px; flex: none;
    border: 1.5px solid var(--co-border);
    border-radius: 50%;
    transition: border-color .2s ease;
}
.co-choice__mark::after {
    content: ''; width: 9px; height: 9px; border-radius: 50%;
    background: var(--co-gold);
    transform: scale(0);
    transition: transform .18s cubic-bezier(.34, 1.56, .64, 1);
}
.co-choice__input:checked + .co-choice__mark { border-color: var(--co-gold); }
.co-choice__input:checked + .co-choice__mark::after { transform: scale(1); }
.co-choice__input:focus-visible + .co-choice__mark { outline: 2px solid var(--co-gold); outline-offset: 2px; }
/* Selected card: border + tint + filled dot — not colour alone */
.co-choice:has(.co-choice__input:checked) { border-color: var(--co-gold); background: rgba(234,88,12, .09); }

.co-choice__label { font-size: 14px; font-weight: 600; color: var(--co-text); }
.co-choice__note  { display: block; font-size: 12.5px; font-weight: 400; color: var(--co-muted); margin-top: 3px; }
.co-choice__price { margin-left: auto; font-size: 14px; font-weight: 700; color: var(--co-text); font-variant-numeric: tabular-nums; }

/* ── Terms checkbox ────────────────────────────────────────── */
.co-check { display: flex; align-items: flex-start; gap: 10px; cursor: pointer; }
.co-check__input { position: absolute; opacity: 0; width: 0; height: 0; }
.co-check__box {
    display: grid; place-items: center;
    width: 20px; height: 20px; flex: none; margin-top: 1px;
    border: 1.5px solid var(--co-border);
    border-radius: 6px;
    background: var(--co-field);
    transition: background .2s ease, border-color .2s ease;
}
.co-check__box svg { opacity: 0; transform: scale(.6); transition: opacity .18s ease, transform .18s cubic-bezier(.34, 1.56, .64, 1); color: #0F172A; }
.co-check__input:checked + .co-check__box { background: var(--co-gold); border-color: var(--co-gold); }
.co-check__input:checked + .co-check__box svg { opacity: 1; transform: scale(1); }
.co-check__input:focus-visible + .co-check__box { outline: 2px solid var(--co-gold); outline-offset: 2px; }
.co-check__input[aria-invalid="true"] + .co-check__box { border-color: var(--co-danger); }
.co-check__text { font-size: 13.5px; color: var(--co-muted); line-height: 1.5; }
.co-check__text a { color: var(--co-gold-ink); font-weight: 600; text-decoration: none; }
.co-check__text a:hover { text-decoration: underline; text-underline-offset: 3px; }

/* ── Order bump ────────────────────────────────────────────────
   Gold-tinted so it reads as an offer rather than another required field, but
   deliberately quieter than .co-submit — it must never compete with the button
   that completes the order. Reuses .co-check__input / .co-check__box for the
   tick so the control is identical to the terms checkbox. */
.co-bump { border-color: rgba(234,88,12, .45); background: rgba(234,88,12, .05); }
.co-bump__row {
    display: flex; align-items: center; gap: 12px;
    cursor: pointer;
    padding: 12px;
    border: 1px solid var(--co-border);
    border-radius: 12px;
    background: var(--co-surface);
    transition: border-color .2s ease, box-shadow .2s ease;
}
.co-bump__row:hover { border-color: rgba(234,88,12, .55); }
.co-bump__row:focus-within { border-color: var(--co-gold); box-shadow: 0 0 0 4px rgba(234,88,12, .18); }
.co-bump__img { width: 52px; height: 52px; flex: none; border-radius: 9px; object-fit: cover; }
.co-bump__body { display: flex; flex-direction: column; gap: 2px; min-width: 0; }
.co-bump__name { font-size: 14px; font-weight: 600; color: var(--co-text); }
.co-bump__price { font-size: 13.5px; font-weight: 700; color: var(--co-gold-ink); }

/* ── Actions ───────────────────────────────────────────────── */
.co-submit {
    position: relative;
    width: 100%;
    min-height: 52px;
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    margin-top: 16px;
    font-size: 15px; font-weight: 700;
    color: #ffffff;
    background: linear-gradient(135deg, #FB923C 0%, #EA580C 55%, #C2410C 100%);
    border: 0; border-radius: 999px;
    cursor: pointer;
    box-shadow: 0 6px 20px -6px rgba(234,88,12, .55);
    transition: transform .18s cubic-bezier(.34, 1.56, .64, 1), box-shadow .2s ease, opacity .2s ease;
}
.co-submit:hover  { transform: translateY(-2px); box-shadow: 0 12px 28px -8px rgba(234,88,12, .7); }
.co-submit:active { transform: translateY(0) scale(.99); }
.co-submit:focus-visible { outline: 2px solid var(--co-gold-ink); outline-offset: 3px; }
.co-submit[disabled], .co-submit[aria-busy="true"] { opacity: .7; cursor: not-allowed; transform: none; box-shadow: none; }
.co-submit__spinner { display: none; animation: co-spin .7s linear infinite; }
.co-submit[aria-busy="true"] .co-submit__spinner { display: block; }
@keyframes co-spin { to { transform: rotate(360deg); } }

.co-back {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    width: 100%; min-height: 44px; margin-top: 10px;
    font-size: 13.5px; font-weight: 600;
    color: var(--co-muted); text-decoration: none;
    border-radius: 10px;
    transition: color .2s ease;
}
.co-back:hover { color: var(--co-gold-ink); }
.co-back:focus-visible { outline: 2px solid var(--co-gold); outline-offset: 2px; }

.co-secure {
    display: flex; align-items: center; justify-content: center; gap: 7px;
    font-size: 12.5px; color: var(--co-muted);
    margin-top: 14px;
}
.co-secure svg { color: var(--co-success); flex: none; }

.co-cards { display: flex; align-items: center; justify-content: center; gap: 8px; margin-top: 12px; flex-wrap: wrap; }
.co-cards img { height: 22px; width: auto; opacity: .75; }

/* ── Stripe payment element ────────────────────────────────── */
.co-stripe {
    padding: 16px;
    border: 1px solid var(--co-border);
    border-radius: 14px;
    background: var(--co-field);
    min-height: 220px;              /* reserve space so mounting doesn't shift layout */
}
.co-stripe__skeleton { display: grid; gap: 12px; }
.co-stripe__bar {
    height: 46px; border-radius: 10px;
    background: linear-gradient(90deg, rgba(234,88,12,.10) 25%, rgba(234,88,12,.20) 37%, rgba(234,88,12,.10) 63%);
    background-size: 400% 100%;
    animation: co-shimmer 1.4s ease infinite;
}
.co-stripe__bar:nth-child(2) { width: 70%; }
.co-stripe__bar:nth-child(3) { width: 45%; }
@keyframes co-shimmer { 0% { background-position: 100% 50%; } 100% { background-position: 0 50%; } }

.co-review { display: grid; gap: 10px; }
.co-review__row { display: flex; align-items: flex-start; gap: 10px; font-size: 13.5px; color: var(--co-muted); line-height: 1.5; }
.co-review__row svg { color: var(--co-gold); flex: none; margin-top: 2px; }
.co-review__row strong { display: block; color: var(--co-text); font-weight: 600; margin-bottom: 2px; }

/* ── Cart line items ───────────────────────────────────────── */
.co-lines { list-style: none; margin: 0; padding: 0; }
.co-line {
    display: grid;
    grid-template-columns: 76px 1fr;
    gap: 14px;
    padding: 16px 0;
    align-items: center;
}
.co-line + .co-line { border-top: 1px solid var(--co-border); }
@media (min-width: 720px) {
    .co-line { grid-template-columns: 76px 1fr auto auto auto; gap: 16px; }
}

.co-line__thumb {
    width: 76px; height: 76px;
    border-radius: 12px; object-fit: cover;
    border: 1px solid var(--co-border);
    background: rgba(234,88,12, .12);
}
.co-line__name {
    font-size: 15px; font-weight: 600; margin: 0 0 4px;
    color: var(--co-text);
}
.co-line__name a { color: inherit; text-decoration: none; }
.co-line__name a:hover { color: var(--co-gold-ink); }
.co-line__variant { font-size: 12.5px; color: var(--co-muted); margin: 0 0 4px; }
.co-line__unit { font-size: 13px; color: var(--co-muted); margin: 0; font-variant-numeric: tabular-nums; }

.co-line__total {
    font-size: 15.5px; font-weight: 700; color: var(--co-text);
    font-variant-numeric: tabular-nums; white-space: nowrap;
    min-width: 84px; text-align: right;
}

/* Quantity stepper — 44px targets, no layout shift on press */
.co-qty { display: inline-flex; align-items: center; gap: 2px; }
.co-qty__btn {
    display: grid; place-items: center;
    width: 40px; height: 44px;
    border: 1px solid var(--co-border);
    background: var(--co-field);
    color: var(--co-text);
    cursor: pointer;
    transition: background .2s ease, border-color .2s ease, color .2s ease;
}
.co-qty__btn:first-child { border-radius: 999px 0 0 999px; }
.co-qty__btn:last-child  { border-radius: 0 999px 999px 0; }
.co-qty__btn:hover:not([disabled]) { background: rgba(234,88,12, .12); border-color: var(--co-gold); color: var(--co-gold-ink); }
.co-qty__btn:focus-visible { outline: 2px solid var(--co-gold); outline-offset: -2px; z-index: 1; }
.co-qty__btn[disabled] { opacity: .45; cursor: not-allowed; }

.co-qty__input {
    width: 48px; height: 44px;
    border: 1px solid var(--co-border);
    border-left: 0; border-right: 0;
    background: var(--co-field);
    color: var(--co-text);
    text-align: center;
    font-size: 15px; font-weight: 600;
    font-variant-numeric: tabular-nums;
    outline: none;
    -moz-appearance: textfield;
}
.co-qty__input::-webkit-outer-spin-button,
.co-qty__input::-webkit-inner-spin-button { -webkit-appearance: none; margin: 0; }
.co-qty__input:focus-visible { border-color: var(--co-gold); box-shadow: 0 0 0 3px rgba(234,88,12, .16); z-index: 1; position: relative; }

.co-line__remove {
    display: grid; place-items: center;
    width: 44px; height: 44px;
    border: 0; border-radius: 10px;
    background: transparent;
    color: var(--co-muted);
    cursor: pointer;
    transition: background .2s ease, color .2s ease;
}
.co-line__remove:hover { background: rgba(180, 35, 24, .1); color: var(--co-danger); }
.co-line__remove:focus-visible { outline: 2px solid var(--co-danger); outline-offset: 2px; }

.co-note {
    display: flex; align-items: center; gap: 8px;
    font-size: 12.5px; color: var(--co-muted);
    margin-top: 4px;
}
.co-note svg { color: var(--co-gold); flex: none; }

/* ── Empty state ───────────────────────────────────────────── */
.co-empty { text-align: center; padding: 44px 20px; }
.co-empty__icon {
    display: grid; place-items: center;
    width: 62px; height: 62px; margin: 0 auto 16px;
    border-radius: 50%;
    background: rgba(234,88,12, .12);
    color: var(--co-gold);
}
.co-empty__title { font-size: 18px; font-weight: 700; margin: 0 0 6px; color: var(--co-text); }
.co-empty__text  { font-size: 14px; color: var(--co-muted); margin: 0 0 20px; }
.co-empty .co-submit { max-width: 240px; margin-left: auto; margin-right: auto; }

/* ── Sign-in modal ─────────────────────────────────────────── */
.co-modal { position: fixed; inset: 0; z-index: 9999; display: grid; place-items: center; padding: 20px; }
.co-modal[hidden] { display: none; }
.co-modal__scrim {
    position: absolute; inset: 0;
    background: rgba(15, 23, 42, .62);          /* strong enough to isolate the dialog */
    -webkit-backdrop-filter: blur(3px);
    backdrop-filter: blur(3px);
}
.co-modal__box {
    position: relative;
    width: 100%; max-width: 26rem;
    background: var(--co-surface);
    border: 1px solid var(--co-border);
    border-radius: 20px;
    padding: 30px 26px 26px;
    text-align: center;
    box-shadow: 0 30px 70px -20px rgba(15, 23, 42, .5);
    animation: co-pop .25s cubic-bezier(.22, 1, .36, 1) both;
}
@keyframes co-pop { from { opacity: 0; transform: scale(.95) translateY(8px); } to { opacity: 1; transform: none; } }

.co-modal__close {
    position: absolute; top: 10px; right: 10px;
    display: grid; place-items: center;
    width: 44px; height: 44px;
    border: 0; border-radius: 10px;
    background: transparent; color: var(--co-muted);
    cursor: pointer;
    transition: background .2s ease, color .2s ease;
}
.co-modal__close:hover { background: rgba(234,88,12, .12); color: var(--co-text); }
.co-modal__close:focus-visible { outline: 2px solid var(--co-gold); outline-offset: 2px; }

.co-modal__icon {
    display: grid; place-items: center;
    width: 56px; height: 56px; margin: 0 auto 14px;
    border-radius: 50%;
    background: rgba(234,88,12, .14);
    color: var(--co-gold-ink);
}
.co-modal__title { font-size: 19px; font-weight: 700; margin: 0 0 6px; color: var(--co-text); }
.co-modal__text  { font-size: 14px; color: var(--co-muted); margin: 0 0 20px; }
.co-modal__actions { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.co-modal__actions .co-submit { margin-top: 0; }

.co-ghost {
    display: inline-flex; align-items: center; justify-content: center;
    min-height: 52px; padding: 0 18px;
    font-size: 15px; font-weight: 700;
    color: var(--co-text);
    background: transparent;
    border: 1px solid var(--co-border);
    border-radius: 999px;
    text-decoration: none;
    transition: background .2s ease, border-color .2s ease;
}
.co-ghost:hover { background: rgba(234,88,12, .08); border-color: var(--co-gold); }
.co-ghost:focus-visible { outline: 2px solid var(--co-gold); outline-offset: 2px; }

/* ── Banners ───────────────────────────────────────────────── */
.co-alert {
    display: flex; align-items: flex-start; gap: 10px;
    padding: 12px 15px; margin-bottom: 20px;
    border-radius: 12px; font-size: 14px;
    color: var(--co-danger);
    background: rgba(180, 35, 24, .07);
    border: 1px solid rgba(180, 35, 24, .25);
}
.dark .co-alert { background: rgba(255, 156, 148, .08); border-color: rgba(255, 156, 148, .28); }
.co-alert svg { flex: none; margin-top: 1px; }
.co-alert.is-hidden { display: none; }

.co-sr { position: absolute; width: 1px; height: 1px; padding: 0; margin: -1px; overflow: hidden; clip: rect(0, 0, 0, 0); white-space: nowrap; border: 0; }

@media (prefers-reduced-motion: reduce) {
    .co *, .co *::before, .co *::after { transition-duration: .01ms !important; animation: none !important; }
}

/* ── Marketplace design: plain white page, 1320px frame, bordered cards ── */
.co { background: #fff; padding: 24px 0 80px; }
.co__wrap { max-width: 1320px; padding: 0 clamp(12px, 4vw, 40px); }
.co__wrap--narrow { max-width: 900px; }
.co__head { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
.co__title { margin: 0; font-size: clamp(26px, 3.4vw, 36px); font-weight: 800; letter-spacing: -.03em; }
.co__secure { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 700; color: #15803D; }
.co-panel { border-color: #E5E7EB; border-radius: 20px; box-shadow: none; }
.co-panel__title { font-size: 16px; font-weight: 800; }
.co-field__input, .co-field__area { border-color: #D1D5DB; }
</style>
@endpush
@endonce

<div class="co">
    <div class="co__wrap {{ $step === 'payment' ? 'co__wrap--narrow' : '' }}">

        <div class="co__head">
            <h1 class="co__title">{{ $title }}</h1>
            <span class="co__secure"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>Secure checkout</span>
        </div>

        {{ $slot }}

    </div>
</div>
