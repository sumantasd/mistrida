@php
    $catLower = strtolower($category->name);
    $catImageUrl = method_exists($category, 'imageUrl') ? $category->imageUrl() : null;
@endphp

<div class="space-y-4 lg:space-y-7">
    {{-- A. Breadcrumb (Desktop Only) --}}
    <nav aria-label="Breadcrumb" class="hidden lg:flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500">
        <a href="{{ route('website.home') }}" class="hover:text-[#FF7900] transition">Home</a>
        <span class="text-slate-400">&gt;</span>
        <a href="{{ route('website.services') }}" class="hover:text-[#FF7900] transition">Services</a>
        <span class="text-slate-400">&gt;</span>
        <span class="text-[#092D55] font-semibold">{{ $category->name }}</span>
    </nav>

    {{-- B1. Mobile Compact Category Header (< 1024px) --}}
    <section class="lg:hidden rounded-2xl bg-white border border-slate-200/80 p-3.5 shadow-xs space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <a href="{{ route('website.services') }}" class="inline-flex items-center gap-1 text-xs font-bold text-[#0A2540] hover:text-[#FF6B00] transition">
                <span>&larr;</span>
                <span>All Categories</span>
            </a>
            <span class="rounded-full bg-[#FFF1E6] text-[#FF6B00] px-2.5 py-0.5 text-[10px] font-extrabold uppercase tracking-wider">
                Verified Mistris
            </span>
        </div>
        <div class="flex items-center gap-3">
            <div class="w-16 h-16 rounded-2xl overflow-hidden bg-slate-100 border border-slate-200/70 shrink-0">
                <img
                    src="{{ $catImageUrl ?: asset('images/website/hero-technician.jpg') }}"
                    alt="{{ $category->name }}"
                    class="w-full h-full object-cover"
                >
            </div>
            <div class="min-w-0 flex-1">
                <h1 class="text-lg font-extrabold text-[#0A2540] leading-snug truncate">{{ $category->name }}</h1>
                @if ($category->description)
                    <p class="mt-0.5 text-xs text-slate-500 line-clamp-2 leading-relaxed">{{ $category->description }}</p>
                @endif
            </div>
        </div>
    </section>

    {{-- B2. Desktop Category Hero Banner (1024px+) --}}
    <section class="hidden lg:block rounded-2xl overflow-hidden bg-gradient-to-r from-[#061D36] via-[#092D55] to-[#12457E] text-white shadow-lg relative">
        <div class="flex flex-col lg:flex-row items-stretch">
            {{-- Left Side: Icon + Title + Description + 3 Badges --}}
            <div class="lg:w-[60%] p-6 sm:p-8 lg:p-9 relative z-20 flex flex-col justify-center">
                <div class="flex items-start gap-4 sm:gap-5">
                    <div class="w-16 h-16 sm:w-[72px] sm:h-[72px] rounded-2xl bg-white shadow-md flex items-center justify-center text-[#FF7900] shrink-0">
                        @if(str_contains($catLower, 'electri'))
                            <svg class="w-9 h-9" fill="currentColor" viewBox="0 0 24 24"><path d="M13 2L4.5 13.5H11L10 22L19.5 10.5H13L13 2Z"/></svg>
                        @elseif(str_contains($catLower, 'plumb'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l-2 2m0 0l-5 5a2.828 2.828 0 104 4l5-5m-2-6l2-2m-2 2l4 4m-9 3v3"/></svg>
                        @elseif(str_contains($catLower, 'ac') || str_contains($catLower, 'refrigerator'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M3 12h18M5.6 5.6l12.8 12.8M18.4 5.6L5.6 18.4"/></svg>
                        @elseif(str_contains($catLower, 'ro') || str_contains($catLower, 'water'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3s-6 6.75-6 11a6 6 0 0012 0c0-4.25-6-11-6-11z"/></svg>
                        @elseif(str_contains($catLower, 'carpent'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                        @elseif(str_contains($catLower, 'paint'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h13v5H4V5zm13 2.5h2a1 1 0 011 1V12l-7 2v5"/></svg>
                        @elseif(str_contains($catLower, 'clean'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 4l5 5-9 9H6v-5l9-9z"/></svg>
                        @elseif(str_contains($catLower, 'pest'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        @elseif(str_contains($catLower, 'shift') || str_contains($catLower, 'moving'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h11v10H3V7zm11 3h4l3 3v4h-7v-7z"/></svg>
                        @elseif(str_contains($catLower, 'driver'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.5"/></svg>
                        @elseif(str_contains($catLower, 'cook'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 14h12v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm1-2a4 4 0 011-7.874A4.5 4.5 0 0116.5 4.126 4 4 0 0117 12H7z"/></svg>
                        @elseif(str_contains($catLower, 'patient') || str_contains($catLower, 'care'))
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                        @else
                            <svg class="w-9 h-9" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="3"/></svg>
                        @endif
                    </div>

                    <div class="min-w-0">
                        <h1 class="text-2xl sm:text-3xl lg:text-[34px] font-extrabold tracking-tight leading-tight">
                            {{ $category->name }}
                        </h1>
                        @if($category->description)
                            <p class="mt-2 text-xs sm:text-sm text-white/85 leading-relaxed max-w-xl">
                                {{ $category->description }}
                            </p>
                        @endif
                    </div>
                </div>

                {{-- Three Feature Badges --}}
                <div class="mt-6 flex flex-wrap items-center gap-2.5">
                    <span class="inline-flex items-center gap-2 rounded-full bg-white text-[#092D55] px-3.5 py-1.5 text-xs font-semibold shadow-xs">
                        <svg class="w-4 h-4 text-[#FF7900]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/>
                        </svg>
                        <span>Verified Mistris</span>
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full bg-white text-[#092D55] px-3.5 py-1.5 text-xs font-semibold shadow-xs">
                        <svg class="w-4 h-4 text-[#FF7900]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/>
                        </svg>
                        <span>Home Service</span>
                    </span>
                    <span class="inline-flex items-center gap-2 rounded-full bg-white text-[#092D55] px-3.5 py-1.5 text-xs font-semibold shadow-xs">
                        <svg class="w-4 h-4 text-[#FF7900]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <span>Warranty Support</span>
                    </span>
                </div>
            </div>

            {{-- Right Side: Dynamic Category Technician Image --}}
            <div class="lg:w-[40%] relative min-h-[190px] sm:min-h-[220px] lg:min-h-[240px] bg-[#0B3563]">
                @if ($catImageUrl)
                    <img
                        src="{{ $catImageUrl }}"
                        alt="{{ $category->name }}"
                        class="w-full h-full object-cover object-top lg:absolute lg:inset-0"
                    >
                @else
                    <img
                        src="{{ asset('images/website/hero-technician.jpg') }}"
                        alt="{{ $category->name }}"
                        class="w-full h-full object-cover object-top lg:absolute lg:inset-0"
                    >
                @endif
                <div class="hidden lg:block absolute inset-y-0 left-0 w-24 bg-gradient-to-r from-[#12457E] to-transparent pointer-events-none"></div>
            </div>
        </div>
    </section>

    {{-- C. Subcategory Pills (Mobile) + Two-Column Layout (Desktop) --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 lg:gap-6 items-start">
        {{-- Mobile & Tablet Horizontal Scroll Pill Selector --}}
        @if ($subcategories->isNotEmpty())
            <div class="lg:hidden -mx-4 px-4 flex gap-2 overflow-x-auto pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden" role="tablist" aria-label="Subcategories">
                @foreach ($subcategories as $sub)
                    @php $isSelected = $activeSubcategory && $activeSubcategory->id === $sub->id; @endphp
                    <button
                        type="button"
                        wire:click="selectSubcategory({{ $sub->id }})"
                        role="tab"
                        aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                        class="shrink-0 inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-xs font-bold transition cursor-pointer {{ $isSelected ? 'bg-[#FF6B00] text-white shadow-xs' : 'bg-white border border-slate-200 text-[#0A2540]' }}"
                    >
                        <span class="whitespace-nowrap">{{ $sub->name }}</span>
                    </button>
                @endforeach
            </div>
        @endif

        {{-- LEFT SIDEBAR: Desktop Subcategories --}}
        <aside class="hidden lg:block lg:col-span-4 xl:col-span-3 bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4">
            <h2 class="text-base sm:text-lg font-extrabold text-[#092D55] px-2 pb-3 border-b border-slate-100">
                Subcategories
            </h2>

            @if ($subcategories->isNotEmpty())
                {{-- Desktop Vertical List --}}
                <div class="hidden lg:flex flex-col gap-1.5 mt-3" role="tablist" aria-label="Subcategories">
                    @foreach ($subcategories as $sub)
                        @php $isSelected = $activeSubcategory && $activeSubcategory->id === $sub->id; @endphp
                        <button
                            type="button"
                            wire:click="selectSubcategory({{ $sub->id }})"
                            role="tab"
                            aria-selected="{{ $isSelected ? 'true' : 'false' }}"
                            class="w-full flex items-center justify-between gap-2.5 rounded-xl px-3.5 py-2.5 text-left text-sm transition-all duration-150 cursor-pointer {{ $isSelected ? 'bg-[#FFF4E8] text-[#092D55] font-bold shadow-2xs' : 'text-slate-700 hover:bg-slate-50 font-medium' }}"
                        >
                            <span class="flex items-center gap-2.5 min-w-0">
                                <span class="w-7 h-7 rounded-lg flex items-center justify-center shrink-0 {{ $isSelected ? 'bg-white text-[#FF7900] shadow-2xs' : 'bg-slate-100 text-[#FF7900]' }}">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                    </svg>
                                </span>
                                <span class="truncate">{{ $sub->name }}</span>
                            </span>
                            @if ($isSelected)
                                <span class="text-[#FF7900] font-bold shrink-0">&rarr;</span>
                            @endif
                        </button>
                    @endforeach
                </div>

                {{-- Mobile & Tablet Horizontal Scroll Selector --}}
                <div class="flex lg:hidden gap-2 overflow-x-auto pt-3 pb-1 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
                    @foreach ($subcategories as $sub)
                        @php $isSelected = $activeSubcategory && $activeSubcategory->id === $sub->id; @endphp
                        <button
                            type="button"
                            wire:click="selectSubcategory({{ $sub->id }})"
                            class="shrink-0 inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-xs font-semibold transition cursor-pointer {{ $isSelected ? 'bg-[#FF7900] text-white shadow-xs' : 'bg-[#FFF4E8] text-[#092D55]' }}"
                        >
                            <span>{{ $sub->name }}</span>
                        </button>
                    @endforeach
                </div>
            @else
                <p class="mt-3 px-2 text-xs text-slate-500">No active subcategories configured for this category.</p>
            @endif
        </aside>

        {{-- RIGHT CONTENT: Services in Selected Subcategory --}}
        <div class="lg:col-span-8 xl:col-span-9 space-y-4">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-xl sm:text-2xl font-extrabold text-[#092D55]">
                    Services in {{ $activeSubcategory ? $activeSubcategory->name : $category->name }}
                </h2>
                <div wire:loading.flex class="items-center gap-2 text-xs font-semibold text-[#092D55]">
                    <span class="inline-block h-3.5 w-3.5 rounded-full border-2 border-[#FF7900] border-t-transparent animate-spin"></span>
                    <span>Loading...</span>
                </div>
            </div>

            @if (! $hasEligibleMistris)
                <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center space-y-2">
                    <p class="text-base font-bold text-[#092D55]">No verified Mistris currently available</p>
                    <p class="text-xs sm:text-sm text-slate-500">
                        Services in {{ $category->name }} will appear here once verified professionals are active in your service area.
                    </p>
                </div>
            @elseif ($services->isNotEmpty())
                <div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs p-4 space-y-3.5">
                    @foreach ($services as $service)
                        @php
                            $thumbUrl = $service->imageUrl();
                            $mistriListUrl = route('website.services.mistris', $service->slug);
                            $startingPrice = $startingPrices[$service->id] ?? null;
                        @endphp

                        <article class="rounded-[18px] border border-slate-200/80 bg-white p-3.5 sm:p-4 hover:border-[#FF6B00]/70 hover:shadow-sm transition flex flex-col sm:flex-row sm:items-center justify-between gap-3 sm:gap-4">
                            <div class="flex items-start sm:items-center gap-3.5 sm:gap-4 min-w-0 flex-1">
                                <div class="w-20 h-20 sm:w-24 sm:h-[76px] rounded-xl overflow-hidden bg-slate-100 shrink-0">
                                    @if ($thumbUrl)
                                        <img src="{{ $thumbUrl }}" alt="{{ $service->name }}" class="w-full h-full object-cover">
                                    @else
                                        <div class="w-full h-full flex items-center justify-center text-xs font-bold text-[#092D55]">
                                            {{ strtoupper(substr($service->name, 0, 2)) }}
                                        </div>
                                    @endif
                                </div>

                                <div class="min-w-0">
                                    <h3 class="text-base font-bold text-[#092D55] leading-snug">
                                        <a href="{{ $mistriListUrl }}" class="hover:text-[#FF7900] transition">
                                            {{ $service->name }}
                                        </a>
                                    </h3>
                                    @if ($service->short_description || $service->description)
                                        <p class="mt-0.5 text-xs sm:text-sm text-slate-500 line-clamp-2">
                                            {{ $service->short_description ?: $service->description }}
                                        </p>
                                    @endif
                                    @if ($service->estimated_duration_mins)
                                        <p class="mt-1.5 inline-flex items-center gap-1.5 text-xs text-slate-500">
                                            <svg class="w-3.5 h-3.5 text-slate-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <circle cx="12" cy="12" r="9"/>
                                                <path stroke-linecap="round" d="M12 7v5l3 2"/>
                                            </svg>
                                            <span>~ {{ $service->estimated_duration_mins }} mins</span>
                                        </p>
                                    @endif
                                </div>
                            </div>

                            <div class="flex sm:flex-col items-center sm:items-end justify-between gap-2 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-100">
                                <div class="text-left sm:text-right">
                                    @if ($startingPrice !== null && (float) $startingPrice > 0)
                                        <p class="text-sm sm:text-base font-extrabold text-[#092D55]">
                                            From &#8377;{{ number_format((float) $startingPrice, 0) }}
                                        </p>
                                    @else
                                        <p class="text-xs font-semibold text-slate-500">Pricing by Mistri</p>
                                    @endif
                                </div>

                                <a
                                    href="{{ $mistriListUrl }}"
                                    class="inline-flex items-center justify-center rounded-xl lg:rounded-full bg-[#FF6B00] hover:bg-[#e55f00] text-white text-xs sm:text-sm font-bold px-4 sm:px-5 py-2.5 shadow-xs transition"
                                >
                                    <span class="lg:hidden">Choose Mistri &rarr;</span>
                                    <span class="hidden lg:inline">Select Service &rarr;</span>
                                </a>
                            </div>
                        </article>
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl bg-white border border-slate-200 p-8 text-center space-y-2">
                    <p class="text-base font-bold text-[#092D55]">No active services in this subcategory yet</p>
                    <p class="text-xs sm:text-sm text-slate-500">
                        Please select another subcategory on the left or contact our team for assistance.
                    </p>
                </div>
            @endif
        </div>
    </div>

    @include('website.partials.service-faqs', ['faqs' => $categoryFaqs ?? collect()])
</div>
