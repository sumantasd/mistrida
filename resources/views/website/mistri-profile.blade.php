@extends('layouts.website')

@section('content')
@php
    $user = $profile->user;
    $avatarUrl = $profile->avatarUrl();
    $dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    $bookTargetService = $selectedService ?? $qualifiedServices->first();
@endphp

<div class="bg-[#F8FAFC] border-t border-slate-100 pb-20 lg:pb-0">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-6 sm:py-10 space-y-7">
        <nav aria-label="Breadcrumb" class="hidden lg:flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500">
            <a href="{{ route('website.home') }}" class="hover:text-[#FF7900] transition">Home</a>
            <span>&gt;</span>
            <a href="{{ route('website.services') }}" class="hover:text-[#FF7900] transition">Services</a>
            @if ($selectedService)
                <span>&gt;</span>
                <a href="{{ route('website.services.mistris', $selectedService->slug) }}" class="hover:text-[#FF7900] transition">{{ $selectedService->name }}</a>
            @endif
            <span>&gt;</span>
            <span class="text-[#092D55] font-semibold">{{ $user?->name }}</span>
        </nav>

        {{-- A. Profile Header --}}
        <section class="rounded-2xl bg-[#092D55] text-white p-6 sm:p-8 shadow-lg flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div class="flex flex-col sm:flex-row sm:items-center gap-5">
                <img src="{{ $avatarUrl }}" alt="{{ $user?->name }}" class="w-20 h-20 rounded-2xl object-cover border-2 border-[#FF7900] bg-white shrink-0">

                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h1 class="text-2xl sm:text-3xl font-extrabold tracking-tight">{{ $user?->name }}</h1>
                        @if ($profile->isVerified())
                            <span class="rounded-full bg-emerald-500/20 border border-emerald-400/40 px-3 py-0.5 text-xs font-bold text-emerald-200">
                                &#10003; Verified Professional
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-4 text-xs sm:text-sm text-white/85">
                        @if ((int) $profile->total_reviews > 0)
                            <span class="font-bold text-[#FF7900]">&#9733; {{ number_format((float) $profile->avg_rating, 1) }} ({{ $profile->total_reviews }} reviews)</span>
                        @endif
                        @if ((int) $profile->experience_years > 0)
                            <span>{{ $profile->experience_years }} years experience</span>
                        @endif
                        @if ((int) $profile->total_jobs_completed > 0)
                            <span>{{ $profile->total_jobs_completed }} jobs completed</span>
                        @endif
                    </div>

                    @if ($profile->bio)
                        <p class="text-xs sm:text-sm text-white/80 max-w-2xl leading-relaxed">{{ $profile->bio }}</p>
                    @endif
                </div>
            </div>

            @if ($bookTargetService && ($locationEligible ?? true))
                <a
                    href="{{ route('website.services.book', ['service' => $bookTargetService->slug, 'mistriSlug' => $profile->provider_code]) }}"
                    class="shrink-0 inline-flex items-center justify-center rounded-xl bg-[#FF7900] hover:bg-[#e56d00] px-6 py-3.5 text-sm font-bold text-white shadow-md transition"
                >
                    Book This Mistri
                </a>
            @elseif (! ($locationEligible ?? true))
                <span class="shrink-0 inline-flex items-center justify-center rounded-xl bg-white/10 border border-white/20 px-4 py-2.5 text-xs font-semibold text-amber-200">
                    Not available in your selected location
                </span>
            @endif
        </section>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            {{-- Left Column: Skills, Qualified Services & Reviews --}}
            <div class="lg:col-span-8 space-y-6">
                {{-- B. Professional Skills --}}
                <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs space-y-4">
                    <h2 class="text-lg font-extrabold text-[#092D55]">Categories &amp; Verified Skills</h2>
                    <div class="flex flex-wrap gap-2">
                        @foreach ($profile->categories as $cat)
                            <span class="rounded-full bg-[#092D55] text-white px-3.5 py-1 text-xs font-semibold">{{ $cat->name }}</span>
                        @endforeach
                        @foreach ($profile->skills as $skill)
                            <span class="rounded-full bg-[#FFF4E8] text-[#FF7900] border border-[#FF7900]/25 px-3.5 py-1 text-xs font-semibold">{{ $skill->name }}</span>
                        @endforeach
                    </div>
                </div>

                {{-- C. Qualified Services & Pricing --}}
                <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs space-y-4">
                    <h2 class="text-lg font-extrabold text-[#092D55]">Qualified Services &amp; Pricing</h2>
                    @if ($qualifiedServices->isNotEmpty())
                        <div class="divide-y divide-slate-100">
                            @foreach ($qualifiedServices as $srv)
                                <div class="py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                    <div>
                                        <p class="text-sm font-bold text-[#092D55]">{{ $srv->name }}</p>
                                        <p class="text-xs text-slate-500">
                                            {{ $srv->category?->name }}
                                            @if ($srv->subcategory) &bull; {{ $srv->subcategory->name }} @endif
                                            &bull; {{ ucfirst(str_replace('_', ' ', $srv->pricing_type)) }}
                                        </p>
                                    </div>
                                    <div class="flex items-center gap-3 shrink-0">
                                        <span class="text-sm font-extrabold text-[#092D55]">
                                            @if ($srv->base_price !== null && (float) $srv->base_price > 0)
                                                &#8377;{{ number_format((float) $srv->base_price, 0) }}
                                            @else
                                                Quote
                                            @endif
                                        </span>
                                        <a href="{{ route('website.services.book', ['service' => $srv->slug, 'mistriSlug' => $profile->provider_code]) }}"
                                           class="rounded-xl bg-[#FF7900] hover:bg-[#e56d00] px-4 py-2 text-xs font-bold text-white transition">
                                            Book Now
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-slate-500">No active services currently configured for this Mistri&rsquo;s categories.</p>
                    @endif
                </div>

                {{-- F. Approved Customer Reviews --}}
                <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-xs space-y-4">
                    <h2 class="text-lg font-extrabold text-[#092D55]">Customer Reviews</h2>
                    @if ($reviews->isNotEmpty())
                        <div class="space-y-3">
                            @foreach ($reviews as $review)
                                <div class="rounded-xl bg-[#F8FAFC] border border-slate-100 p-4">
                                    <div class="flex items-center justify-between text-xs">
                                        <span class="font-bold text-[#092D55]">{{ $review->customer?->name ?? 'Verified Customer' }}</span>
                                        <span class="font-bold text-[#FF7900]">&#9733; {{ number_format((float) $review->rating, 1) }}</span>
                                    </div>
                                    @if ($review->comment)
                                        <p class="mt-1.5 text-xs sm:text-sm text-slate-600">{{ $review->comment }}</p>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @else
                        <p class="text-sm text-slate-500">No approved customer reviews yet.</p>
                    @endif
                </div>
            </div>

            {{-- Right Column: Service Areas & Availability --}}
            <aside class="lg:col-span-4 space-y-6">
                @if ($selectedService)
                    <div class="bg-white rounded-2xl border-2 border-[#FF7900] p-5 shadow-sm space-y-3">
                        <p class="text-xs font-bold uppercase text-[#FF7900]">Selected Service</p>
                        <h3 class="text-base font-extrabold text-[#092D55]">{{ $selectedService->name }}</h3>
                        <p class="text-2xl font-extrabold text-[#092D55]">
                            @if ($selectedService->base_price !== null && (float) $selectedService->base_price > 0)
                                &#8377;{{ number_format((float) $selectedService->base_price, 2) }}
                            @else
                                Enquiry / Quote
                            @endif
                        </p>
                        @if ((float) $selectedService->inspection_fee > 0)
                            <p class="text-xs text-slate-500">Inspection Fee: &#8377;{{ number_format((float) $selectedService->inspection_fee, 2) }}</p>
                        @endif
                        <a href="{{ route('website.services.book', ['service' => $selectedService->slug, 'mistriSlug' => $profile->provider_code]) }}"
                           class="block w-full text-center rounded-xl bg-[#FF7900] hover:bg-[#e56d00] py-3 text-sm font-bold text-white transition">
                            Book This Mistri
                        </a>
                    </div>
                @endif

                {{-- D. Service Areas --}}
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-3">
                    <h2 class="text-base font-extrabold text-[#092D55]">Service Areas Covered</h2>
                    @if ($profile->serviceAreas->isNotEmpty())
                        <ul class="space-y-2 text-xs text-slate-600">
                            @foreach ($profile->serviceAreas as $area)
                                <li class="flex items-center justify-between rounded-xl bg-[#F4F7FB] px-3 py-2">
                                    <span class="font-semibold text-[#092D55]">{{ $area->name }}</span>
                                    <span>{{ $area->city?->name }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-xs text-slate-500">No active service areas listed.</p>
                    @endif
                </div>

                {{-- G. Weekly Availability --}}
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-3">
                    <h2 class="text-base font-extrabold text-[#092D55]">Availability Schedule</h2>
                    @if ($profile->availabilities->isNotEmpty())
                        <ul class="space-y-1.5 text-xs text-slate-600">
                            @foreach ($profile->availabilities as $slot)
                                <li class="flex items-center justify-between rounded-lg bg-[#F4F7FB] px-3 py-1.5">
                                    <span class="font-bold text-[#092D55]">{{ $dayNames[$slot->day_of_week] ?? 'Day' }}</span>
                                    <span>{{ substr((string) $slot->start_time, 0, 5) }} &ndash; {{ substr((string) $slot->end_time, 0, 5) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="text-xs text-slate-500">
                            {{ $profile->is_available ? 'Currently accepting bookings across standard daytime slots.' : 'Currently unavailable for new bookings.' }}
                        </p>
                    @endif
                </div>
            </aside>
        </div>
    </div>

    @if ($bookTargetService)
        <div class="lg:hidden fixed bottom-16 inset-x-0 z-30 bg-white/95 backdrop-blur border-t border-slate-200 px-4 py-3 shadow-[0_-4px_14px_rgba(10,37,64,0.08)] flex items-center justify-between gap-3">
            <div class="min-w-0">
                <p class="text-[11px] font-semibold text-slate-500 truncate">{{ $bookTargetService->name }}</p>
                <p class="text-sm font-extrabold text-[#0A2540] truncate">{{ $user?->name }}</p>
            </div>
            <a
                href="{{ route('website.services.book', ['service' => $bookTargetService->slug, 'mistriSlug' => $profile->provider_code]) }}"
                class="shrink-0 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-5 py-2.5 text-xs font-extrabold text-white shadow-sm transition"
            >
                Book This Mistri
            </a>
        </div>
    @endif
</div>
@endsection
