<div class="space-y-8">
    <!-- Search & Category Filter Bar -->
    <div class="bg-white rounded-2xl border border-slate-200 p-4 sm:p-5 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
            <div class="relative flex-1">
                <svg class="h-4 w-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke-width="1.75" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-5.197-5.197m0 0A7.5 7.5 0 105.196 5.196a7.5 7.5 0 0010.607 10.607z" />
                </svg>
                <input type="text"
                       wire:model.live.debounce.300ms="search"
                       placeholder="Search services (e.g., Electrician, Plumbing, AC Repair)..."
                       aria-label="Search services"
                       class="w-full rounded-xl border border-slate-200 bg-[#F4F7FB] pl-10 pr-4 py-2.5 text-sm text-slate-800 placeholder:text-slate-400 focus:border-[#092D55] focus:bg-white focus:outline-none" />
            </div>
            @if ($categoryId !== '' || trim($search) !== '')
                <button type="button" wire:click="clearFilters"
                        class="px-4 py-2.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50 cursor-pointer">
                    Clear Filters
                </button>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Service Categories">
            @if ($moreOnly)
                <span class="px-3 py-1.5 rounded-lg bg-[#FFF4E8] text-[#FF7900] text-xs font-bold">
                    More Categories
                </span>
            @else
                <button type="button" wire:click="selectCategory('')"
                        class="px-3.5 py-2 rounded-lg text-xs font-semibold transition cursor-pointer {{ $categoryId === '' ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                    All Categories
                </button>
            @endif
            @foreach ($categories as $cat)
                <button type="button" wire:click="selectCategory('{{ $cat->id }}')"
                        class="px-3.5 py-2 rounded-lg text-xs font-semibold transition cursor-pointer {{ (string) $categoryId === (string) $cat->id ? 'bg-[#092D55] text-white' : 'bg-[#F4F7FB] text-slate-700 hover:bg-slate-200' }}">
                    {{ $cat->name }}
                </button>
            @endforeach
        </div>

        @php
            $selectedCat = $categoryId !== '' ? $categories->first(fn ($c) => (string) $c->id === (string) $categoryId || $c->slug === $categoryId) : null;
        @endphp
        @if ($selectedCat && $selectedCat->children->isNotEmpty())
            <div class="pt-3 border-t border-slate-100 flex flex-wrap items-center gap-2" role="group" aria-label="Subcategories">
                <span class="text-[11px] font-bold uppercase tracking-wider text-slate-400 mr-1">Subcategories:</span>
                <button type="button" wire:click="selectSubcategory('')"
                        class="px-3 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer {{ $subcategoryId === '' ? 'bg-[#FF7900] text-white' : 'bg-[#FFF4E8] text-[#092D55] hover:bg-[#FF7900]/20' }}">
                    All {{ $selectedCat->name }}
                </button>
                @foreach ($selectedCat->children as $sub)
                    <button type="button" wire:click="selectSubcategory('{{ $sub->id }}')"
                            class="px-3 py-1.5 rounded-lg text-xs font-semibold transition cursor-pointer {{ (string) $subcategoryId === (string) $sub->id ? 'bg-[#FF7900] text-white' : 'bg-[#FFF4E8] text-[#092D55] hover:bg-[#FF7900]/20' }}">
                        {{ $sub->name }}
                    </button>
                @endforeach
            </div>
        @endif
    </div>

    <!-- Loading Indicator -->
    <div wire:loading.flex class="items-center justify-center py-4 text-xs font-semibold text-[#092D55] gap-2">
        <span class="inline-block h-4 w-4 rounded-full border-2 border-[#FF7900] border-t-transparent animate-spin"></span>
        Updating services...
    </div>

    <!-- Services Grid -->
    @if ($services->count() > 0)
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-6">
            @foreach ($services as $srv)
                <article class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-xs hover:shadow-md hover:border-[#FF7900]/60 transition flex flex-col">
                    <div class="aspect-video bg-[#F4F7FB] flex items-center justify-center overflow-hidden border-b border-slate-100">
                        <img src="{{ $srv->imageUrl() }}" alt="{{ $srv->name }}" loading="lazy" class="w-full h-full object-cover" />
                    </div>

                    <div class="p-5 flex-1 flex flex-col justify-between gap-4">
                        <div>
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-block px-2.5 py-0.5 rounded-full bg-orange-50 text-[#FF7900] text-[11px] font-semibold">
                                    {{ $srv->category?->name ?? 'Service' }}
                                </span>
                                @if ($srv->is_featured)
                                    <span class="text-[11px] font-semibold text-[#092D55]">Featured</span>
                                @endif
                            </div>
                            <h2 class="text-lg font-bold text-[#092D55] mt-2">
                                <a href="{{ route('website.services.show', $srv->slug) }}" class="hover:text-[#FF7900] transition">
                                    {{ $srv->name }}
                                </a>
                            </h2>
                            @if ($srv->short_description)
                                <p class="text-xs text-slate-600 mt-1.5 line-clamp-2">{{ $srv->short_description }}</p>
                            @endif
                        </div>

                        <div class="pt-4 border-t border-slate-100 flex items-center justify-between gap-3">
                            <div>
                                <span class="block text-[11px] text-slate-400">Starting at</span>
                                <span class="text-base font-extrabold text-[#092D55]">₹{{ number_format((float) $srv->base_price, 2) }}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <a href="{{ route('website.services.show', $srv->slug) }}"
                                   class="px-3.5 py-2 rounded-lg border border-slate-200 text-xs font-semibold text-[#092D55] hover:bg-slate-50">
                                    Details
                                </a>
                                <a href="{{ route('website.services.show', $srv->slug) }}#book"
                                   class="px-3.5 py-2 rounded-lg bg-[#FF7900] text-white text-xs font-semibold hover:bg-[#e56d00]">
                                    Book Now
                                </a>
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>

        @if ($services->hasPages())
            <div class="pt-4">{{ $services->links() }}</div>
        @endif
    @else
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-3">
            <p class="text-base font-bold text-[#092D55]">No services found</p>
            <p class="text-xs text-slate-500">Try clearing your search term or selecting a different service category.</p>
            <button type="button" wire:click="clearFilters"
                    class="px-4 py-2 rounded-lg bg-[#092D55] text-white text-xs font-semibold hover:bg-[#072344] cursor-pointer">
                Reset Search & Filters
            </button>
        </div>
    @endif
</div>
