@extends('layouts.website')

@section('content')
@php
    $avgRating = $platformStats['average_rating'] ?? null;
    $reviewsCount = (int) ($platformStats['approved_reviews_count'] ?? 0);
    $featuredOffer = $offers->first();
    $heroSection = $sections->firstWhere('section_key', 'hero');
    $heroPayload = is_array($heroSection?->published_payload) ? $heroSection->published_payload : [];
    $cmsHeroTitle = trim((string) ($heroPayload['title'] ?? ''));
    $hasCustomHeroTitle = $cmsHeroTitle !== '' && $cmsHeroTitle !== 'Trusted Home Services at Your Doorstep';

    $categoryStyles = [
        ['bg' => 'bg-blue-50', 'text' => 'text-[#092D55]'],
        ['bg' => 'bg-amber-50', 'text' => 'text-[#FF7900]'],
        ['bg' => 'bg-sky-50', 'text' => 'text-sky-600'],
        ['bg' => 'bg-indigo-50', 'text' => 'text-indigo-600'],
        ['bg' => 'bg-emerald-50', 'text' => 'text-emerald-600'],
        ['bg' => 'bg-rose-50', 'text' => 'text-rose-600'],
        ['bg' => 'bg-orange-50', 'text' => 'text-orange-500'],
        ['bg' => 'bg-cyan-50', 'text' => 'text-cyan-600'],
    ];

    $resolveServiceImage = static function (string $name, ?string $categoryName = null): string {
        $haystack = strtolower($name.' '.($categoryName ?? ''));
        return match (true) {
            str_contains($haystack, 'electri') || str_contains($haystack, 'wiring') || str_contains($haystack, 'fan') => asset('images/website/service-electrical.jpg'),
            str_contains($haystack, 'plumb') || str_contains($haystack, 'pipe') || str_contains($haystack, 'tap') || str_contains($haystack, 'leak') => asset('images/website/service-plumbing.jpg'),
            str_contains($haystack, 'ac') || str_contains($haystack, 'air') || str_contains($haystack, 'hvac') || str_contains($haystack, 'cool') => asset('images/website/service-ac.jpg'),
            str_contains($haystack, 'paint') || str_contains($haystack, 'wall') => asset('images/website/service-painting.jpg'),
            str_contains($haystack, 'clean') || str_contains($haystack, 'deep') || str_contains($haystack, 'sofa') => asset('images/website/service-cleaning.jpg'),
            str_contains($haystack, 'cook') || str_contains($haystack, 'chef') || str_contains($haystack, 'kitchen') => asset('images/website/service-cooking.jpg'),
            str_contains($haystack, 'driver') || str_contains($haystack, 'transport') || str_contains($haystack, 'car') => asset('images/website/service-driver.jpg'),
            str_contains($haystack, 'patient') || str_contains($haystack, 'care') || str_contains($haystack, 'nurse') => asset('images/website/service-patient-care.jpg'),
            default => asset('images/website/service-appliance.jpg'),
        };
    };
@endphp

{{-- ========================================================= --}}
{{-- MOBILE HOMEPAGE (< lg): Matches Mobile Reference Layout   --}}
{{-- ========================================================= --}}
@php
    $mobileFirstName = auth()->check() ? explode(' ', trim((string) auth()->user()->name))[0] : null;
    $mobileAvatarUrl = \App\Support\CustomerAvatar::urlOrFallback(
        auth()->user(),
        \App\Support\MistriAvatar::url(auth()->user()?->gender ?? 'neutral')
    );
    $mobileCityQuery = request()->filled('city') ? ['city' => request()->string('city')->toString()] : [];
    $mobilePopularCategories = $categories->take(7);
    $mobileFeaturedServices = $services->take(6);
