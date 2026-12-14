<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Partner Portal | Mistri Da' }}</title>
    <link rel="icon" type="image/png" href="{{ asset('images/mistri-da-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-[#F8FAFC] text-[#0A2540] antialiased selection:bg-[#FF6B00]/20 selection:text-[#0A2540]" style="font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;">
@php
    $partnerUser = auth()->user();
    $partnerProfile = $partnerUser?->mistriProfile;
    $statusValue = $partnerProfile?->verification_status?->value ?? 'pending';
    $statusLabel = match ($statusValue) {
        'verified' => 'Verified Partner',
        'rejected' => 'Action Required',
        'suspended' => 'Suspended',
        default => 'Pending Review',
    };
    $statusClasses = match ($statusValue) {
        'verified' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'rejected' => 'bg-rose-100 text-rose-800 border-rose-200',
        'suspended' => 'bg-slate-200 text-slate-700 border-slate-300',
        default => 'bg-amber-100 text-amber-800 border-amber-200',
    };

    $navItems = [
        ['label' => 'Dashboard', 'route' => 'partner.dashboard', 'active' => request()->routeIs('partner.dashboard')],
        ['label' => 'Bookings', 'route' => 'partner.bookings', 'active' => request()->routeIs('partner.bookings')],
        ['label' => 'Services & Skills', 'route' => 'partner.services', 'active' => request()->routeIs('partner.services')],
        ['label' => 'Service Pricing', 'route' => 'partner.pricing', 'active' => request()->routeIs('partner.pricing')],
        ['label' => 'Service Areas', 'route' => 'partner.areas', 'active' => request()->routeIs('partner.areas')],
        ['label' => 'Availability & Leave', 'route' => 'partner.availability', 'active' => request()->routeIs('partner.availability')],
        ['label' => 'Earnings', 'route' => 'partner.earnings', 'active' => request()->routeIs('partner.earnings')],
        ['label' => 'Payouts', 'route' => 'partner.payouts', 'active' => request()->routeIs('partner.payouts')],
        ['label' => 'Customer Reviews', 'route' => 'partner.reviews', 'active' => request()->routeIs('partner.reviews')],
        ['label' => 'KYC & Documents', 'route' => 'partner.kyc', 'active' => request()->routeIs('partner.kyc')],
        ['label' => 'Profile', 'route' => 'partner.profile', 'active' => request()->routeIs('partner.profile')],
        ['label' => 'Support', 'route' => 'partner.support', 'active' => request()->routeIs('partner.support')],
    ];
@endphp

<div class="min-h-screen flex flex-col lg:flex-row">
    {{-- Desktop Sidebar --}}
    <aside class="hidden lg:flex lg:w-64 lg:flex-col lg:fixed lg:inset-y-0 bg-[#0A2540] text-white shadow-xl z-30">
        <div class="px-5 py-5 border-b border-white/10 flex items-center justify-between gap-2">
            <a href="{{ route('partner.dashboard') }}" class="flex items-center gap-2.5 min-w-0">
                <img src="{{ asset('images/mistri-da-icon.png') }}" alt="Mistri Da" class="w-9 h-9 rounded-xl bg-white p-1 object-contain shrink-0" />
                <div class="min-w-0">
                    <span class="block text-sm font-extrabold tracking-tight text-white truncate">Mistri Da</span>
                    <span class="block text-[11px] font-semibold text-[#FF6B00] uppercase tracking-wider">Partner Portal</span>
                </div>
            </a>
        </div>

        <div class="px-4 py-4 border-b border-white/10 flex items-center gap-3">
            <img src="{{ $partnerProfile ? $partnerProfile->avatarUrl() : \App\Support\MistriAvatar::url(null) }}" alt="Partner Avatar" class="w-10 h-10 rounded-full bg-white/10 object-cover shrink-0 border border-white/20" />
            <div class="min-w-0 flex-1">
                <p class="text-xs font-bold text-white truncate">{{ $partnerUser?->name ?? 'Partner' }}</p>
                <span class="mt-1 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $statusClasses }}">
                    {{ $statusLabel }}
                </span>
            </div>
        </div>

        <nav class="flex-1 overflow-y-auto px-3 py-4 space-y-1">
            @foreach ($navItems as $item)
                <a
                    href="{{ route($item['route']) }}"
                    class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-semibold transition {{ $item['active'] ? 'bg-[#FF6B00] text-white shadow-sm' : 'text-white/80 hover:bg-white/10 hover:text-white' }}"
                >
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>

        <div class="p-4 border-t border-white/10 space-y-2">
            <a href="{{ route('website.home') }}" class="block w-full text-center px-3 py-2 rounded-xl text-xs font-semibold text-white/80 hover:bg-white/10 hover:text-white transition">
                Public Website &rarr;
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="w-full px-3 py-2 rounded-xl text-xs font-semibold bg-white/10 hover:bg-rose-600 text-white transition cursor-pointer">
                    Logout
                </button>
            </form>
        </div>
    </aside>

    {{-- Mobile Header & Drawer --}}
    <header class="lg:hidden sticky top-0 z-30 bg-[#0A2540] text-white border-b border-white/10">
        <div class="px-3 sm:px-4 h-14 flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
                <button
                    type="button"
                    onclick="document.getElementById('partner-mobile-drawer').classList.toggle('hidden')"
                    class="p-2 rounded-xl bg-white/10 hover:bg-white/20 text-white shrink-0"
                    aria-label="Open Partner Menu"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <a href="{{ route('partner.dashboard') }}" class="flex items-center gap-2 min-w-0">
                    <img src="{{ asset('images/mistri-da-icon.png') }}" alt="Mistri Da" class="w-7 h-7 rounded-lg bg-white p-0.5 object-contain shrink-0" />
                    <span class="text-sm font-extrabold truncate">Partner Portal</span>
                </a>
            </div>
            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border shrink-0 {{ $statusClasses }}">
                {{ $statusLabel }}
            </span>
        </div>

        <div id="partner-mobile-drawer" class="hidden border-t border-white/10 bg-[#0A2540] px-3 py-3 space-y-1 max-h-[75vh] overflow-y-auto">
            @foreach ($navItems as $item)
                <a
                    href="{{ route($item['route']) }}"
                    class="block px-3 py-2 rounded-xl text-xs font-semibold {{ $item['active'] ? 'bg-[#FF6B00] text-white' : 'text-white/85 hover:bg-white/10' }}"
                >
                    {{ $item['label'] }}
                </a>
            @endforeach
            <div class="pt-2 border-t border-white/10 flex items-center gap-2">
                <a href="{{ route('website.home') }}" class="flex-1 text-center px-3 py-2 rounded-xl text-xs font-semibold bg-white/10 text-white">Website</a>
                <form method="POST" action="{{ route('logout') }}" class="flex-1">
                    @csrf
                    <button type="submit" class="w-full px-3 py-2 rounded-xl text-xs font-semibold bg-rose-600 text-white">Logout</button>
                </form>
            </div>
        </div>
    </header>

    {{-- Main Content --}}
    <div class="flex-1 lg:pl-64 min-w-0">
        <main class="max-w-6xl mx-auto px-3 sm:px-6 lg:px-8 py-5 sm:py-8">
            @yield('content')
            {{ $slot ?? '' }}
        </main>
    </div>
</div>

@livewireScripts
</body>
</html>
