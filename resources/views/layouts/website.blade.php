<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $seoTitle ?? ($websiteSettings['site_name'] ?? 'Mistri Da') }}</title>
    <meta name="description" content="{{ $seoDescription ?? 'Book verified Mistris for trusted home and local services.' }}">
    @if(!empty($seoKeywords))
        <meta name="keywords" content="{{ $seoKeywords }}">
    @endif
    <link rel="canonical" href="{{ $canonicalUrl ?? url()->current() }}">
    <meta property="og:title" content="{{ $seoTitle ?? ($websiteSettings['site_name'] ?? 'Mistri Da') }}">
    <meta property="og:description" content="{{ $seoDescription ?? 'Book verified Mistris for trusted home and local services.' }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:type" content="website">
    <link rel="icon" type="image/png" href="{{ asset('images/mistri-da-icon.png') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
    @stack('structured_data')
</head>
<body class="bg-[#F8FAFC] text-[#0A2540] antialiased selection:bg-[#FF6B00]/20 selection:text-[#0A2540] pb-16 lg:pb-0" style="font-family: 'Plus Jakarta Sans', system-ui, -apple-system, sans-serif;">
@php
    $ws = $websiteSettings ?? app(\App\Services\Admin\WebsiteCmsService::class)->getWebsiteSettings();
    $siteName = $ws['site_name'] ?? 'Mistri Da';
    $supportPhone = trim((string) ($ws['contact_phone'] ?? ''));
    $supportEmail = trim((string) ($ws['contact_email'] ?? ''));
    $supportAddress = trim((string) ($ws['contact_address'] ?? ''));
    $footerDescription = trim((string) ($ws['footer_description'] ?? 'A complete home-service platform to book verified, skilled and reliable mistris for all your home needs.'));
    $copyrightText = trim((string) ($ws['copyright_text'] ?? '© '.date('Y').' '.$siteName.'. All rights reserved.'));
    $activeCities = $cities ?? collect();
    $loginUrl = Route::has('login') ? route('login') : route('website.contact');
    $registerUrl = Route::has('register') ? route('register') : route('website.contact');

    $headerEnabled = (bool) ($ws['header_enabled'] ?? true);
    $headerSticky = (bool) ($ws['header_sticky'] ?? true);
    $topbarVisible = (bool) ($ws['header_topbar_visible'] ?? true);
    $mainNavVisible = (bool) ($ws['header_main_nav_visible'] ?? true);
    $megaMenuEnabled = (bool) ($ws['header_services_mega_menu'] ?? true);

    $logoPath = trim((string) ($ws['logo_path'] ?? ''));
    $primaryLogoUrl = app(\App\Services\Media\MediaStorageService::class)->publicUrl(
        $logoPath !== '' ? $logoPath : null,
        asset('images/mistri-da-logo.png')
    ) ?? asset('images/mistri-da-logo.png');
    $logoHeightPx = max(28, min(64, (int) ($ws['logo_height_px'] ?? 44)));
    $logoDestUrl = trim((string) ($ws['logo_destination_url'] ?? '/')) ?: '/';

    $locSelectorVisible = (bool) ($ws['location_selector_visible'] ?? true);
    $locGpsEnabled = (bool) ($ws['location_gps_enabled'] ?? true);
    $locManualEnabled = (bool) ($ws['location_manual_enabled'] ?? true);
    $locDefaultCity = trim((string) ($ws['location_default_city'] ?? ''));

    $resolvedSavedLocation = $savedLocation ?? request()->session()->get('website_location');
    if (! is_array($resolvedSavedLocation) && auth()->check() && auth()->user()?->preferred_city_id) {
        $prefCity = auth()->user()->preferredCity()->where('is_active', true)->first();
        if ($prefCity !== null) {
            $resolvedSavedLocation = [
                'label' => auth()->user()->preferred_location_label ?: $prefCity->name,
                'city' => $prefCity->name,
                'city_id' => $prefCity->id,
                'supported' => true,
            ];
        }
    }
    if (! is_array($resolvedSavedLocation) && $locDefaultCity !== '') {
        $resolvedSavedLocation = ['label' => $locDefaultCity, 'city' => $locDefaultCity, 'supported' => true];
    }

    $desktopHeaderNav = ($headerNav ?? collect())->isNotEmpty()
        ? $headerNav
        : \App\Models\CmsNavigationItem::query()
            ->where('location', 'header')
            ->whereNull('parent_id')
            ->where('is_visible', true)
            ->with(['children' => fn ($q) => $q->where('is_visible', true)])
            ->orderBy('display_order')
            ->get();

    $desktopHeaderCats = isset($headerCategories)
        ? $headerCategories
        : app(\App\Services\Admin\ServiceCatalogService::class)->eligibleHomepageCategories(
            request()->string('city')->trim()->toString() ?: (is_array($resolvedSavedLocation) ? ($resolvedSavedLocation['city'] ?? null) : null)
        );

    $searchEnabled = (bool) ($ws['search_enabled'] ?? true);
    $searchPlaceholder = (string) ($ws['search_placeholder'] ?? 'Search categories, subcategories, or services...');

    $normalizeNavUrl = static fn (?string $url): string => preg_replace('#^/pages/([a-z0-9-]+)$#i', '/$1', trim((string) $url)) ?? '/';
@endphp

{{-- Mobile Navy Header (Section A) --}}
@php
    $mobileNotifUrl = auth()->check() && auth()->user()?->hasRole('customer')
        ? route('customer.dashboard')
        : $loginUrl;
    $hasUnreadNotif = auth()->check() && method_exists(auth()->user(), 'unreadNotifications')
        ? auth()->user()->unreadNotifications()->exists()
        : false;
@endphp
<header class="lg:hidden bg-[#0A2540] text-white sticky top-0 z-50 border-b border-white/10 shadow-sm">
    <div class="px-3 sm:px-4 h-16 flex items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <button
                type="button"
                data-mobile-menu-toggle
                aria-label="Toggle Menu"
                aria-expanded="false"
                aria-controls="website-mobile-menu"
                class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-white/10 hover:bg-white/15 text-white shrink-0"
            >
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16"/>
                </svg>
            </button>

            <a href="{{ route('website.home') }}" class="flex items-center gap-1.5 sm:gap-2 min-w-0">
                <img src="{{ asset('images/mistri-da-icon.png') }}" alt="{{ $siteName }}" class="w-8 h-8 sm:w-9 sm:h-9 rounded-xl bg-white p-0.5 object-contain shrink-0">
                <div class="min-w-0 leading-tight">
                    <span class="block text-[13px] sm:text-base font-extrabold tracking-tight text-white whitespace-nowrap">
                        Mistri<span class="text-[#FF6B00]">Da</span>
                    </span>
                    <span class="hidden min-[360px]:block text-[9px] text-white/75 truncate">Home Services At Your Doorstep</span>
                </div>
            </a>
        </div>

        <div class="flex items-center gap-1.5 shrink-0">
            <button
                type="button"
                data-location-trigger
                aria-expanded="false"
                aria-controls="topbar-location-popover"
                class="inline-flex items-center gap-1 rounded-full bg-white/10 hover:bg-white/15 border border-white/15 px-2 sm:px-2.5 py-1.5 text-[11px] font-semibold text-white max-w-[104px] min-[360px]:max-w-[125px] sm:max-w-[170px]"
            >
                <svg class="w-3.5 h-3.5 text-[#FF6B00] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.75-5.686-6.75-11.25a6.75 6.75 0 1113.5 0C18.75 15.314 12 21 12 21z"/>
                    <circle cx="12" cy="9.75" r="2.25"/>
                </svg>
                <span data-location-label class="truncate">Select Location</span>
                <svg class="w-3 h-3 text-white/70 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                </svg>
            </button>

            <a href="{{ $mobileNotifUrl }}" aria-label="Notifications" class="relative inline-flex items-center justify-center w-9 h-9 rounded-full bg-white/10 hover:bg-white/15 text-white shrink-0">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/>
                </svg>
                @if($hasUnreadNotif)
                    <span class="absolute top-1.5 right-1.5 w-2 h-2 rounded-full bg-[#FF6B00] ring-2 ring-[#0A2540]"></span>
                @endif
            </a>
        </div>
    </div>
</header>