@endphp
<div class="lg:hidden bg-[#F8FAFC] px-3 sm:px-5 pt-3.5 pb-6 space-y-5">
    {{-- B. Customer Greeting --}}
    <section aria-label="Customer Greeting" class="flex items-center gap-3">
        <div class="relative w-11 h-11 shrink-0" aria-hidden="true">
            <div class="w-full h-full rounded-full p-[2px] bg-gradient-to-br from-[#FF8A1E] to-[#FF6B00] shadow-[0_3px_10px_rgba(10,37,64,0.16)]">
                <div class="w-full h-full rounded-full p-[1.5px] bg-white">
                    <div class="w-full h-full rounded-full overflow-hidden bg-[#071D33]">
                        <svg class="w-full h-full" viewBox="0 0 48 48" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <defs>
                                <radialGradient id="mistriNavyBg" cx="35%" cy="20%" r="78%">
                                    <stop offset="0%" stop-color="#1A5A96"/>
                                    <stop offset="55%" stop-color="#0A2540"/>
                                    <stop offset="100%" stop-color="#051424"/>
                                </radialGradient>
                                <linearGradient id="mistriWhiteSil" x1="24" y1="10" x2="24" y2="44" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#FFFFFF"/>
                                    <stop offset="100%" stop-color="#E2E8F0"/>
                                </linearGradient>
                                <linearGradient id="mistriOrangeArc" x1="12" y1="33" x2="38" y2="47" gradientUnits="userSpaceOnUse">
                                    <stop offset="0%" stop-color="#FF9A2E"/>
                                    <stop offset="55%" stop-color="#FF6B00"/>
                                    <stop offset="100%" stop-color="#D94E00"/>
                                </linearGradient>
                            </defs>
                            <circle cx="24" cy="24" r="24" fill="url(#mistriNavyBg)"/>
                            <circle cx="24" cy="18.5" r="7.5" fill="url(#mistriWhiteSil)"/>
                            <path d="M8.5 44.5C10.5 34.8 16.6 29.8 24 29.8C31.4 29.8 37.5 34.8 39.5 44.5C35.2 46.8 29.8 48 24 48C18.2 48 12.8 46.8 8.5 44.5Z" fill="url(#mistriWhiteSil)"/>
                            <path d="M10.5 44.8C15.5 36.2 27.5 33.2 38.5 39.2C36.8 44.6 30.8 48 24 48C18.7 48 14 46.8 10.5 44.8Z" fill="url(#mistriOrangeArc)"/>
                        </svg>
                    </div>
                </div>
            </div>
            <span class="absolute -bottom-0.5 -right-0.5 w-4.5 h-4.5 flex items-center justify-center drop-shadow-xs">
                <svg class="w-4.5 h-4.5" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M12 2.2L19.5 5.2V11.2C19.5 16.2 16.2 20.1 12 21.8C7.8 20.1 4.5 16.2 4.5 11.2V5.2L12 2.2Z" fill="#FF6B00" stroke="#FFFFFF" stroke-width="2"/>
                    <path d="M9 12.1L11.1 14.2L15.3 9.9" stroke="#FFFFFF" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </span>
        </div>
        <div class="min-w-0">
            <h1 class="text-base sm:text-lg font-extrabold text-[#0A2540] leading-tight truncate">
                @if($mobileFirstName)
                    Hello, {{ $mobileFirstName }}!
                @else
                    Welcome to Mistri Da!
                @endif
            </h1>
            <p class="text-xs text-slate-600 truncate">
                Book verified mistris for your home &amp; office.
            </p>
        </div>
    </section>

    {{-- C. Service Search --}}
    <section aria-label="Service Search">
        <form
            action="{{ route('website.services') }}"
            method="GET"
            class="bg-white rounded-2xl border border-slate-200/90 shadow-xs px-3 py-2 flex items-center gap-2"
        >
            <svg class="w-4.5 h-4.5 text-[#0A2540]/70 shrink-0" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                <circle cx="11" cy="11" r="7"/>
                <path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5"/>
            </svg>
            <input
                id="mobile-home-search"
                name="search"
                type="text"
                value="{{ request('search') }}"
                placeholder="Search services (e.g. electrician, plumber, cook...)"
                class="w-full min-w-0 bg-transparent text-xs sm:text-sm text-[#0A2540] placeholder:text-slate-400 focus:outline-none"
            >
            <button
                type="button"
                id="mobile-home-search-clear"
                aria-label="Clear search"
                class="{{ request()->filled('search') ? '' : 'hidden' }} w-6 h-6 rounded-full bg-slate-100 text-slate-500 hover:text-[#0A2540] flex items-center justify-center text-xs font-bold shrink-0"
            >
                &times;
            </button>
            <button
                type="submit"
                aria-label="Search services"
                class="rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white px-3 py-1.5 text-[11px] font-bold shrink-0 transition"
            >
                Go
            </button>
        </form>
    </section>

    {{-- D. Hero Banner --}}
    <section aria-label="Promotional Hero Banner" class="relative rounded-2xl overflow-hidden bg-gradient-to-br from-[#0A2540] via-[#0B2D50] to-[#0E3A66] text-white shadow-md">
        {{-- Right-side orange curve & professional illustration --}}
        <div class="absolute inset-y-0 right-0 w-[44%] pointer-events-none">
            <img
                src="{{ asset('images/website/hero-technician.jpg') }}"
                alt="Verified Home Service Professional"
                class="relative z-10 w-full h-full object-cover object-[78%_top]"
            >
            <svg class="absolute inset-y-0 -left-5 h-full w-14 z-20" viewBox="0 0 80 220" preserveAspectRatio="none" fill="none">
                <path d="M0 0H34C8 65 4 150 38 220H0V0Z" fill="#0A2540"/>
                <path d="M34 0H52C26 65 22 150 56 220H38C4 150 8 65 34 0Z" fill="#FF6B00"/>
            </svg>
        </div>

        <div class="relative z-30 w-[62%] p-4 sm:p-5 space-y-2.5">
            <h2 class="text-[17px] sm:text-xl font-extrabold leading-[1.15] tracking-tight">
                Trusted<br>Home Services<br>
                <span class="text-[#FF6B00]">At Your Doorstep</span>
            </h2>

            <div class="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-[10px] font-semibold text-white/90">
                <span class="inline-flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    Verified Mistris
                </span>
                <span class="inline-flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    Quality Service
                </span>
                <span class="inline-flex items-center gap-1">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    Transparent Pricing
                </span>
            </div>

            <div class="pt-0.5">
                <a href="{{ route('website.services', $mobileCityQuery) }}" class="inline-flex items-center gap-1.5 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-3.5 py-2 text-[11px] font-extrabold text-white shadow-sm transition">
                    <span>Book a Service Now</span>
                    <span>&rarr;</span>
                </a>
            </div>
        </div>
    </section>

    {{-- E. Quick Actions (4 Cards) --}}
    <section aria-label="Quick Actions" class="grid grid-cols-4 gap-2">
        <a href="{{ route('website.services', $mobileCityQuery) }}" class="rounded-2xl bg-white border border-slate-200/80 shadow-xs px-1.5 py-2.5 flex flex-col items-center justify-center text-center gap-1.5 hover:border-[#FF6B00]/50 transition">
            <span class="w-8 h-8 rounded-xl bg-orange-50 text-[#FF6B00] flex items-center justify-center">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <rect x="3" y="4" width="18" height="18" rx="2"/>
                    <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                </svg>
            </span>
            <span class="text-[10px] font-bold text-[#0A2540] leading-tight">Book a Service</span>
        </a>

        <a href="{{ route('website.contact') }}" class="rounded-2xl bg-rose-50/80 border border-rose-200/70 shadow-xs px-1.5 py-2.5 flex flex-col items-center justify-center text-center gap-1.5 hover:border-rose-300 transition">
            <span class="w-8 h-8 rounded-xl bg-white text-rose-600 flex items-center justify-center shadow-2xs">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M13 2L4.5 13.5H11L10 22L19.5 10.5H13L13 2Z"/>
                </svg>
            </span>
            <span class="text-[10px] font-bold text-[#0A2540] leading-tight">Emergency Service</span>
        </a>

        <a href="{{ route('website.services', $mobileCityQuery) }}" class="rounded-2xl bg-emerald-50/80 border border-emerald-200/70 shadow-xs px-1.5 py-2.5 flex flex-col items-center justify-center text-center gap-1.5 hover:border-emerald-300 transition">
            <span class="w-8 h-8 rounded-xl bg-white text-emerald-600 flex items-center justify-center shadow-2xs">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
                </svg>
            </span>
            <span class="text-[10px] font-bold text-[#0A2540] leading-tight">Verified Mistris</span>
        </a>

        <a href="{{ route('website.contact') }}" class="rounded-2xl bg-blue-50/80 border border-blue-200/70 shadow-xs px-1.5 py-2.5 flex flex-col items-center justify-center text-center gap-1.5 hover:border-blue-300 transition">
            <span class="w-8 h-8 rounded-xl bg-white text-blue-700 flex items-center justify-center shadow-2xs">
                <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 14v-3a9 9 0 0118 0v3M4 14h2a1 1 0 011 1v3a1 1 0 01-1 1H5a2 2 0 01-2-2v-2a1 1 0 011-1zm14 0h2a1 1 0 011 1v2a2 2 0 01-2 2h-1a1 1 0 01-1-1v-3a1 1 0 011-1z"/>
                </svg>
            </span>
            <span class="text-[10px] font-bold text-[#0A2540] leading-tight">Help &amp; Support</span>
        </a>
    </section>

    {{-- Mobile Promotional Stats Strip (2x2 Grid) - hidden below desktop --}}
    <section aria-label="Platform Highlights" class="hidden rounded-2xl bg-[#092D55] text-white p-4 shadow-md">
        <div class="grid grid-cols-2 gap-3.5">
            <div class="flex items-center gap-2.5">
                <svg class="w-6 h-6 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-4-4h-1m-4 6H2v-2a4 4 0 014-4h7a4 4 0 014 4v2zm-4-10a4 4 0 11-8 0 4 4 0 018 0zm8 1a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                <div>
                    <p class="text-base font-extrabold leading-none">10K+</p>
                    <p class="text-[10px] text-white/80 mt-0.5">Happy Customers</p>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <svg class="w-6 h-6 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                <div>
                    <p class="text-base font-extrabold leading-none">500+</p>
                    <p class="text-[10px] text-white/80 mt-0.5">Verified Mistris</p>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <svg class="w-6 h-6 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                <div>
                    <p class="text-base font-extrabold leading-none">5K+</p>
                    <p class="text-[10px] text-white/80 mt-0.5">Services Completed</p>
                </div>
            </div>
            <div class="flex items-center gap-2.5">
                <svg class="w-6 h-6 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"/></svg>
                <div>
                    <p class="text-base font-extrabold leading-none">100+</p>
                    <p class="text-[10px] text-white/80 mt-0.5">Active Services</p>
                </div>
            </div>
        </div>
    </section>

    {{-- F. Popular Services (2-Row Mobile Grid) --}}
    <section aria-label="Popular Services" class="space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-[15px] font-extrabold text-[#0A2540]">Popular Services</h2>
            <a href="{{ route('website.services', $mobileCityQuery) }}" class="text-xs font-bold text-[#FF6B00] hover:underline">
                View All &rarr;
            </a>
        </div>

        @if($mobilePopularCategories->isNotEmpty())
            <div class="grid grid-cols-4 gap-2">
                @foreach($mobilePopularCategories as $idx => $cat)
                    @php
                        $catStyle = $categoryStyles[$idx % count($categoryStyles)];
                        $catImg = method_exists($cat, 'imageUrl') ? $cat->imageUrl() : null;
                        $catNameLower = strtolower($cat->name);
                    @endphp
                    <a href="{{ route('website.services.show', array_merge(['slug' => $cat->slug], $mobileCityQuery)) }}"
                       class="rounded-2xl bg-white border border-slate-200/80 shadow-xs px-1 py-2 flex flex-col items-center justify-start text-center gap-1.5 min-w-0 hover:border-[#FF6B00]/60 transition">
                        @if($catImg)
                            <img src="{{ $catImg }}" alt="{{ $cat->name }}" class="w-9 h-9 rounded-xl object-cover bg-slate-100 shrink-0">
                        @else
                            <span class="w-9 h-9 rounded-xl {{ $catStyle['bg'] }} {{ $catStyle['text'] }} flex items-center justify-center shrink-0">
                                @if(str_contains($catNameLower, 'electri'))
                                    <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 24 24"><path d="M13 2L4.5 13.5H11L10 22L19.5 10.5H13L13 2Z"/></svg>
                                @elseif(str_contains($catNameLower, 'plumb'))
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l-2 2m0 0l-5 5a2.828 2.828 0 104 4l5-5m-2-6l2-2m-2 2l4 4m-9 3v3"/></svg>
                                @elseif(str_contains($catNameLower, 'ac') || str_contains($catNameLower, 'appliance'))
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="8" rx="2"/><path stroke-linecap="round" d="M7 17v2m5-2v3m5-3v2"/></svg>
                                @elseif(str_contains($catNameLower, 'cook'))
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 14h12v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm1-2a4 4 0 011-7.874A4.5 4.5 0 0116.5 4.126 4 4 0 0117 12H7z"/></svg>
                                @else
                                    <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                                @endif
                            </span>
                        @endif
                        <span class="text-[9.5px] sm:text-[10px] font-bold text-[#0A2540] leading-tight line-clamp-2 w-full">
                            {{ $cat->name }}
                        </span>
                    </a>
                @endforeach

                <a href="{{ route('website.services', $mobileCityQuery) }}"
                   class="rounded-2xl bg-[#FFF4E8] border border-[#FF6B00]/30 shadow-xs px-1 py-2 flex flex-col items-center justify-start text-center gap-1.5 min-w-0 hover:border-[#FF6B00] transition">
                    <span class="w-9 h-9 rounded-xl bg-white text-[#FF6B00] flex items-center justify-center shrink-0">
                        <svg class="w-4.5 h-4.5" fill="currentColor" viewBox="0 0 24 24">
                            <rect x="4" y="4" width="7" height="7" rx="1.5"/>
                            <rect x="13" y="4" width="7" height="7" rx="1.5"/>
                            <rect x="4" y="13" width="7" height="7" rx="1.5"/>
                            <rect x="13" y="13" width="7" height="7" rx="1.5"/>
                        </svg>
                    </span>
                    <span class="text-[9.5px] sm:text-[10px] font-bold text-[#0A2540] leading-tight">
                        More Services
                    </span>
                </a>
            </div>
        @endif
    </section>

    {{-- G. Special Offers (Shown only when eligible active non-expired offers exist) --}}
    @if($offers->isNotEmpty())
        <section aria-label="Special Offers" class="rounded-2xl bg-gradient-to-r from-[#FFF4E8] via-[#FFECD9] to-[#FFE4CC] border border-[#FF6B00]/25 p-3.5 shadow-xs flex items-center justify-between gap-2.5">
            <div class="flex items-center gap-2.5 min-w-0">
                <img src="{{ asset('images/website/offers-gift.jpg') }}" alt="Special Offers" class="w-11 h-11 rounded-xl object-cover shadow-xs shrink-0">
                <div class="min-w-0">
                    <h2 class="text-xs sm:text-sm font-extrabold text-[#0A2540] truncate">Special Offers for You</h2>
                    <p class="text-[11px] text-slate-600 truncate">Save more on home services</p>
                </div>
            </div>
            <a href="{{ route('website.offers') }}" class="shrink-0 rounded-xl bg-white border border-[#FF6B00]/40 px-3 py-2 text-[11px] font-extrabold text-[#FF6B00] shadow-2xs hover:bg-[#FF6B00] hover:text-white transition">
                View Offers &rarr;
            </a>
        </section>
    @endif

    {{-- H. Featured Services (6 Cards, Actual Mistri-Specific Starting Prices) --}}
    <x-website.service-showcase-section
        title="Featured Services"
        :view-all-url="route('website.services', $mobileCityQuery)"
        :services="$mobileFeaturedServices"
        :starting-prices="$featuredStartingPrices"
        variant="mobile"
    />

    {{-- Additional 4 Service Showcase Sections (Up to 6 Cards Each) --}}
    @foreach($showcaseSections ?? [] as $showcase)
        <x-website.service-showcase-section
            :title="$showcase['title']"
            :view-all-url="$showcase['view_all_url']"
            :services="$showcase['services']"
            :starting-prices="$featuredStartingPrices"
            variant="mobile"
        />
    @endforeach

    {{-- I. Why Choose Mistri Da? --}}
    <section aria-label="Why Choose Mistri Da" class="space-y-2.5">
        <h2 class="text-[15px] font-extrabold text-[#0A2540]">Why Choose Mistri Da?</h2>
        <div class="grid grid-cols-4 gap-2 text-center bg-white rounded-2xl border border-slate-200/80 p-3 shadow-xs">
            <div class="flex flex-col items-center gap-1.5">
                <span class="w-8 h-8 rounded-full bg-orange-50 text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                </span>
                <span class="text-[9.5px] font-bold text-[#0A2540] leading-tight">Verified Professionals</span>
            </div>
            <div class="flex flex-col items-center gap-1.5">
                <span class="w-8 h-8 rounded-full bg-orange-50 text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"/></svg>
                </span>
                <span class="text-[9.5px] font-bold text-[#0A2540] leading-tight">Rated &amp; Reviewed</span>
            </div>
            <div class="flex flex-col items-center gap-1.5">
                <span class="w-8 h-8 rounded-full bg-orange-50 text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33"/></svg>
                </span>
                <span class="text-[9.5px] font-bold text-[#0A2540] leading-tight">Fair &amp; Transparent Pricing</span>
            </div>
            <div class="flex flex-col items-center gap-1.5">
                <span class="w-8 h-8 rounded-full bg-orange-50 text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/></svg>
                </span>
                <span class="text-[9.5px] font-bold text-[#0A2540] leading-tight">On-Time Service</span>
            </div>
        </div>
    </section>

    {{-- Lower Section A: How It Works? --}}
    <section aria-label="How It Works" class="space-y-2.5">
        <div>
            <h2 class="text-[15px] font-extrabold text-[#0A2540]">How It Works?</h2>
            <p class="text-[11px] text-slate-600 mt-0.5">Book a verified mistri in just 3 simple steps.</p>
        </div>

        <div class="flex items-stretch justify-between gap-1.5">
            <div class="flex-1 rounded-2xl bg-sky-50/90 border border-sky-200/70 p-2.5 text-center flex flex-col items-center justify-center gap-1.5 shadow-2xs min-w-0">
                <span class="w-8 h-8 rounded-xl bg-white text-[#0A2540] flex items-center justify-center shadow-2xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="6" y="2" width="12" height="20" rx="2"/><circle cx="12" cy="11" r="2.5"/></svg>
                </span>
                <span class="text-[10px] font-extrabold text-[#0A2540] leading-tight">1. Choose Service</span>
            </div>

            <div class="flex items-center text-[#FF6B00] font-extrabold text-xs shrink-0">&rarr;</div>

            <div class="flex-1 rounded-2xl bg-orange-50/90 border border-orange-200/70 p-2.5 text-center flex flex-col items-center justify-center gap-1.5 shadow-2xs min-w-0">
                <span class="w-8 h-8 rounded-xl bg-white text-[#FF6B00] flex items-center justify-center shadow-2xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/></svg>
                </span>
                <span class="text-[10px] font-extrabold text-[#0A2540] leading-tight">2. Book Mistri</span>
            </div>

            <div class="flex items-center text-[#FF6B00] font-extrabold text-xs shrink-0">&rarr;</div>

            <div class="flex-1 rounded-2xl bg-emerald-50/90 border border-emerald-200/70 p-2.5 text-center flex flex-col items-center justify-center gap-1.5 shadow-2xs min-w-0">
                <span class="w-8 h-8 rounded-xl bg-white text-emerald-600 flex items-center justify-center shadow-2xs">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </span>
                <span class="text-[10px] font-extrabold text-[#0A2540] leading-tight">3. Get It Done</span>
            </div>
        </div>
    </section>

    {{-- Lower Section B: Service at Your Location --}}
    <section aria-label="Service at Your Location" class="relative rounded-2xl overflow-hidden bg-[#0A2540] text-white shadow-md p-4 flex items-center justify-between gap-3">
        <div class="relative z-10 w-16 h-16 rounded-2xl bg-white/10 border border-white/15 flex items-center justify-center shrink-0">
            <svg class="w-9 h-9 text-[#FF6B00]" fill="currentColor" viewBox="0 0 24 24">
                <path d="M12 2C8.13 2 5 5.13 5 9c0 5.25 7 13 7 13s7-7.75 7-13c0-3.87-3.13-7-7-7zm0 9.5a2.5 2.5 0 110-5 2.5 2.5 0 010 5z"/>
            </svg>
        </div>
        <div class="relative z-10 flex-1 min-w-0 space-y-1.5">
            <h2 class="text-sm sm:text-base font-extrabold leading-tight">
                Service at Your <span class="text-[#FF6B00]">Location</span>
            </h2>
            <p class="text-[11px] text-white/80 leading-snug">
                Professional mistris, now near you.
            </p>
            <button
                type="button"
                data-location-trigger
                aria-expanded="false"
                aria-controls="topbar-location-popover"
                class="inline-flex items-center gap-1.5 rounded-xl bg-white hover:bg-slate-50 px-3.5 py-1.5 text-[11px] font-extrabold text-[#0A2540] shadow-xs transition cursor-pointer"
            >
                <span>Update Location</span>
                <span class="text-[#FF6B00]">&rarr;</span>
            </button>
        </div>
    </section>

    {{-- Lower Section C: What Our Customers Say (Real Database Reviews Only) --}}
    <section aria-label="What Our Customers Say" class="space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <h2 class="text-[15px] font-extrabold text-[#0A2540]">What Our Customers Say</h2>
            <a href="{{ route('website.services', $mobileCityQuery) }}" class="text-xs font-bold text-[#FF6B00] hover:underline">
                View All &rarr;
            </a>
        </div>

        @if($testimonials->isNotEmpty())
            <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                @foreach($testimonials->take(3) as $review)
                    @php
                        $reviewerAvatar = \App\Support\MistriAvatar::url($review->customer?->gender ?? 'neutral');
                        $isVerifiedBookingReview = $review->booking_id !== null;
                    @endphp
                    <article class="shrink-0 snap-start w-[88%] sm:w-[70%] bg-white rounded-2xl border border-slate-200/80 p-3.5 shadow-xs space-y-2">
                        <div class="flex items-center gap-2.5">
                            <img src="{{ $reviewerAvatar }}" alt="{{ $review->customer?->name ?? 'Customer' }}" class="w-10 h-10 rounded-full object-cover border border-slate-200 bg-slate-50 shrink-0">
                            <div class="min-w-0">
                                <p class="text-xs font-extrabold text-[#0A2540] truncate">{{ $review->customer?->name ?? 'Mistri Da Customer' }}</p>
                                <div class="flex items-center gap-1.5 text-[10px]">
                                    <span class="font-bold text-[#FF6B00]">&#9733; {{ number_format((float) $review->rating, 1) }}</span>
                                    @if($isVerifiedBookingReview)
                                        <span class="text-slate-500 font-semibold">(Verified Customer)</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-600 leading-relaxed line-clamp-3">
                            &ldquo;{{ $review->comment }}&rdquo;
                        </p>
                    </article>
                @endforeach
            </div>
        @else
            <div class="bg-white rounded-2xl border border-slate-200/80 p-4 shadow-xs text-center">
                <p class="text-xs font-bold text-[#0A2540]">Verified Customer Reviews</p>
                <p class="mt-1 text-[11px] text-slate-600">Real ratings and feedback from completed bookings will appear here.</p>
            </div>
        @endif
    </section>

    {{-- Lower Section D: More Offers & Savings (Only when active non-expired offers exist) --}}
    @if($offers->isNotEmpty())
        <section aria-label="More Offers and Savings" class="rounded-2xl bg-gradient-to-r from-[#FFF4E8] to-[#FFE9D6] border border-[#FF6B00]/25 p-3.5 shadow-xs flex items-center justify-between gap-2.5">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="w-10 h-10 rounded-xl bg-[#FF6B00] text-white flex items-center justify-center font-extrabold text-sm shadow-xs shrink-0">%</span>
                <div class="min-w-0">
                    <h2 class="text-xs sm:text-sm font-extrabold text-[#0A2540] truncate">More Offers &amp; Savings</h2>
                    <p class="text-[11px] text-slate-600 truncate">Exciting deals on home services</p>
                </div>
            </div>
            <a href="{{ route('website.offers') }}" class="shrink-0 rounded-xl bg-white border border-[#FF6B00]/40 px-3 py-2 text-[11px] font-extrabold text-[#FF6B00] shadow-2xs hover:bg-[#FF6B00] hover:text-white transition">
                Explore Offers &rarr;
            </a>
        </section>
    @endif

    {{-- Lower Section E: Explore More Categories (Remaining eligible categories, no duplication) --}}
    @php
        $moreMobileCategories = $categories->slice(7, 4);
    @endphp
    @if($moreMobileCategories->isNotEmpty() || $categories->count() > 7)
        <section aria-label="Explore More Categories" class="space-y-2.5">
            <h2 class="text-[15px] font-extrabold text-[#0A2540]">Explore More Categories</h2>
            <div class="grid grid-cols-5 gap-1.5 sm:gap-2">
                @foreach($moreMobileCategories as $idx => $extraCat)
                    @php
                        $extraStyle = $categoryStyles[($idx + 7) % count($categoryStyles)];
                        $extraImg = method_exists($extraCat, 'imageUrl') ? $extraCat->imageUrl() : null;
                    @endphp
                    <a href="{{ route('website.services.show', array_merge(['slug' => $extraCat->slug], $mobileCityQuery)) }}"
                       class="rounded-2xl bg-white border border-slate-200/80 shadow-xs px-1 py-2 flex flex-col items-center justify-start text-center gap-1.5 min-w-0 hover:border-[#FF6B00]/60 transition">
                        @if($extraImg)
                            <img src="{{ $extraImg }}" alt="{{ $extraCat->name }}" class="w-8 h-8 rounded-xl object-cover bg-slate-100 shrink-0">
                        @else
                            <span class="w-8 h-8 rounded-xl {{ $extraStyle['bg'] }} {{ $extraStyle['text'] }} flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                            </span>
                        @endif
                        <span class="text-[9px] sm:text-[10px] font-bold text-[#0A2540] leading-tight line-clamp-2 w-full">
                            {{ $extraCat->name }}
                        </span>
                    </a>
                @endforeach

                <a href="{{ route('website.services', $mobileCityQuery) }}"
                   class="rounded-2xl bg-[#FFF4E8] border border-[#FF6B00]/30 shadow-xs px-1 py-2 flex flex-col items-center justify-start text-center gap-1.5 min-w-0 hover:border-[#FF6B00] transition">
                    <span class="w-8 h-8 rounded-xl bg-white text-[#FF6B00] flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24">
                            <rect x="4" y="4" width="7" height="7" rx="1.5"/>
                            <rect x="13" y="4" width="7" height="7" rx="1.5"/>
                            <rect x="4" y="13" width="7" height="7" rx="1.5"/>
                            <rect x="13" y="13" width="7" height="7" rx="1.5"/>
                        </svg>
                    </span>
                    <span class="text-[9px] sm:text-[10px] font-bold text-[#0A2540] leading-tight">More Services</span>
                </a>
            </div>
        </section>
    @endif

    {{-- Lower Section G: Final Brand Closing Line (Replaces traditional mobile footer; Get the Mistri Da App removed on mobile) --}}
    <section aria-label="Brand Closing" class="pt-3 pb-2 flex items-center justify-center gap-2.5 text-center">
        <span class="h-0.5 w-6 rounded-full bg-[#FF6B00]/50"></span>
        <p class="text-xs font-extrabold text-[#0A2540]">
            Made with <span class="text-[#FF6B00]" aria-hidden="true">&#10084;&#65039;</span> for Better Home Services
        </p>
        <span class="h-0.5 w-6 rounded-full bg-[#FF6B00]/50"></span>
    </section>
</div>

<script>
(() => {
    const input = document.getElementById('mobile-home-search');
    const clearBtn = document.getElementById('mobile-home-search-clear');
    if (!input || !clearBtn) return;

    const syncClear = () => {
        clearBtn.classList.toggle('hidden', input.value.trim().length === 0);
    };
    input.addEventListener('input', syncClear);
    clearBtn.addEventListener('click', () => {
        input.value = '';
        syncClear();
        input.focus();
    });
    syncClear();
})();
</script>

{{-- ========================================================= --}}
{{-- DESKTOP HOMEPAGE (lg+): Preserved Unchanged               --}}
{{-- ========================================================= --}}
<div class="hidden lg:block">
{{-- 1. HERO SECTION --}}
<section class="relative bg-[#092D55] overflow-hidden">
    {{-- Right-side warm interior & curved orange sweep (Desktop) --}}
    <div class="hidden lg:block absolute inset-y-0 right-0 w-[48%] pointer-events-none">
        <div class="absolute inset-0 bg-gradient-to-br from-[#F8FAFC] via-[#EEF2F6] to-[#E2E8F0]"></div>
        <img
            src="{{ asset('images/website/hero-technician.jpg') }}"
            alt="Verified Mistri Da Technician"
            class="relative z-10 w-full h-full object-cover object-top"
        >
        {{-- Curved Navy + Orange separator arc on the left edge of the photo --}}
        <svg class="absolute inset-y-0 -left-16 h-full w-44 z-20" viewBox="0 0 180 500" preserveAspectRatio="none" fill="none">
            <path d="M0 0H125C62 140 52 340 132 500H0V0Z" fill="#092D55"/>
            <path d="M125 0H156C94 140 84 340 164 500H132C52 340 62 140 125 0Z" fill="#FF7900"/>
        </svg>
    </div>

    {{-- Bottom decorative orange wave --}}
    <div class="hidden lg:block absolute bottom-0 left-0 right-0 h-5 pointer-events-none z-20">
        <svg class="w-full h-full" viewBox="0 0 1440 32" preserveAspectRatio="none" fill="none">
            <path d="M0 24C140 4 280 28 450 28H1080C1220 28 1340 6 1440 20V32H0V24Z" fill="#FF7900"/>
        </svg>
    </div>

    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 relative z-30">
        {{-- Mobile Compact Greeting (hidden on lg+ desktop) --}}
        <div class="lg:hidden pt-5 pb-1 flex items-center justify-between gap-2 text-white">
            <div>
                <p class="text-xs text-white/75 font-medium">
                    {{ auth()->check() ? 'Welcome back, '.explode(' ', trim((string) auth()->user()->name))[0] : 'Welcome to Mistri Da' }}
                </p>
                <p class="text-sm font-bold text-white">Trusted Local Professionals Near You</p>
            </div>
            <a href="{{ route('website.offers') }}" class="shrink-0 rounded-full bg-[#FF6B00] px-3 py-1 text-[11px] font-bold text-white">
                Offers
            </a>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center py-6 sm:py-10 lg:py-14 lg:min-h-[455px]">
            {{-- Left Column --}}
            <div class="lg:col-span-7">
                <div class="inline-flex items-center gap-2 bg-[#E67000] text-white text-xs sm:text-[13px] font-semibold px-3.5 py-1.5 rounded-full shadow-sm">
                    <span class="w-4 h-4 rounded-full bg-white text-[#E67000] inline-flex items-center justify-center">
                        <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                    </span>
                    <span>Verified &bull; Reliable &bull; Professional</span>
                </div>

                <h1 class="mt-4 sm:mt-5 text-[28px] sm:text-[44px] lg:text-[50px] font-extrabold text-white leading-[1.12] tracking-tight">
                    @if($hasCustomHeroTitle)
                        {{ $cmsHeroTitle }}
                    @else
                        Book Trusted Mistris for<br>
                        All Your
                        <span class="text-[#FF8A00] relative inline-block">
                            Home Services
                            <svg class="absolute -bottom-1.5 left-0 w-full h-2.5 text-[#FF8A00]" viewBox="0 0 220 12" fill="none">
                                <path d="M2 9.5C58 2.5 152 1.5 218 8.5" stroke="currentColor" stroke-width="3.5" stroke-linecap="round"/>
                            </svg>
                        </span>
                    @endif
                </h1>

                <p class="mt-3.5 text-[15px] sm:text-[17px] text-white/90 font-medium">
                    Repair &bull; Install &bull; Maintain &bull; Clean &ndash; All in One Platform
                </p>

                {{-- Unified Search Pill --}}
                <form
                    action="{{ route('website.services') }}"
                    method="GET"
                    class="mt-6 bg-white rounded-2xl p-2 shadow-2xl flex flex-col sm:flex-row items-stretch sm:items-center gap-2 max-w-[660px]"
                >
                    <div class="sm:w-[37%] flex items-center gap-2 px-3 py-1.5 sm:border-r sm:border-slate-200">
                        <svg class="w-4 h-4 text-[#092D55] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.75-5.686-6.75-11.25a6.75 6.75 0 1113.5 0C18.75 15.314 12 21 12 21z"/>
                            <circle cx="12" cy="9.75" r="2.25"/>
                        </svg>
                        <select
                            id="hero-location-select"
                            name="city"
                            aria-label="Select your location"
                            class="w-full text-sm font-medium text-slate-700 bg-transparent focus:outline-none cursor-pointer truncate"
                        >
                            <option value="">Select your location</option>
                            <option value="__detect__">Detect My Location</option>
                            @foreach($cities as $city)
                                <option value="{{ $city->name }}">{{ $city->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex-1 flex items-center gap-2 px-3 py-1.5">
                        <svg class="w-4 h-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <circle cx="11" cy="11" r="7"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5"/>
                        </svg>
                        <input
                            id="hero-service-search"
                            name="search"
                            type="text"
                            placeholder="Search for a service (e.g., AC repair, plumbing...)"
                            class="w-full text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none bg-transparent"
                        >
                    </div>

                    <button
                        type="submit"
                        class="bg-[#FF7900] hover:bg-[#e56d00] text-white font-semibold text-sm px-6 py-3 rounded-xl transition shadow-sm shrink-0 cursor-pointer"
                    >
                        Search
                    </button>
                </form>

                {{-- 4 Trust Indicators --}}
                <div class="mt-6 grid grid-cols-2 sm:flex sm:flex-wrap items-center gap-x-6 gap-y-3 text-white/95 text-xs sm:text-[13px] font-medium">
                    <div class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4 text-white/90 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                        <span>Verified Mistris</span>
                    </div>
                    <div class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4 text-white/90 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Transparent Pricing</span>
                    </div>
                    <div class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4 text-white/90 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6l4 2m6-2a10 10 0 11-20 0 10 10 0 0120 0z"/></svg>
                        <span>On-Time Service</span>
                    </div>
                    <div class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4 text-white/90 shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 14v-3a9 9 0 0118 0v3M4 14h2a1 1 0 011 1v3a1 1 0 01-1 1H5a2 2 0 01-2-2v-2a1 1 0 011-1zm14 0h2a1 1 0 011 1v2a2 2 0 01-2 2h-1a1 1 0 01-1-1v-3a1 1 0 011-1z"/></svg>
                        <span>Dedicated Support</span>
                    </div>
                </div>
            </div>

            {{-- Right Column (Mobile/Tablet Photo + Desktop Floating Trust/Rating Card) --}}
            <div class="lg:col-span-5 relative flex flex-col items-end justify-center min-h-[220px] lg:min-h-[380px]">
                {{-- Mobile/Tablet technician image --}}
                <div class="lg:hidden relative w-full rounded-2xl overflow-hidden border-2 border-[#FF7900]/70 shadow-2xl">
                    <img
                        src="{{ asset('images/website/hero-technician.jpg') }}"
                        alt="Verified Mistri Da Technician"
                        class="w-full h-64 sm:h-72 object-cover object-top"
                    >
                </div>

                {{-- Floating Trust / Rating Card --}}
                <div class="mt-4 lg:mt-0 lg:mb-24 bg-white/95 backdrop-blur rounded-2xl shadow-2xl border border-slate-100 px-5 py-3.5 text-center self-end">
                    @if($avgRating !== null && $reviewsCount > 0)
                        <div class="flex items-center justify-center gap-1.5 text-2xl font-extrabold text-[#092D55]">
                            <svg class="w-6 h-6 text-[#FFB800]" fill="currentColor" viewBox="0 0 20 20">
                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                            </svg>
                            <span>{{ number_format($avgRating, 1) }}/5</span>
                        </div>
                        <p class="text-xs font-bold text-[#092D55] mt-0.5">Service Rating</p>
                        <p class="text-[11px] text-slate-500">({{ number_format($reviewsCount) }} Reviews)</p>
                    @else
                        <div class="flex items-center justify-center gap-1.5 text-lg font-extrabold text-[#092D55]">
                            <svg class="w-5 h-5 text-[#FF7900]" fill="currentColor" viewBox="0 0 20 20">
                                <path fill-rule="evenodd" d="M10 1.944A11.954 11.954 0 012.166 5C2.056 5.649 2 6.319 2 7c0 5.225 3.34 9.67 8 11.317C14.66 16.67 18 12.225 18 7c0-.682-.057-1.35-.166-2.001A11.954 11.954 0 0110 1.944zM13.707 8.707a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                            </svg>
                            <span>Verified Mistris</span>
                        </div>
                        <p class="text-xs font-semibold text-slate-600 mt-0.5">Skill &amp; KYC Checked</p>
                    @endif
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 2. EXPLORE OUR SERVICE CATEGORIES (SINGLE-ROW CAROUSEL: 7 CATEGORIES + MORE SERVICES) --}}
@php
    $carouselCategories = $categories->take(7);
    $hasMoreCategories = $categories->count() > 7;
    $cityQuery = request()->filled('city') ? ['city' => request()->string('city')->toString()] : [];
@endphp
<section id="categories" class="bg-white py-10 lg:py-12 overflow-x-clip">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-end justify-between gap-4">
            <div>
                <h2 class="text-2xl sm:text-[26px] font-extrabold text-[#092D55] tracking-tight">
                    Explore Our Service Categories
                </h2>
                <div class="w-20 h-1 bg-[#FF7900] rounded-full mt-2"></div>
            </div>
            <a href="{{ route('website.services', $cityQuery) }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#FF7900] hover:text-[#e56d00] transition shrink-0">
                <span>View All Categories</span>
                <span>&rarr;</span>
            </a>
        </div>

        @if($carouselCategories->isNotEmpty())
            <div class="relative mt-7" id="category-carousel-root">
                {{-- Left Circular Navigation Arrow --}}
                <button
                    type="button"
                    id="cat-carousel-prev"
                    aria-label="Previous categories"
                    class="hidden sm:inline-flex items-center justify-center w-9 h-9 rounded-full bg-white border border-slate-200 shadow-md text-[#092D55] hover:border-[#FF7900] hover:text-[#FF7900] transition absolute -left-3.5 top-1/2 -translate-y-1/2 z-10 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                    </svg>
                </button>

                {{-- Single-Row Horizontal Carousel Track (No wrapping, no second row) --}}
                <div
                    id="cat-carousel-track"
                    class="flex flex-nowrap gap-3.5 overflow-x-auto scroll-smooth snap-x snap-mandatory py-1.5 px-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                    style="touch-action: pan-x pan-y;"
                >
                    @foreach($carouselCategories as $index => $category)
                        @php
                            $style = $categoryStyles[$index % count($categoryStyles)];
                            $catLower = strtolower($category->name);
                            $catImageUrl = method_exists($category, 'imageUrl') ? $category->imageUrl() : null;
                        @endphp
                        <a
                            href="{{ route('website.services.show', array_merge(['slug' => $category->slug], $cityQuery)) }}"
                            data-carousel-card
                            class="group shrink-0 snap-start w-[45%] sm:w-[31%] md:w-[23%] lg:w-[calc((100%-98px)/8)] min-h-[146px] flex flex-col items-center justify-between rounded-2xl bg-white px-3 py-4 text-center border transition-all duration-200 hover:-translate-y-0.5 {{ $index === 0 ? 'border-[#FF7900] shadow-md' : 'border-slate-200/80 shadow-sm hover:border-[#FF7900]/70 hover:shadow-md' }}"
                        >
                            @if($catImageUrl)
                                <div class="w-14 h-14 mx-auto rounded-2xl overflow-hidden bg-slate-100 border border-slate-100 group-hover:scale-105 transition shrink-0">
                                    <img src="{{ $catImageUrl }}" alt="{{ $category->name }}" class="w-full h-full object-cover">
                                </div>
                            @else
                                <div class="w-14 h-14 mx-auto rounded-2xl {{ $style['bg'] }} {{ $style['text'] }} flex items-center justify-center group-hover:scale-105 transition shrink-0">
                                    @if(str_contains($catLower, 'electri'))
                                        <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24"><path d="M13 2L4.5 13.5H11L10 22L19.5 10.5H13L13 2Z"/></svg>
                                    @elseif(str_contains($catLower, 'plumb'))
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l-2 2m0 0l-5 5a2.828 2.828 0 104 4l5-5m-2-6l2-2m-2 2l4 4m-9 3v3"/></svg>
                                    @elseif(str_contains($catLower, 'ac') || str_contains($catLower, 'appliance'))
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="8" rx="2"/><path stroke-linecap="round" d="M7 17v2m5-2v3m5-3v2"/></svg>
                                    @elseif(str_contains($catLower, 'clean'))
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 4l5 5-9 9H6v-5l9-9z"/></svg>
                                    @elseif(str_contains($catLower, 'patient') || str_contains($catLower, 'care'))
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                                    @elseif(str_contains($catLower, 'cook'))
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 14h12v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm1-2a4 4 0 011-7.874A4.5 4.5 0 0116.5 4.126 4 4 0 0117 12H7z"/></svg>
                                    @elseif(str_contains($catLower, 'driver') || str_contains($catLower, 'transport'))
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l1.5-5A2 2 0 018.4 6.5h7.2a2 2 0 011.9 1.5L19 13m-14 0h14v4a1 1 0 01-1 1h-1a1 1 0 01-1-1v-1H8v1a1 1 0 01-1 1H6a1 1 0 01-1-1v-4z"/></svg>
                                    @else
                                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                                    @endif
                                </div>
                            @endif
                            <p class="mt-3 text-[13px] font-bold text-[#092D55] leading-snug line-clamp-2">
                                {{ $category->name }}
                            </p>
                        </a>
                    @endforeach

                    @if($hasMoreCategories)
                        {{-- 8th Card: Special "More Services" Card --}}
                        <a
                            href="{{ route('website.services', $cityQuery) }}"
                            data-carousel-card
                            class="group shrink-0 snap-start w-[45%] sm:w-[31%] md:w-[23%] lg:w-[calc((100%-98px)/8)] min-h-[146px] flex flex-col items-center justify-between rounded-2xl bg-[#FFF4E8] px-3 py-4 text-center border border-[#FF7900]/30 shadow-sm hover:border-[#FF7900] hover:shadow-md hover:-translate-y-0.5 transition-all duration-200"
                        >
                            <div class="w-14 h-14 mx-auto rounded-2xl bg-white text-[#FF7900] flex items-center justify-center shadow-xs group-hover:scale-105 transition shrink-0">
                                <svg class="w-6 h-6" fill="currentColor" viewBox="0 0 24 24">
                                    <rect x="4" y="4" width="7" height="7" rx="1.5"/>
                                    <rect x="13" y="4" width="7" height="7" rx="1.5"/>
                                    <rect x="4" y="13" width="7" height="7" rx="1.5"/>
                                    <rect x="13" y="13" width="7" height="7" rx="1.5"/>
                                </svg>
                            </div>
                            <p class="mt-3 text-[13px] font-bold text-[#092D55] leading-snug">
                                More Services
                            </p>
                        </a>
                    @endif
                </div>

                {{-- Right Circular Navigation Arrow --}}
                <button
                    type="button"
                    id="cat-carousel-next"
                    aria-label="Next categories"
                    class="hidden sm:inline-flex items-center justify-center w-9 h-9 rounded-full bg-white border border-slate-200 shadow-md text-[#092D55] hover:border-[#FF7900] hover:text-[#FF7900] transition absolute -right-3.5 top-1/2 -translate-y-1/2 z-10 cursor-pointer"
                >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                    </svg>
                </button>
            </div>

            {{-- Pagination Dots --}}
            <div id="cat-carousel-dots" class="mt-4 flex items-center justify-center gap-2" aria-label="Category carousel pagination">
                <button type="button" data-dot-index="0" aria-label="Slide 1" class="h-2 w-5 rounded-full bg-[#FF7900] transition-all cursor-pointer"></button>
                <button type="button" data-dot-index="1" aria-label="Slide 2" class="h-2 w-2 rounded-full bg-slate-300 hover:bg-slate-400 transition-all cursor-pointer"></button>
            </div>
        @else
            <div class="mt-7 rounded-2xl border border-slate-200 bg-slate-50 p-6 text-center text-sm text-slate-600">
                No service categories are currently available for the selected location.
            </div>
        @endif
    </div>
</section>

<script>
(() => {
    const track = document.getElementById('cat-carousel-track');
    const prevBtn = document.getElementById('cat-carousel-prev');
    const nextBtn = document.getElementById('cat-carousel-next');
    const dotsWrap = document.getElementById('cat-carousel-dots');
    if (!track || !dotsWrap) return;

    function rebuildDots() {
        const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
        const pages = maxScroll > 8 ? Math.max(2, Math.ceil(track.scrollWidth / Math.max(1, track.clientWidth))) : 1;
        dotsWrap.innerHTML = '';
        for (let i = 0; i < pages; i++) {
            const dot = document.createElement('button');
            dot.type = 'button';
            dot.setAttribute('aria-label', `Slide ${i + 1}`);
            dot.className = 'h-2 rounded-full transition-all cursor-pointer ' + (i === 0 ? 'w-5 bg-[#FF7900]' : 'w-2 bg-slate-300 hover:bg-slate-400');
            dot.addEventListener('click', () => {
                const target = pages > 1 ? (maxScroll * i) / (pages - 1) : 0;
                track.scrollTo({ left: target, behavior: 'smooth' });
            });
            dotsWrap.appendChild(dot);
        }
        updateActiveDot();
    }

    function updateActiveDot() {
        const maxScroll = Math.max(0, track.scrollWidth - track.clientWidth);
        const dots = Array.from(dotsWrap.children);
        if (dots.length <= 1 || maxScroll <= 0) {
            dots.forEach((d, idx) => {
                d.className = 'h-2 rounded-full transition-all cursor-pointer ' + (idx === 0 ? 'w-5 bg-[#FF7900]' : 'w-2 bg-slate-300');
            });
            return;
        }
        const ratio = Math.min(1, Math.max(0, track.scrollLeft / maxScroll));
        const activeIdx = Math.round(ratio * (dots.length - 1));
        dots.forEach((d, idx) => {
            d.className = 'h-2 rounded-full transition-all cursor-pointer ' + (idx === activeIdx ? 'w-5 bg-[#FF7900]' : 'w-2 bg-slate-300 hover:bg-slate-400');
        });
    }

    const slideBy = (direction) => {
        const step = Math.max(220, Math.floor(track.clientWidth * 0.75));
        track.scrollBy({ left: direction * step, behavior: 'smooth' });
    };

    prevBtn?.addEventListener('click', () => slideBy(-1));
    nextBtn?.addEventListener('click', () => slideBy(1));
    track.addEventListener('scroll', () => window.requestAnimationFrame(updateActiveDot), { passive: true });
    window.addEventListener('resize', rebuildDots);
    rebuildDots();
})();
</script>

{{-- 3. NAVY PLATFORM STATS BAR --}}
<section class="hidden lg:block bg-white pb-10">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="bg-[#092D55] text-white rounded-2xl py-6 px-6 shadow-lg">
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-6 lg:gap-0 lg:divide-x lg:divide-white/15">
                <div class="flex items-center justify-center gap-3.5 px-2 sm:px-4">
                    <svg class="w-8 h-8 sm:w-9 sm:h-9 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-4-4h-1m-4 6H2v-2a4 4 0 014-4h7a4 4 0 014 4v2zm-4-10a4 4 0 11-8 0 4 4 0 018 0zm8 1a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <div>
                        <p class="text-xl sm:text-2xl font-extrabold leading-none">10K+</p>
                        <p class="text-xs text-white/80 mt-1">Happy Customers</p>
                    </div>
                </div>

                <div class="flex items-center justify-center gap-3.5 px-2 sm:px-4">
                    <svg class="w-8 h-8 sm:w-9 sm:h-9 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                    <div>
                        <p class="text-xl sm:text-2xl font-extrabold leading-none">500+</p>
                        <p class="text-xs text-white/80 mt-1">Verified Mistris</p>
                    </div>
                </div>

                <div class="flex items-center justify-center gap-3.5 px-2 sm:px-4">
                    <svg class="w-8 h-8 sm:w-9 sm:h-9 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>
                    <div>
                        <p class="text-xl sm:text-2xl font-extrabold leading-none">5K+</p>
                        <p class="text-xs text-white/80 mt-1">Services Completed</p>
                    </div>
                </div>

                <div class="flex items-center justify-center gap-3.5 px-2 sm:px-4">
                    <svg class="w-8 h-8 sm:w-9 sm:h-9 text-[#FF7900] shrink-0" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"/></svg>
                    <div>
                        <p class="text-xl sm:text-2xl font-extrabold leading-none">100+</p>
                        <p class="text-xs text-white/80 mt-1">Active Services</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 4. HOW IT WORKS (3 SIMPLE STEPS) --}}
