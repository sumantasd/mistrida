@php
    $navItems = [
        [
            'label' => 'Dashboard',
            'url' => route('admin.dashboard'),
            'active' => request()->routeIs('admin.dashboard'),
            'icon' => 'M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z',
        ],
        [
            'label' => 'Bookings',
            'url' => route('admin.bookings.index'),
            'active' => request()->routeIs('admin.bookings.*'),
            'icon' => 'M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 012.25-2.25h13.5A2.25 2.25 0 0121 7.5v11.25m-18 0A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75m-18 0v-7.5A2.25 2.25 0 015.25 9h13.5A2.25 2.25 0 0121 11.25v7.5',
        ],
        [
            'label' => 'Payments',
            'url' => route('admin.finance.payments.index'),
            'active' => request()->routeIs('admin.finance.*'),
            'icon' => 'M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-3.75 3h15a2.25 2.25 0 002.25-2.25V6.75A2.25 2.25 0 0019.5 4.5h-15a2.25 2.25 0 00-2.25 2.25v10.5A2.25 2.25 0 004.5 19.5z',
        ],
        [
            'label' => 'Alerts',
            'url' => route('admin.notifications.index'),
            'active' => request()->routeIs('admin.notifications.*'),
            'icon' => 'M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0',
        ],
    ];
@endphp

<nav id="admin-mobile-bottom-nav"
     aria-label="Mobile Admin Bottom Navigation"
     class="lg:hidden fixed bottom-0 inset-x-0 z-30 bg-white/95 backdrop-blur border-t border-slate-200 shadow-[0_-4px_20px_-6px_rgba(6,29,54,0.12)] pb-[env(safe-area-inset-bottom)]">
    <div class="grid grid-cols-5 items-stretch px-1 py-1.5">
        @foreach ($navItems as $item)
            <a href="{{ $item['url'] }}"
               class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1.5 px-1 min-h-[52px] transition-colors {{ $item['active'] ? 'bg-[#FFF4E8] text-[#FF7900]' : 'text-[#092D55] hover:bg-slate-50 active:bg-slate-100' }}">
                <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="{{ $item['active'] ? '2.2' : '1.8' }}" stroke="currentColor" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}" />
                </svg>
                <span class="text-[10px] leading-tight truncate max-w-full {{ $item['active'] ? 'font-extrabold' : 'font-semibold' }}">
                    {{ $item['label'] }}
                </span>
            </a>
        @endforeach

        <button type="button"
                onclick="window.toggleAdminSidebar(true)"
                aria-label="Open Admin Menu"
                class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1.5 px-1 min-h-[52px] text-[#092D55] hover:bg-slate-50 active:bg-slate-100 transition-colors cursor-pointer">
            <svg class="h-5 w-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6A2.25 2.25 0 016 3.75h2.25A2.25 2.25 0 0110.5 6v2.25a2.25 2.25 0 01-2.25 2.25H6a2.25 2.25 0 01-2.25-2.25V6zM3.75 15.75A2.25 2.25 0 016 13.5h2.25a2.25 2.25 0 012.25 2.25V18a2.25 2.25 0 01-2.25 2.25H6A2.25 2.25 0 013.75 18v-2.25zM13.5 6a2.25 2.25 0 012.25-2.25H18A2.25 2.25 0 0120.25 6v2.25A2.25 2.25 0 0118 10.5h-2.25a2.25 2.25 0 01-2.25-2.25V6zM13.5 15.75a2.25 2.25 0 012.25-2.25H18a2.25 2.25 0 012.25 2.25V18A2.25 2.25 0 0118 20.25h-2.25A2.25 2.25 0 0113.5 18v-2.25z" />
            </svg>
            <span class="text-[10px] font-semibold leading-tight">Menu</span>
        </button>
    </div>
</nav>
