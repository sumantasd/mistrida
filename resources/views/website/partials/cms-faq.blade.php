@php
    $customerDashboardUrl = auth()->check() && auth()->user()?->hasRole('customer') ? route('customer.dashboard') : route('login');
    $customerSafetyUrl = auth()->check() && auth()->user()?->hasRole('customer') ? route('customer.safety-complaints') : route('login');
    $customerProfileUrl = auth()->check() && auth()->user()?->hasRole('customer') ? route('customer.profile') : route('login');
    $partnerPortalUrl = auth()->check() && auth()->user()?->hasRole('mistri') ? route('partner.dashboard') : route('partner.login');

    $faqCategories = [
        [
            'slug' => 'general-questions',
            'title' => 'General Questions',
            'icon' => 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            'items' => [
                [
                    'q' => 'What is Mistri Da?',
                    'a' => 'Mistri Da is a home-services booking platform that helps customers connect with service professionals for their home and office needs. Customers can explore available services, place booking requests and manage their bookings through the platform.',
                ],
                [
                    'q' => 'What services can I book through Mistri Da?',
                    'a' => 'Mistri Da offers home and office services across categories such as electrical work, plumbing, AC servicing and repair, appliance repair, refrigerator repair, RO and water purifier services, carpentry and other available home-maintenance services. Available services may vary by location.',
                    'link' => ['label' => 'Browse All Services', 'url' => route('website.services')],
                ],
                [
                    'q' => 'Where is Mistri Da available?',
                    'a' => 'Service availability depends on the customer’s location and the availability of service professionals. Select your location on the website to explore available services.',
                ],
                [
                    'q' => 'Is registration required to book a service?',
                    'a' => 'Customers should sign in or register whenever the platform requires it to complete a booking or manage their account, following the existing website booking and authentication requirements.',
                    'link' => ['label' => 'Login / Register', 'url' => route('login')],
                ],
                [
                    'q' => 'How can I contact Mistri Da?',
                    'a' => 'You can contact our support team through the Contact Us page or the available support options on the website.',
                    'link' => ['label' => 'Contact Us', 'url' => route('website.contact')],
                ],
            ],
        ],
        [
            'slug' => 'booking-and-services',
            'title' => 'Booking & Services',
            'icon' => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
            'items' => [
                [
                    'q' => 'How can I book a service?',
                    'a' => 'Follow these simple steps: 1. Open the Mistri Da website. 2. Select your location. 3. Browse the available service categories. 4. Choose your required service. 5. Provide the necessary booking details. 6. Submit your booking request. You can then track your booking through the available customer dashboard.',
                    'link' => ['label' => 'Explore Services', 'url' => route('website.services')],
                ],
                [
                    'q' => 'Can I choose a preferred date and time?',
                    'a' => 'You can select your preferred date and time where the booking interface provides these options. Final availability depends on the service schedule and professional availability.',
                ],
                [
                    'q' => 'How do I know whether my booking is confirmed?',
                    'a' => 'Check your Customer Dashboard for the latest booking status. Any confirmation notification provided by the platform should also be checked.',
                    'link' => ['label' => 'Customer Dashboard', 'url' => $customerDashboardUrl],
                ],
                [
                    'q' => 'Can I track my service booking?',
                    'a' => 'Yes. Log in to your Customer Dashboard and open the booking section to view the latest available booking information and status.',
                    'link' => ['label' => 'View My Bookings', 'url' => $customerDashboardUrl],
                ],
                [
                    'q' => 'Can I book multiple services?',
                    'a' => 'You can submit separate booking requests for different services, subject to the platform’s available booking options.',
                ],
                [
                    'q' => 'What happens if a service professional is unavailable?',
                    'a' => 'If the assigned professional becomes unavailable, the platform may review the booking and communicate an appropriate update or alternative arrangement, subject to availability.',
                    'link' => ['label' => 'Service Delivery Policy', 'url' => route('website.page', 'service-delivery-policy')],
                ],
            ],
        ],
        [
            'slug' => 'pricing-and-payments',
            'title' => 'Pricing & Payments',
            'icon' => 'M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            'items' => [
                [
                    'q' => 'How much does a service cost?',
                    'a' => 'Service charges depend on the selected service, work requirements, materials and other applicable charges. Review the displayed price or quotation before confirming the service.',
                ],
                [
                    'q' => 'Are there any additional charges?',
                    'a' => 'Any applicable inspection, visit, labour, material or other additional charges must be clearly communicated to the customer before the relevant service or charge is accepted.',
                ],
                [
                    'q' => 'Do I need to pay an inspection or visiting fee?',
                    'a' => 'An inspection or visiting fee may apply only where it has been disclosed to the customer and accepted before the booking or inspection. No undisclosed inspection fee should be charged merely because a customer declines the proposed service.',
                ],
                [
                    'q' => 'What payment methods are available?',
                    'a' => 'Available payment methods are displayed during checkout or payment. Use only the payment options currently enabled on the Mistri Da platform.',
                    'link' => ['label' => 'Payment Policy', 'url' => route('website.page', 'payment-policy')],
                ],
                [
                    'q' => 'What should I do if my payment is deducted but the booking is not updated?',
                    'a' => 'First check your booking and payment status. If the amount has been deducted but the booking remains unpaid or unconfirmed, contact Mistri Da Support with your booking reference and payment transaction details.',
                    'link' => ['label' => 'Contact Support', 'url' => route('website.contact')],
                ],
                [
                    'q' => 'Will I receive payment confirmation?',
                    'a' => 'Payment status and any available confirmation details can be checked through your booking or payment records.',
                ],
            ],
        ],
        [
            'slug' => 'cancellation-and-refunds',
            'title' => 'Cancellation & Refunds',
            'icon' => 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
            'items' => [
                [
                    'q' => 'Can I cancel my booking?',
                    'a' => 'Cancellation is subject to the applicable Cancellation & Refund Policy. Please review the cancellation conditions before submitting a cancellation request.',
                    'link' => ['label' => 'Cancellation & Refund Policy', 'url' => route('website.page', 'cancellation-and-refund-policy')],
                ],
                [
                    'q' => 'Will I receive a refund after cancelling a booking?',
                    'a' => 'Refund eligibility depends on the booking status, applicable cancellation conditions and the Cancellation & Refund Policy. Approved refunds will be processed according to the applicable policy.',
                    'link' => ['label' => 'Cancellation & Refund Policy', 'url' => route('website.page', 'cancellation-and-refund-policy')],
                ],
                [
                    'q' => 'How long does a refund take?',
                    'a' => 'Refund processing depends on the applicable policy and the payment provider or banking channel. Please refer to the refund information communicated by Mistri Da for your transaction.',
                ],
                [
                    'q' => 'What if I am dissatisfied with the service?',
                    'a' => 'Contact Mistri Da Support and explain the issue with your booking reference. The team can review the matter according to the applicable service and complaint policies.',
                    'link' => ['label' => 'Contact Support', 'url' => route('website.contact')],
                ],
            ],
        ],
        [
            'slug' => 'mistri-and-service-professionals',
            'title' => 'Mistri & Service Professionals',
            'icon' => 'M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z',
            'items' => [
                [
                    'q' => 'Who provides services through Mistri Da?',
                    'a' => 'Services are provided by service professionals or partners associated with the platform. Available professionals depend on the selected service and location.',
                ],
                [
                    'q' => 'Are service professionals verified?',
                    'a' => 'Mistri Da promotes verified service professionals. Any verification or onboarding checks must be understood according to the platform’s actual verification process and applicable terms.',
                    'link' => ['label' => 'Terms & Conditions', 'url' => route('website.page', 'terms-and-conditions')],
                ],
                [
                    'q' => 'Can I communicate with the assigned professional?',
                    'a' => 'Use the communication options provided by the platform for your booking. Follow the platform’s safety and communication guidelines.',
                ],
                [
                    'q' => 'What should I do if the professional does not arrive?',
                    'a' => 'Check your booking status first. If the professional does not arrive within the communicated schedule, contact Mistri Da Support with your booking reference.',
                    'link' => ['label' => 'Contact Support', 'url' => route('website.contact')],
                ],
                [
                    'q' => 'Can I request a different professional?',
                    'a' => 'If you have a valid concern regarding the assigned professional, contact support. Any reassignment will depend on availability and the applicable booking process.',
                ],
            ],
        ],
        [
            'slug' => 'safety-and-complaints',
            'title' => 'Safety & Complaints',
            'icon' => 'M12 3l7 3v5c0 4.97-2.99 8.84-7 10-4.01-1.16-7-5.03-7-10V6l7-3z M12 8v4m0 4h.01',
            'items' => [
                [
                    'q' => 'How can I report misconduct or inappropriate behaviour?',
                    'a' => 'Log in to your Customer Account and open the Safety & Complaints section. Submit your complaint with the relevant details and supporting evidence, if available.',
                    'link' => ['label' => 'Safety & Complaints', 'url' => $customerSafetyUrl],
                ],
                [
                    'q' => 'Can I report harassment, threats or unsafe behaviour?',
                    'a' => 'Yes. You can report harassment, threats, abusive conduct, misconduct, safety concerns or other inappropriate behaviour through the Safety & Complaints facility.',
                    'link' => ['label' => 'Safety & Misconduct Policy', 'url' => route('website.page', 'safety-misconduct-harassment-policy')],
                ],
                [
                    'q' => 'Can I track my complaint?',
                    'a' => 'Yes. Log in to your Customer Account and visit Safety & Complaints to view your submitted complaint and its latest available status.',
                    'link' => ['label' => 'Track Complaints', 'url' => $customerSafetyUrl],
                ],
                [
                    'q' => 'What should I do in an emergency?',
                    'a' => 'Move to a safe location and contact the appropriate local emergency services or police immediately. Do not wait for Mistri Da to respond before seeking emergency assistance. You may also report the incident through the platform when it is safe to do so.',
                ],
                [
                    'q' => 'Is my complaint information private?',
                    'a' => 'Complaint details and supporting evidence are handled through the platform’s applicable privacy and access-control procedures. Access is restricted according to the relevant account permissions and policies.',
                    'link' => ['label' => 'Privacy Policy', 'url' => route('website.page', 'privacy-policy')],
                ],
            ],
        ],
        [
            'slug' => 'account-and-support',
            'title' => 'Account & Support',
            'icon' => 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z',
            'items' => [
                [
                    'q' => 'How can I update my account information?',
                    'a' => 'Log in to your Customer Account and visit your profile section. Update the information through the available profile settings.',
                    'link' => ['label' => 'Customer Profile', 'url' => $customerProfileUrl],
                ],
                [
                    'q' => 'I forgot my login details. What should I do?',
                    'a' => 'Use the available login or account recovery options on the website. If you cannot access your account, contact customer support.',
                    'link' => ['label' => 'Login & Recovery', 'url' => route('login')],
                ],
                [
                    'q' => 'How can I view my previous bookings?',
                    'a' => 'Log in to your Customer Dashboard and visit the booking history or bookings section.',
                    'link' => ['label' => 'Customer Dashboard', 'url' => $customerDashboardUrl],
                ],
                [
                    'q' => 'How can I raise a support request?',
                    'a' => 'Visit the Contact Us or Help & Support section and use the available support form or contact options.',
                    'link' => ['label' => 'Contact Us', 'url' => route('website.contact')],
                ],
                [
                    'q' => 'What information should I provide when contacting support?',
                    'a' => 'Where applicable, provide your registered contact information, booking reference, a clear description of the issue and relevant supporting details. Never share passwords or OTPs.',
                ],
            ],
        ],
        [
            'slug' => 'partner-registration',
            'title' => 'Partner Registration',
            'icon' => 'M21 13.255A23.931 23.931 0 0112 15c-3.183 0-6.22-.62-9-1.745M16 6V4a2 2 0 00-2-2h-4a2 2 0 00-2 2v2m4 6h.01M5 20h14a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z',
            'items' => [
                [
                    'q' => 'Can I join Mistri Da as a service professional?',
                    'a' => 'Yes. Individuals interested in providing services through Mistri Da can explore the Partner Registration option available on the website.',
                    'link' => ['label' => 'Partner Registration', 'url' => route('partner.landing')],
                ],
                [
                    'q' => 'How can I register as a Partner?',
                    'a' => 'Visit the Partner Registration page, complete the available registration form and submit the required information.',
                    'link' => ['label' => 'Register as a Partner', 'url' => route('partner.landing')],
                ],
                [
                    'q' => 'Is Partner registration approval automatic?',
                    'a' => 'No automatic approval should be assumed. Registration and onboarding are subject to the platform’s applicable review and verification process.',
                ],
                [
                    'q' => 'Where can Partners manage their bookings?',
                    'a' => 'Approved and registered Partners can log in to the Partner Portal to access the features available to their accounts.',
                    'link' => ['label' => 'Partner Portal', 'url' => $partnerPortalUrl],
                ],
                [
                    'q' => 'How can Partners contact Mistri Da regarding an issue?',
                    'a' => 'Partners can use the available Partner Portal support options or contact the Mistri Da support team.',
                    'link' => ['label' => 'Contact Us', 'url' => route('website.contact')],
                ],
            ],
        ],
    ];

    $totalFaqCount = collect($faqCategories)->sum(fn (array $cat): int => count($cat['items']));