<section id="how-it-works" class="bg-slate-50/70 py-12 lg:py-14 border-y border-slate-100">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            <div class="lg:col-span-3">
                <p class="text-xs font-bold uppercase tracking-wider text-[#FF7900]">How It Works</p>
                <h2 class="mt-2 text-2xl font-extrabold text-[#092D55] leading-snug">
                    Get Your Home Service in 3 Simple Steps
                </h2>
                <p class="mt-2.5 text-sm text-slate-600 leading-relaxed">
                    Booking a trusted Mistri has never been easier.
                </p>
            </div>

            <div class="lg:col-span-9 flex flex-col md:flex-row items-stretch md:items-center gap-4">
                <div class="flex-1 bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm text-center relative">
                    <span class="absolute top-3.5 left-3.5 w-6 h-6 rounded-full bg-[#FF7900] text-white text-xs font-bold inline-flex items-center justify-center">1</span>
                    <div class="w-12 h-12 mx-auto rounded-xl bg-amber-50 text-[#FF7900] flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="4" width="6" height="6" rx="1"/><rect x="14" y="4" width="6" height="6" rx="1"/><rect x="4" y="14" width="6" height="6" rx="1"/><rect x="14" y="14" width="6" height="6" rx="1"/></svg>
                    </div>
                    <h3 class="mt-3 text-base font-bold text-[#092D55]">Choose a Service</h3>
                    <p class="mt-1 text-xs text-slate-500 leading-relaxed">Select from a wide range of verified home services.</p>
                </div>

                <div class="hidden md:flex items-center justify-center text-[#FF7900] font-bold text-xl shrink-0">&rarr;</div>

                <div class="flex-1 bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm text-center relative">
                    <span class="absolute top-3.5 left-3.5 w-6 h-6 rounded-full bg-[#FF7900] text-white text-xs font-bold inline-flex items-center justify-center">2</span>
                    <div class="w-12 h-12 mx-auto rounded-xl bg-amber-50 text-[#FF7900] flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/></svg>
                    </div>
                    <h3 class="mt-3 text-base font-bold text-[#092D55]">Book a Slot</h3>
                    <p class="mt-1 text-xs text-slate-500 leading-relaxed">Pick your preferred date, time, and service location.</p>
                </div>

                <div class="hidden md:flex items-center justify-center text-[#FF7900] font-bold text-xl shrink-0">&rarr;</div>

                <div class="flex-1 bg-white rounded-2xl p-5 border border-slate-200/80 shadow-sm text-center relative">
                    <span class="absolute top-3.5 left-3.5 w-6 h-6 rounded-full bg-[#FF7900] text-white text-xs font-bold inline-flex items-center justify-center">3</span>
                    <div class="w-12 h-12 mx-auto rounded-xl bg-amber-50 text-[#FF7900] flex items-center justify-center">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    </div>
                    <h3 class="mt-3 text-base font-bold text-[#092D55]">Get It Done</h3>
                    <p class="mt-1 text-xs text-slate-500 leading-relaxed">A verified Mistri will complete the job at your home.</p>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 5. FEATURED SERVICES (6 Cards) --}}
