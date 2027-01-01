@php
    $heroImageUrl = app(\App\Services\Media\MediaStorageService::class)->publicUrl(
        ! empty($page->featured_image_path) ? $page->featured_image_path : null,
        asset('images/website/hero-technician.jpg')
    ) ?? asset('images/website/hero-technician.jpg');
@endphp

<div class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- Section A: Hero --}}
    <section class="bg-[#0A2540] text-white relative overflow-hidden">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            <div class="lg:col-span-7 space-y-5">
                <nav aria-label="Breadcrumb" class="hidden lg:flex items-center gap-1.5 text-xs text-white/75">
                    <a href="{{ route('website.home') }}" class="hover:text-[#FF6B00] transition">Home</a>
                    <span>/</span>
                    <span class="text-white font-semibold">{{ $page->title ?: 'How It Works' }}</span>
                </nav>
                <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#FF6B00]/15 text-[#FF6B00] text-xs font-bold uppercase tracking-wider">
                    Simple &amp; Transparent
                </span>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight">
                    Home Services Made Simple
                </h1>
                <p class="text-sm sm:text-base text-white/80 max-w-2xl leading-relaxed">
                    {{ $page->excerpt ?: 'Find the right service, choose your preferred Mistri and book professional home services through Mistri Da.' }}
                </p>
                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <a href="{{ route('website.services') }}" class="inline-flex items-center justify-center rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white shadow-sm transition">
                        Explore Services &rarr;
                    </a>
                    <a href="{{ route('partner.landing') }}" class="inline-flex items-center justify-center rounded-[12px] border border-white/25 hover:border-white px-6 py-3 text-sm font-bold text-white transition">
                        Become a Mistri
                    </a>
                </div>
            </div>
            <div class="lg:col-span-5">
                <div class="rounded-[16px] overflow-hidden border border-white/15 shadow-xl bg-white/5">
                    <img src="{{ $heroImageUrl }}" alt="Mistri Da Home Service Professional" class="w-full h-56 sm:h-72 object-cover" />
                </div>
            </div>
        </div>
    </section>

    {{-- Section B: How Customer Booking Works (4 Steps) --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-14 space-y-8">
        <div class="text-center max-w-2xl mx-auto space-y-2">
            <h2 class="text-2xl sm:text-3xl font-extrabold text-[#0A2540]">How Customer Booking Works</h2>
            <p class="text-xs sm:text-sm text-slate-600">You choose the Mistri you prefer—no automatic reassignment.</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach ([
                ['1', 'Choose Your Service', 'Explore available home services and select the service you need.'],
                ['2', 'Choose Your Mistri', 'View available Mistris, compare their profiles and service-specific prices, and choose the Mistri you prefer.'],
                ['3', 'Book Your Service', 'Select your preferred date, time and service address, then confirm your booking.'],
                ['4', 'Get Your Service Done', 'Your selected Mistri receives the booking request. Once accepted, you can follow the booking status and receive the service.'],
            ] as [$num, $title, $desc])
                <article class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs hover:border-[#FF6B00]/60 transition space-y-3">
                    <span class="w-10 h-10 rounded-xl bg-[#FF6B00]/10 text-[#FF6B00] font-extrabold text-base flex items-center justify-center">
                        {{ $num }}
                    </span>
                    <h3 class="text-base font-extrabold text-[#0A2540]">{{ $title }}</h3>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $desc }}</p>
                </article>
            @endforeach
        </div>
    </section>

    {{-- Section C: What Happens After Booking? --}}
    <section class="bg-white border-y border-slate-100 py-12">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <div class="max-w-2xl space-y-2">
                <h2 class="text-2xl font-extrabold text-[#0A2540]">What Happens After Booking?</h2>
                <p class="text-xs sm:text-sm text-slate-600">
                    Every booking follows a clear status lifecycle. If a Mistri rejects a request, we notify you so you can choose another available Mistri directly.
                </p>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
                @foreach ([
                    'Booking Submitted',
                    'Mistri Reviews Request',
                    'Accepted / Rejected',
                    'Service Scheduled',
                    'Service In Progress',
                    'Completed',
                ] as $idx => $stage)
                    <div class="rounded-[16px] bg-[#F8FAFC] border border-slate-200 p-4 text-center space-y-1.5">
                        <span class="inline-block text-[10px] font-extrabold uppercase tracking-wider text-[#FF6B00]">Stage {{ $idx + 1 }}</span>
                        <p class="text-xs font-bold text-[#0A2540]">{{ $stage }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Section D & E: Pay on Service + For Mistris --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div class="rounded-[16px] bg-white border border-slate-200 p-6 sm:p-8 shadow-xs space-y-3">
            <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold uppercase tracking-wider">Payment Process</span>
            <h2 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Pay on Service</h2>
            <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                Customers can confirm an eligible booking without paying an online advance. Payment status is updated when the service payment is actually collected and recorded.
            </p>
        </div>

        <div class="rounded-[16px] bg-[#0A2540] text-white p-6 sm:p-8 shadow-xs space-y-4">
            <span class="inline-flex items-center px-3 py-1 rounded-full bg-[#FF6B00]/20 text-[#FF6B00] text-[11px] font-bold uppercase tracking-wider">For Mistris</span>
            <h2 class="text-xl sm:text-2xl font-extrabold">Partner With Mistri Da</h2>
            <ul class="space-y-2 text-xs sm:text-sm text-white/85 list-disc pl-5">
                <li>Register as a Partner and complete your professional profile.</li>
                <li>Submit KYC documents and wait for Admin review and approval.</li>
                <li>Manage your services, Mistri-specific pricing, and availability.</li>
                <li>Receive and respond to eligible customer booking requests.</li>
            </ul>
            <a href="{{ route('partner.landing') }}" class="inline-flex items-center justify-center rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-2.5 text-xs sm:text-sm font-bold text-white transition">
                Become a Mistri &rarr;
            </a>
        </div>
    </section>

    {{-- CMS Editable Notes (if updated by Admin) --}}
    @if (trim(strip_tags((string) $page->content)) !== '')
        <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 pb-8">
            <div class="rounded-[16px] bg-white border border-slate-200 p-6 sm:p-8 prose prose-slate max-w-none text-sm">
                {!! $processedContent !!}
            </div>
        </section>
    @endif

    {{-- Section F: FAQ --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 pb-12">
        <div class="rounded-[16px] bg-white border border-slate-200 p-6 sm:p-8 shadow-xs space-y-4">
            <h2 class="text-xl sm:text-2xl font-extrabold text-[#0A2540]">Frequently Asked Questions</h2>
            <div class="divide-y divide-slate-100">
                @foreach ([
                    ['How can I book a service?', 'Browse categories or search for a service, select the specific service you need, compare eligible Mistris, and submit a booking request with your date, time, and address.'],
                    ['Can I choose my preferred Mistri?', 'Yes. Mistri Da lets you inspect available Mistri profiles and Mistri-specific prices so you choose the exact Mistri you want.'],
                    ['When is my booking confirmed?', 'Your booking request is sent to your chosen Mistri for review and is confirmed once the Mistri accepts it.'],
                    ['What happens if a Mistri rejects my request?', 'You are notified of the rejection and can select another available Mistri for the service. Mistri Da does not silently reassign another provider.'],
                    ['When do I pay?', 'With Pay on Service, you can confirm an eligible booking without paying online in advance. Payment is recorded once collected after service completion.'],
                    ['Can I cancel a booking?', 'Eligible bookings can be cancelled before service start according to our Cancellation & Refund Policy.'],
                    ['How can I become a Mistri?', 'Visit our Partner Portal, complete the multi-step registration, upload your KYC documents, and await Admin verification.'],
                ] as [$q, $a])
                    <details class="group py-3.5">
                        <summary class="flex items-center justify-between gap-3 cursor-pointer list-none text-sm font-bold text-[#0A2540] hover:text-[#FF6B00]">
                            <span>{{ $q }}</span>
                            <span class="text-[#FF6B00] font-extrabold">+</span>
                        </summary>
                        <p class="mt-2 text-xs sm:text-sm text-slate-600 leading-relaxed">{{ $a }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- Section G: Final CTA --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 pb-14">
        <div class="rounded-[16px] bg-[#0A2540] text-white p-8 sm:p-10 text-center space-y-4">
            <h2 class="text-2xl sm:text-3xl font-extrabold">Ready to Get Your Home Service Done?</h2>
            <div class="flex flex-wrap items-center justify-center gap-3 pt-1">
                <a href="{{ route('website.services') }}" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white transition">
                    Explore Services
                </a>
                <a href="{{ route('website.services') }}" class="rounded-[12px] border border-white/25 hover:border-white px-6 py-3 text-sm font-bold text-white transition">
                    Book a Service
                </a>
            </div>
        </div>
    </section>
</div>