{{-- Shared Location Popover (Desktop & Mobile) --}}
<div
    id="topbar-location-popover"
    class="hidden fixed left-3 right-3 sm:left-auto sm:right-6 lg:left-8 lg:right-auto top-16 lg:top-10 sm:w-80 bg-white text-slate-800 rounded-2xl shadow-2xl border border-slate-200 p-4 z-50"
>
    <div class="flex items-center justify-between mb-2">
        <p class="text-xs font-bold uppercase tracking-wider text-[#092D55]">Service Location</p>
        <button type="button" id="topbar-location-clear" class="hidden text-[11px] font-semibold text-slate-500 hover:text-[#FF7900]">
            Clear
        </button>
    </div>

    <p class="text-[11px] text-slate-500 leading-relaxed mb-2.5">
        Allow location access once to detect your city and show available Mistris near you, or select your city manually below.
    </p>

    @if ($locGpsEnabled)
        <button
            type="button"
            data-detect-location-btn
            class="w-full flex items-center justify-center gap-2 px-3.5 py-2.5 rounded-xl bg-[#FF7900] hover:bg-[#e56d00] text-white text-xs font-semibold transition shadow-sm cursor-pointer"
        >
            <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v3m0 12v3m9-9h-3M6 12H3m15.364 0a6.364 6.364 0 11-12.728 0 6.364 6.364 0 0112.728 0z"/>
                <circle cx="12" cy="12" r="2.25" fill="currentColor"/>
            </svg>
            <span>Detect My Location</span>
        </button>
    @endif

    <p id="location-status-message" class="hidden mt-2 text-[11px] leading-relaxed rounded-lg px-2.5 py-1.5"></p>

    @if ($locManualEnabled)
        <div class="mt-3 pt-3 border-t border-slate-100">
            <label for="topbar-city-select" class="block text-[11px] font-semibold text-slate-500 mb-1.5">
                Or select a city manually
            </label>
            <select
                id="topbar-city-select"
                class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs text-slate-800 focus:outline-none focus:border-[#FF7900]"
            >
                <option value="">Choose a city...</option>
                @foreach($activeCities as $city)
                    <option value="{{ $city->name }}">{{ $city->name }}</option>
                @endforeach
            </select>
        </div>
    @endif
</div>

@if ($locSelectorVisible && $locGpsEnabled)
    <div
        id="first-visit-location-prompt"
        role="dialog"
        aria-label="Location permission request"
        class="hidden fixed bottom-20 lg:bottom-6 right-4 sm:right-6 w-[340px] max-w-[calc(100vw-2rem)] bg-white rounded-2xl shadow-2xl border border-slate-200 p-4 z-50 space-y-3"
    >
        <div class="flex items-start justify-between gap-2">
            <div class="flex items-center gap-2">
                <span class="w-8 h-8 rounded-xl bg-[#FF6B00]/10 text-[#FF6B00] flex items-center justify-center shrink-0">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.75-5.686-6.75-11.25a6.75 6.75 0 1113.5 0C18.75 15.314 12 21 12 21z"/>
                        <circle cx="12" cy="9.75" r="2.25"/>
                    </svg>
                </span>
                <div>
                    <p class="text-xs font-extrabold text-[#0A2540]">Set Your Service Location</p>
                    <p class="text-[11px] text-slate-500">Find verified Mistris near you</p>
                </div>
            </div>
            <button type="button" id="first-visit-dismiss-btn" aria-label="Dismiss location prompt" class="text-slate-400 hover:text-slate-700 text-xs font-bold px-1">&times;</button>
        </div>
        <p class="text-[11px] text-slate-600 leading-relaxed">
            Allow browser location access once to detect your city automatically, or select your city manually.
        </p>
        <div class="flex items-center gap-2">
            <button type="button" id="first-visit-allow-gps" class="flex-1 rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-3 py-2 text-xs font-bold text-white cursor-pointer transition">
                Allow Location
            </button>
            <button type="button" id="first-visit-manual-btn" class="rounded-xl border border-slate-200 hover:border-[#0A2540] px-3 py-2 text-xs font-bold text-[#0A2540] cursor-pointer transition">
                Select City
            </button>
        </div>
    </div>
@endif

@if ($headerEnabled)
{{-- Top Utility Bar (Desktop lg+) --}}
@if ($topbarVisible)
<div class="hidden lg:block bg-[#0A2540] text-white/90 text-xs relative z-50 border-b border-white/10">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 h-10 flex items-center justify-between gap-3">
        <div class="flex items-center gap-4 min-w-0">
            @if ($locSelectorVisible)
                <div class="relative" id="topbar-location-wrapper">
                    <button
                        type="button"
                        id="topbar-location-trigger"
                        data-location-trigger
                        aria-expanded="false"
                        aria-controls="topbar-location-popover"
                        class="inline-flex items-center gap-1.5 text-white/95 hover:text-[#FF6B00] transition font-medium py-1 focus:outline-none cursor-pointer"
                    >
                        <svg class="w-3.5 h-3.5 text-[#FF6B00] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.75-5.686-6.75-11.25a6.75 6.75 0 1113.5 0C18.75 15.314 12 21 12 21z"/>
                            <circle cx="12" cy="9.75" r="2.25"/>
                        </svg>
                        <span data-location-label class="truncate max-w-[180px] xl:max-w-[240px]">{{ $resolvedSavedLocation['label'] ?? 'Select Location' }}</span>
                        <svg class="w-3 h-3 text-white/75 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>
                </div>
            @endif

            @if($supportPhone !== '')
                <span class="hidden xl:inline-block h-3.5 w-px bg-white/20"></span>
                <a href="tel:{{ preg_replace('/[^0-9+]/', '', $supportPhone) }}" class="hidden xl:inline-flex items-center gap-1.5 text-white/90 hover:text-[#FF6B00] transition">
                    <span>{{ $supportPhone }}</span>
                </a>
            @endif
        </div>

        <div class="flex items-center gap-4 text-white/85">
            @if ($ws['topbar_track_booking_visible'] ?? true)
                @php
                    $trackUrl = auth()->check() && auth()->user()?->hasRole('customer')
                        ? ($ws['topbar_track_booking_url'] ?? '/customer/dashboard')
                        : $loginUrl;
                @endphp
                <a href="{{ url($trackUrl) }}" class="hover:text-[#FF6B00] transition whitespace-nowrap">{{ $ws['topbar_track_booking_label'] ?? 'Track Booking' }}</a>
            @endif

            @if ($ws['topbar_help_visible'] ?? true)
                <span class="h-3 w-px bg-white/20"></span>
                <a href="{{ url($ws['topbar_help_url'] ?? '/contact') }}" class="hover:text-[#FF6B00] transition whitespace-nowrap">{{ $ws['topbar_help_label'] ?? 'Help & Support' }}</a>
            @endif

            @if ($ws['topbar_partner_visible'] ?? true)
                <span class="h-3 w-px bg-white/20"></span>
                <a href="{{ url($ws['topbar_partner_url'] ?? '/partner') }}" class="hover:text-[#FF6B00] transition font-semibold text-white whitespace-nowrap">{{ $ws['topbar_partner_label'] ?? 'Become a Mistri' }}</a>
            @endif

            @php
                $topbarSocials = app(\App\Services\Admin\WebsiteCmsService::class)->getActiveSocialLinks();
            @endphp
            @if ($topbarSocials !== [])
                <span class="h-3 w-px bg-white/20"></span>
                <x-social-links variant="topbar" :links="$topbarSocials" />
            @endif
        </div>
    </div>
</div>
@endif

{{-- Main Desktop Header (lg+) --}}
<header class="hidden lg:block bg-white/95 backdrop-blur border-b border-slate-100 {{ $headerSticky ? 'sticky top-0' : 'relative' }} z-40 shadow-[0_1px_3px_rgba(9,45,85,0.05)]">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 h-[72px] flex items-center justify-between gap-4 relative">
        <a href="{{ url($logoDestUrl) }}" class="flex items-center shrink-0">
            <img src="{{ $primaryLogoUrl }}" alt="{{ $siteName }}" style="height: {{ $logoHeightPx }}px" class="w-auto object-contain">
        </a>

        @if ($mainNavVisible)
            <nav class="hidden lg:flex items-center gap-4 xl:gap-7 text-[14px] xl:text-[15px] font-semibold text-[#0A2540]" aria-label="Main Navigation">
                @foreach ($desktopHeaderNav as $navItem)
                    @php
                        $itemUrl = $normalizeNavUrl($navItem->url);
                        $isServicesLink = rtrim($itemUrl, '/') === '/services';
                        $hasChildren = $navItem->children->isNotEmpty();
                        $isActive = ($itemUrl === '/' && request()->routeIs('website.home'))
                            || ($itemUrl !== '/' && str_starts_with('/'.ltrim(request()->path(), '/'), rtrim($itemUrl, '/')));
                    @endphp

                    @if ($isServicesLink && $megaMenuEnabled && $desktopHeaderCats->isNotEmpty())
                        <div class="relative group">
                            <a
                                href="{{ url($itemUrl) }}"
                                @if($navItem->is_external) target="_blank" rel="noopener noreferrer" @endif
                                class="inline-flex items-center gap-1 pb-1 transition {{ $isActive ? 'text-[#FF6B00] border-b-2 border-[#FF6B00]' : 'hover:text-[#FF6B00]' }}"
                            >
                                <span>{{ $navItem->label }}</span>
                                <svg class="w-3.5 h-3.5 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </a>
                            <div class="hidden group-hover:block absolute left-0 top-full pt-3 w-[580px] z-50">
                                <div class="bg-white rounded-2xl shadow-2xl border border-slate-100 p-5 space-y-3">
                                    <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
                                        <span class="text-xs font-extrabold uppercase tracking-wider text-[#0A2540]">Browse All Service Categories</span>
                                        <a href="{{ route('website.services') }}" class="text-xs font-bold text-[#FF6B00] hover:underline">View All Categories &rarr;</a>
                                    </div>
                                    <div class="grid grid-cols-2 gap-x-4 gap-y-2 max-h-72 overflow-y-auto">
                                        @foreach ($desktopHeaderCats as $hCat)
                                            <a href="{{ route('website.services.show', $hCat->slug) }}" class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold text-[#0A2540] hover:bg-[#FFF4E8] hover:text-[#FF6B00] transition">
                                                <span class="truncate">{{ $hCat->name }}</span>
                                                <span class="text-[11px] text-slate-400">{{ $hCat->children->count() }}</span>
                                            </a>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @elseif ($hasChildren)
                        <div class="relative group">
                            <a
                                href="{{ url($itemUrl) }}"
                                @if($navItem->is_external) target="_blank" rel="noopener noreferrer" @endif
                                class="inline-flex items-center gap-1 pb-1 transition {{ $isActive ? 'text-[#FF6B00] border-b-2 border-[#FF6B00]' : 'hover:text-[#FF6B00]' }}"
                            >
                                <span>{{ $navItem->label }}</span>
                                <svg class="w-3.5 h-3.5 mt-0.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                            </a>
                            <div class="hidden group-hover:block absolute left-0 top-full pt-2 w-56 z-50">
                                <div class="bg-white rounded-2xl shadow-xl border border-slate-100 py-2">
                                    @foreach ($navItem->children as $child)
                                        <a
                                            href="{{ url($normalizeNavUrl($child->url)) }}"
                                            @if($child->is_external) target="_blank" rel="noopener noreferrer" @endif
                                            class="block px-4 py-2 text-sm text-[#0A2540] hover:bg-[#FFF4E8] hover:text-[#FF6B00]"
                                        >
                                            {{ $child->label }}
                                        </a>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    @else
                        <a
                            href="{{ url($itemUrl) }}"
                            @if($navItem->is_external) target="_blank" rel="noopener noreferrer" @endif
                            class="pb-1 transition whitespace-nowrap {{ $navItem->is_cta ? 'px-4 py-2 rounded-xl bg-[#FF6B00] text-white hover:bg-[#e56d00]' : ($isActive ? 'text-[#FF6B00] border-b-2 border-[#FF6B00]' : 'hover:text-[#FF6B00]') }}"
                        >
                            {{ $navItem->label }}
                        </a>
                    @endif
                @endforeach
            </nav>
        @endif

        <div class="hidden lg:flex items-center gap-3 shrink-0">
            @if ($searchEnabled)
                <button
                    type="button"
                    id="desktop-header-search-toggle"
                    aria-label="Search services"
                    aria-expanded="false"
                    aria-controls="desktop-header-search-panel"
                    class="w-10 h-10 rounded-full flex items-center justify-center text-[#0A2540] hover:bg-slate-100 hover:text-[#FF6B00] transition cursor-pointer"
                >
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="7"/>
                        <path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5"/>
                    </svg>
                </button>
            @endif

            @auth
                <div class="relative group">
                    <button type="button" class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl border border-slate-200 hover:border-[#0A2540] text-sm font-semibold text-[#0A2540] cursor-pointer">
                        <x-customer-avatar :user="auth()->user()" size-class="w-7 h-7" text-class="text-[11px]" fallback="initials" />
                        <span class="max-w-[140px] truncate">{{ auth()->user()->name }}</span>
                        <svg class="w-3.5 h-3.5 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/></svg>
                    </button>
                    <div class="hidden group-hover:block absolute right-0 top-full pt-2 w-52 z-50">
                        <div class="bg-white rounded-2xl shadow-xl border border-slate-100 py-2 text-sm">
                            @if (auth()->user()->hasRole('customer'))
                                <a href="{{ route('customer.dashboard') }}" class="block px-4 py-2 font-semibold text-[#0A2540] hover:bg-[#FFF4E8] hover:text-[#FF6B00]">My Bookings</a>
                                <a href="{{ route('customer.profile') }}" class="block px-4 py-2 text-slate-600 hover:bg-[#FFF4E8] hover:text-[#FF6B00]">Profile</a>
                                <a href="{{ route('customer.safety-complaints') }}" class="block px-4 py-2 text-slate-600 hover:bg-[#FFF4E8] hover:text-[#FF6B00] {{ request()->routeIs('customer.safety-complaints*') ? 'bg-[#FFF4E8] text-[#FF6B00] font-semibold' : '' }}">Safety &amp; Complaints</a>
                            @elseif (auth()->user()->hasRole('mistri'))
                                <a href="{{ route('partner.dashboard') }}" class="block px-4 py-2 font-semibold text-[#0A2540] hover:bg-[#FFF4E8] hover:text-[#FF6B00]">Partner Portal</a>
                            @else
                                <a href="{{ route('admin.dashboard') }}" class="block px-4 py-2 font-semibold text-[#0A2540] hover:bg-[#FFF4E8] hover:text-[#FF6B00]">Admin Panel</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}" class="border-t border-slate-100 mt-1 pt-1">
                                @csrf
                                <button type="submit" class="w-full text-left px-4 py-2 text-rose-600 font-semibold hover:bg-rose-50 cursor-pointer">Logout</button>
                            </form>
                        </div>
                    </div>
                </div>
            @else
                @if ($ws['login_visible'] ?? true)
                    <a href="{{ $loginUrl }}" class="px-5 py-2.5 rounded-xl border border-[#0A2540]/30 text-[#0A2540] font-semibold text-sm hover:border-[#0A2540] hover:bg-slate-50 transition">
                        {{ $ws['login_label'] ?? 'Login' }}
                    </a>
                @endif
                @if ($ws['register_visible'] ?? true)
                    <a href="{{ $registerUrl }}" class="px-5 py-2.5 rounded-xl bg-[#FF6B00] hover:bg-[#e66d00] text-white font-semibold text-sm shadow-sm transition">
                        {{ $ws['register_label'] ?? 'Register' }}
                    </a>
                @endif
            @endauth
        </div>

        @if ($searchEnabled)
            <div
                id="desktop-header-search-panel"
                class="hidden absolute right-4 sm:right-6 lg:right-8 top-full mt-2 w-[460px] max-w-[calc(100vw-2rem)] bg-white rounded-2xl shadow-2xl border border-slate-200 p-4 z-50"
            >
                <div class="flex items-center gap-2 border border-slate-200 rounded-xl px-3 py-2 focus-within:border-[#FF6B00]">
                    <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="7"/><path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5"/>
                    </svg>
                    <input
                        type="search"
                        id="desktop-header-search-input"
                        placeholder="{{ $searchPlaceholder }}"
                        autocomplete="off"
                        class="w-full text-sm text-[#0A2540] focus:outline-none bg-transparent"
                    />
                </div>
                <div id="desktop-header-search-status" class="mt-2 text-xs text-slate-500">Type at least 2 characters to search categories, subcategories, or services.</div>
                <div id="desktop-header-search-results" class="mt-2 max-h-80 overflow-y-auto divide-y divide-slate-100"></div>
            </div>
        @endif
    </div>
</header>
@endif

{{-- Premium Left-Sliding Mobile Side Drawer & Translucent Backdrop --}}
<div
    id="website-mobile-drawer-backdrop"
    class="fixed inset-0 z-[70] bg-[#061F36]/60 backdrop-blur-[2px] opacity-0 pointer-events-none transition-opacity duration-300 lg:hidden"
    aria-hidden="true"
></div>

<aside
    id="website-mobile-menu"
    role="dialog"
    aria-modal="true"
    aria-label="Mobile Navigation Drawer"
    class="fixed top-0 left-0 z-[75] h-[100dvh] w-[82vw] max-w-[360px] bg-[#F5F8FC] text-[#0A2540] shadow-2xl -translate-x-full transition-transform duration-300 ease-out flex flex-col overflow-hidden lg:hidden"
>
    {{-- Scrollable Drawer Container (ensures header, nav & premium footer all stay reachable on short screens) --}}
    <div class="flex-1 overflow-y-auto flex flex-col">
        {{-- Deep Navy Header + Welcome/Auth Card --}}
        <div class="relative overflow-hidden bg-gradient-to-b from-[#061F36] to-[#0A2540] text-white px-4 pt-4 pb-8 space-y-3.5 shrink-0">
            {{-- Subtle Decorative Top-Right Orange Accent & Faint Home Outline --}}
            <svg class="pointer-events-none absolute top-0 right-0 w-32 h-20 text-[#FF6B00] opacity-90" viewBox="0 0 140 85" fill="none" preserveAspectRatio="none" aria-hidden="true">
                <path d="M55 0H140V32C112 24 85 15 55 0Z" fill="currentColor"/>
            </svg>
            <svg class="pointer-events-none absolute top-6 right-12 w-20 h-20 text-white/[0.05]" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/>
            </svg>

            <div class="relative z-10 flex items-center justify-between gap-2">
                <a href="{{ route('website.home') }}" class="inline-flex items-center bg-white rounded-2xl px-3 py-1.5 shadow-sm max-w-[75%]">
                    <img src="{{ $primaryLogoUrl }}" alt="{{ $siteName }}" class="h-8 w-auto object-contain">
                </a>
                <button
                    type="button"
                    id="website-mobile-drawer-close"
                    aria-label="Close Menu"
                    class="w-9 h-9 rounded-full bg-white/10 hover:bg-white/20 border border-white/15 text-white flex items-center justify-center shrink-0 transition"
                >
                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            {{-- Welcome / Authentication Card --}}
            @auth
                <div class="relative z-10 rounded-2xl bg-[#173B5A]/75 border border-white/15 p-3.5 shadow-lg space-y-2.5">
                    <div class="flex items-center gap-3">
                        <div class="w-14 h-14 rounded-full bg-[#FF6B00] ring-2 ring-[#FF6B00] flex items-center justify-center overflow-hidden shrink-0 shadow-sm">
                            <x-customer-avatar :user="auth()->user()" size-class="w-14 h-14" fallback="illustration" />
                        </div>
                        <div class="min-w-0">
                            <p class="text-sm font-extrabold text-white truncate">{{ auth()->user()->name }}</p>
                            <p class="text-[11px] text-white/75 truncate">Welcome back to Mistri Da</p>
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        @if (Route::has('customer.profile'))
                            <a href="{{ route('customer.profile') }}" data-drawer-link class="text-center py-2 px-3 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-xs font-bold transition">
                                My Profile
                            </a>
                        @endif
                        @if (Route::has('logout'))
                            <form method="POST" action="{{ route('logout') }}" class="{{ Route::has('customer.profile') ? '' : 'col-span-2' }}">
                                @csrf
                                <button type="submit" class="w-full py-2 px-3 rounded-xl bg-white text-[#0A2540] hover:bg-slate-100 text-xs font-bold transition cursor-pointer">
                                    Logout
                                </button>
                            </form>
                        @endif
                    </div>
                </div>
            @else
                <div class="relative z-10 rounded-2xl bg-[#173B5A]/75 border border-white/15 p-3.5 shadow-lg flex items-center gap-3">
                    <div class="w-16 h-16 rounded-full bg-[#FF6B00] p-1 flex items-center justify-center overflow-hidden shrink-0 shadow-md">
                        <img src="{{ asset('images/avatars/mistri-male.svg') }}" alt="Mistri Da Professional" class="w-full h-full object-contain">
                    </div>
                    <div class="min-w-0 flex-1 space-y-2">
                        <div>
                            <p class="text-sm font-extrabold text-white leading-tight">Welcome to Mistri Da</p>
                            <p class="text-[11px] text-white/80 leading-snug mt-0.5">Book trusted professionals for your home.</p>
                        </div>
                        @php
                            $drawerShowLogin = (bool) ($ws['login_visible'] ?? true);
                            $drawerShowRegister = (bool) ($ws['register_visible'] ?? true);
                        @endphp
                        @if ($drawerShowLogin || $drawerShowRegister)
                            <div class="grid {{ ($drawerShowLogin && $drawerShowRegister) ? 'grid-cols-2' : 'grid-cols-1' }} gap-2">
                                @if ($drawerShowLogin)
                                    <a href="{{ $loginUrl }}" class="inline-flex items-center justify-center gap-1 py-1.5 px-2.5 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white text-xs font-bold transition shadow-xs">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="8" r="4"/><path stroke-linecap="round" d="M4 20c1.5-4 5-6 8-6s6.5 2 8 6"/></svg>
                                        <span>{{ $ws['login_label'] ?? 'Login' }}</span>
                                    </a>
                                @endif
                                @if ($drawerShowRegister)
                                    <a href="{{ $registerUrl }}" class="inline-flex items-center justify-center gap-1 py-1.5 px-2.5 rounded-xl bg-white hover:bg-slate-100 text-[#0A2540] text-xs font-bold transition shadow-xs">
                                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 21v-2a4 4 0 00-4-4H6a4 4 0 00-4 4v2"/><circle cx="9" cy="7" r="4"/><path stroke-linecap="round" d="M19 8v6m3-3h-6"/></svg>
                                        <span>{{ $ws['register_label'] ?? 'Register' }}</span>
                                    </a>
                                @endif
                            </div>
                        @endif
                    </div>
                </div>
            @endauth
        </div>

        {{-- Curved Body Overlap --}}
        <div class="-mt-4 rounded-t-[24px] bg-[#F5F8FC] px-3.5 pt-3.5 pb-4 space-y-3 flex-1 flex flex-col justify-between relative z-10">
            <div class="space-y-3">
                {{-- Location Card --}}
                <div class="rounded-2xl bg-white border border-slate-200/80 shadow-sm p-3 flex items-center justify-between gap-2.5">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <span class="w-10 h-10 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center shrink-0">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.75-5.686-6.75-11.25a6.75 6.75 0 1113.5 0C18.75 15.314 12 21 12 21z"/>
                                <circle cx="12" cy="9.75" r="2.25"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">YOUR LOCATION</p>
                            <p data-location-label class="text-xs font-bold text-[#0A2540] truncate">Select Location</p>
                        </div>
                    </div>
                    <button
                        type="button"
                        id="website-mobile-drawer-change-location"
                        class="inline-flex items-center gap-0.5 text-xs font-bold text-[#FF6B00] hover:underline shrink-0 cursor-pointer"
                    >
                        <span>Change</span>
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </button>
                </div>

                {{-- Navigation Menu --}}
                <nav aria-label="Drawer Navigation" class="rounded-2xl bg-white border border-slate-200/80 shadow-sm overflow-hidden divide-y divide-slate-100 text-sm font-semibold">
                    @php
                        $drawerUser = auth()->user();
                        $careBadge = 'FREE';
                        $careBadgeClass = 'bg-slate-100 text-[#0A2540] border border-slate-200';

                        if ($drawerUser && $drawerUser->hasRole('customer')) {
                            $drawerActiveSub = $drawerUser->customerSubscriptions()
                                ->where('status', 'active')
                                ->where('billing_interval_snapshot', '!=', 'free')
                                ->where(function ($q): void {
                                    $q->whereNull('ends_at')->orWhere('ends_at', '>', now());
                                })
                                ->latest('ends_at')
                                ->latest('id')
                                ->first();

                            if ($drawerActiveSub) {
                                $careBadge = 'ACTIVE';
                                $careBadgeClass = 'bg-emerald-50 text-[#059669] border border-emerald-200';
                            } else {
                                $drawerExpiredSub = $drawerUser->customerSubscriptions()
                                    ->where('billing_interval_snapshot', '!=', 'free')
                                    ->where(function ($q): void {
                                        $q->where('status', 'expired')
                                            ->orWhere(function ($sub): void {
                                                $sub->where('status', 'active')->whereNotNull('ends_at')->where('ends_at', '<=', now());
                                            });
                                    })
                                    ->exists();

                                if ($drawerExpiredSub) {
                                    $careBadge = 'EXPIRED';
                                    $careBadgeClass = 'bg-rose-50 text-rose-700 border border-rose-200';
                                }
                            }
                        }

                        $drawerLinks = [
                            ['label' => 'Home', 'url' => route('website.home'), 'active' => request()->routeIs('website.home'), 'icon' => 'home'],
                            ['label' => 'All Services', 'url' => route('website.services'), 'active' => request()->routeIs('website.services*'), 'icon' => 'grid'],
                            ['label' => 'My Bookings', 'url' => Route::has('customer.bookings') ? route('customer.bookings') : $loginUrl, 'active' => request()->routeIs('customer.bookings*'), 'icon' => 'calendar'],
                            ['label' => 'Mistri Da Care', 'subtitle' => 'Membership & Benefits', 'url' => route('customer.subscriptions'), 'active' => request()->routeIs('customer.subscriptions'), 'icon' => 'crown', 'badge' => $careBadge, 'badge_class' => $careBadgeClass],
                            ['label' => 'Offers & Coupons', 'url' => route('website.offers'), 'active' => request()->routeIs('website.offers'), 'icon' => 'tag'],
                            ['label' => 'How It Works', 'url' => route('website.page', 'how-it-works'), 'active' => request()->is('how-it-works'), 'icon' => 'layers'],
                            ['label' => 'About Mistri Da', 'url' => route('website.page', 'about-us'), 'active' => request()->is('about-us'), 'icon' => 'info'],
                            ['label' => 'Contact Us', 'url' => route('website.contact'), 'active' => request()->routeIs('website.contact'), 'icon' => 'mail'],
                        ];

                        $helpSubLinks = [
                            ['label' => 'FAQ', 'url' => route('website.page', 'faq'), 'active' => request()->is('faq')],
                            ['label' => 'Help Center', 'url' => route('website.contact'), 'active' => request()->routeIs('website.contact')],
                            ['label' => 'Raise a Support Ticket', 'url' => ($drawerUser && $drawerUser->hasRole('customer')) ? route('customer.dashboard') : $loginUrl, 'active' => false],
                        ];
                        $helpActive = request()->is('faq');

                        $legalMenuSlugs = array_keys(\App\Services\Admin\WebsiteCmsService::LEGAL_PAGES);
                        $legalMenuActive = collect($legalMenuSlugs)->contains(fn (string $s): bool => request()->is($s));
                        $publishedLegalTitles = \App\Models\CmsPage::query()
                            ->whereIn('slug', $legalMenuSlugs)
                            ->where('status', 'published')
                            ->pluck('title', 'slug')
                            ->all();
                    @endphp

                    @foreach ($drawerLinks as $dLink)
                        <a
                            href="{{ $dLink['url'] }}"
                            data-drawer-link
                            class="relative flex items-center justify-between gap-2.5 px-3.5 py-2.5 sm:py-3 transition {{ $dLink['active'] ? 'bg-[#FFF1E6] text-[#FF6B00] font-bold' : 'text-[#0A2540] hover:bg-slate-50 active:bg-slate-100' }}"
                        >
                            @if ($dLink['active'])
                                <span class="absolute left-0 top-1.5 bottom-1.5 w-1 rounded-r-full bg-[#FF6B00]" aria-hidden="true"></span>
                            @endif
                            <span class="flex items-center gap-3 min-w-0">
                                @if ($dLink['icon'] === 'crown')
                                    <span class="w-7 h-7 rounded-lg bg-[#FFF1E6] text-[#FF6B00] border border-[#FDE4C8] flex items-center justify-center shrink-0">
                                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/>
                                        </svg>
                                    </span>
                                @else
                                    <span class="{{ $dLink['active'] ? 'text-[#FF6B00]' : 'text-[#64748B]' }} shrink-0">
                                        @if ($dLink['icon'] === 'home')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/></svg>
                                        @elseif ($dLink['icon'] === 'grid')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/></svg>
                                        @elseif ($dLink['icon'] === 'calendar')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/></svg>
                                        @elseif ($dLink['icon'] === 'tag')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 9h.01M15 15h.01M9.5 14.5l5-5M4 7a2 2 0 012-2h12a2 2 0 012 2v2a2 2 0 100 4v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2a2 2 0 100-4V7z"/></svg>
                                        @elseif ($dLink['icon'] === 'layers')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/></svg>
                                        @elseif ($dLink['icon'] === 'info')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 16v-4m0-4h.01"/></svg>
                                        @elseif ($dLink['icon'] === 'mail')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2"/><path stroke-linecap="round" stroke-linejoin="round" d="M3 7l9 6 9-6"/></svg>
                                        @elseif ($dLink['icon'] === 'shield_alert')
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 3v5c0 4.97-2.99 8.84-7 10-4.01-1.16-7-5.03-7-10V6l7-3z"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01"/></svg>
                                        @else
                                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M9.5 9a2.5 2.5 0 015 0c0 1.5-2.5 2-2.5 3.5m0 3.5h.01"/></svg>
                                        @endif
                                    </span>
                                @endif
                                <span class="min-w-0">
                                    <span class="block truncate leading-tight">{{ $dLink['label'] }}</span>
                                    @if (! empty($dLink['subtitle']))
                                        <span class="block text-[10px] font-medium text-[#64748B] truncate leading-tight mt-0.5">{{ $dLink['subtitle'] }}</span>
                                    @endif
                                </span>
                            </span>
                            <span class="flex items-center gap-1.5 shrink-0">
                                @if (! empty($dLink['badge']))
                                    <span class="rounded-full px-2 py-0.5 text-[9px] font-extrabold tracking-wider {{ $dLink['badge_class'] }}">
                                        {{ $dLink['badge'] }}
                                    </span>
                                @endif
                                @if (! $dLink['active'])
                                    <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                @endif
                            </span>
                        </a>
                    @endforeach

                    {{-- Help & Support Accordion --}}
                    <details class="group" @if ($helpActive) open @endif>
                        <summary class="list-none cursor-pointer select-none flex items-center justify-between gap-2.5 px-3.5 py-2.5 sm:py-3 transition {{ $helpActive ? 'bg-[#FFF1E6] text-[#FF6B00] font-bold' : 'text-[#0A2540] hover:bg-slate-50 active:bg-slate-100' }}">
                            <span class="flex items-center gap-3 min-w-0">
                                <span class="{{ $helpActive ? 'text-[#FF6B00]' : 'text-[#64748B]' }} shrink-0">
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M9.5 9a2.5 2.5 0 015 0c0 1.5-2.5 2-2.5 3.5m0 3.5h.01"/></svg>
                                </span>
                                <span class="truncate leading-tight">Help &amp; Support</span>
                            </span>
                            <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200 group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </summary>
                        <div class="bg-[#F8FAFC] border-t border-slate-100 py-1.5 px-3 space-y-0.5">
                            @foreach ($helpSubLinks as $hLink)
                                <a href="{{ $hLink['url'] }}" data-drawer-link class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ $hLink['active'] ? 'bg-[#FFF1E6] text-[#FF6B00] font-bold' : 'text-[#0A2540]/85 hover:bg-white hover:text-[#FF6B00]' }}">
                                    <span class="truncate">{{ $hLink['label'] }}</span>
                                    <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                </a>
                            @endforeach
                        </div>
                    </details>

                    {{-- Legal & Policies Accordion --}}
                    <details class="group" @if ($legalMenuActive) open @endif>
                        <summary class="list-none cursor-pointer select-none flex items-center justify-between gap-2.5 px-3.5 py-2.5 sm:py-3 transition {{ $legalMenuActive ? 'bg-[#FFF1E6] text-[#FF6B00] font-bold' : 'text-[#0A2540] hover:bg-slate-50 active:bg-slate-100' }}">
                            <span class="flex items-center gap-3 min-w-0">
                                <span class="{{ $legalMenuActive ? 'text-[#FF6B00]' : 'text-[#64748B]' }} shrink-0">
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 3v6c0 4.5-3 7.8-7 9-4-1.2-7-4.5-7-9V6l7-3z"/></svg>
                                </span>
                                <span class="truncate leading-tight tracking-wide">LEGAL &amp; POLICIES</span>
                            </span>
                            <svg class="w-4 h-4 text-slate-400 shrink-0 transition-transform duration-200 group-open:rotate-90" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </summary>
                        <div class="bg-[#F8FAFC] border-t border-slate-100 py-1.5 px-3 space-y-0.5">
                            @foreach (\App\Services\Admin\WebsiteCmsService::LEGAL_PAGES as $lSlug => $lMeta)
                                @if (array_key_exists($lSlug, $publishedLegalTitles))
                                    @php
                                        $lTitle = $publishedLegalTitles[$lSlug] ?: $lMeta['title'];
                                        $lActive = request()->is($lSlug);
                                    @endphp
                                    <a href="{{ route('website.page', $lSlug) }}" data-drawer-link class="flex items-center justify-between rounded-xl px-3 py-2 text-xs font-semibold transition {{ $lActive ? 'bg-[#FFF1E6] text-[#FF6B00] font-bold' : 'text-[#0A2540]/85 hover:bg-white hover:text-[#FF6B00]' }}">
                                        <span class="truncate">{{ $lTitle }}</span>
                                        <svg class="w-3.5 h-3.5 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                                    </a>
                                @endif
                            @endforeach
                        </div>
                    </details>

                    @if ($drawerUser && $drawerUser->hasRole('customer'))
                        @php $safetyActive = request()->routeIs('customer.safety-complaints*'); @endphp
                        <a
                            href="{{ route('customer.safety-complaints') }}"
                            data-drawer-link
                            class="relative flex items-center justify-between gap-2.5 px-3.5 py-2.5 sm:py-3 transition {{ $safetyActive ? 'bg-[#FFF1E6] text-[#FF6B00] font-bold' : 'text-[#0A2540] hover:bg-slate-50 active:bg-slate-100' }}"
                        >
                            @if ($safetyActive)
                                <span class="absolute left-0 top-1.5 bottom-1.5 w-1 rounded-r-full bg-[#FF6B00]" aria-hidden="true"></span>
                            @endif
                            <span class="flex items-center gap-3 min-w-0">
                                <span class="{{ $safetyActive ? 'text-[#FF6B00]' : 'text-[#64748B]' }} shrink-0">
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="1.9" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 3v5c0 4.97-2.99 8.84-7 10-4.01-1.16-7-5.03-7-10V6l7-3z"/><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01"/></svg>
                                </span>
                                <span class="min-w-0">
                                    <span class="block truncate leading-tight">Safety &amp; Complaints</span>
                                    <span class="block text-[10px] font-medium text-[#64748B] truncate leading-tight mt-0.5">Report Misconduct / Safety Issue</span>
                                </span>
                            </span>
                            @if (! $safetyActive)
                                <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                            @endif
                        </a>
                    @endif
                </nav>
            </div>

            {{-- Premium Drawer Footer --}}
            <div class="pt-3 pb-5 text-center space-y-1.5 relative">
                <div class="flex items-center gap-3 px-2">
                    <span class="h-px flex-1 bg-slate-200"></span>
                    <svg class="w-5 h-5 text-[#FF6B00] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/>
                    </svg>
                    <span class="h-px flex-1 bg-slate-200"></span>
                </div>
                <p class="text-xs font-extrabold text-[#0A2540]">Trusted Home Services at Your Doorstep</p>
                <p class="text-[11px] font-medium text-[#64748B]">Mistri Da &bull; Home Services Made Easy</p>
            </div>
        </div>
    </div>

    {{-- Bottom Orange/Navy Curved Wave Decoration --}}
    <svg class="pointer-events-none w-full h-5 shrink-0" viewBox="0 0 360 22" fill="none" preserveAspectRatio="none" aria-hidden="true">
        <path d="M0 8C95 22 240 20 360 0V22H0V8Z" fill="#FF6B00"/>
        <path d="M270 16C310 12 340 6 360 0V22H235C248 20 260 18 270 16Z" fill="#061F36" opacity="0.9"/>
    </svg>