<x-website.service-showcase-section
    section-id="featured-services"
    title="Featured Services"
    :view-all-url="route('website.services')"
    :services="$services"
    :starting-prices="$featuredStartingPrices"
    variant="desktop"
/>

{{-- Additional 4 Desktop Service Showcase Sections (Up to 6 Cards Each) --}}
@foreach($showcaseSections ?? [] as $showcase)
    <x-website.service-showcase-section
        :section-id="$showcase['key']"
        :title="$showcase['title']"
        :view-all-url="$showcase['view_all_url']"
        :services="$showcase['services']"
        :starting-prices="$featuredStartingPrices"
        variant="desktop"
    />
@endforeach

{{-- 6. EXCLUSIVE OFFERS BANNER --}}
<section id="offers" class="bg-white pb-12">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="rounded-2xl bg-[#FFF4E8] border border-[#FF7900]/20 px-6 py-6 sm:px-8 flex flex-col lg:flex-row items-center justify-between gap-6">
            <div class="flex items-center gap-5">
                <img
                    src="{{ asset('images/website/offers-gift.jpg') }}"
                    alt="Exclusive Offers"
                    class="w-20 h-20 rounded-2xl object-cover shadow-sm shrink-0"
                >
                <div>
                    <h2 class="text-xl sm:text-2xl font-extrabold text-[#092D55]">
                        {{ $featuredOffer ? $featuredOffer->title : 'Exclusive Offers for Your Home!' }}
                    </h2>
                    <p class="mt-1 text-sm text-slate-600">
                        @if($featuredOffer && $featuredOffer->description)
                            {{ $featuredOffer->description }}
                        @else
                            Save more on your favourite services with verified Mistri Da deals and transparent packages.
                        @endif
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-4 shrink-0">
                @if($featuredOffer && !empty($featuredOffer->code))
                    <div class="rounded-xl border-2 border-dashed border-[#FF7900]/60 bg-white px-4 py-2 text-center">
                        <p class="text-[11px] font-semibold text-slate-500">Use Code</p>
                        <p class="text-sm font-extrabold text-[#FF7900] tracking-wide">{{ $featuredOffer->code }}</p>
                    </div>
                @endif

                <a href="{{ route('website.services') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#FF7900] hover:bg-[#e56d00] text-white font-semibold text-sm px-6 py-3 shadow-sm transition">
                    <span>{{ $featuredOffer ? 'Explore Eligible Services' : 'Browse Services' }}</span>
                    <span>&rarr;</span>
                </a>
            </div>
        </div>
    </div>
