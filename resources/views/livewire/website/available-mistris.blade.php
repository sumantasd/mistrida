@php
    $activeFilterCount = collect([$city, $minRating, $minExperience])->filter(fn ($v) => trim((string) $v) !== '')->count()
        + ($sort !== 'recommended' ? 1 : 0);
    $backUrl = $service->category ? route('website.services.show', $service->category->slug) : route('website.services');
@endphp

<div class="space-y-4 lg:space-y-6">
    {{-- 1A. Mobile Compact Service Summary Header (< 1024px) --}}
    <section class="lg:hidden rounded-2xl bg-white border border-slate-200/80 p-4 shadow-xs space-y-2.5">
        <div class="flex items-center justify-between gap-2">
            <a href="{{ $backUrl }}" class="inline-flex items-center gap-1 text-xs font-bold text-[#0A2540] hover:text-[#FF6B00] transition">
                <span>&larr;</span>
                <span>{{ $service->category?->name ?? 'Services' }}</span>
            </a>
            @if ($service->subcategory)
                <span class="rounded-full bg-[#FFF1E6] text-[#FF6B00] px-2.5 py-0.5 text-[10px] font-extrabold">
                    {{ $service->subcategory->name }}
                </span>
            @endif
        </div>

        <div>
            <h1 class="text-lg font-extrabold text-[#0A2540] leading-snug">
                Available Professionals for {{ $service->name }}
            </h1>
            <div class="mt-2 flex flex-wrap items-center gap-2 text-xs">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#F5F8FC] border border-slate-200/80 px-3 py-1 font-bold text-[#0A2540]">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    <span>{{ $mistris->total() }} {{ Str::plural('Mistri', $mistris->total()) }}</span>
                </span>

                @if ($startingAtPrice !== null)
                    <span class="inline-flex items-center gap-1 rounded-full bg-[#FFF1E6] px-3 py-1 font-extrabold text-[#FF6B00]">
                        Starting at &#8377;{{ number_format((float) $startingAtPrice, 0) }}
                    </span>
                @else
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1 font-semibold text-slate-600">
                        Pricing by Mistri
                    </span>
                @endif
            </div>
        </div>
    </section>

    {{-- 1B. Desktop Compact Navy Hero (1024px+) --}}
    <section class="hidden lg:block relative rounded-2xl overflow-hidden bg-gradient-to-r from-[#061F36] via-[#0A2540] to-[#173B5A] text-white shadow-md">
        <div class="flex items-stretch">
            <div class="w-[70%] p-7 relative z-20 flex flex-col justify-center space-y-3">
                <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
                    @if ($service->category)
                        <span class="rounded-full bg-white/15 px-3.5 py-1">{{ $service->category->name }}</span>
                    @endif
                    @if ($service->subcategory)
                        <span class="rounded-full bg-[#FF6B00] px-3.5 py-1 text-white shadow-xs">{{ $service->subcategory->name }}</span>
                    @endif
                </div>

                <h1 class="text-2xl xl:text-[32px] font-extrabold tracking-tight leading-tight">
                    Available Professionals for {{ $service->name }}
                </h1>

                <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm text-white/90">
                    <span class="inline-flex items-center gap-2">
                        <svg class="w-4 h-4 text-[#FF6B00] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a4 4 0 00-4-4h-1m-4 6H2v-2a4 4 0 014-4h7a4 4 0 014 4v2zm-4-10a4 4 0 11-8 0 4 4 0 018 0z"/>
                        </svg>
                        <span>
                            <strong class="text-white">{{ $mistris->total() }}</strong> eligible {{ Str::plural('Mistri', $mistris->total()) }} ready for your booking
                        </span>
                    </span>

                    <span class="text-white/35">|</span>
                    @if ($startingAtPrice !== null)
                        <span class="inline-flex items-center gap-2">
                            <span>Starting at <strong class="text-[#FF6B00]">&#8377;{{ number_format((float) $startingAtPrice, 0) }}</strong></span>
                        </span>
                    @else
                        <span class="text-white/80">Pricing by Mistri</span>
                    @endif
                </div>
            </div>

            <div class="w-[30%] relative min-h-[190px] bg-[#0B3563]">
                <img
                    src="{{ $service->imageUrl() }}"
                    alt="{{ $service->name }}"
                    class="w-full h-full object-cover object-center absolute inset-0"
                >
                <div class="absolute inset-y-0 left-0 w-20 bg-gradient-to-r from-[#173B5A] to-transparent pointer-events-none"></div>
                <div class="absolute bottom-0 right-0 left-0 h-1 bg-[#FF6B00]"></div>
            </div>
        </div>
    </section>

    {{-- 2A. Mobile Compact Filter Toolbar (< 1024px) --}}
    <div class="lg:hidden flex items-center gap-2 overflow-x-auto pb-0.5 [scrollbar-width:none] [&::-webkit-scrollbar]:hidden">
        <button
            type="button"
            onclick="document.getElementById('mistri-filter-sheet')?.classList.remove('hidden')"
            class="shrink-0 inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-[#0A2540] shadow-2xs cursor-pointer"
        >
            <svg class="w-3.5 h-3.5 text-[#FF6B00]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M3 4.5h18m-15 6h12m-9 6h6"/>
            </svg>
            <span>Filters</span>
            @if ($activeFilterCount > 0)
                <span class="inline-flex items-center justify-center min-w-[18px] h-[18px] rounded-full bg-[#FF6B00] text-white text-[10px] font-extrabold px-1">
                    {{ $activeFilterCount }}
                </span>
            @endif
        </button>

        <select wire:model.live="sort"
                aria-label="Sort professionals"
                class="shrink-0 rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs font-bold text-[#0A2540] shadow-2xs focus:border-[#FF6B00] focus:outline-none">
            <option value="recommended">Sort: Recommended</option>
            <option value="highest_rated">Sort: Highest Rated</option>
            <option value="most_experienced">Sort: Most Experienced</option>
            <option value="lowest_price">Sort: Lowest Price</option>
            <option value="highest_price">Sort: Highest Price</option>
        </select>

        @if ($activeFilterCount > 0)
            <button type="button"
                    wire:click="clearFilters"
                    class="shrink-0 rounded-xl bg-[#FFF1E6] px-3 py-2 text-xs font-bold text-[#FF6B00] cursor-pointer">
                Reset
            </button>
        @endif
    </div>

    {{-- Mobile Filter Bottom Sheet --}}
    <div id="mistri-filter-sheet"
         class="hidden fixed inset-0 z-50 lg:hidden bg-slate-900/60 backdrop-blur-[1px] flex items-end justify-center"
         onclick="if (event.target === this) this.classList.add('hidden')">
        <div class="w-full max-w-lg rounded-t-[24px] bg-white p-5 pb-7 space-y-4 shadow-2xl max-h-[85dvh] overflow-y-auto">
            <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                <h2 class="text-base font-extrabold text-[#0A2540]">Filter Professionals</h2>
                <button type="button"
                        onclick="document.getElementById('mistri-filter-sheet')?.classList.add('hidden')"
                        aria-label="Close filters"
                        class="w-8 h-8 rounded-full bg-slate-100 text-[#0A2540] flex items-center justify-center text-sm font-bold cursor-pointer">
                    &times;
                </button>
            </div>

            <div class="space-y-3.5">
                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Location</label>
                    <select wire:model.live="city" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                        <option value="">All Service Cities</option>
                        @foreach ($cities as $c)
                            <option value="{{ $c->name }}">{{ $c->name }}</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Minimum Rating</label>
                    <select wire:model.live="minRating" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                        <option value="">Any Rating</option>
                        <option value="4.5">4.5+ Stars</option>
                        <option value="4.0">4.0+ Stars</option>
                        <option value="3.5">3.5+ Stars</option>
                        <option value="3.0">3.0+ Stars</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Experience</label>
                    <select wire:model.live="minExperience" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                        <option value="">Any Experience</option>
                        <option value="2">2+ Years</option>
                        <option value="5">5+ Years</option>
                        <option value="8">8+ Years</option>
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Sort By</label>
                    <select wire:model.live="sort" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                        <option value="recommended">Recommended</option>
                        <option value="highest_rated">Highest Rated</option>
                        <option value="most_experienced">Most Experienced</option>
                        <option value="lowest_price">Lowest Price</option>
                        <option value="highest_price">Highest Price</option>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-2">
                <button type="button"
                        wire:click="clearFilters"
                        onclick="document.getElementById('mistri-filter-sheet')?.classList.add('hidden')"
                        class="rounded-xl border border-slate-200 bg-white py-3 text-xs font-bold text-[#0A2540] cursor-pointer">
                    Reset Filters
                </button>
                <button type="button"
                        onclick="document.getElementById('mistri-filter-sheet')?.classList.add('hidden')"
                        class="rounded-xl bg-[#FF6B00] py-3 text-xs font-extrabold text-white cursor-pointer">
                    Apply Filters
                </button>
            </div>
        </div>
    </div>

    {{-- 2B. Desktop Filter & Sort Bar (1024px+) --}}
    <div class="hidden lg:grid bg-white rounded-2xl border border-slate-200/80 p-4 sm:p-5 shadow-xs grid-cols-5 gap-3.5 items-end">
        <div>
            <label class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                <span>Location</span>
            </label>
            <select wire:model.live="city" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                <option value="">All Service Cities</option>
                @foreach ($cities as $c)
                    <option value="{{ $c->name }}">{{ $c->name }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                <span>Min Rating</span>
            </label>
            <select wire:model.live="minRating" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                <option value="">Any Rating</option>
                <option value="4.5">4.5+ Stars</option>
                <option value="4.0">4.0+ Stars</option>
                <option value="3.5">3.5+ Stars</option>
                <option value="3.0">3.0+ Stars</option>
            </select>
        </div>

        <div>
            <label class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                <span>Experience</span>
            </label>
            <select wire:model.live="minExperience" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                <option value="">Any Experience</option>
                <option value="2">2+ Years</option>
                <option value="5">5+ Years</option>
                <option value="8">8+ Years</option>
            </select>
        </div>

        <div>
            <label class="flex items-center gap-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1.5">
                <span>Sort By</span>
            </label>
            <select wire:model.live="sort" class="w-full rounded-xl border border-slate-200 bg-[#F5F8FC] px-3 py-2.5 text-xs font-semibold text-[#0A2540] focus:border-[#FF6B00] focus:outline-none">
                <option value="recommended">Recommended</option>
                <option value="highest_rated">Highest Rated</option>
                <option value="most_experienced">Most Experienced</option>
                <option value="lowest_price">Lowest Price</option>
                <option value="highest_price">Highest Price</option>
            </select>
        </div>

        <div>
            <button type="button" wire:click="clearFilters" class="w-full inline-flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-3.5 py-2.5 text-xs font-bold text-[#0A2540] transition cursor-pointer">
                <span>Reset Filters</span>
            </button>
        </div>
    </div>

    {{-- Loading State --}}
    <div wire:loading.flex class="items-center justify-center gap-2 rounded-xl bg-white border border-slate-200 py-2.5 text-xs font-bold text-[#0A2540]">
        <span class="inline-block h-4 w-4 rounded-full border-2 border-[#FF6B00] border-t-transparent animate-spin"></span>
        <span>Updating professionals...</span>
    </div>

    {{-- 3. Mistri Professional Cards --}}
    @if ($mistris->count() > 0)
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 lg:gap-5">
            @foreach ($mistris as $profile)
                @php
                    $user = $profile->user;
                    $avatarUrl = $profile->avatarUrl();
                    $areaLabel = $profile->serviceAreas->take(2)->map(fn ($a) => $a->name.($a->city ? ', '.$a->city->name : ''))->implode(' • ');
                    $ratingVal = (float) ($profile->avg_rating ?? 0);
                    $reviewsCount = (int) ($profile->total_reviews ?? 0);
                    $filledStars = $reviewsCount > 0 ? (int) round($ratingVal) : 0;
                    $mistriServicePrice = $profile->getAttribute('service_specific_price');
                @endphp
                <article class="bg-white rounded-[20px] border border-slate-200/80 shadow-xs hover:shadow-md hover:border-[#FF6B00]/60 transition p-4 sm:p-5 flex flex-col justify-between gap-3.5">
                    {{-- Top Section: Generic Avatar + Identity + Rating --}}
                    <div class="flex items-start gap-3.5 sm:gap-4">
                        <div class="relative w-18 h-20 sm:w-24 sm:h-28 rounded-2xl overflow-hidden bg-[#F5F8FC] border border-slate-200/70 shrink-0 flex items-center justify-center">
                            <img src="{{ $avatarUrl }}" alt="{{ $user?->name }}" class="w-full h-full object-contain p-1">
                            @if ($profile->isVerified())
                                <span class="absolute bottom-1 left-1/2 -translate-x-1/2 whitespace-nowrap rounded-full bg-emerald-600 text-white px-2 py-0.5 text-[9px] font-bold shadow-xs">
                                    Verified
                                </span>
                            @endif
                        </div>

                        <div class="flex-1 min-w-0 space-y-1.5">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <h2 class="text-base sm:text-lg font-extrabold text-[#0A2540] truncate">{{ $user?->name }}</h2>
                                @if ($profile->isVerified())
                                    <svg class="w-4 h-4 text-sky-500 shrink-0" fill="currentColor" viewBox="0 0 20 20" aria-label="Verified">
                                        <path fill-rule="evenodd" d="M10 1.944A11.954 11.954 0 012.166 5C2.056 5.649 2 6.319 2 7c0 5.225 3.34 9.67 8 11.317C14.66 16.67 18 12.225 18 7c0-.682-.057-1.35-.166-2.001A11.954 11.954 0 0110 1.944zM13.707 8.707a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                    </svg>
                                @endif
                            </div>

                            <p class="text-xs font-medium text-slate-500 truncate">
                                {{ $service->category?->name ?? 'Home Service' }} Specialist
                            </p>

                            @if ($reviewsCount > 0)
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <div class="flex items-center gap-0.5" aria-label="Rated {{ number_format($ratingVal, 1) }} out of 5">
                                        @for ($star = 1; $star <= 5; $star++)
                                            <svg class="w-3.5 h-3.5 {{ $star <= $filledStars ? 'text-[#FFB800]' : 'text-slate-200' }}" fill="currentColor" viewBox="0 0 20 20">
                                                <path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/>
                                            </svg>
                                        @endfor
                                    </div>
                                    <span class="text-xs font-extrabold text-[#0A2540]">{{ number_format($ratingVal, 1) }}</span>
                                    <span class="text-[11px] text-slate-500">({{ $reviewsCount }} {{ Str::plural('Review', $reviewsCount) }})</span>
                                </div>
                            @else
                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-semibold text-slate-600">
                                    &#9734; New Mistri &bull; No reviews yet
                                </span>
                            @endif

                            {{-- Compact Trust & Experience Chips --}}
                            @if ((int) $profile->experience_years > 0 || (int) $profile->total_jobs_completed > 0 || ((float) ($profile->completion_rate ?? 0) > 0))
                                <div class="flex flex-wrap items-center gap-2 pt-0.5 text-[11px] text-[#0A2540] font-semibold">
                                    @if ((int) $profile->experience_years > 0)
                                        <span class="rounded-lg bg-[#F5F8FC] px-2 py-0.5">{{ $profile->experience_years }} Yrs Exp</span>
                                    @endif
                                    @if ((int) $profile->total_jobs_completed > 0)
                                        <span class="rounded-lg bg-[#F5F8FC] px-2 py-0.5">{{ $profile->total_jobs_completed }} Jobs</span>
                                    @endif
                                    @if ((float) ($profile->completion_rate ?? 0) > 0)
                                        <span class="rounded-lg bg-[#F5F8FC] px-2 py-0.5">{{ number_format((float) $profile->completion_rate, 0) }}% Completion</span>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>

                    @if ($profile->bio)
                        <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed">{{ $profile->bio }}</p>
                    @endif

                    {{-- Location & Availability --}}
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
                            @if ($areaLabel !== '')
                                <span class="inline-flex items-center gap-1 text-slate-600 font-medium">
                                    <svg class="w-3.5 h-3.5 text-[#FF6B00] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 21s-6.75-5.686-6.75-11.25a6.75 6.75 0 1113.5 0C18.75 15.314 12 21 12 21z"/>
                                        <circle cx="12" cy="9.75" r="2.25"/>
                                    </svg>
                                    <span>{{ $areaLabel }}</span>
                                </span>
                            @endif
                            @if ($profile->is_available)
                                <span class="inline-flex items-center gap-1.5 text-emerald-700 font-semibold">
                                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                                    <span>Available Today</span>
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 text-amber-700 font-semibold">
                                    <span class="w-2 h-2 rounded-full bg-amber-500"></span>
                                    <span>Currently Paused</span>
                                </span>
                            @endif
                        </div>

                    {{-- Footer: Mistri-Specific Price + Details + Book Now --}}
                    <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3">
                        <div>
                            @if ($mistriServicePrice !== null && (float) $mistriServicePrice > 0)
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Service Price</span>
                                <span class="text-base sm:text-lg font-extrabold text-[#0A2540]">&#8377;{{ number_format((float) $mistriServicePrice, 0) }}</span>
                            @else
                                <span class="block text-[10px] font-semibold uppercase tracking-wider text-slate-400">Pricing</span>
                                <span class="text-xs font-bold text-slate-600">On Profile / Quote</span>
                            @endif
                        </div>

                        <div class="flex items-center gap-2 shrink-0">
                            <a
                                href="{{ route('website.mistris.show', ['mistriSlug' => $profile->provider_code, 'service' => $service->slug]) }}"
                                class="inline-flex items-center justify-center rounded-xl border border-[#0A2540]/25 hover:border-[#0A2540] px-3.5 py-2.5 text-xs sm:text-sm font-bold text-[#0A2540] transition"
                            >
                                Details
                            </a>

                            <a
                                href="{{ route('website.services.book', ['service' => $service->slug, 'mistriSlug' => $profile->provider_code]) }}"
                                class="inline-flex items-center justify-center rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2.5 text-xs sm:text-sm font-extrabold text-white shadow-xs transition"
                            >
                                Book Now
                            </a>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        @if ($mistris->hasPages())
            <div class="pt-2">{{ $mistris->links() }}</div>
        @endif
    @else
        <div class="rounded-2xl bg-white border border-slate-200/80 p-8 sm:p-10 text-center space-y-3 shadow-xs">
            <p class="text-base font-extrabold text-[#0A2540]">
                @if (! ($locationContext['in_coverage'] ?? false))
                    No service provider available in this location.
                @else
                    No eligible Mistris found
                @endif
            </p>
            <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto">
                @if (! ($locationContext['has_location'] ?? false))
                    Please select or detect your location from the header to view available professionals.
                @elseif (! ($locationContext['in_coverage'] ?? false))
                    {{ $locationContext['message'] ?? 'No service provider available in this location.' }}
                @else
                    No verified professionals matched your current filters for {{ $service->name }}.
                @endif
            </p>
            <div class="flex flex-wrap items-center justify-center gap-2.5 pt-1">
                @if ($activeFilterCount > 0)
                    <button type="button" wire:click="clearFilters" class="rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-2.5 text-xs font-bold text-white cursor-pointer transition">
                        Reset Filters
                    </button>
                @endif
                <a href="{{ route('website.services') }}" class="rounded-xl border border-slate-200 bg-white hover:bg-slate-50 px-5 py-2.5 text-xs font-bold text-[#0A2540] transition">
                    Explore Other Services
                </a>
            </div>
        </div>
    @endif

    @include('website.partials.service-faqs', ['faqs' => $faqs ?? collect()])
</div>