</aside>

<main>
    @yield('content')
</main>

@include('website.partials.footer')

@livewireScripts

{{-- Mobile Fixed Bottom Navigation (5 Primary Items: Home, Services, Bookings, Offers, Profile) --}}
@php
    $isHomeNav = request()->routeIs('website.home');
    $isServicesNav = request()->routeIs('website.services*', 'website.mistris.*');
    $isBookingsNav = request()->routeIs('customer.dashboard', 'customer.bookings.*');
    $isOffersNav = request()->routeIs('website.offers');
    $isProfileNav = request()->routeIs('customer.profile', 'customer.addresses', 'customer.payments', 'login');
    $bookingsNavUrl = auth()->check() && auth()->user()?->hasRole('customer')
        ? route('customer.dashboard')
        : (Route::has('login') ? route('login') : route('website.services'));
    $profileNavUrl = auth()->check() && auth()->user()?->hasRole('customer')
        ? route('customer.profile')
        : (Route::has('login') ? route('login') : route('website.contact'));
@endphp
<nav aria-label="Mobile Bottom Navigation" class="lg:hidden fixed bottom-0 inset-x-0 z-40 bg-white/95 backdrop-blur border-t border-slate-200 rounded-t-2xl shadow-[0_-4px_16px_rgba(10,37,64,0.08)] pb-[env(safe-area-inset-bottom)]">
    <div class="grid grid-cols-5 h-16 max-w-lg mx-auto px-1.5 py-1.5 gap-1">
        <a href="{{ route('website.home') }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl text-[10px] sm:text-[11px] font-bold transition {{ $isHomeNav ? 'bg-[#FFF4E8] text-[#FF6B00]' : 'text-[#0A2540]/80 hover:text-[#0A2540]' }}">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/>
            </svg>
            <span>Home</span>
        </a>

        <a href="{{ route('website.services') }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl text-[10px] sm:text-[11px] font-bold transition {{ $isServicesNav ? 'bg-[#FFF4E8] text-[#FF6B00]' : 'text-[#0A2540]/80 hover:text-[#0A2540]' }}">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <rect x="3" y="3" width="7" height="7" rx="1.5"/>
                <rect x="14" y="3" width="7" height="7" rx="1.5"/>
                <rect x="3" y="14" width="7" height="7" rx="1.5"/>
                <rect x="14" y="14" width="7" height="7" rx="1.5"/>
            </svg>
            <span>Services</span>
        </a>

        <a href="{{ $bookingsNavUrl }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl text-[10px] sm:text-[11px] font-bold transition {{ $isBookingsNav ? 'bg-[#FFF4E8] text-[#FF6B00]' : 'text-[#0A2540]/80 hover:text-[#0A2540]' }}">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <rect x="3" y="4" width="18" height="18" rx="2"/>
                <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
            </svg>
            <span>Bookings</span>
        </a>

        <a href="{{ Route::has('website.offers') ? route('website.offers') : route('website.home').'#offers' }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl text-[10px] sm:text-[11px] font-bold transition {{ $isOffersNav ? 'bg-[#FFF4E8] text-[#FF6B00]' : 'text-[#0A2540]/80 hover:text-[#0A2540]' }}">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 9h.01M15 15h.01M9.5 14.5l5-5M4 7a2 2 0 012-2h12a2 2 0 012 2v2a2 2 0 100 4v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2a2 2 0 100-4V7z"/>
            </svg>
            <span>Offers</span>
        </a>

        <a href="{{ $profileNavUrl }}" class="flex flex-col items-center justify-center gap-0.5 rounded-xl text-[10px] sm:text-[11px] font-bold transition {{ $isProfileNav ? 'bg-[#FFF4E8] text-[#FF6B00]' : 'text-[#0A2540]/80 hover:text-[#0A2540]' }}">
            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/>
            </svg>
            <span>Profile</span>
        </a>
    </div>