</section>

{{-- 7. WHY CHOOSE MISTRI DA --}}
<section id="why-mistri-da" class="bg-white pb-12">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="bg-slate-50/70 rounded-2xl border border-slate-100 px-6 py-8">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-center">
                <div class="lg:col-span-3">
                    <h2 class="text-xl sm:text-2xl font-extrabold text-[#092D55]">Why Choose Mistri Da?</h2>
                </div>

                <div class="lg:col-span-9 grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-5 lg:divide-x lg:divide-slate-200">
                    <div class="text-center px-2">
                        <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                        </div>
                        <p class="mt-2.5 text-xs font-bold text-[#092D55]">Verified Professionals</p>
                    </div>
                    <div class="text-center px-2">
                        <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33"/></svg>
                        </div>
                        <p class="mt-2.5 text-xs font-bold text-[#092D55]">Transparent Pricing</p>
                    </div>
                    <div class="text-center px-2">
                        <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M11.48 3.499a.562.562 0 011.04 0l2.125 5.111a.563.563 0 00.475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 00-.182.557l1.285 5.385a.562.562 0 01-.84.61l-4.725-2.885a.563.563 0 00-.586 0L6.982 20.54a.562.562 0 01-.84-.61l1.285-5.386a.562.562 0 00-.182-.557l-4.204-3.602a.563.563 0 01.321-.988l5.518-.442a.563.563 0 00.475-.345L11.48 3.5z"/></svg>
                        </div>
                        <p class="mt-2.5 text-xs font-bold text-[#092D55]">Quality Service</p>
                    </div>
                    <div class="text-center px-2">
                        <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 14v-3a9 9 0 0118 0v3M4 14h2a1 1 0 011 1v3a1 1 0 01-1 1H5a2 2 0 01-2-2v-2a1 1 0 011-1zm14 0h2a1 1 0 011 1v2a2 2 0 01-2 2h-1a1 1 0 01-1-1v-3a1 1 0 011-1z"/></svg>
                        </div>
                        <p class="mt-2.5 text-xs font-bold text-[#092D55]">Dedicated Support</p>
                    </div>
                    <div class="text-center px-2">
                        <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 17h14l1-9-4.5 3.5L12 5 8.5 11.5 4 8l1 9z"/></svg>
                        </div>
                        <p class="mt-2.5 text-xs font-bold text-[#092D55]">Premium Benefits</p>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

