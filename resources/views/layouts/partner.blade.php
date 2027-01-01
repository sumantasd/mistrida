<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0C2942">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <title>{{ $title ?? 'Partner Portal | Mistri Da' }}</title>
    <link rel="manifest" href="{{ asset('site.webmanifest') }}">
    <link rel="icon" type="image/png" href="{{ asset('images/mistri-da-icon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-[#F4F7FA] text-[#172B45] antialiased selection:bg-[#F47716]/20 selection:text-[#0C2942]" style="font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;">
@php
    $partnerUser = auth()->user();
    $partnerProfile = $partnerUser?->mistriProfile;
    $appStatus = $partnerProfile?->effectiveApplicationStatus();
    $statusValue = $appStatus?->value ?? ($partnerProfile?->verification_status?->value ?? 'pending_review');
    $statusLabel = match ($statusValue) {
        'approved', 'verified' => 'Approved Partner',
        'rejected' => 'Action Required',
        'suspended' => 'Suspended',
        'draft', 'profile_incomplete' => 'Onboarding Incomplete',
        default => 'Pending Review',
    };
    $statusClasses = match ($statusValue) {
        'approved', 'verified' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
        'rejected' => 'bg-rose-100 text-rose-800 border-rose-200',
        'suspended' => 'bg-slate-200 text-slate-700 border-slate-300',
        default => 'bg-amber-100 text-amber-800 border-amber-200',
    };

    $partnerAvatarUrl = ($partnerUser ? $partnerUser->avatarUrl() : null)
        ?? ($partnerProfile ? $partnerProfile->avatarUrl() : \App\Support\MistriAvatar::url(null));

    $unreadNotificationsCount = $partnerUser ? $partnerUser->unreadNotifications()->count() : 0;

    $navGroups = [
        'Work & Jobs' => array_values(array_filter([
            $appStatus?->isIncomplete()
                ? ['label' => 'Onboarding', 'route' => 'partner.onboarding', 'active' => request()->routeIs('partner.onboarding'), 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4']
                : null,
            ['label' => 'Dashboard', 'route' => 'partner.dashboard', 'active' => request()->routeIs('partner.dashboard'), 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ['label' => 'My Bookings', 'route' => 'partner.bookings', 'active' => request()->routeIs('partner.bookings'), 'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
            ['label' => 'Availability', 'route' => 'partner.availability', 'active' => request()->routeIs('partner.availability'), 'icon' => 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['label' => 'Notifications', 'route' => 'partner.notifications', 'active' => request()->routeIs('partner.notifications'), 'icon' => 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'],
        ])),
        'Finance & Wallet' => [
            ['label' => 'Wallet & Recharge', 'route' => 'partner.wallet', 'active' => request()->routeIs('partner.wallet'), 'icon' => 'M3 10h18M7 15h1m4 0h1m-7 4h12a3 3 0 003-3V8a3 3 0 00-3-3H6a3 3 0 00-3 3v8a3 3 0 003 3z'],
            ['label' => 'Subscription', 'route' => 'partner.subscription', 'active' => request()->routeIs('partner.subscription'), 'icon' => 'M5 3v4M3 5h4M6 17v4m-2-2h4m5-16l2.286 6.857L21 12l-5.714 2.143L13 21l-2.286-6.857L5 12l5.714-2.143L13 3z'],
            ['label' => 'Earnings', 'route' => 'partner.earnings', 'active' => request()->routeIs('partner.earnings'), 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['label' => 'Bank Details', 'route' => 'partner.bank-details', 'active' => request()->routeIs('partner.bank-details'), 'icon' => 'M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z'],
        ],
        'Profile & Services' => [
            ['label' => 'My Profile', 'route' => 'partner.profile', 'active' => request()->routeIs('partner.profile*'), 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
            ['label' => 'My Services', 'route' => 'partner.services', 'active' => request()->routeIs('partner.services'), 'icon' => 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z'],
            ['label' => 'Service Pricing', 'route' => 'partner.pricing', 'active' => request()->routeIs('partner.pricing'), 'icon' => 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
            ['label' => 'Service Areas', 'route' => 'partner.areas', 'active' => request()->routeIs('partner.areas'), 'icon' => 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z'],
            ['label' => 'KYC & Verification', 'route' => 'partner.kyc', 'active' => request()->routeIs('partner.kyc'), 'icon' => 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
            ['label' => 'Reviews & Ratings', 'route' => 'partner.reviews', 'active' => request()->routeIs('partner.reviews'), 'icon' => 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z'],
            ['label' => 'Help & Support', 'route' => 'partner.support', 'active' => request()->routeIs('partner.support'), 'icon' => 'M18.364 5.636a9 9 0 11-12.728 0M12 9v4m0 4h.01'],
        ],
        'Legal & Policies' => array_values(array_filter([
            ($partnerUser && $partnerUser->hasRole('mistri'))
                ? ['label' => 'Safety & Complaints', 'subtitle' => 'Report Misconduct / Safety Issue', 'route' => 'partner.safety-complaints', 'active' => request()->routeIs('partner.safety-complaints*'), 'icon' => 'M12 3l7 3v5c0 4.97-2.99 8.84-7 10-4.01-1.16-7-5.03-7-10V6l7-3z M12 8v4m0 4h.01']
                : null,
        ])),
    ];
@endphp

<div class="min-h-screen flex flex-col">
    {{-- Desktop Sidebar (>= lg) --}}
    <aside class="hidden lg:flex lg:w-64 lg:flex-col lg:fixed lg:inset-y-0 bg-[#0C2942] text-white shadow-xl z-30">
        <div class="shrink-0 px-4 py-4 border-b border-white/10 bg-[#0C2942]">
            <a href="{{ route('partner.dashboard') }}" class="flex flex-col items-start gap-1.5 rounded-xl bg-white px-3 py-2.5 shadow-xs">
                <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-8 w-auto object-contain">
                <span class="rounded bg-[#F47716] px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-white">Partner Portal</span>
            </a>
        </div>

        <nav aria-label="Partner Sidebar Navigation" class="flex-1 overflow-y-auto px-3 py-4 space-y-4">
            @foreach ($navGroups as $groupLabel => $groupItems)
                <div class="space-y-1">
                    <p class="px-3 text-[10px] font-bold uppercase tracking-wider text-white/45">{{ $groupLabel }}</p>
                    @foreach ($groupItems as $item)
                        <a href="{{ route($item['route']) }}"
                           class="flex items-center justify-between px-3 py-2.5 rounded-xl text-xs font-semibold transition motion-reduce:transition-none {{ $item['active'] ? 'bg-[#F47716] text-white shadow-sm' : 'text-slate-200 hover:bg-[#123B59] hover:text-white' }}">
                            <span class="flex items-center gap-3 min-w-0">
                                <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
                                </svg>
                                <span class="min-w-0">
                                    <span class="block truncate">{{ $item['label'] }}</span>
                                    @if (! empty($item['subtitle']))
                                        <span class="block text-[10px] font-medium {{ $item['active'] ? 'text-white/85' : 'text-slate-400' }} truncate">{{ $item['subtitle'] }}</span>
                                    @endif
                                </span>
                            </span>
                            @if ($item['route'] === 'partner.notifications' && $unreadNotificationsCount > 0)
                                <span class="rounded-full bg-white text-[#0C2942] px-1.5 py-0.5 text-[10px] font-extrabold">{{ $unreadNotificationsCount }}</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endforeach
        </nav>

        <div class="shrink-0 p-3 border-t border-white/10 space-y-2.5 bg-[#0A2237]">
            <div class="flex items-center gap-2.5 px-2">
                <img src="{{ $partnerAvatarUrl }}" alt="{{ $partnerUser?->name }}" class="w-9 h-9 rounded-full object-cover border border-white/25 shrink-0">
                <div class="min-w-0">
                    <p class="text-xs font-bold text-white truncate">{{ $partnerUser?->name ?? 'Partner' }}</p>
                    <p class="text-[10px] text-slate-300 truncate">{{ $partnerProfile?->provider_code ?? 'Partner Account' }}</p>
                </div>
            </div>
            <form method="POST" action="{{ route('partner.logout') }}">
                @csrf
                <button type="submit" class="w-full flex items-center justify-center gap-2 px-3 py-2.5 rounded-xl text-xs font-bold bg-white/10 hover:bg-[#DC3545] text-white transition cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
                    </svg>
                    <span>Logout</span>
                </button>
            </form>
        </div>
    </aside>

    {{-- Right Content Wrapper (Offset by Fixed Desktop Sidebar) --}}
    <div class="flex-1 flex flex-col lg:pl-64 min-w-0">
        {{-- Desktop Topbar (>= lg) --}}
        <header class="hidden lg:flex sticky top-0 z-20 bg-white/95 backdrop-blur border-b border-slate-200/80 h-16 items-center justify-between px-8">
            <div class="flex items-center gap-3">
                <span class="text-xs font-bold uppercase tracking-wider text-[#718096]">Partner Workspace</span>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $statusClasses }}">
                    {{ $statusLabel }}
                </span>
            </div>
            <div class="flex items-center gap-4">
                <a href="{{ route('partner.notifications') }}" class="relative p-2 rounded-xl border border-slate-200 hover:border-[#F47716] text-[#0C2942] transition" aria-label="Notifications">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
                    @if ($unreadNotificationsCount > 0)
                        <span class="absolute -top-1 -right-1 min-w-[16px] h-4 rounded-full bg-[#F47716] text-white text-[10px] font-extrabold flex items-center justify-center px-1">{{ $unreadNotificationsCount }}</span>
                    @endif
                </a>
                <a href="{{ route('partner.profile') }}" class="flex items-center gap-2.5">
                    <img src="{{ $partnerAvatarUrl }}" alt="{{ $partnerUser?->name }}" class="w-8 h-8 rounded-full object-cover border border-slate-200">
                    <span class="text-xs font-bold text-[#0C2942]">{{ $partnerUser?->name ?? 'Partner' }}</span>
                </a>
            </div>
        </header>

        {{-- Compact Mobile App Header (< lg) --}}
        <header class="lg:hidden sticky top-0 z-30 bg-[#0C2942] text-white border-b border-white/10 shadow-sm pt-[env(safe-area-inset-top)]">
            <div class="px-3 h-14 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <button
                        type="button"
                        id="partner-drawer-open"
                        aria-label="Open Partner Menu"
                        aria-expanded="false"
                        aria-controls="partner-left-drawer"
                        class="w-10 h-10 min-w-[40px] min-h-[40px] inline-flex items-center justify-center rounded-xl bg-white/10 hover:bg-white/20 focus:outline-none focus:ring-2 focus:ring-[#F47716] text-white shrink-0 cursor-pointer"
                    >
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/></svg>
                    </button>
                    <a href="{{ route('partner.dashboard') }}" class="rounded-lg bg-white px-2 py-1 shrink-0">
                        <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-6 w-auto object-contain" />
                    </a>
                    <span class="hidden sm:inline-block rounded bg-[#F47716] px-1.5 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-white shrink-0">Partner</span>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <a href="{{ route('partner.notifications') }}" class="relative w-10 h-10 min-w-[40px] min-h-[40px] inline-flex items-center justify-center rounded-xl bg-white/10 text-white hover:bg-white/20" aria-label="Notifications">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0"/></svg>
                        @if ($unreadNotificationsCount > 0)
                            <span class="absolute top-2 right-2 w-2.5 h-2.5 rounded-full bg-[#F47716] ring-2 ring-[#0C2942]"></span>
                        @endif
                    </a>
                    <a href="{{ route('partner.profile') }}" class="shrink-0" aria-label="Profile">
                        <img src="{{ $partnerAvatarUrl }}" alt="{{ $partnerUser?->name }}" class="w-9 h-9 rounded-full object-cover border-2 border-white/30" />
                    </a>
                </div>
            </div>
        </header>

        {{-- Left Slide-In Mobile Drawer & Overlay (< lg) --}}
        <div id="partner-drawer-overlay" class="lg:hidden fixed inset-0 z-50 bg-[#0C2942]/60 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-300 motion-reduce:transition-none" aria-hidden="true"></div>
        <aside id="partner-left-drawer" role="dialog" aria-modal="true" aria-label="Partner Mobile Navigation" class="lg:hidden fixed top-0 left-0 z-50 h-dvh w-[84%] max-w-[340px] bg-white shadow-2xl rounded-r-3xl flex flex-col transform -translate-x-full transition-transform duration-300 ease-out motion-reduce:transition-none overflow-hidden">
            <div class="px-4 py-4 border-b border-slate-100 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <img src="{{ asset('images/mistri-da-logo.png') }}" alt="Mistri Da" class="h-8 w-auto object-contain" />
                    <span class="rounded-md bg-[#F47716] px-2 py-0.5 text-[9px] font-extrabold uppercase tracking-wider text-white">Partner Portal</span>
                </div>
                <button type="button" id="partner-drawer-close" aria-label="Close Partner Menu" class="w-10 h-10 inline-flex items-center justify-center rounded-xl bg-[#F4F7FA] hover:bg-slate-200 text-[#0C2942] cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            {{-- Visual Banner inside Mobile Drawer --}}
            <div class="mx-3 mt-3 rounded-2xl overflow-hidden relative h-24 shrink-0 shadow-xs">
                <img src="{{ asset('images/website/hero-technician.jpg') }}" alt="Mistri Da Service Partner" class="w-full h-full object-cover object-[75%_20%]" />
                <div class="absolute inset-0 bg-gradient-to-r from-[#0C2942]/92 via-[#123B59]/75 to-[#123B59]/30"></div>
                <div class="absolute inset-0 p-3 flex items-center gap-3">
                    <img src="{{ $partnerAvatarUrl }}" alt="{{ $partnerUser?->name }}" class="w-11 h-11 rounded-full object-cover border-2 border-white/80 shrink-0" />
                    <div class="min-w-0">
                        <p class="text-xs font-extrabold text-white truncate">Welcome, {{ $partnerUser?->name ?? 'Partner' }}</p>
                        <span class="mt-1 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold border {{ $statusClasses }}">{{ $statusLabel }}</span>
                    </div>
                </div>
            </div>

            <nav class="flex-1 overflow-y-auto px-3 py-3 space-y-3">
                @foreach ($navGroups as $groupLabel => $groupItems)
                    <div class="space-y-1">
                        <p class="px-3 text-[10px] font-extrabold uppercase tracking-wider text-[#718096]">{{ $groupLabel }}</p>
                        @foreach ($groupItems as $item)
                            <a href="{{ route($item['route']) }}"
                               class="flex items-center justify-between px-3.5 py-2.5 rounded-xl text-xs font-bold transition {{ $item['active'] ? 'bg-[#FFF1E6] text-[#FF6B00]' : 'text-[#0C2942] hover:bg-[#F4F7FA]' }}">
                                <span class="flex items-center gap-3 min-w-0">
                                    <svg class="w-4 h-4 shrink-0 {{ $item['active'] ? 'text-[#FF6B00]' : 'text-[#718096]' }}" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $item['icon'] }}"/>
                                    </svg>
                                    <span class="min-w-0">
                                        <span class="block truncate">{{ $item['label'] }}</span>
                                        @if (! empty($item['subtitle']))
                                            <span class="block text-[10px] font-medium {{ $item['active'] ? 'text-[#FF6B00]/80' : 'text-[#718096]' }} truncate">{{ $item['subtitle'] }}</span>
                                        @endif
                                    </span>
                                </span>
                                @if ($item['route'] === 'partner.notifications' && $unreadNotificationsCount > 0)
                                    <span class="rounded-full bg-[#F47716] text-white px-2 py-0.5 text-[10px] font-extrabold">{{ $unreadNotificationsCount }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                @endforeach
            </nav>

            <div class="p-4 border-t border-slate-100 pb-[calc(1rem+env(safe-area-inset-bottom))]">
                <form method="POST" action="{{ route('partner.logout') }}">
                    @csrf
                    <button type="submit" class="w-full flex items-center justify-center gap-2 rounded-xl bg-[#DC3545] hover:bg-rose-700 py-3 text-xs font-extrabold text-white cursor-pointer">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                        <span>Logout</span>
                    </button>
                </form>
            </div>
        </aside>

        {{-- Main Content --}}
        <main class="flex-1 w-full max-w-[1160px] mx-auto px-3.5 sm:px-6 lg:px-8 py-4 sm:py-7 pb-24 lg:pb-10">
            @yield('content')
            {{ $slot ?? '' }}
        </main>
    </div>

    {{-- Fixed 5-Item Partner Mobile Bottom Navigation (< lg): Home, Jobs, Earnings, Availability, Profile --}}
    <nav aria-label="Partner Bottom Navigation" class="lg:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur border-t border-slate-200 shadow-[0_-4px_20px_rgba(12,41,66,0.08)] grid grid-cols-5 px-1 pt-1.5 pb-[calc(0.375rem+env(safe-area-inset-bottom))]">
        @foreach ([
            ['label' => 'Home', 'route' => 'partner.dashboard', 'active' => request()->routeIs('partner.dashboard'), 'icon' => 'M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6'],
            ['label' => 'Jobs', 'route' => 'partner.bookings', 'active' => request()->routeIs('partner.bookings'), 'icon' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z'],
            ['label' => 'Earnings', 'route' => 'partner.earnings', 'active' => request()->routeIs('partner.earnings'), 'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['label' => 'Availability', 'route' => 'partner.availability', 'active' => request()->routeIs('partner.availability'), 'icon' => 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4'],
            ['label' => 'Profile', 'route' => 'partner.profile', 'active' => request()->routeIs('partner.profile*'), 'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
        ] as $bItem)
            <a href="{{ route($bItem['route']) }}"
               class="flex flex-col items-center justify-center gap-0.5 rounded-xl py-1.5 min-h-[46px] text-[10px] font-bold transition {{ $bItem['active'] ? 'bg-[#FFF1E6] text-[#FF6B00]' : 'text-[#0C2942]/75 hover:text-[#0C2942]' }}">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $bItem['icon'] }}"/>
                </svg>
                <span class="truncate max-w-full px-0.5">{{ $bItem['label'] }}</span>
            </a>
        @endforeach
    </nav>
</div>

<script>
(() => {
    const openBtn = document.getElementById('partner-drawer-open');
    const closeBtn = document.getElementById('partner-drawer-close');
    const drawer = document.getElementById('partner-left-drawer');
    const overlay = document.getElementById('partner-drawer-overlay');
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
