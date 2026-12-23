<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Admin Panel – @yield('title', 'PeytonGhalib')</title>
    <link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@mdi/font@7.4.47/css/materialdesignicons.min.css">
    <style>
        [x-cloak] { display: none !important; }
    </style>
    @include('admin.layouts.theme')
</head>
<body class="bg-[#F4F5F7] text-gray-800 font-sans antialiased">

{{-- h-dvh, not h-screen: on phones 100vh is the toolbar-less height, which pushes
     the bottom of the panel under the browser chrome. --}}
<div class="flex h-dvh overflow-hidden">

    <!-- Drawer backdrop (mobile only) -->
    <div id="admin-backdrop" data-sidebar-close
         class="hidden fixed inset-0 z-40 bg-black/50 lg:hidden" aria-hidden="true"></div>

    @php
        // Counts shown as badges. Code reaches the server before migrations run on a zip deploy, so a missing
        // table must not take the whole panel down with it.
        $safe = function (callable $f) { try { return (int) $f(); } catch (\Throwable $e) { return 0; } };
        $nav = [
            'Marketplace' => [
                ['admin.overview', ['admin.overview'], 'view-dashboard-outline', 'Overview', 0, 'orange'],
                ['admin.sellers.index', ['admin.sellers.*'], 'store-check-outline', 'Seller approvals', $safe(fn () => \App\Models\Seller::whereIn('status', ['in_review', 'info_requested'])->count()), 'orange'],
                ['admin.moderation.index', ['admin.moderation.*'], 'shield-check-outline', 'Product moderation', $safe(fn () => \App\Models\Product::whereNotNull('seller_id')->whereIn('moderation_status', ['pending', 'flagged'])->count()), 'orange'],
                ['admin.messages', ['admin.messages*'], 'message-text-outline', 'Messages', $safe(fn () => \App\Models\Message::where('from', 'buyer')->whereNull('read_at')->whereHas('conversation', fn ($c) => $c->whereNull('seller_id'))->count()), 'red'],
                ['admin.disputes.index', ['admin.disputes.*'], 'scale-balance', 'Disputes & refunds', $safe(fn () => \App\Models\Dispute::where('status', 'open')->count()), 'orange'],
                ['admin.finance.index', ['admin.finance.*', 'admin.payouts.*'], 'bank-transfer', 'Finance', 0, 'orange'],
                ['admin.marketing.index', ['admin.marketing.*'], 'bullhorn-outline', 'Banners & coupons', 0, 'orange'],
                ['admin.reports.index', ['admin.reports.*'], 'chart-line', 'Reports', 0, 'orange'],
            ],
            'Store' => [
                ['admin.dashboard', ['admin.dashboard'], 'chart-box-outline', 'Store dashboard', 0, 'orange'],
                ['admin.orders.index', ['admin.orders.*'], 'clipboard-list-outline', 'Orders', $safe(fn () => \App\Models\Order::where('status', 'pending')->count()), 'red'],
                ['admin.products.index', ['admin.products.index', 'admin.products.create', 'admin.products.edit'], 'package-variant-closed', 'Products', 0, 'orange'],
                ['admin.products.import', ['admin.products.import'], 'upload-outline', 'Import CSV', 0, 'orange'],
                ['admin.categories.index', ['admin.categories.*'], 'tag-multiple-outline', 'Categories', 0, 'orange'],
                ['admin.reviews.index', ['admin.reviews.*'], 'star-outline', 'Reviews', 0, 'orange'],
                ['admin.customers.index', ['admin.customers.*', 'admin.campaigns.*'], 'account-multiple-outline', 'Customers', 0, 'orange'],
            ],
            'Growth & content' => [
                ['admin.flash-deal.index', ['admin.flash-deal*'], 'lightning-bolt-outline', 'Flash deal', 0, 'orange'],
                ['admin.welcome-offer.index', ['admin.welcome-offer*'], 'ticket-percent-outline', 'Welcome offer', 0, 'orange'],
                ['admin.bundles.index', ['admin.bundles*'], 'gift-outline', 'Bundles', 0, 'orange'],
                ['admin.sliders.index', ['admin.sliders.*'], 'image-multiple-outline', 'Sliders', 0, 'orange'],
                ['admin.mobile-banners.index', ['admin.mobile-banners.*'], 'cellphone', 'Mobile banners', 0, 'orange'],
                ['admin.email-templates.index', ['admin.email-templates.*'], 'file-document-edit-outline', 'Email templates', 0, 'orange'],
                ['admin.email-logs.index', ['admin.email-logs.*'], 'email-outline', 'Email logs', $safe(fn () => \App\Models\EmailLog::where('status', 'failed')->count()), 'red'],
            ],
            'Settings' => [
                ['admin.site-text.index', ['admin.site-text*'], 'text-box-edit-outline', 'Site text & SEO', 0, 'orange'],
                ['admin.store-settings.index', ['admin.store-settings*'], 'cog-outline', 'Store settings', 0, 'orange'],
                ['admin.audit', ['admin.audit'], 'history', 'Audit log', 0, 'orange'],
            ],
        ];
    @endphp

    <!-- Sidebar: a slide-over under lg, a fixed column from lg up -->
    <aside id="admin-sidebar" aria-label="Admin navigation"
           class="fixed inset-y-0 left-0 z-50 w-72 max-w-[85vw] -translate-x-full transition-transform duration-200 ease-out
                  lg:static lg:z-auto lg:w-64 lg:max-w-none lg:translate-x-0
                  bg-gradient-to-b from-[#0B1220] via-[#0F172A] to-[#0B1220] text-white flex flex-col flex-shrink-0 border-r border-white/5">
        <a href="{{ route('admin.overview') }}" class="flex items-center gap-3 px-5 h-[68px] flex-shrink-0 border-b border-white/5">
            <span class="w-10 h-10 rounded-xl bg-gradient-to-br from-[#F97316] to-[#C2410C] flex items-center justify-center font-extrabold text-sm shadow-lg shadow-orange-900/40">PG</span>
            <span class="leading-none">
                <span class="block text-[15px] font-extrabold tracking-tight">Peyton Ghalib</span>
                <span class="block text-[10px] font-bold tracking-[.18em] text-orange-400 mt-1.5">ADMIN CONSOLE</span>
            </span>
        </a>

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-5 [scrollbar-width:thin] [scrollbar-color:#334155_transparent]">
            @foreach($nav as $group => $items)
                <div>
                    <p class="px-3 mb-1.5 text-[10px] font-bold uppercase tracking-[.16em] text-slate-500">{{ $group }}</p>
                    <div class="space-y-0.5">
                        @foreach($items as [$route, $on, $icon, $label, $count, $tone])
                            @php $active = request()->routeIs(...$on); @endphp
                            <a href="{{ route($route) }}" @if($active) aria-current="page" @endif
                               class="group relative flex items-center gap-3 pl-2 pr-3 py-2 rounded-xl text-[13.5px] transition-colors
                                      {{ $active ? 'bg-white/[.08] text-white font-semibold' : 'text-slate-400 font-medium hover:bg-white/5 hover:text-white' }}">
                                @if($active)<span class="absolute -left-3 top-2 bottom-2 w-1 rounded-r-full bg-[#F97316]"></span>@endif
                                <span class="w-8 h-8 rounded-lg flex items-center justify-center flex-shrink-0 transition-colors
                                             {{ $active ? 'bg-[#EA580C] text-white shadow-md shadow-orange-900/40' : 'bg-white/5 text-slate-400 group-hover:text-white' }}">
                                    <i class="mdi mdi-{{ $icon }} text-[17px] leading-none"></i>
                                </span>
                                <span class="truncate">{{ $label }}</span>
                                @if($count > 0)
                                    <span class="ml-auto min-w-[20px] text-center text-[11px] font-bold px-1.5 py-0.5 rounded-full leading-none
                                                 {{ $tone === 'red' ? 'bg-red-500 text-white' : 'bg-[#EA580C] text-white' }}">{{ $count }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        <div class="p-3 border-t border-white/5 flex-shrink-0">
            <div class="flex items-center gap-3 p-2 rounded-xl bg-white/[.04]">
                <div class="w-9 h-9 rounded-full bg-gradient-to-br from-[#F97316] to-[#C2410C] flex items-center justify-center font-bold text-sm flex-shrink-0">
                    {{ strtoupper(substr(Auth::user()->name, 0, 1)) }}
                </div>
                <div class="min-w-0 flex-1">
                    <p class="text-[13px] text-white font-semibold truncate">{{ Auth::user()->name }}</p>
                    <p class="text-[11px] text-slate-400 truncate">{{ Auth::user()->email }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" title="Log out" aria-label="Log out"
                            class="w-9 h-9 rounded-lg flex items-center justify-center text-slate-400 hover:bg-white/10 hover:text-white transition-colors">
                        <i class="mdi mdi-logout text-lg leading-none"></i>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <!-- Main content -->
    <div class="flex-1 flex flex-col overflow-hidden">

        <!-- Top bar -->
        <header class="bg-white/90 backdrop-blur border-b border-gray-200 px-3 sm:px-8 h-[68px] flex items-center gap-2 sm:gap-3 flex-shrink-0">
            <button type="button" data-sidebar-open aria-controls="admin-sidebar" aria-expanded="false"
                    class="lg:hidden p-2 -ml-1 rounded-lg text-gray-500 hover:bg-gray-100 hover:text-gray-700 transition-colors">
                <i class="mdi mdi-menu text-2xl leading-none"></i>
                <span class="sr-only">Open navigation</span>
            </button>
            <div class="flex-1 min-w-0 leading-tight">
                <h1 class="truncate text-lg sm:text-xl font-extrabold tracking-tight text-gray-900">@yield('page-title', 'Dashboard')</h1>
                <p class="hidden sm:block text-xs text-gray-500">{{ now()->format('l, F j') }}</p>
            </div>
            <a href="{{ url('/') }}" target="_blank"
               class="flex items-center gap-2 h-10 px-4 rounded-full border border-gray-200 bg-white text-sm font-semibold text-gray-700 whitespace-nowrap hover:border-[#EA580C] hover:text-[#EA580C] transition-colors">
                <i class="mdi mdi-open-in-new text-base leading-none"></i>
                <span class="hidden sm:inline">View store</span>
                <span class="sr-only sm:hidden">View store</span>
            </a>
        </header>

        <!-- Flash messages -->
        @if (session('success') || session('error'))
        <div class="px-4 sm:px-6 pt-4">
            @if (session('success'))
                <div class="flex items-start gap-3 p-3 bg-green-50 border border-green-200 rounded-lg text-green-800 text-sm mb-0">
                    <i class="mdi mdi-check-circle text-green-600 mt-0.5"></i>
                    <span class="min-w-0 break-words">{{ session('success') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div class="flex items-start gap-3 p-3 bg-red-50 border border-red-200 rounded-lg text-red-800 text-sm mb-0">
                    <i class="mdi mdi-alert-circle text-red-600 mt-0.5"></i>
                    <span class="min-w-0 break-words">{{ session('error') }}</span>
                </div>
            @endif
        </div>
        @endif

        <!-- Page content -->
        <main class="flex-1 overflow-y-auto px-4 sm:px-8 py-5 sm:py-7">
            @yield('content')
        </main>
    </div>

</div>

<script>
/* Off-canvas admin navigation. Plain JS on purpose — the panel ships no JS
   framework, and the server has no npm to build one. */
(function () {
    var sidebar  = document.getElementById('admin-sidebar');
    var backdrop = document.getElementById('admin-backdrop');
    var opener   = document.querySelector('[data-sidebar-open]');

    if (!sidebar || !backdrop || !opener) return;

    function setOpen(open) {
        // The lg: variants keep the desktop column pinned regardless of this class.
        sidebar.classList.toggle('-translate-x-full', !open);
        backdrop.classList.toggle('hidden', !open);
        opener.setAttribute('aria-expanded', open ? 'true' : 'false');
    }

    opener.addEventListener('click', function () { setOpen(true); });

    document.addEventListener('click', function (e) {
        if (e.target.closest('[data-sidebar-close]')) setOpen(false);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') setOpen(false);
    });

    // Crossing into desktop with the drawer open would otherwise leave the
    // backdrop's state out of step with the now-static sidebar.
    window.matchMedia('(min-width: 1024px)').addEventListener('change', function (e) {
        if (e.matches) setOpen(false);
    });
})();
</script>

@include('admin.layouts.datatables')
@stack('scripts')
</body>
</html>
