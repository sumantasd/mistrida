@props([
    'title',
    'viewAllUrl',
    'services',
    'startingPrices' => [],
    'variant' => 'desktop',
    'sectionId' => null,
])

@php
    $resolveImg = static function (string $name, ?string $categoryName = null): string {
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

@if($variant === 'mobile')
    @if($services->isNotEmpty())
        <section @if($sectionId) id="{{ $sectionId }}" @endif aria-label="{{ $title }}" class="space-y-2.5">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-[15px] font-extrabold text-[#0A2540]">{{ $title }}</h2>
                <a href="{{ $viewAllUrl }}" class="text-xs font-bold text-[#FF6B00] hover:underline shrink-0">
                    View All &rarr;
                </a>
            </div>

            <div class="grid grid-cols-3 gap-2">
                @foreach($services->take(6) as $mSrv)
                    @php
                        $mImg = $mSrv->image_path ? $mSrv->imageUrl() : $resolveImg($mSrv->name, $mSrv->category?->name);
                        $mPrice = $startingPrices[$mSrv->id] ?? null;
                    @endphp
                    <a href="{{ route('website.services.mistris', $mSrv->slug) }}"
                       class="rounded-2xl bg-white border border-slate-200/80 shadow-xs overflow-hidden flex flex-col justify-between min-w-0 hover:border-[#FF6B00]/60 transition">
                        <div class="h-20 sm:h-24 bg-slate-100 overflow-hidden">
                            <img src="{{ $mImg }}" alt="{{ $mSrv->name }}" class="w-full h-full object-cover">
                        </div>
                        <div class="p-2 flex-1 flex flex-col justify-between gap-1.5">
                            <h3 class="text-[11px] font-extrabold text-[#0A2540] leading-tight line-clamp-2">{{ $mSrv->name }}</h3>
                            <div class="flex items-center justify-between gap-1 pt-1 border-t border-slate-100">
                                @if($mPrice !== null)
                                    <span class="text-[10px] font-extrabold text-[#FF6B00] truncate">
                                        From ₹{{ number_format((float) $mPrice, 0) }}
                                    </span>
                                @else
                                    <span class="text-[9.5px] font-bold text-[#0A2540]/75 truncate">
                                        Pricing by Mistri
                                    </span>
                                @endif
                                <span class="w-5 h-5 rounded-full bg-orange-50 text-[#FF6B00] flex items-center justify-center text-[10px] font-extrabold shrink-0">
                                    &rarr;
                                </span>
                            </div>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>
    @endif
@else
    @if($services->isNotEmpty())
        <section @if($sectionId) id="{{ $sectionId }}" @endif class="bg-white py-10 lg:py-12 border-t border-slate-100/80">
            <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
                <div class="flex items-end justify-between gap-4">
                    <div>
                        <h2 class="text-2xl sm:text-[26px] font-extrabold text-[#092D55] tracking-tight">{{ $title }}</h2>
                        <div class="w-20 h-1 bg-[#FF7900] rounded-full mt-2"></div>
                    </div>
                    <a href="{{ $viewAllUrl }}" class="inline-flex items-center gap-1.5 text-sm font-semibold text-[#FF7900] hover:text-[#e56d00] transition shrink-0">
                        <span>View All</span>
                        <span>&rarr;</span>
                    </a>
                </div>

                <div class="mt-7 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                    @foreach($services->take(6) as $service)
                        @php
                            $imgUrl = $service->image_path ? $service->imageUrl() : $resolveImg($service->name, $service->category?->name);
                            $dPrice = $startingPrices[$service->id] ?? null;
                        @endphp
                        <div class="group bg-white rounded-2xl border border-slate-200/80 shadow-sm hover:shadow-lg transition overflow-hidden flex flex-col">
                            <a href="{{ route('website.services.mistris', $service->slug) }}" class="h-44 overflow-hidden bg-slate-100 block">
                                <img
                                    src="{{ $imgUrl }}"
                                    alt="{{ $service->name }}"
                                    class="w-full h-full object-cover group-hover:scale-105 transition duration-300"
                                >
                            </a>
                            <div class="p-4 flex-1 flex flex-col justify-between">
                                <div>
                                    <a href="{{ route('website.services.mistris', $service->slug) }}" class="block">
                                        <h3 class="text-base font-bold text-[#092D55] line-clamp-1 group-hover:text-[#FF7900] transition">{{ $service->name }}</h3>
                                    </a>
                                    <p class="mt-1 text-xs text-slate-500 line-clamp-2">
                                        {{ $service->short_description ?: ($service->category?->name ?? 'Verified home service') }}
                                    </p>
                                </div>
                                <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between gap-2">
                                    @if($dPrice !== null)
                                        <span class="text-sm font-extrabold text-[#FF6B00]">
                                            From ₹{{ number_format((float) $dPrice, 0) }}
                                        </span>
                                    @else
                                        <span class="text-xs font-bold text-[#092D55]/80">
                                            Pricing by Mistri
                                        </span>
                                    @endif
                                    <a
                                        href="{{ route('website.services.mistris', $service->slug) }}"
                                        aria-label="Choose Mistri for {{ $service->name }}"
                                        class="w-9 h-9 rounded-xl bg-[#FF7900] hover:bg-[#e56d00] text-white flex items-center justify-center font-bold transition shadow-sm"
                                    >
                                        &rarr;
                                    </a>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        </section>
    @endif
@endif
