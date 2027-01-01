@extends('layouts.website')

@push('structured_data')
    @include('website.partials.breadcrumb-schema', ['items' => array_values(array_filter([
        ['name' => 'Home', 'url' => route('website.home')],
        ['name' => 'Services', 'url' => route('website.services')],
        $service->category ? ['name' => $service->category->name, 'url' => route('website.services.show', $service->category->slug)] : null,
        ['name' => $service->name, 'url' => route('website.services.show', $service->slug)],
    ]))])
@endpush

@section('content')
@php
    $bookingParams = array_filter([
        'category_id' => $service->category_id,
        'subcategory_id' => $service->subcategory_id,
        'service_id' => $service->id,
    ]);
    $bookUrl = route('website.services.mistris', $service->slug);

    $galleryUrls = $service->galleryUrls();
    $mainImageUrl = $galleryUrls[0];
    $supportingImages = array_slice($galleryUrls, 1, 3);

    $hasFixedOrConfiguredPrice = match ($service->pricing_type) {
        'range' => $service->min_price !== null,
        default => $service->base_price !== null && (float) $service->base_price > 0,
    };

    // Build real configured inclusions from DB fields (no invented inclusions)
    $inclusions = [];
    if ((float) $service->inspection_fee > 0) {
        $inclusions[] = 'On-site fault inspection and diagnosis';
    }
    if ($service->estimated_duration_mins) {
        $inclusions[] = "Estimated service duration: ~ {$service->estimated_duration_mins} mins";
    }
    if ((int) $service->warranty_days > 0) {
        $inclusions[] = "{$service->warranty_days}-day service warranty support";
    }
    if ($service->description) {
        $lines = preg_split('/\r\n|\r|\n/', trim((string) $service->description)) ?: [];
        if (count($lines) > 1) {
            foreach ($lines as $line) {
                $clean = ltrim(trim($line), "-•* \t");
                if ($clean !== '') {
                    $inclusions[] = $clean;
                }
            }
        }
    }
@endphp

