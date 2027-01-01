<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Mistri Da Partner Portal')</title>
    <link rel="icon" type="image/png" href="{{ asset('images/mistri-da-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="min-h-screen flex flex-col bg-[#F5F8FC] text-[#082B46] antialiased selection:bg-[#FF6B00]/20 selection:text-[#082B46]" style="font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;">
    {{-- Dedicated Partner Header (Exclusive to Partner Portal) --}}
    <header class="sticky top-0 z-40 bg-white md:border-b md:border-slate-200/80 md:shadow-xs">
        {{-- Desktop White Header (>= md): Logo on left, Login/Register on right --}}
        <div class="hidden md:flex max-w-7xl mx-auto px-6 lg:px-8 h-18 items-center justify-between gap-4">
            <a href="{{ route('partner.landing') }}" class="flex items-center gap-3 shrink-0">
                <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-10 w-auto object-contain" />
                <span class="rounded-md bg-[#FF6B00] px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider text-white">Partner Portal</span>
            </a>

            <div class="flex items-center gap-3 shrink-0">
                @if (auth()->check() && auth()->user()->hasRole('mistri'))
                    <a href="{{ route('partner.dashboard') }}"
                       class="rounded-xl bg-[#082B46] hover:bg-[#061F35] px-4 py-2 text-xs font-extrabold text-white shadow-xs transition">
                        Partner Dashboard
                    </a>
                @else
                    <a href="{{ route('partner.login') }}"
                       class="rounded-xl border border-slate-300 hover:border-[#082B46] px-4 py-2 text-xs font-bold text-[#082B46] transition">
                        Partner Login
                    </a>
                    <a href="{{ route('partner.register') }}"
                       class="rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2 text-xs font-extrabold text-white shadow-xs transition">
                        Register as a Partner
                    </a>
                @endif
            </div>
        </div>

        {{-- Compact Dark Navy Mobile Header (< md) --}}
        <div class="md:hidden bg-[#082B46] text-white">
            <div class="px-3 h-15 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <button
                        type="button"
                        id="partner-guest-drawer-open"
                        aria-label="Open Partner Menu"
                        aria-expanded="false"
                        aria-controls="partner-guest-left-drawer"
                        class="w-11 h-11 min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl bg-white/10 text-white hover:bg-white/20 focus:outline-none focus:ring-2 focus:ring-[#FF6B00] shrink-0 cursor-pointer"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <a href="{{ route('partner.landing') }}" class="rounded-lg bg-white px-2 py-1 shrink-0">
                        <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-6 w-auto object-contain" />
                    </a>
                    <span class="rounded bg-[#FF6B00] px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-white shrink-0">Partner</span>
                </div>

                @php
                    $partnerSupportEmailHref = app(\App\Services\BusinessContactService::class)->get()['email_href'];
                @endphp
                <div class="flex items-center gap-1.5 shrink-0">
                    <a href="{{ $partnerSupportEmailHref }}" class="w-11 h-11 min-w-[44px] min-h-[44px] inline-flex items-center justify-center rounded-xl bg-white/10 text-white hover:bg-white/20" aria-label="Partner Help">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 11-18 0 9 9 0 0118 0zm-9 5.25h.008v.008H12v-.008z"/></svg>
                    </a>
                    @if (! request()->routeIs('partner.register'))
                        <a href="{{ route('partner.register') }}" class="rounded-lg bg-[#FF6B00] px-3 py-2 text-[11px] font-extrabold text-white">
                            Register
                        </a>
                    @endif
                </div>
            </div>
        </div>
    </header>

    {{-- Left Slide-In Guest Drawer & Overlay (< md) --}}
    <div id="partner-guest-drawer-overlay" class="md:hidden fixed inset-0 z-50 bg-[#061F35]/60 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-300" aria-hidden="true"></div>
    <aside id="partner-guest-left-drawer" role="dialog" aria-modal="true" aria-label="Partner Guest Navigation" class="md:hidden fixed top-0 left-0 z-50 h-dvh w-[84%] max-w-[340px] bg-white shadow-2xl rounded-r-3xl flex flex-col transform -translate-x-full transition-transform duration-300 ease-out overflow-hidden">
        <div class="px-4 py-3.5 border-b border-slate-100 flex items-center justify-between gap-2 bg-white">
            <div class="flex items-center gap-2 min-w-0">
                <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-8 w-auto object-contain" />
                <span class="rounded-md bg-[#FF6B00] px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-white">Partner</span>
            </div>
            <button type="button" id="partner-guest-drawer-close" aria-label="Close Partner Menu" class="w-10 h-10 inline-flex items-center justify-center rounded-xl bg-slate-100 hover:bg-slate-200 text-[#082B46] cursor-pointer">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <div class="flex-1 overflow-y-auto px-3 py-3 space-y-3">
            {{-- Technician Promotional Banner --}}
            <div class="rounded-2xl overflow-hidden relative h-32 shadow-xs">
                <img src="{{ asset('images/website/hero-technician.jpg') }}" alt="Mistri Da Service Partner" class="w-full h-full object-cover object-[75%_20%]" />
                <div class="absolute inset-0 bg-gradient-to-r from-[#061F35]/95 via-[#082B46]/78 to-[#082B46]/20"></div>
                <div class="absolute inset-0 p-3.5 flex flex-col justify-center max-w-[75%]">
                    <span class="inline-block w-fit rounded bg-[#FF6B00] px-2 py-0.5 text-[8px] font-extrabold uppercase tracking-wider text-white">Mistri Da Partner</span>
                    <p class="text-sm font-extrabold text-white leading-snug mt-1.5">Welcome to Mistri Da Partner</p>
                    <p class="text-[11px] text-white/80 mt-0.5">Grow your home service business with us.</p>
                </div>
            </div>

            {{-- Guest Menu Items --}}
            <nav class="space-y-1">
                @foreach ([
                    ['label' => 'Partner Home', 'href' => route('partner.landing'), 'active' => request()->routeIs('partner.landing'), 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
                    ['label' => 'Partner Login', 'href' => route('partner.login'), 'active' => request()->routeIs('partner.login'), 'icon' => 'M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1'],
                    ['label' => 'Register as a Partner', 'href' => route('partner.register'), 'active' => request()->routeIs('partner.register'), 'icon' => 'M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z'],
                    ['label' => 'Partner Support', 'href' => $partnerSupportEmailHref, 'active' => false, 'icon' => 'M18.364 5.636a9 9 0 11-12.728 0M12 9v4m0 4h.01'],
                ] as $gItem)
                    <a href="{{ $gItem['href'] }}"
                       class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold transition {{ $gItem['active'] ? 'bg-[#FFF1E6] text-[#FF6B00]' : 'text-[#082B46] hover:bg-[#F5F8FC]' }}">
                        <span class="flex items-center gap-3 min-w-0">
                            <svg class="w-4 h-4 shrink-0 {{ $gItem['active'] ? 'text-[#FF6B00]' : 'text-[#082B46]/70' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $gItem['icon'] }}"/>
                            </svg>
                            <span class="truncate">{{ $gItem['label'] }}</span>
                        </span>
                        <svg class="w-4 h-4 shrink-0 {{ $gItem['active'] ? 'text-[#FF6B00]' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                        </svg>
                    </a>
                @endforeach
            </nav>

            {{-- Lower 3-Column Benefit Strip --}}
            <div class="rounded-2xl bg-[#FFF8F1] border border-[#FFE4CC] p-3 grid grid-cols-3 divide-x divide-[#FFE4CC] text-center">
                <div class="px-1.5 space-y-1">
                    <svg class="w-5 h-5 mx-auto text-[#FF6B00]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <rect x="3" y="4" width="18" height="18" rx="2"/><path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                    </svg>
                    <p class="text-[10px] font-extrabold text-[#082B46] leading-tight">More Bookings</p>
                </div>
                <div class="px-1.5 space-y-1">
                    <svg class="w-5 h-5 mx-auto text-[#FF6B00]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                    </svg>
                    <p class="text-[10px] font-extrabold text-[#082B46] leading-tight">Your Own Pricing</p>
                </div>
                <div class="px-1.5 space-y-1">
                    <svg class="w-5 h-5 mx-auto text-[#FF6B00]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    <p class="text-[10px] font-extrabold text-[#082B46] leading-tight">Transparent Payouts</p>
                </div>
            </div>
        </div>

        <div class="p-4 pb-[calc(1rem+env(safe-area-inset-bottom))] border-t border-slate-100 grid grid-cols-2 gap-2.5 bg-white">
            <a href="{{ route('partner.login') }}" class="text-center rounded-xl border border-slate-300 bg-white py-2.5 text-xs font-extrabold text-[#082B46]">Login</a>
            <a href="{{ route('partner.register') }}" class="text-center rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] py-2.5 text-xs font-extrabold text-white">Register</a>
        </div>
    </aside>

    <main class="flex-1 pb-20 md:pb-0">
        @yield('content')
    </main>

    {{-- Minimal Partner Footer --}}
    <footer class="bg-white border-t border-slate-200/80 text-slate-600 pb-20 md:pb-0">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-5 flex flex-col sm:flex-row items-center justify-between gap-2 text-xs">
            <a href="{{ $partnerSupportEmailHref }}" class="inline-flex items-center gap-1.5 font-bold text-[#082B46] hover:text-[#FF6B00] transition">
                <svg class="w-4 h-4 text-[#FF6B00]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M18.364 5.636a9 9 0 11-12.728 0M12 9v4m0 4h.01"/></svg>
                <span>Partner Help Centre</span>
            </a>
            <div class="flex items-center gap-4">
                <a href="{{ url('/privacy-policy') }}" class="hover:text-[#082B46] transition">Privacy</a>
                <span>&middot;</span>
                <a href="{{ url('/terms-and-conditions') }}" class="hover:text-[#082B46] transition">Terms</a>
            </div>
        </div>
        <div class="h-1 bg-gradient-to-r from-[#FF6B00] via-[#ff8533] to-[#FF6B00]"></div>
    </footer>

    {{-- Fixed 5-Item Mobile Bottom Navigation (< md): Home, Jobs, Earnings, Availability, Profile --}}
    <nav aria-label="Partner Bottom Navigation" class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white border-t border-slate-200 shadow-[0_-4px_20px_rgba(10,37,64,0.06)] grid grid-cols-5 px-1 pt-1.5 pb-[calc(0.375rem+env(safe-area-inset-bottom))]">
        @foreach ([
            ['label' => 'Home', 'href' => route('partner.landing'), 'active' => request()->routeIs('partner.landing'), 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ['label' => 'Jobs', 'href' => route('partner.login', ['intended' => route('partner.bookings')]), 'active' => false, 'icon' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
            ['label' => 'Earnings', 'href' => route('partner.login', ['intended' => route('partner.earnings')]), 'active' => false, 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['label' => 'Availability', 'href' => route('partner.login', ['intended' => route('partner.availability')]), 'active' => false, 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
            ['label' => 'Profile', 'href' => route('partner.login'), 'active' => false, 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
        ] as $gbItem)
            <a href="{{ $gbItem['href'] }}"
               class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1 text-[10px] font-bold transition {{ $gbItem['active'] ? 'bg-[#FFF1E6] text-[#FF6B00]' : 'text-[#082B46]' }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $gbItem['icon'] }}"/>
                </svg>
                <span class="truncate max-w-full px-0.5">{{ $gbItem['label'] }}</span>
            </a>
        @endforeach
    </nav>

    <script>
    (() => {
        const openBtn = document.getElementById('partner-guest-drawer-open');
        const closeBtn = document.getElementById('partner-guest-drawer-close');
        const drawer = document.getElementById('partner-guest-left-drawer');
        const overlay = document.getElementById('partner-guest-drawer-overlay');
        if (!openBtn || !drawer || !overlay) return;

        function setOpen(isOpen) {
            drawer.classList.toggle('-translate-x-full', !isOpen);
            drawer.classList.toggle('translate-x-0', isOpen);
            overlay.classList.toggle('opacity-0', !isOpen);
            overlay.classList.toggle('pointer-events-none', !isOpen);
            overlay.classList.toggle('opacity-100', isOpen);
            openBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
            document.body.style.overflow = isOpen ? 'hidden' : '';
        }

        openBtn.addEventListener('click', () => setOpen(true));
        if (closeBtn) closeBtn.addEventListener('click', () => setOpen(false));
        overlay.addEventListener('click', () => setOpen(false));
        drawer.querySelectorAll('a').forEach((link) => {
            link.addEventListener('click', () => setOpen(false));
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && drawer.classList.contains('translate-x-0')) setOpen(false);
        });
    })();
    </script>
    @livewireScripts
</body>
</html>
