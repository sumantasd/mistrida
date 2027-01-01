@extends('layouts.website')

@push('structured_data')
    @include('website.partials.breadcrumb-schema', ['items' => [
        ['name' => 'Home', 'url' => route('website.home')],
        ['name' => 'Offers', 'url' => route('website.offers')],
    ]])
@endpush

@section('content')
<div class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- Section A: Hero --}}
    <section class="bg-[#0A2540] text-white">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-4">
            <nav class="hidden lg:flex text-xs text-white/75 items-center gap-1.5" aria-label="Breadcrumb">
                <a href="{{ route('website.home') }}" class="hover:text-[#FF6B00] transition">Home</a>
                <span>/</span>
                <span class="text-white font-semibold">Offers</span>
            </nav>
            <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#FF6B00]/15 text-[#FF6B00] text-xs font-bold uppercase tracking-wider">
                Offers &amp; Coupons
            </span>
            <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight">Great Services. Special Offers.</h1>
            <p class="text-sm sm:text-base text-white/80 max-w-2xl">
                Explore available offers on home services through Mistri Da.
            </p>
        </div>
    </section>

    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 space-y-10">
        {{-- Section D: Offer Category Filter Tabs --}}
        <div class="flex flex-wrap items-center gap-2.5">
            <a href="{{ route('website.offers') }}" class="rounded-[12px] px-4 py-2 text-xs font-bold transition {{ $activeFilter === 'all' ? 'bg-[#0A2540] text-white' : 'bg-white border border-slate-200 text-[#0A2540] hover:border-[#FF6B00]' }}">
                All Offers ({{ $allActiveCount }})
            </a>
            <a href="{{ route('website.offers', ['filter' => 'service']) }}" class="rounded-[12px] px-4 py-2 text-xs font-bold transition {{ $activeFilter === 'service' ? 'bg-[#0A2540] text-white' : 'bg-white border border-slate-200 text-[#0A2540] hover:border-[#FF6B00]' }}">
                Service-Specific ({{ $serviceOfferCount }})
            </a>
            <a href="{{ route('website.offers', ['filter' => 'category']) }}" class="rounded-[12px] px-4 py-2 text-xs font-bold transition {{ $activeFilter === 'category' ? 'bg-[#0A2540] text-white' : 'bg-white border border-slate-200 text-[#0A2540] hover:border-[#FF6B00]' }}">
                Category-Specific ({{ $categoryOfferCount }})
            </a>
        </div>

        {{-- Section B & C: Active Offers --}}
        @if ($offers->isEmpty())
            <div class="rounded-[16px] bg-white border border-slate-200 p-8 sm:p-12 text-center shadow-xs space-y-3">
                <h2 class="text-lg font-extrabold text-[#0A2540]">No Active Offers Available Right Now</h2>
                <p class="text-xs sm:text-sm text-slate-600 max-w-md mx-auto">
                    There are currently no active offers matching this filter. Explore our service categories to compare Mistri-specific prices.
                </p>
                <a href="{{ route('website.services') }}" class="inline-flex items-center justify-center rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-2.5 text-xs sm:text-sm font-bold text-white transition">
                    Explore Services
                </a>
            </div>
        @else
            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
                @foreach ($offers as $offer)
                    @php
                        $isPercent = strtolower((string) $offer->offer_type) === 'percentage';
                        $discountLabel = $isPercent
                            ? rtrim(rtrim(number_format((float) $offer->discount_value, 2), '0'), '.').'% OFF'
                            : '₹'.number_format((float) $offer->discount_value, 0).' OFF';

                        $catList = collect($offer->applicable_category_ids ?? [])->map(fn ($id) => $categoryNames[$id] ?? null)->filter()->values();
                        $srvList = collect($offer->applicable_service_ids ?? [])->map(fn ($id) => $serviceNames[$id] ?? null)->filter()->values();
                    @endphp
                    <article class="rounded-[16px] bg-white border border-slate-200 p-5 sm:p-6 shadow-xs flex flex-col justify-between gap-4 hover:border-[#FF6B00]/60 transition">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <span class="inline-flex items-center rounded-full bg-orange-50 border border-orange-200 px-3 py-1 text-xs font-extrabold text-[#FF6B00]">
                                    {{ $discountLabel }}
                                </span>
                                @if ($offer->is_premium_only)
                                    <span class="inline-flex items-center rounded-full bg-[#0A2540] px-2.5 py-0.5 text-[10px] font-bold uppercase text-white">Members</span>
                                @endif
                            </div>

                            <h2 class="text-base sm:text-lg font-extrabold text-[#0A2540]">{{ $offer->title }}</h2>

                            @if (! empty($offer->description))
                                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $offer->description }}</p>
                            @endif

                            @if ($catList->isNotEmpty() || $srvList->isNotEmpty())
                                <div class="text-[11px] text-slate-500 space-y-1">
                                    @if ($catList->isNotEmpty())
                                        <p><strong>Categories:</strong> {{ $catList->implode(', ') }}</p>
                                    @endif
                                    @if ($srvList->isNotEmpty())
                                        <p><strong>Services:</strong> {{ $srvList->implode(', ') }}</p>
                                    @endif
                                </div>
                            @endif

                            <div class="flex flex-wrap gap-1.5 text-[11px] font-semibold text-slate-500">
                                @if ((float) $offer->min_booking_amount > 0)
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1">Min booking &#8377;{{ number_format((float) $offer->min_booking_amount, 0) }}</span>
                                @endif
                                @if ((float) $offer->max_discount_amount > 0)
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1">Max discount &#8377;{{ number_format((float) $offer->max_discount_amount, 0) }}</span>
                                @endif
                                @if ($offer->starts_at)
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1">From {{ $offer->starts_at->format('d M Y') }}</span>
                                @endif
                                @if ($offer->expires_at)
                                    <span class="rounded-lg bg-slate-100 px-2.5 py-1">Expires {{ $offer->expires_at->format('d M Y') }}</span>
                                @endif
                            </div>
                        </div>

                        @if (! empty($offer->code))
                            <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-3">
                                <div class="rounded-xl border border-dashed border-[#0A2540]/30 bg-[#F8FAFC] px-3 py-1.5">
                                    <span class="text-xs font-extrabold tracking-wider text-[#0A2540]">{{ $offer->code }}</span>
                                </div>
                                <button
                                    type="button"
                                    onclick="if (navigator.clipboard) { navigator.clipboard.writeText(@js($offer->code)).then(() => { this.textContent = 'Copied!'; setTimeout(() => { this.textContent = 'Copy Code'; }, 1800); }); }"
                                    class="rounded-[12px] bg-[#0A2540] hover:bg-[#14375f] px-4 py-2 text-xs font-bold text-white transition cursor-pointer"
                                >
                                    Copy Code
                                </button>
                            </div>
                        @endif
                    </article>
                @endforeach
            </div>
        @endif

        {{-- Section E: Expired Offers (read-only, never usable) --}}
        @if ($expiredOffers->isNotEmpty())
            <section class="space-y-4 pt-4">
                <h2 class="text-lg font-extrabold text-slate-500">Recently Expired Offers</h2>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @foreach ($expiredOffers as $exp)
                        <article class="rounded-[16px] bg-slate-100/80 border border-slate-200 p-4 opacity-75 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-xs font-bold text-slate-600">{{ $exp->title }}</span>
                                <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-700 text-[10px] font-bold uppercase">Expired</span>
                            </div>
                            <p class="text-[11px] text-slate-500">Expired on {{ $exp->expires_at?->format('d M Y') }}</p>
                        </article>
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Section F: CTA --}}
        <section class="rounded-[16px] bg-[#0A2540] text-white p-7 sm:p-10 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-xl sm:text-2xl font-extrabold">Find the Right Service for Your Home</h2>
                <p class="text-xs sm:text-sm text-white/80 mt-1">Browse all 14 home service categories and choose your preferred Mistri.</p>
            </div>
            <a href="{{ route('website.services') }}" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white shrink-0 text-center transition">
                Explore Services
            </a>
        </section>
    </div>
</div>
@endsection
