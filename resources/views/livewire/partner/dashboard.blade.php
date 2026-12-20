@php
    $hour = now('Asia/Kolkata')->hour;
    $greeting = $hour < 12 ? 'Good Morning' : ($hour < 17 ? 'Good Afternoon' : 'Good Evening');
    $dashAvatarUrl = $user->avatarUrl() ?? $profile->avatarUrl();
@endphp

<div class="space-y-4 sm:space-y-6">
    {{-- App-Style Welcome Hero --}}
    <section class="rounded-2xl bg-[#0C2942] text-white p-4 sm:p-6 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <img src="{{ $dashAvatarUrl }}" alt="{{ $user->name }}" class="w-12 h-12 sm:w-14 sm:h-14 rounded-full object-cover border-2 border-[#F47716] shrink-0 bg-white/10">
                <div class="min-w-0">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-[#F47716]">{{ $greeting }} &bull; {{ $profile->provider_code }}</p>
                    <h1 class="text-lg sm:text-2xl font-extrabold text-white truncate">Welcome, {{ $user->name }}</h1>
                    <p class="text-[11px] sm:text-xs text-slate-300 mt-0.5">
                        Application Status: <strong class="text-white">{{ $appStatus->label() }}</strong>
                    </p>
                </div>
            </div>

            @if ($profile->canAcceptJobs())
                <a href="{{ route('partner.bookings') }}" class="hidden sm:inline-flex items-center gap-1.5 rounded-xl bg-[#F47716] hover:bg-[#e56d00] px-4 py-2.5 text-xs font-extrabold text-white shadow-xs transition shrink-0">
                    Manage Bookings &rarr;
                </a>
            @else
                <a href="{{ route('partner.onboarding') }}" class="hidden sm:inline-flex items-center gap-1.5 rounded-xl bg-white/15 hover:bg-white/25 px-4 py-2.5 text-xs font-extrabold text-white transition shrink-0">
                    View Onboarding &rarr;
                </a>
            @endif
        </div>
    </section>

    <x-partner.flash-banner :flash-message="$flashMessage" :error-message="$errorMessage" />

    {{-- MISTRI DA PRO Partner Subscription Card --}}
    <section class="mistri-fade-up relative overflow-hidden rounded-2xl sm:rounded-3xl bg-gradient-to-br from-[#06213A] via-[#0A2540] to-[#123B63] text-white p-3.5 sm:p-5 lg:p-6 shadow-md">
        <div class="mistri-glow-pulse pointer-events-none absolute -top-20 -right-16 w-64 h-64 rounded-full bg-[#FF6B00]/25 blur-3xl"></div>

        <div class="relative z-10 grid grid-cols-1 lg:grid-cols-12 gap-3.5 sm:gap-5 items-center">
            {{-- Left Column --}}
            <div class="lg:col-span-7 space-y-2.5 sm:space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-[#FF6B00] px-2.5 py-1 sm:px-3 sm:py-1 text-[10px] sm:text-[11px] font-extrabold uppercase tracking-wider text-white shadow-xs">
                            <svg class="w-3 h-3 sm:w-3.5 sm:h-3.5 shrink-0" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/>
                            </svg>
                            <span>MISTRI DA PRO</span>
                        </span>
                        <span class="rounded-full px-2.5 py-0.5 text-[10px] sm:text-[11px] font-extrabold {{ $proSubscription['state'] === 'active' ? 'bg-emerald-400/20 text-emerald-200 border border-emerald-400/40' : ($proSubscription['state'] === 'expired' ? 'bg-rose-400/20 text-rose-200 border border-rose-400/40' : 'bg-white/15 text-slate-100 border border-white/20') }}">
                            {{ $proSubscription['status_label'] }}
                        </span>
                        @if ($proSubscription['featured_badge'])
                            <span class="rounded-full bg-[#FF6B00]/25 border border-[#FF6B00]/50 px-2.5 py-0.5 text-[10px] font-extrabold text-[#FFB347]">★ Featured</span>
                        @endif
                        @if ($proSubscription['premium_badge'])
                            <span class="rounded-full bg-indigo-400/25 border border-indigo-300/40 px-2.5 py-0.5 text-[10px] font-extrabold text-indigo-100">👑 Premium Partner</span>
                        @endif
                    </div>

                    <div class="lg:hidden mistri-crown-float w-8 h-8 rounded-xl bg-white/10 border border-[#FF6B00]/40 flex items-center justify-center shrink-0">
                        <svg class="w-4 h-4 text-[#FFB347]" fill="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                            <path d="M5 16L3 5l5.5 5L12 4l3.5 6L21 5l-2 11H5zm0 2h14v2H5v-2z"/>
                        </svg>
                    </div>
                </div>

                @if ($proSubscription['state'] === 'active')
                    <div>
                        <h2 class="text-lg sm:text-xl lg:text-2xl font-extrabold tracking-tight leading-snug">
                            {{ $proSubscription['plan_name'] }}
                        </h2>
                        <p class="text-[11px] sm:text-xs text-slate-200 mt-0.5">
                            Your membership is active! Enjoy your Pro visibility and ranking benefits.
                        </p>
                    </div>

                    <div class="rounded-xl bg-white/10 border border-white/15 p-3 space-y-2 text-[11px] sm:text-xs">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                                @if ($proSubscription['starts_at'])
                                    <span>Started: <strong class="text-white">{{ $proSubscription['starts_at'] }}</strong></span>
                                @endif
                                @if ($proSubscription['expires_at'])
                                    <span>Valid Until: <strong class="text-white">{{ $proSubscription['expires_at'] }}</strong></span>
                                @endif
                            </div>
                            <span class="font-extrabold text-[#FFB347]">
                                Remaining: {{ $proSubscription['remaining_days'] }} {{ Str::plural('Day', $proSubscription['remaining_days']) }}
                            </span>
                        </div>
                        <div class="w-full h-2 rounded-full bg-white/15 overflow-hidden">
                            <div class="h-full rounded-full bg-gradient-to-r from-[#FF6B00] to-[#FFB347] transition-all" style="width: {{ $proSubscription['progress_percent'] }}%"></div>
                        </div>
                    </div>
                @elseif ($proSubscription['state'] === 'expired')
                    <div>
                        <h2 class="text-lg sm:text-xl lg:text-2xl font-extrabold tracking-tight leading-snug">
                            Pro Membership Expired
                        </h2>
                        <p class="text-[11px] sm:text-xs text-slate-200 mt-0.5">
                            Previous plan: <strong class="text-white">{{ $proSubscription['plan_name'] }}</strong>
                            @if ($proSubscription['expires_at'])
                                (Expired {{ $proSubscription['expires_at'] }})
                            @endif
                            &mdash; Renew to restore Pro visibility and ranking benefits.
                        </p>
                    </div>
                @else
                    <div>
                        <h2 class="text-lg sm:text-xl lg:text-2xl font-extrabold tracking-tight leading-snug">
                            Grow Your Business with Mistri Da Pro
                        </h2>
                        <p class="text-[11px] sm:text-xs text-slate-200 mt-0.5 max-w-xl">
                            Unlock enhanced profile visibility, premium benefits and more opportunities.
                        </p>
                    </div>

                    <div class="inline-flex flex-wrap items-center gap-2 rounded-xl bg-white text-[#0A2540] px-3 py-1.5 text-[11px] sm:text-xs shadow-xs">
                        <span class="text-slate-500 font-medium">Current Plan:</span>
                        <strong class="font-extrabold text-[#0A2540]">Standard Partner (Free)</strong>
                    </div>
                @endif
            </div>

            {{-- Right Column: Benefits + CTA --}}
            <div class="lg:col-span-5 flex flex-col justify-between gap-2.5 sm:gap-3">
                <div class="grid grid-cols-1 gap-1.5 sm:gap-2">
                    @foreach ([
                        ['Enhanced Profile Visibility', 'Stand out in local service area searches', 'M15 12a3 3 0 11-6 0 3 3 0 016 0z M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z'],
                        ['Premium Partner Badge', 'Build instant customer trust on your profile', 'M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z'],
                        ['Priority Ranking Eligibility', 'Higher placement for eligible verified partners', 'M13 10V3L4 14h7v7l9-11h-7z'],
                    ] as [$bTitle, $bDesc, $bIcon])
                        <div class="group rounded-xl bg-white/10 hover:bg-white/15 border border-white/10 px-3 py-2 flex items-center gap-2.5 transition">
                            <span class="w-7 h-7 rounded-lg bg-[#FF6B00]/20 text-[#FFB347] flex items-center justify-center shrink-0 transition group-hover:scale-105">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="{{ $bIcon }}"/>
                                </svg>
                            </span>
                            <div class="min-w-0">
                                <p class="text-[11px] sm:text-xs font-bold text-white leading-tight">{{ $bTitle }}</p>
                                <p class="text-[10px] text-slate-300 leading-tight truncate">{{ $bDesc }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>

                <a href="{{ route('partner.subscription') }}"
                   class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-[#FF6B00] hover:bg-[#e55f00] px-4 py-2.5 text-xs sm:text-sm font-extrabold text-white shadow-sm transition transform hover:-translate-y-0.5">
                    @if ($proSubscription['state'] === 'active')
                        <span>Manage / Renew Plan</span>
                    @elseif ($proSubscription['state'] === 'expired')
                        <span>Renew Pro Plan</span>
                    @else
                        <span>Explore Pro Plans</span>
                    @endif
                    <span aria-hidden="true">&rarr;</span>
                </a>
            </div>
        </div>
    </section>

    {{-- Application Status Banners --}}
    @if ($appStatus === \App\Enums\PartnerApplicationStatus::Rejected)
        <div class="rounded-2xl bg-rose-50 border border-rose-200 p-4 sm:p-5 space-y-2">
            <h2 class="text-sm font-extrabold text-rose-900">Application Rejected &mdash; Action Required</h2>
            <p class="text-xs text-rose-800">{{ $profile->kyc_rejection_reason ?: 'Please review your profile, KYC documents, and bank details and resubmit.' }}</p>
            <div class="flex flex-wrap gap-2 pt-1">
                <a href="{{ route('partner.onboarding') }}" class="rounded-xl bg-[#DC3545] px-4 py-2 text-xs font-bold text-white">Update &amp; Resubmit</a>
                <a href="{{ route('partner.kyc') }}" class="rounded-xl bg-white border border-rose-200 px-4 py-2 text-xs font-bold text-rose-800">Update KYC</a>
            </div>
        </div>
    @elseif ($appStatus === \App\Enums\PartnerApplicationStatus::Suspended)
        <div class="rounded-2xl bg-slate-100 border border-slate-300 p-4 sm:p-5 space-y-1.5">
            <h2 class="text-sm font-extrabold text-slate-900">Account Suspended</h2>
            <p class="text-xs text-slate-700">Your partner account is currently suspended and cannot accept bookings. Please contact Mistri Da support.</p>
        </div>
    @elseif ($appStatus->isIncomplete())
        <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 sm:p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-extrabold text-amber-900">Onboarding Incomplete ({{ $profileCompletion }}%)</h2>
                <p class="text-xs text-amber-800 mt-0.5">Complete all required profile, service, KYC, and bank sections and submit your application for Admin approval.</p>
            </div>
            <a href="{{ route('partner.onboarding') }}" class="shrink-0 rounded-xl bg-[#F47716] px-4 py-2.5 text-xs font-extrabold text-white text-center">
                Continue Onboarding &rarr;
            </a>
        </div>
    @elseif ($appStatus !== \App\Enums\PartnerApplicationStatus::Approved)
        <div class="rounded-2xl bg-amber-50 border border-amber-200 p-4 sm:p-5">
            <h2 class="text-sm font-extrabold text-amber-900">Account Under Review</h2>
            <p class="text-xs text-amber-800 mt-1">Your partner profile and KYC documents are pending admin verification. Booking participation unlocks once approved.</p>
        </div>
    @endif

    {{-- Prominent Availability Status Card --}}
    <section class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 shadow-2xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div class="flex items-start gap-3">
            <span class="mt-0.5 w-3 h-3 rounded-full shrink-0 {{ $profile->is_available ? 'bg-[#079669] ring-4 ring-emerald-100' : 'bg-slate-400 ring-4 ring-slate-100' }}"></span>
            <div>
                <p class="text-sm font-extrabold text-[#0C2942]">
                    {{ $profile->is_available ? 'Accepting Bookings' : 'Availability Paused' }}
                </p>
                <p class="text-xs text-[#718096] mt-0.5">
                    {{ $profile->is_available ? 'Customers in your service areas can select and book you.' : 'Toggle availability on when you are ready to receive new bookings.' }}
                </p>
            </div>
        </div>
        <button type="button"
                wire:click="toggleAvailability"
                wire:loading.attr="disabled"
                wire:target="toggleAvailability"
                class="w-full sm:w-auto rounded-xl border px-4 py-2.5 min-h-[42px] text-xs font-extrabold transition cursor-pointer disabled:opacity-60 {{ $profile->is_available ? 'border-emerald-200 bg-emerald-50 text-[#079669] hover:bg-emerald-100' : 'border-slate-200 bg-[#F4F7FA] text-[#0C2942] hover:bg-slate-200/70' }}">
            <span wire:loading.remove wire:target="toggleAvailability">{{ $profile->is_available ? 'Available Today (Tap to Pause)' : 'Availability Paused (Tap to Resume)' }}</span>
            <span wire:loading wire:target="toggleAvailability">Updating...</span>
        </button>
    </section>

    {{-- Today's Performance & Profile Completion --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-5">
        <div class="lg:col-span-2 grid grid-cols-2 sm:grid-cols-3 gap-3">
            <x-partner.stat-card label="Today's Bookings" :value="$todayCount" value-class="text-[#F47716]" icon-path="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
            <x-partner.stat-card label="Upcoming" :value="$upcomingCount" value-class="text-[#123B59]" icon-path="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z" />
            <x-partner.stat-card label="New Requests" :value="$pendingCount" value-class="text-[#0C2942]" icon-path="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
            <x-partner.stat-card label="Completed Jobs" :value="$completedCount" value-class="text-[#079669]" icon-path="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" />
            <x-partner.stat-card label="Cancelled / Rejected" :value="$rejectedCancelledCount" value-class="text-[#718096]" icon-path="M10 14l2-2m0 0l2-2m-2 2l-2-2m2 2l2 2m7-2a9 9 0 11-18 0 9 9 0 0118 0z" />
            <x-partner.stat-card label="Total Earnings" :value="'₹'.number_format((float) ($balance['total_net_earned'] ?? 0), 2)" value-class="text-[#0C2942]" icon-path="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
        </div>

        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#0C2942]">Profile Completion</h2>
                <span class="text-sm font-extrabold text-[#F47716]">{{ $profileCompletion }}%</span>
            </div>
            <div class="w-full bg-slate-100 rounded-full h-2.5 overflow-hidden">
                <div class="bg-[#F47716] h-2.5 rounded-full transition-all" style="width: {{ $profileCompletion }}%"></div>
            </div>
            @if ($requiredActions !== [])
                <ul class="space-y-1.5 pt-1">
                    @foreach ($requiredActions as $action)
                        <li>
                            <a href="{{ route($action['route']) }}" class="text-xs font-semibold text-[#0C2942] hover:text-[#F47716] flex items-center justify-between gap-2 py-1">
                                <span>&bull; {{ $action['label'] }}</span>
                                <span class="text-[#F47716]">&rarr;</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="text-xs text-[#079669] font-semibold">All core partner profile sections completed.</p>
            @endif
        </div>
    </div>

    {{-- Quick Actions --}}
    <div class="grid grid-cols-3 sm:grid-cols-6 gap-2.5">
        @foreach ([
            ['Edit Profile', 'partner.profile', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
            ['Services', 'partner.services', 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z'],
            ['Pricing', 'partner.pricing', 'M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z'],
            ['Service Areas', 'partner.areas', 'M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z'],
            ['Availability', 'partner.availability', 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            ['Bank Details', 'partner.bank-details', 'M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z'],
        ] as [$qLabel, $qRoute, $qIcon])
            <a href="{{ route($qRoute) }}" class="rounded-2xl bg-white border border-slate-200/80 hover:border-[#F47716] px-2.5 py-3 text-center text-[11px] font-bold text-[#0C2942] shadow-2xs transition flex flex-col items-center gap-1.5">
                <span class="w-8 h-8 rounded-xl bg-[#F4F7FA] text-[#0C2942] inline-flex items-center justify-center">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $qIcon }}"/></svg>
                </span>
                <span class="truncate max-w-full">{{ $qLabel }}</span>
            </a>
        @endforeach
    </div>

    {{-- Recent Booking Activity with Filters --}}
    <section class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h2 class="text-base font-extrabold text-[#0C2942]">Recent Booking Activity</h2>
                <p class="text-xs text-[#718096]">Customer-selected bookings assigned directly to you.</p>
            </div>
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 sm:pb-0">
                @foreach (['all' => 'All', 'upcoming' => 'Upcoming', 'in_progress' => 'In Progress', 'completed' => 'Completed', 'cancelled' => 'Cancelled'] as $tKey => $tLabel)
                    <button type="button"
                            wire:click="setBookingTab('{{ $tKey }}')"
                            class="shrink-0 rounded-xl px-3.5 py-2 text-xs font-bold transition cursor-pointer {{ $bookingTab === $tKey ? 'bg-[#0C2942] text-white' : 'bg-[#F4F7FA] text-[#0C2942] hover:bg-slate-200/70' }}">
                        {{ $tLabel }}
                    </button>
                @endforeach
            </div>
        </div>

        <div wire:loading.flex wire:target="setBookingTab" class="flex-col gap-2.5 animate-pulse">
            <div class="h-16 rounded-xl bg-slate-100"></div>
            <div class="h-16 rounded-xl bg-slate-100"></div>
        </div>

        <div wire:loading.remove wire:target="setBookingTab">
            @if ($recentBookings->isNotEmpty())
                <div class="space-y-2.5">
                    @foreach ($recentBookings as $bk)
                        <div class="rounded-xl border border-slate-200/70 bg-[#F4F7FA]/55 p-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 text-xs">
                            <div class="min-w-0">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="font-mono font-extrabold text-[#F47716]">{{ $bk->booking_number }}</span>
                                    <span class="rounded-full bg-white border border-slate-200 px-2.5 py-0.5 text-[10px] font-bold text-[#0C2942]">
                                        {{ $bk->status?->label() }}
                                    </span>
                                </div>
                                <p class="font-bold text-[#0C2942] text-sm mt-1 truncate">{{ $bk->service_name_snapshot ?: $bk->service?->name }}</p>
                                <p class="text-[#718096] mt-0.5">
                                    Customer: {{ $bk->customer?->name ?? $bk->customer_name }}
                                    &bull; {{ $bk->scheduled_date?->format('d M Y') }} at {{ $bk->scheduled_time }}
                                </p>
                            </div>
                            <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-slate-200/70">
                                <span class="font-extrabold text-[#0C2942] text-sm">&#8377;{{ number_format((float) $bk->estimated_total_snapshot, 2) }}</span>
                                @if ($profile->canAcceptJobs())
                                    <a href="{{ route('partner.bookings', ['booking' => $bk->id]) }}" class="rounded-xl bg-[#0C2942] hover:bg-[#123B59] px-3.5 py-2 text-xs font-bold text-white transition">View Details</a>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <x-partner.empty-state title="No bookings found" message="No bookings found for this filter yet." class="border-0 bg-[#F4F7FA]" />
            @endif
        </div>
    </section>

    {{-- Earnings Summary + Recent Reviews + Notifications --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4 sm:gap-5">
        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#0C2942]">Earnings Overview</h2>
                <div class="flex items-center gap-3">
                    <a href="{{ route('partner.wallet') }}" class="text-xs font-bold text-[#0C2942] hover:underline">Wallet</a>
                    <a href="{{ route('partner.earnings') }}" class="text-xs font-bold text-[#F47716] hover:underline">Details</a>
                </div>
            </div>
            <div class="space-y-2 text-xs">
                <div class="flex justify-between"><span class="text-[#718096]">Gross Service Amount</span><span class="font-bold text-[#0C2942]">&#8377;{{ number_format((float) ($balance['total_gross'] ?? 0), 2) }}</span></div>
                <div class="flex justify-between"><span class="text-[#718096]">Platform Commission</span><span class="font-bold text-[#718096]">&#8377;{{ number_format((float) ($balance['total_commission'] ?? 0), 2) }}</span></div>
                <div class="flex justify-between"><span class="text-[#718096]">Net Partner Earnings</span><span class="font-bold text-[#0C2942]">&#8377;{{ number_format((float) ($balance['total_net_earned'] ?? 0), 2) }}</span></div>
                <div class="flex justify-between border-t border-slate-100 pt-2"><span class="text-[#718096]">Available for Payout</span><span class="font-extrabold text-[#F47716]">&#8377;{{ number_format((float) ($balance['available_balance'] ?? 0), 2) }}</span></div>
                <div class="flex justify-between"><span class="text-[#718096]">Pending Payout</span><span class="font-bold text-[#E8A126]">&#8377;{{ number_format((float) ($balance['pending_payouts'] ?? 0), 2) }}</span></div>
                <div class="flex justify-between"><span class="text-[#718096]">Total Paid Out</span><span class="font-bold text-[#079669]">&#8377;{{ number_format((float) ($balance['paid_out'] ?? 0), 2) }}</span></div>
            </div>
        </div>

        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#0C2942]">Recent Reviews</h2>
                <a href="{{ route('partner.reviews') }}" class="text-xs font-bold text-[#F47716] hover:underline">View All</a>
            </div>
            @forelse ($recentReviews as $review)
                <div class="border-b border-slate-100 last:border-b-0 pb-2.5 last:pb-0 text-xs space-y-1">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-[#0C2942]">{{ $review->customer?->name ?? 'Customer' }}</span>
                        <span class="rounded-full bg-[#FFF1E6] text-[#F47716] px-2 py-0.5 text-[10px] font-extrabold">{{ $review->rating }}/5 ★</span>
                    </div>
                    <p class="text-[#718096] line-clamp-2">{{ $review->comment }}</p>
                </div>
            @empty
                <p class="text-xs text-[#718096]">No approved customer reviews yet.</p>
            @endforelse
        </div>

        <div class="rounded-2xl bg-white border border-slate-200/80 p-4 sm:p-5 shadow-2xs space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#0C2942]">Notifications</h2>
                <a href="{{ route('partner.notifications') }}" class="text-xs font-bold text-[#F47716] hover:underline">View All</a>
            </div>
            @forelse ($notifications as $note)
                <div class="border-b border-slate-100 last:border-b-0 pb-2.5 last:pb-0 text-xs flex items-start gap-2">
                    <span class="mt-1.5 w-2 h-2 rounded-full shrink-0 {{ $note->read_at ? 'bg-slate-200' : 'bg-[#F47716]' }}"></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <p class="font-bold text-[#0C2942] truncate">{{ $note->data['title'] ?? 'Update' }}</p>
                            <span class="text-[10px] text-[#718096] shrink-0">{{ $note->created_at?->diffForHumans() }}</span>
                        </div>
                        <p class="text-[#718096] line-clamp-2">{{ $note->data['message'] ?? '' }}</p>
                    </div>
                </div>
            @empty
                <p class="text-xs text-[#718096]">No recent notifications.</p>
            @endforelse
        </div>
    </div>
</div>
