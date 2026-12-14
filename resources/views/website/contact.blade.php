@extends('layouts.website')

@push('structured_data')
    @include('website.partials.breadcrumb-schema', ['items' => [
        ['name' => 'Home', 'url' => route('website.home')],
        ['name' => 'Contact Us', 'url' => route('website.contact')],
    ]])
@endpush

@section('content')
@php
    $ws = $websiteSettings ?? [];
    $phone = trim((string) ($ws['contact_phone'] ?? ''));
    $email = trim((string) ($ws['contact_email'] ?? ''));
    $address = trim((string) ($ws['contact_address'] ?? ''));

    $socials = array_filter([
        'Facebook' => (! empty($ws['facebook_visible']) && trim((string) ($ws['facebook_url'] ?? '')) !== '') ? trim((string) $ws['facebook_url']) : null,
        'Instagram' => (! empty($ws['instagram_visible']) && trim((string) ($ws['instagram_url'] ?? '')) !== '') ? trim((string) $ws['instagram_url']) : null,
        'YouTube' => (! empty($ws['youtube_visible']) && trim((string) ($ws['youtube_url'] ?? '')) !== '') ? trim((string) $ws['youtube_url']) : null,
        'LinkedIn' => (! empty($ws['linkedin_visible']) && trim((string) ($ws['linkedin_url'] ?? '')) !== '') ? trim((string) $ws['linkedin_url']) : null,
        'X' => (! empty($ws['x_visible']) && trim((string) ($ws['x_url'] ?? '')) !== '') ? trim((string) $ws['x_url']) : null,
    ]);
@endphp

