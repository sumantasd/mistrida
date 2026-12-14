@php
    $heroImageUrl = app(\App\Services\Media\MediaStorageService::class)->publicUrl(
        ! empty($page->featured_image_path) ? $page->featured_image_path : null,
        asset('images/website/hero-technician.jpg')
    ) ?? asset('images/website/hero-technician.jpg');
@endphp

<div class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- Section A: Hero --}}
    <section class="bg-[#0A2540] text-white">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            <div class="lg:col-span-7 space-y-5">
                <nav aria-label="Breadcrumb" class="flex items-center gap-1.5 text-xs text-white/75">
                    <a href="{{ route('website.home') }}" class="hover:text-[#FF6B00] transition">Home</a>
                    <span>/</span>
                    <span class="text-white font-semibold">{{ $page->title ?: 'About Mistrida' }}</span>
                </nav>
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#FF6B00]/15 text-[#FF6B00] text-xs font-bold uppercase tracking-wider">
                    About Mistrida
                </span>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight">
                    Making Home Services Easier, One Booking at a Time.
                </h1>
                <p class="text-sm sm:text-base text-white/80 max-w-2xl leading-relaxed">
                    {{ $page->excerpt ?: 'Mistri Da is a home services marketplace designed to help customers discover available service professionals, compare their profiles and pricing, and book the Mistri they prefer.' }}
                </p>
                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <a href="{{ route('website.services') }}" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white transition">
                        Explore Services &rarr;
                    </a>
                    <a href="{{ route('partner.landing') }}" class="rounded-[12px] border border-white/25 hover:border-white px-6 py-3 text-sm font-bold text-white transition">
                        Become a Mistri
                    </a>
                </div>
            </div>
            <div class="lg:col-span-5">
                <div class="rounded-[16px] overflow-hidden border border-white/15 shadow-xl">
                    <img src="{{ $heroImageUrl }}" alt="Mistri Da Marketplace" class="w-full h-56 sm:h-72 object-cover" />
                </div>
            </div>
        </div>
    </section>

    {{-- Section B, C, D: Who We Are + Mission + Vision --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 grid grid-cols-1 lg:grid-cols-12 gap-6">
        <div class="lg:col-span-7 rounded-[16px] bg-white border border-slate-200 p-6 sm:p-8 shadow-xs space-y-4">
            <h2 class="text-2xl font-extrabold text-[#0A2540]">Who We Are</h2>
            <p class="text-sm text-slate-600 leading-relaxed">
                Mistri Da brings customers and independent service professionals together through one convenient online platform.
            </p>
            <p class="text-sm text-slate-600 leading-relaxed">
                From everyday household maintenance to essential home repair needs, our platform helps customers explore available services, review Mistri profiles and choose the professional who best suits their requirements.
            </p>
            <p class="text-sm text-slate-600 leading-relaxed">
                Our goal is to make discovering and booking home services more convenient and transparent.
            </p>
            @if (trim(strip_tags((string) $page->content)) !== '')
                <div class="pt-3 border-t border-slate-100 prose prose-slate max-w-none text-sm">
                    {!! $processedContent !!}
                </div>
            @endif
        </div>

        <div class="lg:col-span-5 space-y-5">
            <div class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs space-y-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-[#FF6B00]">Our Mission</span>
                <p class="text-sm text-[#0A2540] font-semibold leading-relaxed">
                    To simplify access to home services by creating a convenient marketplace where customers can find and choose service professionals.
                </p>
            </div>
            <div class="rounded-[16px] bg-[#0A2540] text-white p-6 shadow-xs space-y-2">
                <span class="text-xs font-extrabold uppercase tracking-wider text-[#FF6B00]">Our Vision</span>
                <p class="text-sm text-white/90 font-semibold leading-relaxed">
                    To build a trusted and accessible home services marketplace that connects households with skilled service professionals across supported locations.
                </p>
            </div>
        </div>
    </section>

    {{-- Section E: Why Choose Mistri Da? --}}
    <section class="bg-white border-y border-slate-100 py-12">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <h2 class="text-2xl font-extrabold text-[#0A2540]">Why Choose Mistri Da?</h2>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-5">
                @foreach ([
                    ['Choose Your Preferred Mistri', 'Browse eligible Mistris and select the exact professional you want to book.'],
                    ['Transparent Mistri-Specific Pricing', 'See each Mistri’s configured service price before submitting your booking request.'],
                    ['Convenient Online Booking', 'Pick your service, date, time slot, and service address in a few steps.'],
                    ['Multiple Home Service Categories', 'Explore 14 main categories and 55 subcategories across home repair and care.'],
                    ['Booking Status Updates', 'Follow your booking from request submission through acceptance, progress, and completion.'],
                    ['Dedicated Customer & Partner Portals', 'Manage bookings, addresses, profiles, pricing, and earnings in dedicated portals.'],
                ] as [$featTitle, $featDesc])
                    <div class="rounded-[16px] bg-[#F8FAFC] border border-slate-200 p-5 space-y-2">
                        <h3 class="text-sm font-extrabold text-[#0A2540]">{{ $featTitle }}</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $featDesc }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Section F: Our Marketplace --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 space-y-6">
        <h2 class="text-2xl font-extrabold text-[#0A2540]">Our Marketplace</h2>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <div class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs space-y-2">
                <h3 class="text-base font-extrabold text-[#0A2540]">Customer</h3>
                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">Explores services, chooses a Mistri and manages bookings.</p>
            </div>
            <div class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs space-y-2">
                <h3 class="text-base font-extrabold text-[#0A2540]">Mistri</h3>
                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">Registers as a Partner, manages services and pricing, and handles booking requests.</p>
            </div>
            <div class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs space-y-2">
                <h3 class="text-base font-extrabold text-[#0A2540]">Mistri Da</h3>
                <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">Provides the platform, booking workflow and management system.</p>
            </div>
        </div>
    </section>

    {{-- Section G & H: Become a Partner + Final CTA --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 pb-14 grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-[16px] bg-[#0A2540] text-white p-7 sm:p-8 space-y-4">
            <h2 class="text-2xl font-extrabold">Are You a Skilled Service Professional?</h2>
            <p class="text-xs sm:text-sm text-white/80 leading-relaxed">
                Join Mistri Da as a Partner and manage your professional profile, services, pricing and booking requests through your Partner Portal.
            </p>
            <a href="{{ route('partner.landing') }}" class="inline-flex items-center justify-center rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-2.5 text-xs sm:text-sm font-bold text-white transition">
                Become a Mistri &rarr;
            </a>
        </div>
        <div class="rounded-[16px] bg-white border border-slate-200 p-7 sm:p-8 flex flex-col justify-center space-y-4 shadow-xs">
            <h2 class="text-2xl font-extrabold text-[#0A2540]">Let's Make Home Services Easier.</h2>
            <p class="text-xs sm:text-sm text-slate-600">Browse all active categories and choose the Mistri right for your home.</p>
            <div>
                <a href="{{ route('website.services') }}" class="inline-flex items-center justify-center rounded-[12px] bg-[#0A2540] hover:bg-[#12375c] px-6 py-3 text-sm font-bold text-white transition">
                    Explore Services &rarr;
                </a>
            </div>
        </div>
    </section>
</div>