{{-- 8. WHAT OUR CUSTOMERS SAY --}}
<section class="bg-white pb-12">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
        <div class="flex items-end justify-between gap-4">
            <div>
                <h2 class="text-2xl sm:text-[26px] font-extrabold text-[#092D55] tracking-tight">What Our Customers Say</h2>
                <div class="w-20 h-1 bg-[#FF7900] rounded-full mt-2"></div>
            </div>
            <a href="{{ route('website.services') }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#FF7900] hover:text-[#e56d00] transition shrink-0">
                <span>Explore Services</span>
                <span>&rarr;</span>
            </a>
        </div>

        @if($testimonials->isNotEmpty())
            <div class="mt-7 grid grid-cols-1 md:grid-cols-3 gap-5">
                @foreach($testimonials->take(3) as $review)
                    <div class="bg-white rounded-2xl border border-slate-200/80 shadow-sm p-5">
                        <div class="flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <div class="w-10 h-10 rounded-full bg-[#092D55] text-white font-bold text-sm flex items-center justify-center shrink-0">
                                    {{ strtoupper(substr($review->customer?->name ?? 'C', 0, 1)) }}
                                </div>
                                <div>
                                    <p class="text-sm font-bold text-[#092D55]">{{ $review->customer?->name ?? 'Verified Customer' }}</p>
                                    <p class="text-[11px] text-slate-500">{{ $review->service?->name ?? 'Home Service' }}</p>
                                </div>
                            </div>
                            <span class="text-xs font-bold text-[#FF7900]">&#9733; {{ number_format((float) $review->rating, 1) }}</span>
                        </div>
                        <p class="mt-3 text-xs sm:text-sm text-slate-600 leading-relaxed">
                            &ldquo;{{ $review->comment }}&rdquo;
                        </p>
                    </div>
                @endforeach
            </div>
        @else
            <div class="mt-7 grid grid-cols-1 md:grid-cols-3 gap-5">
                <div class="bg-slate-50 rounded-2xl border border-slate-200/70 p-5">
                    <p class="text-sm font-bold text-[#092D55]">Verified Customer Reviews</p>
                    <p class="mt-1.5 text-xs text-slate-600 leading-relaxed">Approved customer ratings and feedback appear here directly after completed Mistri Da bookings.</p>
                </div>
                <div class="bg-slate-50 rounded-2xl border border-slate-200/70 p-5">
                    <p class="text-sm font-bold text-[#092D55]">KYC-Checked Mistris</p>
                    <p class="mt-1.5 text-xs text-slate-600 leading-relaxed">Every service partner completes document verification and category skill checks before activation.</p>
                </div>
                <div class="bg-slate-50 rounded-2xl border border-slate-200/70 p-5">
                    <p class="text-sm font-bold text-[#092D55]">Upfront Service Pricing</p>
                    <p class="mt-1.5 text-xs text-slate-600 leading-relaxed">Inspect clear base service charges before confirming your booking slot online.</p>
                </div>
            </div>
        @endif
    </div>
</section>

{{-- 9. PREMIUM MISTRI DA APP PROMOTION --}}
@php
    $appWs = $websiteSettings ?? ($ws ?? []);
    $appPromoEnabled = (bool) ($appWs['app_promo_enabled'] ?? true);
    $appPromoHeading = trim((string) ($appWs['app_promo_heading'] ?? 'Get the Mistri Da App')) ?: 'Get the Mistri Da App';
    $appPromoDescription = trim((string) ($appWs['app_promo_description'] ?? 'Book services, track your bookings, and explore verified local professionals from anywhere.')) ?: 'Book services, track your bookings, and explore verified local professionals from anywhere.';
    $appPromoImgRaw = trim((string) ($appWs['app_promo_image_path'] ?? 'images/website/app-mockup.jpg')) ?: 'images/website/app-mockup.jpg';
    $appPromoImgUrl = app(\App\Services\Media\MediaStorageService::class)->publicUrl(
        $appPromoImgRaw,
        asset('images/website/app-mockup.jpg')
    ) ?? asset('images/website/app-mockup.jpg');
    $appPromoDownloadUrl = trim((string) ($appWs['app_promo_download_url'] ?? ''));
    $hasValidAppDownloadUrl = $appPromoDownloadUrl !== '' && preg_match('/^https?:\/\//i', $appPromoDownloadUrl) === 1 && filter_var($appPromoDownloadUrl, FILTER_VALIDATE_URL) !== false;
    $appPromoButtonLabel = trim((string) ($appWs['app_promo_button_label'] ?? 'Download the App')) ?: 'Download the App';
    $appPromoComingSoonLabel = trim((string) ($appWs['app_promo_coming_soon_label'] ?? 'Coming Soon')) ?: 'Coming Soon';
@endphp
@if ($appPromoEnabled)
<section id="app-promotion" class="bg-gradient-to-br from-[#FFF3E6] via-white to-[#FFF8F1] border-t border-orange-100/70 overflow-hidden">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-10 lg:py-14">
        <div class="rounded-3xl bg-white/80 backdrop-blur-xs border border-orange-100 shadow-lg p-6 sm:p-8 lg:p-10 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            <div class="lg:col-span-4 flex justify-center">
                <div class="w-56 sm:w-64 rounded-3xl overflow-hidden shadow-2xl border-4 border-white bg-[#FFF4E8] lg:-rotate-2">
                    <img src="{{ $appPromoImgUrl }}" alt="{{ $appPromoHeading }}" class="w-full h-auto object-cover">
                </div>
            </div>

            <div class="lg:col-span-5 text-center lg:text-left space-y-3">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF4E8] border border-[#FF6B00]/20 px-3 py-1 text-[11px] font-bold uppercase tracking-wider text-[#FF6B00]">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    <span>Mistri Da Mobile</span>
                </span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-[#0A2540] tracking-tight">{{ $appPromoHeading }}</h2>
                <p class="text-sm sm:text-base text-slate-600 leading-relaxed">
                    {{ $appPromoDescription }}
                </p>
            </div>

            <div class="lg:col-span-3 flex flex-col items-stretch lg:items-end justify-center gap-3">
                <a href="{{ route('website.services') }}" class="w-full text-center px-5 py-3.5 rounded-xl bg-[#0A2540] hover:bg-[#061D36] text-white font-semibold text-sm shadow-sm transition">
                    Browse Services Online
                </a>
                @if ($hasValidAppDownloadUrl)
                    <a href="{{ $appPromoDownloadUrl }}" target="_blank" rel="noopener noreferrer" class="w-full text-center px-5 py-3.5 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] text-white font-semibold text-sm shadow-sm transition">
                        {{ $appPromoButtonLabel }}
                    </a>
                @else
                    <span class="w-full text-center px-5 py-3 rounded-xl border border-[#FF6B00]/30 bg-[#FFF4E8] text-[#FF6B00] font-bold text-sm">
                        {{ $appPromoComingSoonLabel }}
                    </span>
                @endif
            </div>
        </div>
    </div>
</section>
@endif
</div>
@endsection