</nav>

<script>
(() => {
    const STORAGE_KEY = 'mistrida_selected_location';
    const REVERSE_GEOCODE_URL = @json(route('api.v1.website.reverse-geocode'));
    const DEFAULT_LABEL = 'Select Location';

    const mobileMenu = document.getElementById('website-mobile-menu');
    const mobileBackdrop = document.getElementById('website-mobile-drawer-backdrop');
    const mobileCloseBtn = document.getElementById('website-mobile-drawer-close');
    const mobileChangeLocBtn = document.getElementById('website-mobile-drawer-change-location');
    const menuToggles = document.querySelectorAll('[data-mobile-menu-toggle], #website-menu-toggle');
    let lastMenuTrigger = null;

    function openMobileDrawer(trigger) {
        if (!mobileMenu || !mobileBackdrop) return;
        lastMenuTrigger = trigger || null;
        mobileMenu.classList.remove('-translate-x-full');
        mobileMenu.classList.add('translate-x-0');
        mobileBackdrop.classList.remove('opacity-0', 'pointer-events-none');
        mobileBackdrop.classList.add('opacity-100', 'pointer-events-auto');
        document.documentElement.classList.add('overflow-hidden');
        document.body.classList.add('overflow-hidden');
        menuToggles.forEach((t) => t.setAttribute('aria-expanded', 'true'));
        if (mobileCloseBtn) {
            setTimeout(() => mobileCloseBtn.focus(), 50);
        }
    }

    function closeMobileDrawer() {
        if (!mobileMenu || !mobileBackdrop) return;
        mobileMenu.classList.add('-translate-x-full');
        mobileMenu.classList.remove('translate-x-0');
        mobileBackdrop.classList.add('opacity-0', 'pointer-events-none');
        mobileBackdrop.classList.remove('opacity-100', 'pointer-events-auto');
        document.documentElement.classList.remove('overflow-hidden');
        document.body.classList.remove('overflow-hidden');
        menuToggles.forEach((t) => t.setAttribute('aria-expanded', 'false'));
        if (lastMenuTrigger) {
            lastMenuTrigger.focus();
            lastMenuTrigger = null;
        }
    }

    menuToggles.forEach((toggle) => {
        toggle.addEventListener('click', (e) => {
            e.stopPropagation();
            if (mobileMenu && mobileMenu.classList.contains('translate-x-0')) {
                closeMobileDrawer();
            } else {
                openMobileDrawer(toggle);
            }
        });
    });

    if (mobileCloseBtn) {
        mobileCloseBtn.addEventListener('click', closeMobileDrawer);
    }
    if (mobileBackdrop) {
        mobileBackdrop.addEventListener('click', closeMobileDrawer);
    }
    if (mobileMenu) {
        mobileMenu.querySelectorAll('[data-drawer-link]').forEach((link) => {
            link.addEventListener('click', () => closeMobileDrawer());
        });
    }
    if (mobileChangeLocBtn) {
        mobileChangeLocBtn.addEventListener('click', () => {
            closeMobileDrawer();
            const locTrigger = document.querySelector('[data-location-trigger], #topbar-location-trigger');
            if (locTrigger) {
                setTimeout(() => locTrigger.click(), 120);
            }
        });
    }
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && mobileMenu && mobileMenu.classList.contains('translate-x-0')) {
            closeMobileDrawer();
        }
    });

    const popoverTrigger = document.getElementById('topbar-location-trigger');
    const popover = document.getElementById('topbar-location-popover');
    const clearBtn = document.getElementById('topbar-location-clear');
    const topbarCitySelect = document.getElementById('topbar-city-select');
    const statusBox = document.getElementById('location-status-message');

    function showStatus(text, isError = false) {
        if (!statusBox) return;
        statusBox.textContent = text;
        statusBox.classList.remove('hidden', 'bg-red-50', 'text-red-700', 'bg-emerald-50', 'text-emerald-700', 'bg-slate-100', 'text-slate-700');
        statusBox.classList.add(isError ? 'bg-red-50' : 'bg-emerald-50', isError ? 'text-red-700' : 'text-emerald-700');
    }

    function clearStatus() {
        if (!statusBox) return;
        statusBox.classList.add('hidden');
        statusBox.textContent = '';
    }

    function applyLocationState(label, cityValue = '') {
        const displayLabel = label && label.trim() !== '' ? label.trim() : DEFAULT_LABEL;
        document.querySelectorAll('[data-location-label]').forEach((el) => {
            el.textContent = displayLabel;
        });

        if (clearBtn) {
            clearBtn.classList.toggle('hidden', displayLabel === DEFAULT_LABEL);
        }

        const heroLocationSelect = document.getElementById('hero-location-select');
        if (heroLocationSelect) {
            const targetValue = cityValue || (displayLabel !== DEFAULT_LABEL ? displayLabel : '');
            if (targetValue !== '') {
                let existing = Array.from(heroLocationSelect.options).find(
                    (opt) => opt.value.toLowerCase() === targetValue.toLowerCase()
                );
                if (!existing) {
                    existing = document.createElement('option');
                    existing.value = targetValue;
                    existing.textContent = targetValue;
                    existing.dataset.dynamicLocation = 'true';
                    heroLocationSelect.insertBefore(existing, heroLocationSelect.options[1] || null);
                }
                heroLocationSelect.value = existing.value;
            } else {
                heroLocationSelect.value = '';
            }
        }

        if (topbarCitySelect) {
            const match = Array.from(topbarCitySelect.options).find(
                (opt) => opt.value.toLowerCase() === (cityValue || displayLabel).toLowerCase()
            );
            topbarCitySelect.value = match ? match.value : '';
        }

        try {
            if (displayLabel === DEFAULT_LABEL) {
                localStorage.removeItem(STORAGE_KEY);
            } else {
                localStorage.setItem(STORAGE_KEY, JSON.stringify({ label: displayLabel, city: cityValue || displayLabel }));
            }
        } catch (e) {}
    }

    async function persistLocationToServer(label, city, extra = {}, reloadAfter = false) {
        try {
            const token = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch('{{ route('website.location.save') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': token,
                },
                body: JSON.stringify({
                    label: label === DEFAULT_LABEL ? '' : label,
                    city: city || '',
                    service_area_id: extra.service_area_id ?? null,
                    latitude: extra.latitude ?? null,
                    longitude: extra.longitude ?? null,
                }),
            });
            if (reloadAfter && res.ok) {
                window.location.reload();
            }
        } catch (e) {}
    }

    async function detectCurrentLocation() {
        if (!navigator.geolocation) {
            showStatus('Geolocation is not supported by your browser. Please choose a city manually.', true);
            return;
        }

        const detectBtns = document.querySelectorAll('[data-detect-location-btn]');
        detectBtns.forEach((btn) => {
            btn.disabled = true;
            btn.classList.add('opacity-75', 'cursor-wait');
        });
        document.querySelectorAll('[data-location-label]').forEach((el) => {
            el.textContent = 'Detecting Location...';
        });
        clearStatus();

        navigator.geolocation.getCurrentPosition(
            async (position) => {
                try {
                    const response = await fetch(REVERSE_GEOCODE_URL, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                        },
                        body: JSON.stringify({
                            latitude: position.coords.latitude,
                            longitude: position.coords.longitude,
                        }),
                    });
                    const payload = await response.json();
                    if (!response.ok || !payload.success || !payload.data) {
                        throw new Error(payload.message || 'Unable to detect your location.');
                    }

                    if (!payload.data.in_coverage) {
                        const outMsg = payload.data.message || 'No service provider available in this location.';
                        applyLocationState('Outside Service Area', '');
                        await persistLocationToServer('', '', {
                            latitude: position.coords.latitude,
                            longitude: position.coords.longitude,
                        }, true);
                        showStatus(outMsg, true);
                        return;
                    }

                    const detectedLabel = payload.data.label || payload.data.service_area_name || payload.data.city;
                    const detectedCity = payload.data.city || detectedLabel;
                    applyLocationState(detectedLabel, detectedCity);
                    await persistLocationToServer(detectedLabel, detectedCity, {
                        service_area_id: payload.data.service_area_id,
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                    }, true);
                    showStatus(`Location set to ${detectedLabel}.`, false);
                    if (popover) {
                        setTimeout(() => popover.classList.add('hidden'), 900);
                    }
                } catch (err) {
                    applyLocationState(DEFAULT_LABEL, '');
                    showStatus(err.message || 'Location lookup failed. Please select a city manually.', true);
                } finally {
                    detectBtns.forEach((btn) => {
                        btn.disabled = false;
                        btn.classList.remove('opacity-75', 'cursor-wait');
                    });
                }
            },
            (error) => {
                applyLocationState(DEFAULT_LABEL, '');
                let message = 'Unable to detect your location. Please select a city manually.';
                if (error && error.code === error.PERMISSION_DENIED) {
                    message = 'Location permission was denied. Please choose your city manually.';
                } else if (error && error.code === error.TIMEOUT) {
                    message = 'Location request timed out. Please try again or select a city manually.';
                }
                showStatus(message, true);
                if (popover) {
                    popover.classList.remove('hidden');
                    popoverTrigger?.setAttribute('aria-expanded', 'true');
                }
                detectBtns.forEach((btn) => {
                    btn.disabled = false;
                    btn.classList.remove('opacity-75', 'cursor-wait');
                });
            },
            { enableHighAccuracy: false, timeout: 10000, maximumAge: 300000 }
        );
    }

    const PROMPT_KEY = 'mistri_da_location_prompted';
    const firstVisitPrompt = document.getElementById('first-visit-location-prompt');
    const firstVisitAllowBtn = document.getElementById('first-visit-allow-gps');
    const firstVisitManualBtn = document.getElementById('first-visit-manual-btn');
    const firstVisitDismissBtn = document.getElementById('first-visit-dismiss-btn');

    function markLocationPromptHandled() {
        try { localStorage.setItem(PROMPT_KEY, '1'); } catch (e) {}
        if (firstVisitPrompt) firstVisitPrompt.classList.add('hidden');
    }

    // Restore previously chosen location without prompting geolocation
    const serverLocation = @json($resolvedSavedLocation);
    let hasSavedLocation = false;
    if (serverLocation && serverLocation.label) {
        hasSavedLocation = true;
        applyLocationState(serverLocation.label, serverLocation.city || serverLocation.label);
    } else {
        try {
            const saved = localStorage.getItem(STORAGE_KEY);
            if (saved) {
                const parsed = JSON.parse(saved);
                if (parsed && parsed.label) {
                    hasSavedLocation = true;
                    applyLocationState(parsed.label, parsed.city || parsed.label);
                }
            }
        } catch (e) {}
    }

    if (!hasSavedLocation && firstVisitPrompt) {
        let alreadyPrompted = false;
        try { alreadyPrompted = localStorage.getItem(PROMPT_KEY) === '1'; } catch (e) {}
        if (!alreadyPrompted) {
            firstVisitPrompt.classList.remove('hidden');
        }
    }

    if (firstVisitAllowBtn) {
        firstVisitAllowBtn.addEventListener('click', () => {
            markLocationPromptHandled();
            detectCurrentLocation();
        });
    }
    if (firstVisitManualBtn) {
        firstVisitManualBtn.addEventListener('click', () => {
            markLocationPromptHandled();
            if (popover) {
                popover.classList.remove('hidden');
                popoverTrigger?.setAttribute('aria-expanded', 'true');
            }
        });
    }
    if (firstVisitDismissBtn) {
        firstVisitDismissBtn.addEventListener('click', () => markLocationPromptHandled());
    }

    const locationTriggers = document.querySelectorAll('[data-location-trigger]');
    if (locationTriggers.length > 0 && popover) {
        locationTriggers.forEach((trigger) => {
            trigger.addEventListener('click', (e) => {
                e.stopPropagation();
                const isHidden = popover.classList.toggle('hidden');
                locationTriggers.forEach((t) => t.setAttribute('aria-expanded', isHidden ? 'false' : 'true'));
            });
        });

        document.addEventListener('click', (e) => {
            const clickedTrigger = Array.from(locationTriggers).some((t) => t.contains(e.target));
            if (!popover.classList.contains('hidden') && !popover.contains(e.target) && !clickedTrigger) {
                popover.classList.add('hidden');
                locationTriggers.forEach((t) => t.setAttribute('aria-expanded', 'false'));
            }
        });
    }

    document.querySelectorAll('[data-detect-location-btn]').forEach((btn) => {
        btn.addEventListener('click', () => detectCurrentLocation());
    });

    if (topbarCitySelect) {
        topbarCitySelect.addEventListener('change', () => {
            if (topbarCitySelect.value) {
                applyLocationState(topbarCitySelect.value, topbarCitySelect.value);
                persistLocationToServer(topbarCitySelect.value, topbarCitySelect.value, {}, true);
                clearStatus();
                if (popover) popover.classList.add('hidden');
            }
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', () => {
            applyLocationState(DEFAULT_LABEL, '');
            persistLocationToServer('', '', {}, true);
            clearStatus();
        });
    }

    // Desktop Header Live Search
    const searchToggle = document.getElementById('desktop-header-search-toggle');
    const searchPanel = document.getElementById('desktop-header-search-panel');
    const searchInput = document.getElementById('desktop-header-search-input');
    const searchStatus = document.getElementById('desktop-header-search-status');
    const searchResults = document.getElementById('desktop-header-search-results');
    let searchTimer = null;

    function renderSearchGroup(title, items) {
        if (!items || items.length === 0) return '';
        const rows = items.map(item => `
            <a href="${item.url}" class="flex items-center justify-between gap-3 py-2 px-2 rounded-xl hover:bg-[#FFF4E8] transition">
                <div class="min-w-0">
                    <p class="text-xs font-bold text-[#0A2540] truncate">${item.name}</p>
                    <p class="text-[11px] text-slate-500 truncate">${item.context || ''}</p>
                </div>
                <span class="text-xs font-bold text-[#FF6B00] shrink-0">&rarr;</span>
            </a>
        `).join('');
        return `<div class="py-2"><p class="px-2 pb-1 text-[10px] font-extrabold uppercase tracking-wider text-slate-400">${title}</p>${rows}</div>`;
    }

    async function runHeaderSearch(query) {
        if (!searchStatus || !searchResults) return;
        const trimmed = query.trim();
        if (trimmed.length < 2) {
            searchStatus.textContent = 'Type at least 2 characters to search categories, subcategories, or services.';
            searchResults.innerHTML = '';
            return;
        }
        searchStatus.textContent = 'Searching...';
        try {
            const resp = await fetch(`/api/v1/website/search?q=${encodeURIComponent(trimmed)}`, { headers: { 'Accept': 'application/json' } });
            const json = await resp.json();
            if (!resp.ok || !json.success) {
                throw new Error(json.message || 'Search failed.');
            }
            const { categories = [], subcategories = [], services = [] } = json.data || {};
            const total = categories.length + subcategories.length + services.length;
            if (total === 0) {
                searchStatus.textContent = `No active results found for "${trimmed}".`;
                searchResults.innerHTML = '';
                return;
            }
            searchStatus.textContent = `${total} result${total === 1 ? '' : 's'} found`;
            searchResults.innerHTML =
                renderSearchGroup('Categories', categories) +
                renderSearchGroup('Subcategories', subcategories) +
                renderSearchGroup('Services', services);
        } catch (err) {
            searchStatus.textContent = err.message || 'Unable to search right now.';
            searchResults.innerHTML = '';
        }
    }

    if (searchToggle && searchPanel && searchInput) {
        searchToggle.addEventListener('click', (e) => {
            e.stopPropagation();
            const isHidden = searchPanel.classList.toggle('hidden');
            searchToggle.setAttribute('aria-expanded', isHidden ? 'false' : 'true');
            if (!isHidden) {
                setTimeout(() => searchInput.focus(), 50);
            }
        });

        searchInput.addEventListener('input', () => {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => runHeaderSearch(searchInput.value), 250);
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape' && !searchPanel.classList.contains('hidden')) {
                searchPanel.classList.add('hidden');
                searchToggle.setAttribute('aria-expanded', 'false');
            }
        });

        document.addEventListener('click', (e) => {
            if (!searchPanel.classList.contains('hidden') && !searchPanel.contains(e.target) && !searchToggle.contains(e.target)) {
                searchPanel.classList.add('hidden');
                searchToggle.setAttribute('aria-expanded', 'false');
            }
        });
    }

    const heroLocationSelect = document.getElementById('hero-location-select');
    if (heroLocationSelect) {
        heroLocationSelect.addEventListener('change', () => {
            if (heroLocationSelect.value === '__detect__') {
                heroLocationSelect.value = '';
                detectCurrentLocation();
            } else if (heroLocationSelect.value !== '') {
                applyLocationState(heroLocationSelect.value, heroLocationSelect.value);
            } else {
                applyLocationState(DEFAULT_LABEL, '');
            }
        });
    }
})();
</script>
</body>
</html>
