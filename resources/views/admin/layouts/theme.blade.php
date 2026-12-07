{{-- One look for every admin page. Plain CSS (not built Tailwind): the live server has no npm.
     Unlayered rules win over Tailwind's layered utilities, so pages need no markup changes. --}}
<style>
    main h2, main h3 { letter-spacing: -.01em; }

    /* Cards: Tailwind pages, then the marketplace pages that style inline */
    main .bg-white.rounded-xl, main .st-panel {
        border-color: #E7E9EE;
        box-shadow: 0 1px 2px rgba(15,23,42,.04), 0 16px 40px rgba(15,23,42,.05);
    }
    main .bg-white.rounded-xl:not(.st-panel) { border-radius: 20px; }
    main [style*="background:#FFFFFF;border:1px solid #E5E7EB"] {
        border-color: #E7E9EE !important;
        box-shadow: 0 1px 2px rgba(15,23,42,.04), 0 16px 40px rgba(15,23,42,.05);
    }
    main a.bg-white.rounded-xl { transition: transform .15s, box-shadow .15s; }
    main a.bg-white.rounded-xl:hover { transform: translateY(-2px); box-shadow: 0 14px 30px rgba(15,23,42,.09); }

    main [style*="background:#FFFFFF;border:1px solid #E5E7EB"]:empty::after { content: "Nothing here yet."; display: block; padding: 48px 20px; text-align: center; font-size: 14px; color: #64748B; }

    /* Tables */
    main thead.bg-gray-50 { background: #F8FAFC; }
    main thead.bg-gray-50 th {
        padding-top: 14px; padding-bottom: 14px;
        font-size: 11px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: #64748B; white-space: nowrap;
    }
    main thead.bg-gray-50 + tbody td { padding-top: 15px; padding-bottom: 15px; }
    main thead.bg-gray-50 + tbody tr { transition: background .15s; }
    main thead.bg-gray-50 + tbody tr:hover { background: #FFFAF5; }

    /* Form fields */
    main :is(input:not([type=checkbox], [type=radio], [type=color], [type=file], [type=range]), select, textarea).border { border-radius: 12px; }
    main :is(input, select, textarea).border:focus { border-color: #EA580C; box-shadow: 0 0 0 3px rgba(234,88,12,.14); }
    main :is(input[type=checkbox], input[type=radio]) { accent-color: #EA580C; }

    /* Buttons and filter pills */
    main :is(a, button).rounded-lg.text-sm { border-radius: 999px; transition: all .15s; }
    main :is(a, button).bg-\[\#EA580C\] { background-image: linear-gradient(135deg, #F97316, #C2410C); box-shadow: 0 8px 18px rgba(234,88,12,.24); }
    main :is(a, button).bg-\[\#EA580C\]:hover { filter: brightness(1.06); }

    /* Marketplace tabs: soft outline, dark when selected */
    main a[style*="border:1.5px solid #111827"] { border: 1px solid #E2E8F0 !important; }
    main a[style*="border:1.5px solid #111827;background:#111827"] {
        background: linear-gradient(135deg, #0F172A, #1E293B) !important; border-color: #0F172A !important; box-shadow: 0 8px 18px rgba(15,23,42,.22);
    }
</style>