<div class="bg-[#F8FAFC] border-t border-slate-100">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-10 space-y-6">
        {{-- Breadcrumb: Home > Services > Main Category > Subcategory > Service Name --}}
        <nav class="hidden lg:flex flex-wrap items-center gap-2 text-xs font-medium text-slate-500" aria-label="Breadcrumb">
            <a href="{{ route('website.home') }}" class="inline-flex items-center gap-1.5 hover:text-[#FF7900] transition">
                <svg class="w-3.5 h-3.5 text-[#092D55]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/>
                </svg>
                <span>Home</span>
            </a>
            <span class="text-slate-400">&gt;</span>
            <a href="{{ route('website.services') }}" class="hover:text-[#FF7900] transition">Services</a>
            @if ($service->category)
                <span class="text-slate-400">&gt;</span>
                <a href="{{ route('website.services.show', $service->category->slug) }}" class="hover:text-[#FF7900] transition">
                    {{ $service->category->name }}
                </a>
            @endif
            @if ($service->subcategory)
                <span class="text-slate-400">&gt;</span>
                <a href="{{ route('website.services.show', ['slug' => $service->category?->slug ?? $service->subcategory->slug, 'subcategory' => $service->subcategory->id]) }}" class="hover:text-[#FF7900] transition">
                    {{ $service->subcategory->name }}
                </a>
            @endif
            <span class="text-slate-400">&gt;</span>
            <span class="text-[#092D55] font-semibold">{{ $service->name }}</span>
        </nav>

        {{-- Two-Column Layout: ~60% Left / ~40% Right --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-7 items-start">
            {{-- LEFT COLUMN (7/12 ≈ 58-60%) --}}
            <div class="lg:col-span-7 space-y-6">
                {{-- A. Service Image Gallery --}}
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3" id="service-gallery">
                    <div class="{{ count($supportingImages) > 0 ? 'sm:col-span-9' : 'sm:col-span-12' }} rounded-2xl overflow-hidden bg-white border border-slate-200/80 shadow-xs aspect-[16/10]">
                        <img
                            id="service-gallery-main"
                            src="{{ $mainImageUrl }}"
                            alt="{{ $service->name }}"
                            class="w-full h-full object-cover"
                        >
                    </div>

                    @if (count($supportingImages) > 0)
                        <div class="sm:col-span-3 flex sm:flex-col gap-2.5 overflow-x-auto sm:overflow-visible [scrollbar-width:none]">
                            <button
                                type="button"
                                data-gallery-thumb="{{ $mainImageUrl }}"
                                class="shrink-0 w-24 sm:w-full aspect-[16/10] rounded-xl overflow-hidden border-2 border-[#FF7900] bg-white shadow-2xs cursor-pointer"
                            >
                                <img src="{{ $mainImageUrl }}" alt="{{ $service->name }}" class="w-full h-full object-cover">
                            </button>
                            @foreach ($supportingImages as $thumbUrl)
                                <button
                                    type="button"
                                    data-gallery-thumb="{{ $thumbUrl }}"
                                    class="shrink-0 w-24 sm:w-full aspect-[16/10] rounded-xl overflow-hidden border border-slate-200 hover:border-[#FF7900] bg-white shadow-2xs cursor-pointer transition"
                                >
                                    <img src="{{ $thumbUrl }}" alt="{{ $service->name }}" class="w-full h-full object-cover">
                                </button>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- B. Category & Subcategory Labels + C. Service Information --}}
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($service->category)
                            <a href="{{ route('website.services.show', $service->category->slug) }}"
                               class="inline-flex items-center gap-1.5 rounded-full bg-[#FFF4E8] text-[#FF7900] border border-[#FF7900]/25 px-3.5 py-1 text-xs font-bold hover:bg-[#FF7900] hover:text-white transition">
                                <span>{{ $service->category->name }}</span>
                            </a>
                        @endif
                        @if ($service->subcategory)
                            <span class="inline-flex items-center rounded-full bg-white text-[#092D55] border border-slate-200 px-3.5 py-1 text-xs font-semibold">
                                {{ $service->subcategory->name }}
                            </span>
                        @endif
                    </div>

                    <h1 class="text-2xl sm:text-[32px] font-extrabold text-[#092D55] leading-tight tracking-tight">
                        {{ $service->name }}
                    </h1>

                    @if ($service->short_description)
                        <p class="text-sm sm:text-base font-medium text-slate-700 leading-relaxed">
                            {{ $service->short_description }}
                        </p>
                    @endif

                    @if ($service->description)
                        <div class="text-xs sm:text-sm text-slate-600 leading-relaxed whitespace-pre-line">
                            {{ $service->description }}
                        </div>
                    @endif
                </div>

                {{-- D. Benefits Strip --}}
                <div class="rounded-2xl bg-[#EEF4FB] border border-slate-200/70 p-4 sm:p-5 grid grid-cols-2 sm:grid-cols-4 gap-4">
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-full bg-white text-[#FF7900] flex items-center justify-center shadow-2xs shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <span class="text-xs font-bold text-[#092D55] leading-tight">Experienced Mistris</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-full bg-white text-[#FF7900] flex items-center justify-center shadow-2xs shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path stroke-linecap="round" d="M12 7v5l3 2"/></svg>
                        </div>
                        <span class="text-xs font-bold text-[#092D55] leading-tight">Quick Service</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-full bg-white text-[#FF7900] flex items-center justify-center shadow-2xs shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                        </div>
                        <span class="text-xs font-bold text-[#092D55] leading-tight">Quality Assured</span>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <div class="w-9 h-9 rounded-full bg-white text-[#FF7900] flex items-center justify-center shadow-2xs shrink-0">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z"/></svg>
                        </div>
                        <span class="text-xs font-bold text-[#092D55] leading-tight">Home Service</span>
                    </div>
                </div>

                {{-- E. What's Included (only when configured) --}}
                @if (count($inclusions) > 0)
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-1 h-5 rounded-full bg-[#FF7900]"></span>
                            <h2 class="text-lg font-extrabold text-[#092D55]">What&rsquo;s Included</h2>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            @foreach ($inclusions as $item)
                                <div class="flex items-start gap-2.5 text-xs sm:text-sm text-slate-700">
                                    <span class="w-5 h-5 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center shrink-0 mt-0.5">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                    </span>
                                    <span>{{ $item }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Optional Add-ons --}}
                @if ($service->addons->isNotEmpty())
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-1 h-5 rounded-full bg-[#FF7900]"></span>
                            <h2 class="text-lg font-extrabold text-[#092D55]">Available Add-ons</h2>
                        </div>
                        <div class="divide-y divide-slate-100">
                            @foreach ($service->addons as $addon)
                                <div class="py-3 flex items-center justify-between gap-4 text-sm">
                                    <div>
                                        <p class="font-semibold text-[#092D55]">{{ $addon->name }}</p>
                                        @if ($addon->description)
                                            <p class="text-xs text-slate-500">{{ $addon->description }}</p>
                                        @endif
                                    </div>
                                    <span class="font-bold text-[#092D55] shrink-0">+ &#8377;{{ number_format((float) $addon->price, 2) }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endif

                {{-- Optional FAQs --}}
                @if ($service->faqs->isNotEmpty())
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 sm:p-6 shadow-xs space-y-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-1 h-5 rounded-full bg-[#FF7900]"></span>
                            <h2 class="text-lg font-extrabold text-[#092D55]">Frequently Asked Questions</h2>
                        </div>
                        <div class="divide-y divide-slate-100">
                            @foreach ($service->faqs as $faq)
                                <details class="py-3 group">
                                    <summary class="cursor-pointer font-semibold text-sm text-[#092D55] list-none flex justify-between items-center">
                                        <span>{{ $faq->question }}</span>
                                        <span class="text-[#FF7900] text-xs font-bold">+</span>
                                    </summary>
                                    <p class="mt-2 text-xs text-slate-600 leading-relaxed">{{ $faq->answer }}</p>
                                </details>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            {{-- RIGHT COLUMN (5/12 ≈ 40-42%) --}}
            <aside id="book" class="lg:col-span-5 space-y-5">
                {{-- A. Pricing Card --}}
                <div class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-sm space-y-4 relative overflow-hidden">
                    <div class="flex items-start justify-between gap-4">
                        <div>
                            <p class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Service Price</p>
                            @if ($service->pricing_type === 'range' && $service->min_price !== null)
                                <div class="text-3xl font-extrabold text-[#092D55] mt-1">
                                    &#8377;{{ number_format((float) $service->min_price, 0) }} &ndash; &#8377;{{ number_format((float) ($service->max_price ?? $service->min_price), 0) }}
                                </div>
                            @elseif ($service->base_price !== null && (float) $service->base_price > 0)
                                <div class="text-3xl font-extrabold text-[#092D55] mt-1">
                                    &#8377;{{ number_format((float) $service->base_price, 2) }}
                                </div>
                            @else
                                <div class="text-2xl font-extrabold text-[#092D55] mt-1">
                                    Enquiry / Quote
                                </div>
                            @endif
                            <p class="text-xs text-slate-500 mt-1">
                                Pricing type: <span class="font-semibold text-slate-700">{{ ucfirst(str_replace('_', ' ', $service->pricing_type)) }}</span>
                            </p>
                        </div>

                        <div class="w-12 h-12 rounded-2xl bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center shrink-0">
                            <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/>
                            </svg>
                        </div>
                    </div>

                    @if ((float) $service->inspection_fee > 0)
                        <div class="rounded-xl bg-[#F4F7FB] border border-slate-200/70 px-4 py-2.5 text-xs sm:text-sm flex items-center justify-between">
                            <span class="text-slate-600 font-medium">Inspection Fee</span>
                            <span class="font-bold text-[#092D55]">&#8377;{{ number_format((float) $service->inspection_fee, 2) }}</span>
                        </div>
                    @endif

                    @if ($hasFixedOrConfiguredPrice)
                        <a
                            href="{{ $bookUrl }}"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF7900] hover:bg-[#e56d00] text-white text-sm font-bold py-3.5 px-5 shadow-sm transition"
                        >
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <rect x="3" y="4" width="18" height="18" rx="2"/>
                                <path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/>
                            </svg>
                            <span>Book Now</span>
                        </a>
                    @else
                        <a
                            href="{{ route('website.contact', $bookingParams) }}"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#092D55] hover:bg-[#061D36] text-white text-sm font-bold py-3.5 px-5 shadow-sm transition"
                        >
                            <span>Request Quote</span>
                        </a>
                    @endif

                    {{-- Trust Indicators --}}
                    <div class="pt-2 grid grid-cols-3 gap-2 text-center border-t border-slate-100">
                        <div class="space-y-1">
                            <span class="w-7 h-7 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75m-3-7.036A11.959 11.959 0 013.598 6 11.99 11.99 0 003 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285z"/></svg>
                            </span>
                            <p class="text-[11px] font-semibold text-slate-600 leading-tight">Verified Local Mistris</p>
                        </div>
                        <div class="space-y-1">
                            <span class="w-7 h-7 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33"/></svg>
                            </span>
                            <p class="text-[11px] font-semibold text-slate-600 leading-tight">Transparent Pricing</p>
                        </div>
                        <div class="space-y-1">
                            <span class="w-7 h-7 mx-auto rounded-full bg-[#FFF4E8] text-[#FF7900] flex items-center justify-center">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="2" y="5" width="20" height="14" rx="2"/><path stroke-linecap="round" d="M2 10h20"/></svg>
                            </span>
                            <p class="text-[11px] font-semibold text-slate-600 leading-tight">Cash &amp; Online Payment</p>
                        </div>
                    </div>
                </div>

                {{-- B. How It Works (4 Steps) --}}
                <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-4">
                    <div class="flex items-center gap-2.5">
                        <span class="w-1 h-5 rounded-full bg-[#FF7900]"></span>
                        <h2 class="text-base font-extrabold text-[#092D55]">How It Works</h2>
                    </div>

                    <div class="grid grid-cols-4 gap-2 text-center items-start">
                        <div class="space-y-1.5">
                            <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] border border-[#FF7900]/30 text-[#FF7900] flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2"/><path stroke-linecap="round" d="M16 2v4M8 2v4M3 10h18"/></svg>
                            </div>
                            <p class="text-[11px] font-bold text-[#092D55] leading-tight">Book Service</p>
                        </div>
                        <div class="space-y-1.5">
                            <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] border border-[#FF7900]/30 text-[#FF7900] flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                            </div>
                            <p class="text-[11px] font-bold text-[#092D55] leading-tight">Mistri Assignment</p>
                        </div>
                        <div class="space-y-1.5">
                            <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] border border-[#FF7900]/30 text-[#FF7900] flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14.7 6.3a1 1 0 000 1.4l1.6 1.6a1 1 0 001.4 0l3.77-3.77a6 6 0 01-7.94 7.94l-6.91 6.91a2.12 2.12 0 01-3-3l6.91-6.91a6 6 0 017.94-7.94l-3.76 3.76z"/></svg>
                            </div>
                            <p class="text-[11px] font-bold text-[#092D55] leading-tight">Service at Home</p>
                        </div>
                        <div class="space-y-1.5">
                            <div class="w-10 h-10 mx-auto rounded-full bg-[#FFF4E8] border border-[#FF7900]/30 text-[#FF7900] flex items-center justify-center">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            </div>
                            <p class="text-[11px] font-bold text-[#092D55] leading-tight">Completion &amp; Feedback</p>
                        </div>
                    </div>
                </div>

                {{-- C. Related Services --}}
                @if (isset($relatedServices) && $relatedServices->isNotEmpty())
                    <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-xs space-y-4">
                        <div class="flex items-center gap-2.5">
                            <span class="w-1 h-5 rounded-full bg-[#FF7900]"></span>
                            <h2 class="text-base font-extrabold text-[#092D55]">Related Services</h2>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            @foreach ($relatedServices as $rel)
                                <a
                                    href="{{ route('website.services.show', $rel->slug) }}"
                                    class="group rounded-xl border border-slate-200/80 bg-white overflow-hidden hover:border-[#FF7900] hover:shadow-sm transition flex flex-col justify-between"
                                >
                                    <div>
                                        <div class="aspect-[16/10] bg-slate-100 overflow-hidden">
                                            <img src="{{ $rel->imageUrl() }}" alt="{{ $rel->name }}" class="w-full h-full object-cover group-hover:scale-105 transition duration-200">
                                        </div>
                                        <p class="px-2.5 pt-2.5 text-xs font-bold text-[#092D55] line-clamp-2 leading-snug">
                                            {{ $rel->name }}
                                        </p>
                                    </div>
                                    <div class="px-2.5 py-2.5 flex items-center justify-between gap-1">
                                        <span class="text-[11px] font-bold text-[#FF7900]">
                                            @if ($rel->base_price !== null && (float) $rel->base_price > 0)
                                                From &#8377;{{ number_format((float) $rel->base_price, 0) }}
                                            @else
                                                Quote
                                            @endif
                                        </span>
                                        <span class="w-5 h-5 rounded-full bg-[#FF7900] text-white text-[10px] font-bold flex items-center justify-center">&rarr;</span>
                                    </div>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </aside>
        </div>
    </div>
</div>

<script>
(() => {
    const mainImg = document.getElementById('service-gallery-main');
    if (!mainImg) return;
    const thumbs = document.querySelectorAll('[data-gallery-thumb]');
    thumbs.forEach((btn) => {
        btn.addEventListener('click', () => {
            const src = btn.getAttribute('data-gallery-thumb');
            if (!src) return;
            mainImg.src = src;
            thumbs.forEach((b) => {
                b.classList.remove('border-2', 'border-[#FF7900]');
                b.classList.add('border', 'border-slate-200');
            });
            btn.classList.remove('border', 'border-slate-200');
            btn.classList.add('border-2', 'border-[#FF7900]');
        });
    });
})();
</script>
@endsection
