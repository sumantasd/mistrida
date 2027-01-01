@php
    $heroImageUrl = app(\App\Services\Media\MediaStorageService::class)->publicUrl(
        ! empty($page->featured_image_path) ? $page->featured_image_path : null,
        asset('images/website/hero-technician.jpg')
    ) ?? asset('images/website/hero-technician.jpg');
    $aboutSocials = app(\App\Services\Admin\WebsiteCmsService::class)->getActiveSocialLinks();
@endphp

<div class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- 1. Premium Hero Section --}}
    <section class="relative overflow-hidden bg-[#0A2540] text-white">
        <div class="pointer-events-none absolute -top-24 -right-24 w-80 h-80 rounded-full bg-[#FF6B00]/15 blur-3xl"></div>
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-12 items-center relative z-10">
            <div class="lg:col-span-7 space-y-5">
                <nav aria-label="Breadcrumb" class="hidden lg:flex items-center gap-1.5 text-xs text-white/75">
                    <a href="{{ route('website.home') }}" class="hover:text-[#FF6B00] transition">Home</a>
                    <span>/</span>
                    <span class="text-white font-semibold">About Mistri Da</span>
                </nav>
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#FF6B00]/15 border border-[#FF6B00]/30 text-[#FF9B4D] text-xs font-bold uppercase tracking-wider">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    <span>Home Services Marketplace</span>
                </span>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight leading-tight">
                    About Mistri Da
                </h1>
                <p class="text-sm sm:text-base text-white/80 max-w-2xl leading-relaxed">
                    {{ $page->excerpt ?: 'Mistri Da is a home-services marketplace connecting households and workplaces with verified, skilled service professionals through transparent pricing and structured booking.' }}
                </p>
                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <a href="{{ route('website.services') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white shadow-sm transition">
                        <span>Explore Our Services</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                    <a href="{{ route('website.contact') }}" class="inline-flex items-center rounded-xl border border-white/25 hover:border-white px-6 py-3 text-sm font-bold text-white transition">
                        Contact Us
                    </a>
                </div>
            </div>
            <div class="lg:col-span-5">
                <div class="rounded-2xl overflow-hidden border border-white/15 shadow-2xl bg-[#123B59]">
                    <img
                        src="{{ $heroImageUrl }}"
                        alt="Verified Mistri Da Home Service Technician"
                        class="w-full h-60 sm:h-80 object-cover object-top"
                        loading="eager"
                    />
                </div>
            </div>
        </div>
    </section>

    {{-- 2. Who We Are --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 lg:gap-10 items-center">
            <div class="lg:col-span-6 space-y-4">
                <span class="text-xs font-extrabold uppercase tracking-wider text-[#FF6B00]">Who We Are</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-[#0A2540] leading-snug">
                    Connecting Households with Skilled &amp; Verified Service Professionals
                </h2>
                <p class="text-sm sm:text-base text-slate-600 leading-relaxed">
                    Mistri Da brings customers and independent local service professionals together on one reliable platform. Whether you need electrical work, plumbing, appliance repair, or routine home maintenance, we make finding the right Mistri straightforward.
                </p>
                <p class="text-sm sm:text-base text-slate-600 leading-relaxed">
                    Customers can browse available services, compare verified Mistri profiles and upfront pricing, choose a convenient date and time slot, and track every stage of their booking.
                </p>
                @if (trim(strip_tags((string) $page->content)) !== '')
                    <div class="pt-3 border-t border-slate-200 prose prose-slate max-w-none text-sm">
                        {!! $processedContent !!}
                    </div>
                @endif
            </div>
            <div class="lg:col-span-6 grid grid-cols-2 gap-4">
                <div class="rounded-2xl overflow-hidden border border-slate-200 shadow-xs bg-white">
                    <img src="{{ asset('images/website/service-electrical.jpg') }}" alt="Electrical Home Service" class="w-full h-44 sm:h-56 object-cover" loading="lazy" />
                </div>
                <div class="rounded-2xl overflow-hidden border border-slate-200 shadow-xs bg-white mt-4 sm:mt-6">
                    <img src="{{ asset('images/website/service-ac.jpg') }}" alt="Appliance and AC Service" class="w-full h-44 sm:h-56 object-cover" loading="lazy" />
                </div>
            </div>
        </div>
    </section>

    {{-- 3. Our Mission & Vision --}}
    <section class="bg-white border-y border-slate-100 py-12 sm:py-16">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 md:grid-cols-2 gap-6">
            <div class="rounded-2xl bg-[#F8FAFC] border border-slate-200 p-6 sm:p-8 shadow-xs space-y-3">
                <div class="w-11 h-11 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <circle cx="12" cy="12" r="9"/>
                        <circle cx="12" cy="12" r="5"/>
                        <circle cx="12" cy="12" r="1.5" fill="currentColor"/>
                    </svg>
                </div>
                <span class="block text-xs font-extrabold uppercase tracking-wider text-[#FF6B00]">Our Mission</span>
                <h3 class="text-lg sm:text-xl font-extrabold text-[#0A2540]">Simple, Transparent Home Services</h3>
                <p class="text-sm text-slate-600 leading-relaxed">
                    To simplify access to everyday home services by providing a dependable marketplace where customers can discover, compare, and book verified local professionals with clear pricing.
                </p>
            </div>

            <div class="rounded-2xl bg-[#0A2540] text-white p-6 sm:p-8 shadow-sm space-y-3">
                <div class="w-11 h-11 rounded-xl bg-white/10 text-[#FF6B00] flex items-center justify-center">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </div>
                <span class="block text-xs font-extrabold uppercase tracking-wider text-[#FF9B4D]">Our Vision</span>
                <h3 class="text-lg sm:text-xl font-extrabold text-white">Trusted Local Expertise Everywhere</h3>
                <p class="text-sm text-white/85 leading-relaxed">
                    To build a trusted, technology-enabled home-services ecosystem that empowers skilled service partners and delivers dependable service experiences to households across supported regions.
                </p>
            </div>
        </div>
    </section>

    {{-- 4. Why Choose Mistri Da --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 space-y-8">
        <div class="max-w-2xl space-y-2">
            <span class="text-xs font-extrabold uppercase tracking-wider text-[#FF6B00]">Why Choose Mistri Da</span>
            <h2 class="text-2xl sm:text-3xl font-extrabold text-[#0A2540]">Built for Confidence &amp; Convenience</h2>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
            @foreach ([
                ['Verified Professionals', 'Service partners undergo onboarding and KYC verification before appearing in customer listings.', 'M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z'],
                ['Transparent Pricing', 'View each Mistri’s configured base price, inspection fee, and add-ons clearly before confirming a booking.', 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z'],
                ['Convenient Booking', 'Select your service area, preferred date, time slot, and saved address in just a few steps.', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'],
                ['Quality Service', 'Track real-time job progress with OTP-verified start and completion workflows plus customer ratings.', 'M11.049 2.927c.3-.921 1.603-.921 1.902 0l1.519 4.674a1 1 0 00.95.69h4.915c.969 0 1.371 1.24.588 1.81l-3.976 2.888a1 1 0 00-.363 1.118l1.518 4.674c.3.922-.755 1.688-1.538 1.118l-3.976-2.888a1 1 0 00-1.176 0l-3.976 2.888c-.783.57-1.838-.197-1.538-1.118l1.518-4.674a1 1 0 00-.363-1.118l-3.976-2.888c-.784-.57-.38-1.81.588-1.81h4.914a1 1 0 00.951-.69l1.519-4.674z'],
                ['Customer Support', 'Dedicated support tickets, safety reporting, and responsive assistance whenever you need help.', 'M18.364 5.636a9 9 0 11-12.728 0M12 9v4m0 4h.01'],
                ['Reliable Home Services', 'Wide coverage across electrical, plumbing, appliance repair, AC servicing, cleaning, and maintenance.', 'M3 10.5L12 3l9 7.5V20a1 1 0 01-1 1h-5.5v-6h-5v6H4a1 1 0 01-1-1v-9.5z'],
            ] as [$featTitle, $featDesc, $featIcon])
                <div class="rounded-2xl bg-white border border-slate-200 p-6 shadow-xs space-y-3 hover:border-[#FF6B00]/40 transition">
                    <div class="w-10 h-10 rounded-xl bg-[#FFF1E6] text-[#FF6B00] flex items-center justify-center">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $featIcon }}"/>
                        </svg>
                    </div>
                    <h3 class="text-base font-extrabold text-[#0A2540]">{{ $featTitle }}</h3>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $featDesc }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- 5. How Mistri Da Works --}}
    <section class="bg-white border-y border-slate-100 py-12 sm:py-16">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 space-y-8">
            <div class="max-w-2xl space-y-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-[#FF6B00]">How Mistri Da Works</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold text-[#0A2540]">Four Simple Steps to Get Things Done</h2>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
                @foreach ([
                    ['01', 'Explore Services', 'Browse home-service categories available in your selected city or service area.'],
                    ['02', 'Select a Service', 'Pick the exact service you need and view available Mistris with their pricing.'],
                    ['03', 'Book a Verified Mistri', 'Choose your preferred Mistri, schedule a date and time slot, and confirm your address.'],
                    ['04', 'Get Your Service Completed', 'Track arrival, verify job completion via OTP, and rate your service experience.'],
                ] as [$stepNo, $stepTitle, $stepDesc])
                    <div class="rounded-2xl bg-[#F8FAFC] border border-slate-200 p-6 space-y-3">
                        <span class="inline-flex items-center justify-center w-9 h-9 rounded-xl bg-[#0A2540] text-white text-xs font-extrabold">
                            {{ $stepNo }}
                        </span>
                        <h3 class="text-base font-extrabold text-[#0A2540]">{{ $stepTitle }}</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $stepDesc }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- 6. Our Commitment --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16">
        <div class="rounded-3xl bg-gradient-to-br from-[#0A2540] to-[#123B59] text-white p-6 sm:p-10 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center shadow-lg">
            <div class="lg:col-span-7 space-y-4">
                <span class="text-xs font-extrabold uppercase tracking-wider text-[#FF9B4D]">Our Commitment</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold leading-snug">
                    Dedicated to Quality, Transparency &amp; Safety
                </h2>
                <p class="text-sm sm:text-base text-white/85 leading-relaxed">
                    Every interaction on Mistri Da is built around clear expectations—upfront pricing, verified partner onboarding, OTP-confirmed service milestones, and dedicated safety and support channels for both customers and service partners.
                </p>
                @if ($aboutSocials !== [])
                    <div class="pt-2 space-y-2">
                        <p class="text-xs font-bold uppercase tracking-wider text-white/70">Connect with Mistri Da</p>
                        <x-social-links variant="footer" :links="$aboutSocials" />
                    </div>
                @endif
            </div>
            <div class="lg:col-span-5">
                <div class="rounded-2xl overflow-hidden border border-white/15 shadow-xl">
                    <img src="{{ asset('images/website/service-plumbing.jpg') }}" alt="Reliable Home Maintenance" class="w-full h-52 sm:h-64 object-cover" loading="lazy" />
                </div>
            </div>
        </div>
    </section>

    {{-- 7. Final CTA --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 pb-14">
        <div class="rounded-3xl bg-white border border-slate-200 p-8 sm:p-10 text-center space-y-5 shadow-xs">
            <h2 class="text-2xl sm:text-3xl font-extrabold text-[#0A2540]">
                Need a Trusted Professional for Your Home?
            </h2>
            <p class="text-sm sm:text-base text-slate-600 max-w-xl mx-auto">
                Explore available home services in your area or reach out to our team if you need assistance.
            </p>
            <div class="flex flex-wrap items-center justify-center gap-3 pt-1">
                <a href="{{ route('website.services') }}" class="inline-flex items-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white shadow-sm transition">
                    <span>Book a Service</span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
                <a href="{{ route('website.contact') }}" class="inline-flex items-center rounded-xl border border-slate-300 hover:border-[#0A2540] px-6 py-3 text-sm font-bold text-[#0A2540] transition">
                    Contact Us
                </a>
            </div>
        </div>
    </section>
</div>