@endphp

@push('structured_data')
    @php
        $faqEntities = collect($faqCategories)
            ->flatMap(fn (array $cat) => $cat['items'])
            ->map(fn (array $item): array => [
                '@type' => 'Question',
                'name' => $item['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $item['a'],
                ],
            ])
            ->values()
            ->all();
    @endphp
    <script type="application/ld+json">{!! json_encode([
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => $faqEntities,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
@endpush

<div class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- A. Hero Section --}}
    <section class="relative overflow-hidden bg-[#0A2540] text-white">
        <div class="pointer-events-none absolute -top-20 -right-20 w-80 h-80 rounded-full bg-[#FF6B00]/15 blur-3xl"></div>
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-14 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center relative z-10">
            <div class="lg:col-span-7 space-y-5">
                <nav aria-label="Breadcrumb" class="hidden lg:flex items-center gap-1.5 text-xs text-white/75">
                    <a href="{{ route('website.home') }}" class="hover:text-[#FF6B00] transition">Home</a>
                    <span>/</span>
                    <span class="text-white font-semibold">FAQ</span>
                </nav>
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#FF6B00]/15 border border-[#FF6B00]/30 text-[#FF9B4D] text-xs font-bold uppercase tracking-wider">
                    <span class="w-1.5 h-1.5 rounded-full bg-[#FF6B00]"></span>
                    <span>Help Center &bull; {{ $totalFaqCount }} Answers</span>
                </span>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight leading-tight">
                    Frequently Asked Questions
                </h1>
                <p class="text-sm sm:text-base text-white/80 max-w-2xl leading-relaxed">
                    Everything you need to know about booking trusted home services with Mistri Da.
                </p>

                {{-- Prominent FAQ Search Bar --}}
                <div class="pt-1 max-w-xl">
                    <div class="flex items-center gap-2.5 rounded-2xl bg-white px-4 py-2.5 shadow-lg border border-white/20 focus-within:ring-2 focus-within:ring-[#FF6B00]">
                        <svg class="w-5 h-5 text-[#0A2540]/60 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                            <circle cx="11" cy="11" r="7"/>
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 20l-3.5-3.5"/>
                        </svg>
                        <input
                            type="search"
                            id="faq-search-input"
                            placeholder="Search questions (e.g. booking, refund, inspection, safety...)"
                            autocomplete="off"
                            aria-label="Search Frequently Asked Questions"
                            class="w-full bg-transparent text-xs sm:text-sm text-[#0A2540] placeholder:text-slate-400 focus:outline-none"
                        />
                        <button
                            type="button"
                            id="faq-search-clear"
                            class="hidden rounded-lg bg-slate-100 hover:bg-slate-200 px-2.5 py-1 text-[11px] font-bold text-[#0A2540] cursor-pointer shrink-0"
                        >
                            Clear
                        </button>
                    </div>
                    <p id="faq-search-status" class="mt-2 text-xs text-white/75">
                        Showing all {{ $totalFaqCount }} questions across {{ count($faqCategories) }} categories.
                    </p>
                </div>
            </div>

            <div class="lg:col-span-5 hidden sm:block">
                <div class="rounded-2xl overflow-hidden border border-white/15 shadow-2xl bg-[#123B59]">
                    <img
                        src="{{ asset('images/website/hero-technician.jpg') }}"
                        alt="Mistri Da Home Services Help Center"
                        class="w-full h-56 lg:h-72 object-cover object-top"
                        loading="eager"
                    />
                </div>
            </div>
        </div>
    </section>

    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 space-y-10">
        {{-- B. FAQ Category Navigation --}}
        <section aria-label="FAQ Categories" class="space-y-4">
            <h2 class="text-lg sm:text-xl font-extrabold text-[#0A2540]">Browse by Category</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 sm:gap-4">
                @foreach ($faqCategories as $cat)
                    <a
                        href="#faq-cat-{{ $cat['slug'] }}"
                        data-faq-cat-link="{{ $cat['slug'] }}"
                        class="group rounded-2xl bg-white border border-slate-200 hover:border-[#FF6B00] p-4 shadow-xs transition flex flex-col gap-2.5"
                    >
                        <span class="w-9 h-9 rounded-xl bg-[#FFF1E6] text-[#FF6B00] group-hover:bg-[#FF6B00] group-hover:text-white flex items-center justify-center transition shrink-0">
                            <svg class="w-4.5 h-4.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $cat['icon'] }}"/>
                            </svg>
                        </span>
                        <div class="min-w-0">
                            <p class="text-xs sm:text-sm font-extrabold text-[#0A2540] group-hover:text-[#FF6B00] transition leading-snug">{{ $cat['title'] }}</p>
                            <p class="text-[11px] font-semibold text-slate-500 mt-0.5">{{ count($cat['items']) }} questions</p>
                        </div>
                    </a>
                @endforeach
            </div>
        </section>

        {{-- Empty Search State --}}
        <div id="faq-empty-state" class="hidden rounded-2xl bg-white border border-slate-200 p-8 text-center space-y-3">
            <p class="text-base font-extrabold text-[#0A2540]">No matching questions found</p>
            <p class="text-xs sm:text-sm text-slate-600">Try a different keyword or clear the search filter to browse all FAQ categories.</p>
            <button type="button" id="faq-empty-reset" class="rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-2 text-xs font-bold text-white cursor-pointer">
                Reset Search
            </button>
        </div>

        {{-- C. Accordion FAQ Section --}}
        <section aria-label="Questions and Answers" class="space-y-8">
            @php $qGlobalNum = 0; @endphp
            @foreach ($faqCategories as $cat)
                <div
                    id="faq-cat-{{ $cat['slug'] }}"
                    data-faq-category="{{ $cat['slug'] }}"
                    class="scroll-mt-24 space-y-3.5"
                >
                    <div class="flex items-center justify-between gap-3 border-b border-slate-200 pb-2.5">
                        <div class="flex items-center gap-2.5">
                            <span class="w-8 h-8 rounded-lg bg-[#0A2540] text-[#FF6B00] flex items-center justify-center shrink-0">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $cat['icon'] }}"/>
                                </svg>
                            </span>
                            <h2 class="text-lg sm:text-xl font-extrabold text-[#0A2540]">{{ $cat['title'] }}</h2>
                        </div>
                        <span class="text-xs font-bold text-slate-500 shrink-0">{{ count($cat['items']) }} Q&amp;As</span>
                    </div>

                    <div class="space-y-2.5">
                        @foreach ($cat['items'] as $item)
                            @php $qGlobalNum++; @endphp
                            <div
                                data-faq-item
                                data-faq-text="{{ strtolower($item['q'].' '.$item['a'].' '.$cat['title']) }}"
                                class="rounded-2xl bg-white border border-slate-200 shadow-2xs overflow-hidden transition"
                            >
                                <button
                                    type="button"
                                    data-faq-toggle
                                    aria-expanded="false"
                                    aria-controls="faq-answer-{{ $qGlobalNum }}"
                                    class="w-full px-5 py-4 flex items-center justify-between gap-4 text-left cursor-pointer hover:bg-slate-50/70 transition"
                                >
                                    <span class="text-xs sm:text-sm font-bold text-[#0A2540] leading-snug">
                                        <span class="text-[#FF6B00] font-extrabold mr-1.5">Q{{ $qGlobalNum }}.</span>{{ $item['q'] }}
                                    </span>
                                    <span class="w-7 h-7 rounded-lg bg-[#F4F8FB] text-[#0A2540] flex items-center justify-center shrink-0 font-extrabold text-base leading-none" data-faq-icon aria-hidden="true">+</span>
                                </button>

                                <div
                                    id="faq-answer-{{ $qGlobalNum }}"
                                    data-faq-panel
                                    class="hidden px-5 pb-4 pt-1 border-t border-slate-100 text-xs sm:text-sm text-slate-600 leading-relaxed space-y-2.5"
                                >
                                    <p>{{ $item['a'] }}</p>
                                    @if (! empty($item['link']))
                                        <div>
                                            <a href="{{ $item['link']['url'] }}" class="inline-flex items-center gap-1.5 text-xs font-bold text-[#FF6B00] hover:text-[#e56d00] transition">
                                                <span>{{ $item['link']['label'] }}</span>
                                                <span aria-hidden="true">&rarr;</span>
                                            </a>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </section>

        {{-- D. Still Need Help? Section --}}
        <section class="rounded-3xl bg-gradient-to-br from-[#0A2540] to-[#123B59] text-white p-7 sm:p-10 shadow-lg flex flex-col md:flex-row md:items-center justify-between gap-6">
            <div class="space-y-2 max-w-xl">
                <span class="text-xs font-extrabold uppercase tracking-wider text-[#FF9B4D]">Need Assistance?</span>
                <h2 class="text-2xl sm:text-3xl font-extrabold">Still Have Questions?</h2>
                <p class="text-xs sm:text-sm text-white/80 leading-relaxed">
                    Our support team is here to help you with your queries.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-3 shrink-0">
                <a href="{{ route('website.contact') }}" class="inline-flex items-center justify-center rounded-xl bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-xs sm:text-sm font-bold text-white shadow-sm transition">
                    Contact Support &rarr;
                </a>
                <a href="{{ route('website.services') }}" class="inline-flex items-center justify-center rounded-xl border border-white/25 hover:border-white px-6 py-3 text-xs sm:text-sm font-bold text-white transition">
                    Book a Service
                </a>
            </div>
        </section>
    </div>