<div class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- Section A: Hero --}}
    <section class="bg-[#0A2540] text-white">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-3">
            <nav class="text-xs text-white/75 flex items-center gap-1.5" aria-label="Breadcrumb">
                <a href="{{ route('website.home') }}" class="hover:text-[#FF6B00] transition">Home</a>
                <span>/</span>
                <span class="text-white font-semibold">Contact Us</span>
            </nav>
            <h1 class="text-3xl sm:text-4xl font-extrabold tracking-tight">We're Here to Help</h1>
            <p class="text-sm sm:text-base text-white/80 max-w-2xl">
                {{ $contactPage?->excerpt ?: 'Have a question about a booking, need assistance or want to work with Mistri Da? Get in touch with our team.' }}
            </p>
        </div>
    </section>

    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-8 sm:py-12 space-y-10">
        {{-- Section B: Contact Options --}}
        <section class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            @foreach ([
                ['General Enquiry', 'Questions about Mistri Da services or platform features.'],
                ['Booking Support', 'Assistance with an active, scheduled, or completed booking.'],
                ['Partner Enquiry', 'Questions about registering or working as a Mistri partner.'],
                ['Technical Support', 'Report website issues, account access, or OTP delivery trouble.'],
            ] as [$optTitle, $optDesc])
                <div class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-1.5">
                    <h2 class="text-sm font-extrabold text-[#0A2540]">{{ $optTitle }}</h2>
                    <p class="text-xs text-slate-600 leading-relaxed">{{ $optDesc }}</p>
                </div>
            @endforeach
        </section>

        {{-- Section C + D/E/F/G --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
            {{-- Contact Form --}}
            <div class="lg:col-span-7 rounded-[16px] bg-white border border-slate-200 p-6 sm:p-8 shadow-xs space-y-5">
                <div>
                    <h2 class="text-xl font-extrabold text-[#0A2540]">Send Us a Message</h2>
                    <p class="text-xs sm:text-sm text-slate-500 mt-1">All inquiries are logged directly for our support team.</p>
                </div>

                @if (session('inquiry_success'))
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm font-semibold text-emerald-800">{{ session('inquiry_success') }}</div>
                @endif
                @if ($errors->any())
                    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs sm:text-sm font-semibold text-rose-700">{{ $errors->first() }}</div>
                @endif

                <form method="POST" action="{{ route('website.contact.submit') }}" class="space-y-4">
                    @csrf
                    <div class="hidden" aria-hidden="true">
                        <input type="text" name="website_hp" value="" tabindex="-1" autocomplete="off" />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="contact-name" class="block text-xs font-bold text-[#0A2540] mb-1">Full Name *</label>
                            <input id="contact-name" type="text" name="name" value="{{ old('name') }}" required class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label for="contact-phone" class="block text-xs font-bold text-[#0A2540] mb-1">Mobile Number *</label>
                            <input id="contact-phone" type="tel" name="phone" value="{{ old('phone') }}" required class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="contact-email" class="block text-xs font-bold text-[#0A2540] mb-1">Email (Optional)</label>
                            <input id="contact-email" type="email" name="email" value="{{ old('email') }}" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label for="contact-type" class="block text-xs font-bold text-[#0A2540] mb-1">Enquiry Type *</label>
                            <select id="contact-type" name="enquiry_type" class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm">
                                <option value="general" @selected(old('enquiry_type') === 'general')>General Enquiry</option>
                                <option value="booking" @selected(old('enquiry_type') === 'booking')>Booking Support</option>
                                <option value="partner" @selected(old('enquiry_type') === 'partner')>Partner Enquiry</option>
                                <option value="technical" @selected(old('enquiry_type') === 'technical')>Technical Support</option>
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="contact-booking-ref" class="block text-xs font-bold text-[#0A2540] mb-1">Booking Reference (Optional)</label>
                            <input id="contact-booking-ref" type="text" name="booking_reference" value="{{ old('booking_reference') }}" placeholder="e.g. BK-..." class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                        </div>
                        <div>
                            <label for="contact-subject" class="block text-xs font-bold text-[#0A2540] mb-1">Subject *</label>
                            <input id="contact-subject" type="text" name="subject" value="{{ old('subject') }}" required class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm" />
                        </div>
                    </div>

                    <div>
                        <label for="contact-message" class="block text-xs font-bold text-[#0A2540] mb-1">Message *</label>
                        <textarea id="contact-message" name="message" rows="4" required class="w-full rounded-[12px] border border-slate-200 px-3.5 py-2.5 text-sm">{{ old('message') }}</textarea>
                    </div>

                    <button type="submit" class="rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white shadow-xs cursor-pointer transition">
                        Submit Inquiry
                    </button>
                </form>
            </div>

            {{-- Right Sidebar --}}
            <div class="lg:col-span-5 space-y-5">
                @if ($phone !== '' || $email !== '' || $address !== '')
                    <div class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs space-y-3 text-xs sm:text-sm">
                        <h2 class="text-base font-extrabold text-[#0A2540]">Official Contact Details</h2>
                        @if ($phone !== '')<p><strong>Phone:</strong> {{ $phone }}</p>@endif
                        @if ($email !== '')<p><strong>Email:</strong> {{ $email }}</p>@endif
                        @if ($address !== '')<p><strong>Address:</strong> {{ $address }}</p>@endif
                    </div>
                @endif

                <div class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs space-y-3">
                    <h2 class="text-base font-extrabold text-[#0A2540]">Existing Customer Support</h2>
                    <div class="flex flex-col gap-2 text-xs sm:text-sm font-semibold">
                        <a href="{{ auth()->check() && auth()->user()?->hasRole('customer') ? route('customer.dashboard') : route('login') }}" class="text-[#0A2540] hover:text-[#FF6B00]">Track Booking &rarr;</a>
                        <a href="{{ auth()->check() && auth()->user()?->hasRole('customer') ? route('customer.dashboard') : route('login') }}" class="text-[#0A2540] hover:text-[#FF6B00]">Customer Dashboard &rarr;</a>
                        <a href="{{ route('website.page', 'how-it-works') }}" class="text-[#0A2540] hover:text-[#FF6B00]">How It Works &amp; FAQs &rarr;</a>
                    </div>
                </div>

                <div class="rounded-[16px] bg-[#0A2540] text-white p-6 shadow-xs space-y-3">
                    <h2 class="text-base font-extrabold">Want to Join Mistri Da?</h2>
                    <p class="text-xs text-white/80 leading-relaxed">Register as a Partner to manage your profile, services, pricing, and bookings.</p>
                    <a href="{{ route('partner.landing') }}" class="inline-flex items-center justify-center rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-5 py-2.5 text-xs font-bold text-white transition">
                        Become a Mistri &rarr;
                    </a>
                </div>

                @if ($socials !== [])
                    <div class="rounded-[16px] bg-white border border-slate-200 p-6 shadow-xs space-y-3">
                        <h2 class="text-base font-extrabold text-[#0A2540]">Follow Mistri Da</h2>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($socials as $label => $sUrl)
                                <a href="{{ $sUrl }}" target="_blank" rel="noopener noreferrer" class="rounded-[12px] border border-slate-200 hover:border-[#FF6B00] px-3.5 py-2 text-xs font-bold text-[#0A2540] transition">
                                    {{ $label }}
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
