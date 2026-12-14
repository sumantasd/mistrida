@extends('layouts.website')

@section('content')
<div class="bg-[#F8FAFC] border-t border-slate-100">
    {{-- Hero --}}
    <section class="bg-[#0A2540] text-white">
        <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            <div class="lg:col-span-7 space-y-5">
                <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#FF6B00]/15 text-[#FF6B00] text-xs font-bold uppercase tracking-wider">
                    Mistri Da Partner Program
                </span>
                <h1 class="text-3xl sm:text-4xl lg:text-5xl font-extrabold leading-tight">
                    Grow Your Home Service Business With <span class="text-[#FF6B00]">Mistri Da</span>
                </h1>
                <p class="text-sm sm:text-base text-white/80 max-w-2xl leading-relaxed">
                    Join verified electricians, plumbers, AC technicians, carpenters, cooks, drivers, and home care professionals. Set your own service prices, choose your service areas, and manage bookings directly.
                </p>
                <div class="flex flex-wrap items-center gap-3 pt-1">
                    <a href="{{ route('partner.register') }}" class="inline-flex items-center justify-center rounded-[12px] bg-[#FF6B00] hover:bg-[#e56d00] px-6 py-3 text-sm font-bold text-white shadow-sm transition">
                        Register as a Partner &rarr;
                    </a>
                    <a href="{{ route('partner.login') }}" class="inline-flex items-center justify-center rounded-[12px] border border-white/25 hover:border-white px-6 py-3 text-sm font-bold text-white transition">
                        Partner Login
                    </a>
                </div>
            </div>
            <div class="lg:col-span-5">
                <div class="rounded-[16px] bg-white/10 border border-white/15 p-5 sm:p-6 space-y-4">
                    <h2 class="text-base font-bold text-white">Why Professionals Choose Mistri Da</h2>
                    <ul class="space-y-3 text-xs sm:text-sm text-white/85">
                        <li class="flex items-start gap-2.5">
                            <span class="w-5 h-5 rounded-full bg-[#FF6B00] text-white flex items-center justify-center text-xs font-bold shrink-0">1</span>
                            <span><strong>Your Own Pricing:</strong> Set and update your own Mistri-specific prices for every service you offer.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="w-5 h-5 rounded-full bg-[#FF6B00] text-white flex items-center justify-center text-xs font-bold shrink-0">2</span>
                            <span><strong>Direct Customer Choice:</strong> Customers view your profile and choose you directly for their booking.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="w-5 h-5 rounded-full bg-[#FF6B00] text-white flex items-center justify-center text-xs font-bold shrink-0">3</span>
                            <span><strong>Flexible Schedule &amp; Areas:</strong> Control your weekly availability, leave dates, and local service areas.</span>
                        </li>
                        <li class="flex items-start gap-2.5">
                            <span class="w-5 h-5 rounded-full bg-[#FF6B00] text-white flex items-center justify-center text-xs font-bold shrink-0">4</span>
                            <span><strong>Transparent Earnings &amp; Payouts:</strong> Track completed jobs, commissions, and payout history in one portal.</span>
                        </li>
                    </ul>
                </div>
            </div>
        </div>
    </section>

    {{-- Onboarding Steps --}}
    <section class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 space-y-6">
        <div class="text-center max-w-2xl mx-auto space-y-2">
            <h2 class="text-2xl sm:text-3xl font-extrabold text-[#0A2540]">How Partner Onboarding Works</h2>
            <p class="text-xs sm:text-sm text-slate-600">Complete your profile and KYC verification to start receiving customer booking requests.</p>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach ([
                ['1. Register & Verify OTP', 'Create your partner account with your mobile number and basic details.'],
                ['2. Select Services & Pricing', 'Choose your categories, skills, service areas, and set your own service prices.'],
                ['3. Upload KYC Documents', 'Submit identity and address verification documents securely for admin review.'],
                ['4. Get Approved & Earn', 'Once verified by our team, accept bookings and manage earnings in your Partner Portal.'],
            ] as [$stepTitle, $stepDesc])
                <div class="rounded-[16px] bg-white border border-slate-200 p-5 shadow-xs space-y-2">
                    <h3 class="text-sm font-extrabold text-[#0A2540]">{{ $stepTitle }}</h3>
                    <p class="text-xs text-slate-600 leading-relaxed">{{ $stepDesc }}</p>
                </div>
            @endforeach
        </div>
    </section>
</div>
@endsection