</div>

<script>
(() => {
    const toggles = Array.from(document.querySelectorAll('[data-faq-toggle]'));
    const searchInput = document.getElementById('faq-search-input');
    const clearBtn = document.getElementById('faq-search-clear');
    const emptyReset = document.getElementById('faq-empty-reset');
    const statusEl = document.getElementById('faq-search-status');
    const emptyState = document.getElementById('faq-empty-state');
    const items = Array.from(document.querySelectorAll('[data-faq-item]'));
    const categories = Array.from(document.querySelectorAll('[data-faq-category]'));
    const totalCount = items.length;

    const setExpanded = (btn, expand) => {
        const panelId = btn.getAttribute('aria-controls');
        const panel = panelId ? document.getElementById(panelId) : null;
        const icon = btn.querySelector('[data-faq-icon]');
        btn.setAttribute('aria-expanded', expand ? 'true' : 'false');
        if (panel) panel.classList.toggle('hidden', !expand);
        if (icon) icon.textContent = expand ? '−' : '+';
    };

    toggles.forEach((btn) => {
        btn.addEventListener('click', () => {
            const isExpanded = btn.getAttribute('aria-expanded') === 'true';
            setExpanded(btn, !isExpanded);
        });
    });

    const applyFilter = (query) => {
        const q = query.trim().toLowerCase();
        let visibleCount = 0;

        items.forEach((item) => {
            const text = item.getAttribute('data-faq-text') || '';
            const match = q === '' || text.includes(q);
            item.classList.toggle('hidden', !match);
            if (match) {
                visibleCount++;
                if (q !== '') {
                    const btn = item.querySelector('[data-faq-toggle]');
                    if (btn) setExpanded(btn, true);
                }
            }
        });

        categories.forEach((catEl) => {
            const hasVisible = catEl.querySelector('[data-faq-item]:not(.hidden)') !== null;
            catEl.classList.toggle('hidden', !hasVisible);
        });

        if (clearBtn) clearBtn.classList.toggle('hidden', q === '');
        if (emptyState) emptyState.classList.toggle('hidden', visibleCount > 0);
        if (statusEl) {
            statusEl.textContent = q === ''
                ? `Showing all ${totalCount} questions across ${categories.length} categories.`
                : `Found ${visibleCount} matching question${visibleCount === 1 ? '' : 's'} for "${query.trim()}".`;
        }
    };

    if (searchInput) {
        searchInput.addEventListener('input', () => applyFilter(searchInput.value));
    }

    const resetSearch = () => {
        if (!searchInput) return;
        searchInput.value = '';
        applyFilter('');
        toggles.forEach((btn) => setExpanded(btn, false));
        searchInput.focus();
    };

    if (clearBtn) clearBtn.addEventListener('click', resetSearch);
    if (emptyReset) emptyReset.addEventListener('click', resetSearch);
})();
</script>
