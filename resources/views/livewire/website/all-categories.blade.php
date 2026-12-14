<div class="space-y-5 lg:space-y-8">
    {{-- Breadcrumb (Desktop Only) + Heading + Search --}}
    <div class="space-y-3 lg:space-y-4">
        <nav aria-label="Breadcrumb" class="hidden lg:flex items-center gap-2 text-xs font-medium text-slate-500">
            <a href="{{ route('website.home') }}" class="inline-flex items-center gap-1.5 hover:text-[#FF7900] transition">
                <svg class="w-3.5 h-3.5 text-[#092D55]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/>
                </svg>
                <span>Home</span>
            </a>
            <span class="text-slate-400">&gt;</span>
            <span class="text-[#092D55] font-semibold">All Service Categories</span>
        </nav>

        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3.5 lg:gap-5">
            <div>
                <h1 class="lg:hidden text-xl font-extrabold text-[#0A2540] tracking-tight leading-tight">
                    Explore <span class="text-[#FF6B00]">Services</span>
                </h1>
                <h1 class="hidden lg:block text-3xl sm:text-[36px] font-extrabold text-[#092D55] tracking-tight leading-tight">
                    Explore All Service
                    <span class="text-[#FF7900] relative inline-block">
                        Categories
                        <svg class="absolute -bottom-1.5 left-0 w-full h-2 text-[#FF7900]" viewBox="0 0 180 10" fill="none">
                            <path d="M2 7.5C52 2 128 2 178 7.5" stroke="currentColor" stroke-width="3" stroke-linecap="round"/>
                        </svg>
                    </span>
                </h1>
                <p class="mt-1 lg:mt-2 text-xs sm:text-sm lg:text-[15px] text-slate-600">
                    Find trusted professionals for your home.
                </p>
            </div>

            {{-- App-style Search Bar --}}
            <form wire:submit="submitSearch" class="w-full lg:w-[440px] shrink-0">
                <div class="flex items-center bg-white rounded-2xl lg:rounded-full border border-slate-200/90 shadow-xs p-1.5 focus-within:border-[#FF6B00] transition">
                    <div class="pl-3 pr-2 text-slate-400 shrink-0">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <circle cx="11" cy="11" r="7"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5"/>
                        </svg>
                    </div>
                    <input
                        type="text"
                        wire:model.live.debounce.250ms="search"
                        placeholder="Search services or categories..."
                        aria-label="Search services or categories"
                        class="w-full bg-transparent text-sm text-slate-800 placeholder:text-slate-400 focus:outline-none pr-2"
                    >
                    @if(trim($search) !== '')
                        <button
                            type="button"
                            wire:click="clearSearch"
                            aria-label="Clear search"
                            class="px-2 text-xs font-semibold text-slate-400 hover:text-slate-600 cursor-pointer"
                        >
                            &times;
                        </button>
                    @endif
                    <button
                        type="submit"
                        class="rounded-full bg-[#FF7900] hover:bg-[#e56d00] text-white text-xs sm:text-sm font-semibold px-5 py-2.5 transition shrink-0 cursor-pointer shadow-xs"
                    >
                        Search
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Loading Indicator --}}
    <div wire:loading.flex class="items-center justify-center py-2 text-xs font-semibold text-[#092D55] gap-2">
        <span class="inline-block h-4 w-4 rounded-full border-2 border-[#FF7900] border-t-transparent animate-spin"></span>
        Searching categories...
    </div>

    {{-- 4-Column Desktop / 2-Column Tablet / 1-Column Mobile Grid --}}
    @if ($categories->isNotEmpty())
        @php
            $remainder = $categories->count() % 4;
            $bannerInlineSpan = $remainder === 2 || $remainder === 1;
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4 lg:gap-5">
            @foreach ($categories as $category)
                @php
                    $catLower = strtolower($category->name);
                    $catImageUrl = method_exists($category, 'imageUrl') ? $category->imageUrl() : null;
                @endphp
                <a
                    href="{{ route('website.services.show', $category->slug) }}"
                    class="group bg-white rounded-[18px] lg:rounded-2xl border border-slate-200/80 shadow-xs hover:shadow-md hover:border-[#FF6B00]/70 transition-all duration-200 p-3 sm:p-3.5 flex items-center lg:items-stretch gap-3 lg:gap-3.5 min-h-[104px] lg:min-h-[146px]"
                >
                    {{-- Left: Category Image --}}
                    <div class="w-20 h-20 sm:w-[96px] sm:h-[96px] lg:w-[112px] lg:h-auto rounded-xl overflow-hidden bg-slate-100 shrink-0">
                        @if ($catImageUrl)
                            <img
                                src="{{ $catImageUrl }}"
                                alt="{{ $category->name }}"
                                class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                            >
                        @else
                            <div class="w-full h-full flex items-center justify-center bg-[#F4F7FB] text-[#092D55] text-xs font-bold">
                                {{ strtoupper(substr($category->name, 0, 2)) }}
                            </div>
                        @endif
                    </div>

                    {{-- Right: Icon + Name + Description + Explore Services --}}
                    <div class="flex-1 min-w-0 flex flex-col justify-between py-0.5">
                        <div>
                            <div class="w-7 h-7 rounded-lg bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                                @if(str_contains($catLower, 'electri'))
                                    <svg class="w-4 h-4" fill="currentColor" viewBox="0 0 24 24"><path d="M13 2L4.5 13.5H11L10 22L19.5 10.5H13L13 2Z"/></svg>
                                @elseif(str_contains($catLower, 'plumb'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l-2 2m0 0l-5 5a2.828 2.828 0 104 4l5-5m-2-6l2-2m-2 2l4 4m-9 3v3"/></svg>
                                @elseif(str_contains($catLower, 'ac') || str_contains($catLower, 'refrigerator'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3v18M3 12h18M5.6 5.6l12.8 12.8M18.4 5.6L5.6 18.4"/></svg>
                                @elseif(str_contains($catLower, 'ro') || str_contains($catLower, 'water'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3s-6 6.75-6 11a6 6 0 0012 0c0-4.25-6-11-6-11z"/></svg>
                                @elseif(str_contains($catLower, 'carpent'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                                @elseif(str_contains($catLower, 'paint'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 5h13v5H4V5zm13 2.5h2a1 1 0 011 1V12l-7 2v5"/></svg>
                                @elseif(str_contains($catLower, 'clean'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 4l5 5-9 9H6v-5l9-9z"/></svg>
                                @elseif(str_contains($catLower, 'pest'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                @elseif(str_contains($catLower, 'shift') || str_contains($catLower, 'moving'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 7h11v10H3V7zm11 3h4l3 3v4h-7v-7z"/></svg>
                                @elseif(str_contains($catLower, 'driver'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.5"/></svg>
                                @elseif(str_contains($catLower, 'cook'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 14h12v4a2 2 0 01-2 2H8a2 2 0 01-2-2v-4zm1-2a4 4 0 011-7.874A4.5 4.5 0 0116.5 4.126 4 4 0 0117 12H7z"/></svg>
                                @elseif(str_contains($catLower, 'patient') || str_contains($catLower, 'care'))
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z"/></svg>
                                @else
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="4" y="4" width="16" height="16" rx="3"/></svg>
                                @endif
                            </div>

                            <h2 class="mt-2 text-[15px] font-bold text-[#092D55] leading-snug group-hover:text-[#FF7900] transition line-clamp-1">
                                {{ $category->name }}
                            </h2>
                            <p class="mt-1 text-xs text-slate-500 leading-relaxed line-clamp-2">
                                {{ $category->description ?: 'Verified local professionals for '.$category->name.'.' }}
                            </p>
                        </div>

                        <span class="mt-1.5 lg:mt-2.5 inline-flex items-center gap-1 text-xs font-bold text-[#FF6B00]">
                            <span class="lg:hidden">Explore</span>
                            <span class="hidden lg:inline">Explore Services</span>
                            <span class="group-hover:translate-x-0.5 transition">&rarr;</span>
                        </span>
                    </div>
                </a>
            @endforeach

            {{-- Inline Support Banner in last 2 columns when 14 categories sit on a 4-column desktop grid --}}
            <div class="{{ $bannerInlineSpan ? 'md:col-span-2' : 'col-span-full' }} rounded-2xl bg-[#092D55] text-white overflow-hidden relative flex flex-col sm:flex-row items-center justify-between gap-4 p-5 sm:px-6 shadow-md min-h-[146px]">
                <div class="flex items-center gap-4 relative z-10">
                    <div class="w-12 h-12 rounded-full bg-white text-[#FF7900] flex items-center justify-center shrink-0 shadow-sm">
                        <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3 14v-3a9 9 0 0118 0v3M4 14h2a1 1 0 011 1v3a1 1 0 01-1 1H5a2 2 0 01-2-2v-2a1 1 0 011-1zm14 0h2a1 1 0 011 1v2a2 2 0 01-2 2h-1a1 1 0 01-1-1v-3a1 1 0 011-1z"/>
                        </svg>
                    </div>
                    <div>
                        <h2 class="text-lg sm:text-xl font-extrabold leading-tight">
                            Not sure what you need?<br>
                            <span class="text-[#FF7900]">We&rsquo;re here to help.</span>
                        </h2>
                        <p class="mt-1 text-xs text-white/80 leading-relaxed">
                            Tell us your requirement and we&rsquo;ll suggest the right service for you.
                        </p>
                        <a href="{{ route('website.contact') }}" class="mt-3 inline-flex items-center gap-2 rounded-full bg-[#FF7900] hover:bg-[#e56d00] text-white text-xs font-bold px-5 py-2 transition shadow-sm">
                            <span>Get Help Now</span>
                            <span>&rarr;</span>
                        </a>
                    </div>
                </div>

                <div class="hidden sm:block w-28 h-28 rounded-2xl overflow-hidden border-2 border-[#FF7900]/60 shrink-0 relative z-10">
                    <img src="{{ asset('images/website/hero-technician.jpg') }}" alt="Mistri Da Support" class="w-full h-full object-cover object-top">
                </div>
            </div>
        </div>
    @else
        <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center space-y-3">
            <p class="text-base font-bold text-[#092D55]">No matching service categories found</p>
            <p class="text-sm text-slate-500">Try a different keyword or clear your search filter.</p>
            @if (trim($search) !== '')
                <button type="button" wire:click="clearSearch" class="rounded-full bg-[#FF7900] px-5 py-2 text-xs font-semibold text-white cursor-pointer">
                    Show All Categories
                </button>
            @endif
        </div>
    @endif

    {{-- Optional Matching Services section when user searches --}}
    @if (trim($search) !== '' && $matchingServices->isNotEmpty())
        <div class="pt-4 border-t border-slate-200 space-y-4">
            <h2 class="text-lg font-bold text-[#092D55]">Matching Bookable Services</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach ($matchingServices as $srv)
                    <a href="{{ route('website.services.show', $srv->slug) }}" class="rounded-2xl bg-white border border-slate-200 p-4 hover:border-[#FF7900] transition">
                        <span class="text-[11px] font-semibold text-[#FF7900]">{{ $srv->category?->name }}</span>
                        <p class="mt-1 text-sm font-bold text-[#092D55]">{{ $srv->name }}</p>
                        @if (!is_null($srv->base_price))
                            <p class="mt-2 text-xs font-semibold text-slate-600">&#8377;{{ number_format((float) $srv->base_price, 0) }}</p>
                        @endif
                    </a>
                @endforeach
            </div>
        </div>
    @endif
</div>
